<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarClock, Hourglass, Star, TriangleAlert, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import FormField from '@/Components/ui/FormField.vue';
import CallPanel from '@/Components/Consultations/CallPanel.vue';
import ChatPanel from '@/Components/Consultations/ChatPanel.vue';
import ConsultationStateBadge from '@/Components/Consultations/ConsultationStateBadge.vue';
import { apiFetch, formatDuration, formatMoney, TERMINAL_STATES } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

/**
 * Consultation workspace (customer + astrologer, by viewer_role).
 *
 * Connect/activate orchestration (billing fairness):
 *  - On entering in `accepted`, each party POSTs /connect (first one moves
 *    the session to `connecting`; the duplicate gets a 422 state error and
 *    simply refetches state — the backend state machine makes it safe).
 *  - Both parties heartbeat every 20s from `requested` onwards, so
 *    presence (participants[].last_seen_at) is server truth.
 *  - Whichever client first observes BOTH participants present (peer
 *    heartbeat within 45s) POSTs /activate, starting the billing clock.
 *    A duplicate activate 422s and refetches. Billing therefore never
 *    starts while one party is absent, and chat is already open during
 *    `connecting` so nobody waits on a dead screen.
 *  - Scheduled sessions only connect inside the start window; before it,
 *    the workspace shows the scheduled time and polls.
 *
 * Realtime: Echo private channel for state/low-balance (chat events live
 * in ChatPanel); /state polling is the fallback and also drives the
 * billed/remaining figures while active. The elapsed timer is display
 * only, derived from server_now offset + active_started_at.
 */
const props = defineProps({
    consultation: { type: Object, required: true },
    messages: { type: Array, default: () => [] },
    messages_has_more: { type: Boolean, default: false },
    messages_next_cursor: { type: Number, default: null },
});
const { t, locale } = useI18n();
const page = usePage();
const currentUserId = computed(() => page.props.auth?.user?.id);

const consultation = ref({ ...props.consultation });
const serverOffsetMs = ref(new Date(props.consultation.server_now).getTime() - Date.now());
const nowMs = ref(Date.now());
const actionError = ref(null);
const busyAction = ref(null);
const confirm = ref(null); // 'end'|'cancel'|'reject'
const reconnecting = ref(false);
const chatRef = ref(null);
const lowBalanceOverride = ref(false);

const state = computed(() => consultation.value.state);
const isAstrologer = computed(() => consultation.value.viewer_role === 'astrologer');
const isCustomer = computed(() => consultation.value.viewer_role === 'customer');
const layout = computed(() => (isAstrologer.value ? AstrologerLayout : CustomerLayout));
const peerName = computed(() =>
    isAstrologer.value ? consultation.value.customer?.name : consultation.value.astrologer?.name,
);
const peerAvatar = computed(() =>
    isAstrologer.value ? consultation.value.customer?.avatar_url : consultation.value.astrologer?.avatar_url,
);
const isCall = computed(() => ['audio', 'video'].includes(consultation.value.type));
const isTerminal = computed(() => TERMINAL_STATES.includes(state.value));
const serverNowMs = computed(() => nowMs.value + serverOffsetMs.value);

// Capabilities mirror ConsultationPresenter::capabilities (server re-checks).
const can = computed(() => {
    const s = state.value;
    const participant = isCustomer.value || isAstrologer.value;
    return {
        accept: isAstrologer.value && s === 'requested',
        reject: isAstrologer.value && s === 'requested',
        cancel: participant && ['requested', 'accepted', 'connecting'].includes(s),
        connect: participant && s === 'accepted',
        activate: participant && ['accepted', 'connecting'].includes(s),
        end: participant && s === 'active',
        chat: participant && ['connecting', 'active'].includes(s),
        rtc_token: participant && isCall.value
            && ['accepted', 'connecting', 'active'].includes(s)
            && consultation.value.agora_configured,
        review: isCustomer.value && s === 'completed' && !consultation.value.review,
        dispute: isCustomer.value && s === 'completed',
    };
});

const peerParticipant = computed(() =>
    (consultation.value.participants ?? []).find((p) => p.user_id !== currentUserId.value),
);
const peerPresent = computed(() => {
    const peer = peerParticipant.value;
    if (!peer?.last_seen_at) return false;
    return serverNowMs.value - new Date(peer.last_seen_at).getTime() < 45000
        && peer.connection_status === 'connected';
});

