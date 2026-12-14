<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { BellRing, CalendarClock, Coins, MessageCircle } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import ConsultationListItem from '@/Components/Consultations/ConsultationListItem.vue';
import { apiFetch, CONSULTATION_STATES, formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

/**
 * Astrologer consultations: live incoming requests (Echo user channel +
 * 10s poll fallback via Inertia partial reload), accept/reject with
 * confirm, history, earnings estimate, availability status.
 */
const props = defineProps({
    incoming: { type: Array, default: () => [] },
    consultations: { type: Array, default: () => [] },
    pagination: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    earnings_estimate_paisa: { type: Number, default: 0 },
});
const { t, locale } = useI18n();
const page = usePage();

const stateFilter = ref(props.filters?.state ?? '');
const confirm = ref(null); // { action: 'accept'|'reject', consultation }
const busyUuid = ref(null);
const actionError = ref(null);

// Online status is carried on the presenter rows; when there are no rows
// yet we simply link to availability management instead of guessing.
const onlineStatus = computed(() =>
    props.incoming[0]?.astrologer?.online_status
    ?? props.consultations[0]?.astrologer?.online_status
    ?? null,
);
const currency = computed(() => props.consultations[0]?.currency ?? 'NPR');

function applyFilter() {
    router.get('/astrologer/consultations', stateFilter.value ? { state: stateFilter.value } : {}, {
        preserveState: true,
        preserveScroll: true,
    });
}

async function runConfirmed() {
    if (!confirm.value) return;
    const { action, consultation } = confirm.value;
    actionError.value = null;
    busyUuid.value = consultation.uuid;
    try {
        await apiFetch(`/consultations/${consultation.uuid}/${action}`, { method: 'POST', body: {} });
        confirm.value = null;
        if (action === 'accept') {
            router.visit(`/consultations/${consultation.uuid}`);
        } else {
            router.reload({ only: ['incoming', 'consultations', 'pagination'] });
        }
    } catch (e) {
        actionError.value = e.message || t('app.consultation.error_generic');
        confirm.value = null;
        router.reload({ only: ['incoming', 'consultations', 'pagination'] });
    } finally {
        busyUuid.value = null;
    }
}

// Live incoming: Echo user channel when configured, poll fallback always
// (partial reload of the incoming list only, every 10s).
let channel = null;
let pollTimer = null;
const refreshIncoming = () => router.reload({ only: ['incoming'], preserveScroll: true });

onMounted(() => {
    pollTimer = setInterval(refreshIncoming, 10000);
    const userId = page.props.auth?.user?.id;
    if (window.Echo && userId) {
        channel = window.Echo.private(`App.Models.User.${userId}`);
        channel.listen('.consultation.incoming-request', refreshIncoming);
    }
});
onBeforeUnmount(() => {
    clearInterval(pollTimer);
    if (channel) {
        channel.stopListening('.consultation.incoming-request', refreshIncoming);
        // Do not leave the user channel: the layout badge listens on it too.
    }
});
</script>

<template>
    <AstrologerLayout active="consultations">
        <Head :title="t('app.consultation.title')" />
        <PageHeader :title="t('app.consultation.title')" :subtitle="t('app.consultation.astrologer_subtitle')" />

        <div class="mt-6 grid gap-5 sm:grid-cols-2">
            <StatCard
                :label="t('app.consultation.earnings_estimate')"
                :value="formatMoney(earnings_estimate_paisa, currency, locale)"
                :icon="Coins"
            />
            <AppCard>
                <p class="text-xs font-bold uppercase tracking-wider text-navy-500">
                    {{ t('app.consultation.availability_status') }}
                </p>
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <AppBadge v-if="onlineStatus" :tone="onlineStatus">
                        {{ t(`app.astrologer.${onlineStatus}`, onlineStatus) }}
                    </AppBadge>
                    <Link
                        href="/astrologer/availability"
                        class="inline-flex min-h-11 items-center gap-2 rounded-control border border-navy-200 bg-white px-4 py-2 text-sm font-semibold text-navy-900 hover:border-gold-500"
                    >
                        <CalendarClock class="h-4 w-4 text-gold-600" aria-hidden="true" />
                        {{ t('app.consultation.manage_availability') }}
                    </Link>
                </div>
            </AppCard>
        </div>

        <p v-if="actionError" class="mt-5 rounded-control bg-danger-50 px-4 py-3 text-sm text-danger-700" role="alert">
            {{ actionError }}
        </p>

        <!-- Incoming requests -->
        <section class="mt-8" :aria-label="t('app.consultation.incoming_title')">
            <h2 class="flex items-center gap-2 font-display text-2xl font-semibold text-navy-900">
                <BellRing class="h-5 w-5 text-gold-600" aria-hidden="true" />
                {{ t('app.consultation.incoming_title') }}
                <AppBadge v-if="incoming.length" tone="warning">{{ incoming.length }}</AppBadge>
            </h2>

            <AppCard v-if="incoming.length" :padded="false" class="mt-4 overflow-hidden">
                <ul class="divide-y divide-navy-50">
                    <li v-for="c in incoming" :key="c.uuid" class="flex flex-wrap items-center gap-4 px-5 py-4">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-navy-900">{{ c.customer?.name }}</p>
                            <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-navy-600">
                                <span>{{ t(`app.consultation.types.${c.type}`, c.type) }}</span>
                                <span>{{ t(`app.consultation.modes.${c.mode}`, c.mode) }}</span>
                                <span v-if="c.scheduled_at">
                                    {{ t('app.consultation.scheduled_for', { datetime: formatDateTime(c.scheduled_at, locale) }) }}
                                </span>
                                <span v-else>{{ formatDateTime(c.created_at, locale) }}</span>
                                <span>
                                    {{ formatMoney(c.rate_paisa_per_minute, c.currency, locale) }}{{ t('app.astrologer.per_minute') }}
                                </span>
                            </p>
                            <p v-if="c.request_message" class="mt-1 text-sm text-navy-700">{{ c.request_message }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <AppButton
                                size="sm"
                                :loading="busyUuid === c.uuid"
                                @click="confirm = { action: 'accept', consultation: c }"
                            >
                                {{ t('app.consultation.accept') }}
                            </AppButton>
                            <AppButton
                                size="sm"
                                variant="outline"
                                :disabled="busyUuid === c.uuid"
                                @click="confirm = { action: 'reject', consultation: c }"
                            >
                                {{ t('app.consultation.decline') }}
                            </AppButton>
                            <AppButton size="sm" variant="ghost" :href="`/consultations/${c.uuid}`">
                                {{ t('app.consultation.open_workspace') }}
                            </AppButton>
                        </div>
                    </li>
                </ul>
            </AppCard>
            <p v-else class="mt-3 text-sm text-navy-600" role="status">{{ t('app.consultation.no_incoming') }}</p>
        </section>

        <!-- History -->
        <section class="mt-10" :aria-label="t('app.consultation.history_title')">
            <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.consultation.history_title') }}</h2>
            <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="applyFilter">
                <div>
                    <label for="state-filter" class="block text-sm font-semibold text-navy-800">
                        {{ t('app.consultation.filter_state') }}
                    </label>
                    <select id="state-filter" v-model="stateFilter" :class="[inputClass, 'mt-1.5 w-auto']" @change="applyFilter">
                        <option value="">{{ t('app.consultation.all_states') }}</option>
                        <option v-for="s in CONSULTATION_STATES" :key="s" :value="s">
                            {{ t(`app.consultation.states.${s}`, s) }}
                        </option>
                    </select>
                </div>
                <AppButton v-if="stateFilter" type="button" variant="ghost" @click="stateFilter = ''; applyFilter()">
                    {{ t('app.common.clear_filters') }}
                </AppButton>
            </form>

            <AppCard v-if="consultations.length" :padded="false" class="mt-4 overflow-hidden">
                <ul class="divide-y divide-navy-50">
                    <ConsultationListItem
                        v-for="c in consultations"
                        :key="c.uuid"
                        :consultation="c"
                        counterparty="customer"
                        :href="`/consultations/${c.uuid}`"
                    />
                </ul>
            </AppCard>
            <EmptyState
                v-else
                class="mt-4"
                :icon="MessageCircle"
                :title="t('app.consultation.no_consultations')"
                :body="t('app.consultation.no_consultations_body')"
            />
            <div class="mt-5">
                <Pagination
                    :links="pagination.links"
                    :previous-label="t('app.common.previous')"
                    :next-label="t('app.common.next')"
                    :nav-label="t('app.common.pagination')"
                />
            </div>
        </section>

        <ConfirmDialog
            :open="confirm?.action === 'accept'"
            :title="t('app.consultation.accept_confirm_title')"
            :body="t('app.consultation.accept_confirm_body')"
            :confirm-label="t('app.consultation.accept')"
            :cancel-label="t('app.common.cancel')"
            :loading="busyUuid !== null"
            @confirm="runConfirmed"
            @cancel="confirm = null"
        />
        <ConfirmDialog
            :open="confirm?.action === 'reject'"
            :title="t('app.consultation.decline_confirm_title')"
            :body="t('app.consultation.decline_confirm_body')"
            :confirm-label="t('app.consultation.decline')"
            :cancel-label="t('app.common.cancel')"
            danger
            :loading="busyUuid !== null"
            @confirm="runConfirmed"
            @cancel="confirm = null"
        />
    </AstrologerLayout>
</template>