const elapsedSeconds = computed(() => {
    if (consultation.value.active_started_at && ['active', 'ending'].includes(state.value)) {
        return Math.max(0, (serverNowMs.value - new Date(consultation.value.active_started_at).getTime()) / 1000);
    }
    return consultation.value.summary?.duration_seconds ?? consultation.value.billed_seconds ?? 0;
});

const lowBalance = computed(() => consultation.value.low_balance || lowBalanceOverride.value);
const scheduledFuture = computed(() =>
    consultation.value.mode === 'scheduled'
    && consultation.value.scheduled_at
    && serverNowMs.value < new Date(consultation.value.scheduled_at).getTime() - 15 * 60 * 1000
    && ['requested', 'accepted'].includes(state.value),
);

function applyDetail(detail) {
    if (!detail) return;
    consultation.value = { ...consultation.value, ...detail };
    if (detail.server_now) serverOffsetMs.value = new Date(detail.server_now).getTime() - Date.now();
    if (!detail.low_balance) lowBalanceOverride.value = false;
}

function applyState(data) {
    if (!data) return;
    const previous = state.value;
    consultation.value = {
        ...consultation.value,
        state: data.state,
        active_started_at: data.active_started_at ?? consultation.value.active_started_at,
        ended_at: data.ended_at ?? consultation.value.ended_at,
        end_reason: data.end_reason ?? consultation.value.end_reason,
        billed_seconds: data.billed_seconds,
        gross_paisa: data.gross_paisa,
        commission_paisa: data.commission_paisa,
        net_paisa: data.net_paisa,
        earnings_estimate_paisa: data.net_paisa,
        remaining_funds_paisa: data.remaining_funds_paisa,
        low_balance: data.low_balance,
        participants: data.participants,
    };
    if (data.server_now) serverOffsetMs.value = new Date(data.server_now).getTime() - Date.now();
    if (!data.low_balance) lowBalanceOverride.value = false;
    if (data.state !== previous) onStateChanged(data.state);
}

let detailReloadedFor = null;
function onStateChanged(next) {
    if (TERMINAL_STATES.includes(next) && detailReloadedFor !== next) {
        detailReloadedFor = next;
        // Summary/review/dispute live in the detail prop.
        router.reload({ only: ['consultation'] });
        chatRef.value?.refetchLatest();
    }
    orchestrate();
}

watch(() => props.consultation, (fresh) => {
    if (fresh.uuid === consultation.value.uuid) applyDetail(fresh);
});

// ---- Orchestration ----
let connecting = false;
let activating = false;
let connectBlockedUntil = 0;

async function orchestrate() {
    if (isTerminal.value || state.value === 'requested' || scheduledFuture.value) return;
    if (state.value === 'accepted' && can.value.connect && !connecting && Date.now() >= connectBlockedUntil) {
        connecting = true;
        try {
            applyDetail(await apiFetch(`/consultations/${consultation.value.uuid}/connect`, { method: 'POST', body: {} }));
        } catch (e) {
            if (e.code === 'consultation_state') {
                // Peer connected first, or scheduled window not open yet.
                // Scheduled start window may not be open yet; retry shortly.
                if (consultation.value.mode === 'scheduled') connectBlockedUntil = Date.now() + 60000;
                await fetchState();
            }
        } finally {
            connecting = false;
        }
    }
    await maybeActivate();
}

async function maybeActivate() {
    if (!can.value.activate || activating || scheduledFuture.value) return;
    if (!peerPresent.value) return;
    activating = true;
    try {
        applyDetail(await apiFetch(`/consultations/${consultation.value.uuid}/activate`, { method: 'POST', body: {} }));
    } catch (e) {
        if (e.code === 'consultation_state') await fetchState(); // peer activated first
    } finally {
        activating = false;
    }
}

async function fetchState() {
    try {
        applyState(await apiFetch(`/consultations/${consultation.value.uuid}/state`));
    } catch {
        // Next poll retries.
    }
}

async function heartbeat() {
    if (isTerminal.value) return;
    try {
        applyState(await apiFetch(`/consultations/${consultation.value.uuid}/heartbeat`, { method: 'POST', body: {} }));
        orchestrate();
    } catch (e) {
        if (e.code === 'consultation_state') fetchState();
    }
}

// ---- Actions ----
async function runAction(action, body = {}) {
    actionError.value = null;
    busyAction.value = action;
    try {
        const data = await apiFetch(`/consultations/${consultation.value.uuid}/${action}`, { method: 'POST', body });
        applyDetail(data?.consultation ?? data);
        if (TERMINAL_STATES.includes(state.value)) onStateChanged(state.value);
        orchestrate();
        return true;
    } catch (e) {
        actionError.value = e.message || t('app.consultation.error_generic');
        if (e.code === 'consultation_state') fetchState();
        return false;
    } finally {
        busyAction.value = null;
        confirm.value = null;
    }
}

// ---- Review / dispute ----
const reviewRating = ref(5);
const reviewBody = ref('');
const disputeReason = ref('');
const disputeDetails = ref('');

async function submitReview() {
    if (await runAction('review', { rating: reviewRating.value, body: reviewBody.value || undefined })) {
        router.reload({ only: ['consultation'] });
    }
}
async function submitDispute() {
    if (await runAction('dispute', { reason: disputeReason.value, details: disputeDetails.value || undefined })) {
        router.reload({ only: ['consultation'] });
    }
}

// ---- Timers / Echo ----
let tickTimer = null;
let pollTimer = null;
let heartbeatTimer = null;
let channel = null;
let pusherConnection = null;
let wasDisconnected = false;

function schedulePoll() {
    clearTimeout(pollTimer);
    if (isTerminal.value) return;
    const delay = state.value === 'active' ? 10000 : 5000;
    pollTimer = setTimeout(async () => {
        await fetchState();
        if (!window.Echo && can.value.chat) chatRef.value?.refetchLatest();
        schedulePoll();
    }, delay);
}

const onBroadcastState = () => { fetchState(); };
const onLowBalance = (payload) => {
    lowBalanceOverride.value = true;
    if (payload?.remaining_paisa !== undefined) {
        consultation.value = { ...consultation.value, remaining_funds_paisa: payload.remaining_paisa, low_balance: true };
    }
};
const onConnectionState = ({ current }) => {
    reconnecting.value = ['connecting', 'unavailable', 'disconnected'].includes(current);
    if (current === 'connected' && wasDisconnected) {
        fetchState();
        chatRef.value?.refetchLatest();
    }
    wasDisconnected = current !== 'connected';
};

onMounted(() => {
    tickTimer = setInterval(() => { nowMs.value = Date.now(); }, 1000);
    heartbeat();
    heartbeatTimer = setInterval(heartbeat, 20000);
    schedulePoll();
    orchestrate();
    if (window.Echo) {
        channel = window.Echo.private(consultation.value.broadcast_channel);
        channel.listen('.consultation.state-changed', onBroadcastState);
        channel.listen('.consultation.low-balance', onLowBalance);
        pusherConnection = window.Echo.connector?.pusher?.connection;
        pusherConnection?.bind('state_change', onConnectionState);
    }
});

watch(state, () => schedulePoll());

onBeforeUnmount(() => {
    clearInterval(tickTimer);
    clearInterval(heartbeatTimer);
    clearTimeout(pollTimer);
    if (channel) {
        channel.stopListening('.consultation.state-changed', onBroadcastState);
        channel.stopListening('.consultation.low-balance', onLowBalance);
        window.Echo?.leave(consultation.value.broadcast_channel);
    }
    pusherConnection?.unbind('state_change', onConnectionState);
});

const terminalNote = computed(() => ({
    rejected: t('app.consultation.rejected_note'),
    cancelled: t('app.consultation.cancelled_note'),
    expired: t('app.consultation.expired_note'),
    failed: t('app.consultation.failed_note'),
    disputed: t('app.consultation.disputed_note'),
}[state.value] || null));
</script>

<template>
    <component :is="layout" active="consultations">
        <Head :title="t('app.consultation.workspace_title')" />

        <div class="space-y-5">
            <!-- Header -->
            <AppCard>
                <div class="flex flex-wrap items-center gap-4">
                    <img v-if="peerAvatar" :src="peerAvatar" :alt="peerName || ''" class="h-14 w-14 rounded-full object-cover ring-1 ring-navy-100" />
                    <span v-else class="flex h-14 w-14 items-center justify-center rounded-full bg-royal-100 font-display text-2xl font-semibold text-royal-800" aria-hidden="true">
                        {{ (peerName || '?').slice(0, 1) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <h1 class="font-display text-2xl font-semibold text-navy-900">{{ peerName }}</h1>
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-navy-600">
                            <ConsultationStateBadge :state="state" />
                            <AppBadge tone="royal">{{ t(`app.consultation.types.${consultation.type}`, consultation.type) }}</AppBadge>
                            <AppBadge v-if="consultation.mode !== 'instant'" tone="gold">
                                {{ t(`app.consultation.modes.${consultation.mode}`, consultation.mode) }}
                            </AppBadge>
                            <span v-if="!isTerminal && peerPresent" class="text-success-700">
                                {{ t('app.consultation.peer_present', { name: peerName }) }}
                            </span>
                            <span v-else-if="!isTerminal && ['accepted', 'connecting', 'active'].includes(state)">
                                {{ t('app.consultation.peer_waiting', { name: peerName }) }}
                            </span>
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <AppButton v-if="can.accept" :loading="busyAction === 'accept'" @click="runAction('accept')">
                            {{ t('app.consultation.accept') }}
                        </AppButton>
                        <AppButton v-if="can.reject" variant="outline" @click="confirm = 'reject'">
                            {{ t('app.consultation.decline') }}
                        </AppButton>
                        <AppButton v-if="can.cancel" variant="outline" @click="confirm = 'cancel'">
                            {{ state === 'requested' ? t('app.consultation.cancel_request') : t('app.consultation.cancel_session') }}
                        </AppButton>
                        <AppButton v-if="can.end" variant="danger" @click="confirm = 'end'">
                            {{ t('app.consultation.end_session') }}
                        </AppButton>
                    </div>
                </div>

                <dl v-if="['connecting', 'active', 'ending'].includes(state)" class="mt-5 grid grid-cols-2 gap-4 border-t border-navy-100 pt-4 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="font-semibold text-navy-500">{{ t('app.consultation.elapsed') }}</dt>
                        <dd class="mt-0.5 font-display text-xl font-semibold text-navy-900">{{ formatDuration(elapsedSeconds) }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-navy-500">{{ t('app.consultation.rate_label') }}</dt>
                        <dd class="mt-0.5 font-semibold text-navy-900">
                            {{ formatMoney(consultation.rate_paisa_per_minute, consultation.currency, locale) }}{{ t('app.astrologer.per_minute') }}
                        </dd>
                    </div>
                    <div v-if="isCustomer">
                        <dt class="font-semibold text-navy-500">{{ t('app.consultation.billed') }}</dt>
                        <dd class="mt-0.5 font-semibold text-navy-900">{{ formatMoney(consultation.gross_paisa, consultation.currency, locale) }}</dd>
                    </div>
                    <div v-if="isCustomer && consultation.remaining_funds_paisa !== null">
                        <dt class="font-semibold text-navy-500">{{ t('app.consultation.remaining_funds') }}</dt>
                        <dd class="mt-0.5 font-semibold text-navy-900">{{ formatMoney(consultation.remaining_funds_paisa, consultation.currency, locale) }}</dd>
                    </div>
                    <div v-if="isAstrologer">
                        <dt class="font-semibold text-navy-500">{{ t('app.consultation.net_earnings') }}</dt>
                        <dd class="mt-0.5 font-semibold text-navy-900">{{ formatMoney(consultation.earnings_estimate_paisa, consultation.currency, locale) }}</dd>
                    </div>
                </dl>

                <p v-if="consultation.request_message" class="mt-4 rounded-control bg-ivory-100 p-3 text-sm text-navy-700">
                    <span class="font-semibold">{{ t('app.consultation.request_message') }}:</span>
                    {{ consultation.request_message }}
                </p>
            </AppCard>

            <p v-if="reconnecting" class="rounded-control bg-warning-50 px-4 py-3 text-sm font-medium text-warning-700" role="status">
                {{ t('app.consultation.reconnecting') }}
            </p>
            <p v-if="lowBalance && isCustomer && ['connecting', 'active'].includes(state)" class="flex flex-wrap items-center gap-2 rounded-control bg-warning-50 px-4 py-3 text-sm font-medium text-warning-700" role="alert">
                <TriangleAlert class="h-4 w-4 shrink-0" aria-hidden="true" />
                {{ t('app.consultation.low_balance_warning') }}
                <Link href="/wallet" class="inline-flex items-center gap-1 font-semibold underline">
                    <Wallet class="h-4 w-4" aria-hidden="true" />{{ t('app.finance.recharge') }}
                </Link>
            </p>
            <p v-if="actionError" class="rounded-control bg-danger-50 px-4 py-3 text-sm text-danger-700" role="alert">{{ actionError }}</p>

            <!-- Waiting / connecting states -->
            <AppCard v-if="state === 'requested'" tone="ivory">
                <div class="flex items-start gap-3">
                    <Hourglass class="mt-1 h-6 w-6 shrink-0 text-gold-600" aria-hidden="true" />
                    <div>
                        <h2 class="font-display text-xl font-semibold text-navy-900">
                            {{ isAstrologer ? t('app.consultation.incoming_request_title') : t('app.consultation.waiting_title') }}
                        </h2>
                        <p class="mt-1 text-sm text-navy-600">
                            <template v-if="isAstrologer">
                                {{ t('app.consultation.incoming_request_body', {
                                    customer: consultation.customer?.name,
                                    type: t(`app.consultation.types.${consultation.type}`, consultation.type),
                                }) }}
                            </template>
                            <template v-else>{{ t('app.consultation.waiting_body') }}</template>
                        </p>
                        <p v-if="consultation.scheduled_at" class="mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-navy-800">
                            <CalendarClock class="h-4 w-4 text-gold-600" aria-hidden="true" />
                            {{ t('app.consultation.scheduled_for', { datetime: formatDateTime(consultation.scheduled_at, locale) }) }}
                        </p>
                        <p v-else-if="consultation.expires_at && isCustomer" class="mt-2 text-sm text-navy-500">
                            {{ t('app.consultation.expires_in', { datetime: formatDateTime(consultation.expires_at, locale) }) }}
                        </p>
                    </div>
                </div>
            </AppCard>

            <AppCard v-else-if="scheduledFuture" tone="ivory">
                <div class="flex items-start gap-3">
                    <CalendarClock class="mt-1 h-6 w-6 shrink-0 text-gold-600" aria-hidden="true" />
                    <div>
                        <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.consultation.accepted_title') }}</h2>
                        <p class="mt-1 text-sm text-navy-600">
                            {{ t('app.consultation.scheduled_waiting', { datetime: formatDateTime(consultation.scheduled_at, locale) }) }}
                        </p>
                    </div>
                </div>
            </AppCard>

            <AppCard v-else-if="['accepted', 'connecting'].includes(state)" tone="ivory">
                <div class="flex items-start gap-3">
                    <Hourglass class="mt-1 h-6 w-6 shrink-0 animate-pulse text-gold-600" aria-hidden="true" />
                    <div>
                        <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.consultation.connecting_title') }}</h2>
                        <p class="mt-1 text-sm text-navy-600">{{ t('app.consultation.connecting_body') }}</p>
                        <p class="mt-1 text-sm font-medium text-navy-800">
                            {{ peerPresent
                                ? t('app.consultation.peer_present', { name: peerName })
                                : t('app.consultation.peer_waiting', { name: peerName }) }}
                        </p>
                    </div>
                </div>
            </AppCard>

            <!-- Call -->
            <CallPanel
                v-if="isCall && ['accepted', 'connecting', 'active'].includes(state)"
                :consultation-uuid="consultation.uuid"
                :type="consultation.type"
                :agora-configured="consultation.agora_configured"
                :can-join="can.rtc_token"
                :peer-name="peerName"
                :peer-avatar="peerAvatar"
                :session-state="state"
            />

            <!-- Chat (also in-call chat for audio/video) -->
            <AppCard
                v-if="['accepted', 'connecting', 'active', 'completed', 'disputed'].includes(state)"
                :padded="false"
                class="flex min-h-[28rem] flex-col overflow-hidden"
            >
                <h2 class="border-b border-navy-100 px-5 py-3 font-display text-lg font-semibold text-navy-900">
                    {{ t('app.consultation.chat_title') }}
                </h2>
                <ChatPanel
                    ref="chatRef"
                    :consultation-uuid="consultation.uuid"
                    :broadcast-channel="consultation.broadcast_channel"
                    :current-user-id="currentUserId"
                    :peer-name="peerName"
                    :can-chat="can.chat"
                    :initial-messages="messages"
                    :initial-has-more="messages_has_more"
                    :initial-next-cursor="messages_next_cursor"
                />
            </AppCard>

            <!-- Completed / terminal -->
            <template v-if="isTerminal">
                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">
                        {{ state === 'completed' || state === 'disputed' ? t('app.consultation.summary_title') : t('app.consultation.session_ended_title') }}
                    </h2>
                    <p v-if="terminalNote" class="mt-2 text-sm text-navy-600">{{ terminalNote }}</p>
                    <p v-if="consultation.mode === 'free_intro'" class="mt-2 text-sm text-navy-600">{{ t('app.consultation.free_session_note') }}</p>

                    <dl v-if="consultation.summary || consultation.gross_paisa" class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                        <div>
                            <dt class="font-semibold text-navy-500">{{ t('app.consultation.duration') }}</dt>
                            <dd class="mt-0.5 font-semibold text-navy-900">{{ formatDuration(elapsedSeconds) }}</dd>
                        </div>
                        <div v-if="isCustomer">
                            <dt class="font-semibold text-navy-500">{{ t('app.consultation.total_charged') }}</dt>
                            <dd class="mt-0.5 font-semibold text-navy-900">{{ formatMoney(consultation.gross_paisa, consultation.currency, locale) }}</dd>
                        </div>
                        <div v-if="isAstrologer">
                            <dt class="font-semibold text-navy-500">{{ t('app.consultation.gross') }}</dt>
                            <dd class="mt-0.5 font-semibold text-navy-900">{{ formatMoney(consultation.gross_paisa, consultation.currency, locale) }}</dd>
                        </div>
                        <div v-if="isAstrologer">
                            <dt class="font-semibold text-navy-500">{{ t('app.consultation.commission') }}</dt>
                            <dd class="mt-0.5 font-semibold text-navy-900">{{ formatMoney(consultation.commission_paisa, consultation.currency, locale) }}</dd>
                        </div>
                        <div v-if="isAstrologer">
                            <dt class="font-semibold text-navy-500">{{ t('app.consultation.net_earnings') }}</dt>
                            <dd class="mt-0.5 font-semibold text-navy-900">{{ formatMoney(consultation.net_paisa, consultation.currency, locale) }}</dd>
                        </div>
                        <div v-if="consultation.summary?.invoice_number">
                            <dt class="font-semibold text-navy-500">{{ t('app.consultation.invoice_number') }}</dt>
                            <dd class="mt-0.5 font-semibold text-navy-900">{{ consultation.summary.invoice_number }}</dd>
                        </div>
                    </dl>

                    <div v-if="consultation.dispute" class="mt-5 rounded-control bg-ivory-100 p-4 text-sm">
                        <p class="font-semibold text-navy-900">
                            {{ t('app.consultation.dispute_status_label') }}:
                            {{ t(`app.consultation.dispute_statuses.${consultation.dispute.status}`, consultation.dispute.status) }}
                        </p>
                        <p class="mt-1 text-navy-700">{{ consultation.dispute.reason }}</p>
                        <p v-if="consultation.dispute.resolution" class="mt-1 text-navy-700">{{ consultation.dispute.resolution }}</p>
                        <p v-if="consultation.dispute.refund_paisa" class="mt-1 font-semibold text-navy-900">
                            {{ t('app.consultation.dispute_refund') }}: {{ formatMoney(consultation.dispute.refund_paisa, consultation.currency, locale) }}
                        </p>
                    </div>

                    <div class="mt-5">
                        <AppButton :href="isAstrologer ? '/astrologer/consultations' : '/consultations'" variant="outline">
                            {{ t('app.consultation.back_to_consultations') }}
                        </AppButton>
                    </div>
                </AppCard>

                <!-- Review -->
                <AppCard v-if="consultation.review">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.consultation.your_review') }}</h2>
                    <p class="mt-2 flex items-center gap-1" :aria-label="`${consultation.review.rating}/5`">
                        <Star
                            v-for="n in 5"
                            :key="n"
                            :class="['h-5 w-5', n <= consultation.review.rating ? 'fill-gold-500 text-gold-500' : 'text-navy-200']"
                            aria-hidden="true"
                        />
                    </p>
                    <p v-if="consultation.review.body" class="mt-2 text-navy-700">{{ consultation.review.body }}</p>
                </AppCard>

                <AppCard v-else-if="can.review">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.consultation.review_title') }}</h2>
                    <form class="mt-4 space-y-4" @submit.prevent="submitReview">
                        <fieldset>
                            <legend class="text-sm font-semibold text-navy-800">{{ t('app.consultation.review_rating') }}</legend>
                            <div class="mt-2 flex gap-1" role="radiogroup" :aria-label="t('app.consultation.review_rating')">
                                <button
                                    v-for="n in 5"
                                    :key="n"
                                    type="button"
                                    role="radio"
                                    :aria-checked="reviewRating === n"
                                    :aria-label="`${n}/5`"
                                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control hover:bg-ivory-100"
                                    @click="reviewRating = n"
                                >
                                    <Star :class="['h-7 w-7', n <= reviewRating ? 'fill-gold-500 text-gold-500' : 'text-navy-200']" aria-hidden="true" />
                                </button>
                            </div>
                        </fieldset>
                        <FormField id="review-body" :label="t('app.consultation.review_body')">
                            <textarea id="review-body" v-model="reviewBody" rows="3" maxlength="2000" :class="inputClass" />
                        </FormField>
                        <AppButton type="submit" :loading="busyAction === 'review'">{{ t('app.consultation.review_submit') }}</AppButton>
                    </form>
                </AppCard>

                <!-- Dispute -->
                <AppCard v-if="can.dispute && (!consultation.dispute || ['resolved', 'rejected'].includes(consultation.dispute.status))">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.consultation.dispute_title') }}</h2>
                    <form class="mt-4 space-y-4" @submit.prevent="submitDispute">
                        <FormField id="dispute-reason" :label="t('app.consultation.dispute_reason')">
                            <input
                                id="dispute-reason"
                                v-model="disputeReason"
                                type="text"
                                required
                                maxlength="128"
                                :class="inputClass"
                                :placeholder="t('app.consultation.dispute_reason_placeholder')"
                            />
                        </FormField>
                        <FormField id="dispute-details" :label="t('app.consultation.dispute_details')">
                            <textarea id="dispute-details" v-model="disputeDetails" rows="3" maxlength="2000" :class="inputClass" />
                        </FormField>
                        <AppButton type="submit" variant="outline" :loading="busyAction === 'dispute'">
                            {{ t('app.consultation.dispute_submit') }}
                        </AppButton>
                    </form>
                </AppCard>
            </template>
        </div>

        <ConfirmDialog
            :open="confirm === 'end'"
            :title="t('app.consultation.end_confirm_title')"
            :body="t('app.consultation.end_confirm_body')"
            :confirm-label="t('app.consultation.end_session')"
            :cancel-label="t('app.common.cancel')"
            danger
            :loading="busyAction === 'end'"
            @confirm="runAction('end')"
            @cancel="confirm = null"
        />
        <ConfirmDialog
            :open="confirm === 'cancel'"
            :title="t('app.consultation.cancel_confirm_title')"
            :body="t('app.consultation.cancel_confirm_body')"
            :confirm-label="t('app.consultation.cancel_session')"
            :cancel-label="t('app.common.cancel')"
            danger
            :loading="busyAction === 'cancel'"
            @confirm="runAction('cancel')"
            @cancel="confirm = null"
        />
        <ConfirmDialog
            :open="confirm === 'reject'"
            :title="t('app.consultation.decline_confirm_title')"
            :body="t('app.consultation.decline_confirm_body')"
            :confirm-label="t('app.consultation.decline')"
            :cancel-label="t('app.common.cancel')"
            danger
            :loading="busyAction === 'reject'"
            @confirm="runAction('reject')"
            @cancel="confirm = null"
        />
    </component>
</template>
