<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { CalendarClock, MessageCircle, Phone, Sparkles, Video, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppButton from '@/Components/ui/AppButton.vue';
import FormField from '@/Components/ui/FormField.vue';
import { apiFetch, formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

/**
 * Phase 4 booking actions for the astrologer profile.
 *
 * Server stays authoritative: rates/balances shown here are display hints,
 * creation goes through POST /consultations (Inertia) and any server error
 * (insufficient funds, busy, Agora unconfigured…) is shown verbatim.
 * The reserve estimate mirrors the server default initial reserve
 * (consultation.initial_reserve_minutes = 5).
 */
const props = defineProps({
    astrologer: { type: Object, required: true },
    actions: { type: Object, default: null }, // consultation_actions prop
    user: { type: Object, default: null },
    viewerTimezone: { type: String, default: 'Asia/Kathmandu' },
});
const { t, locale } = useI18n();

const RESERVE_MINUTES = 5;
const online = computed(() => (props.actions?.online_status ?? props.astrologer.online_status) === 'online');
const busy = computed(() => (props.actions?.online_status ?? props.astrologer.online_status) === 'busy');
const agoraConfigured = computed(() => Boolean(props.actions?.agora_configured));
const freeIntro = computed(() => props.actions?.free_intro ?? { enabled: false, minutes: 0, eligible: false });
const wallet = computed(() => props.actions?.wallet ?? null);
const spendable = computed(() => (wallet.value ? wallet.value.available_paisa + wallet.value.promo_paisa : null));

const rate = (type) => props.astrologer.rates?.[type]?.rate_paisa ?? 0;
const currency = (type) => props.astrologer.rates?.[type]?.currency ?? wallet.value?.currency ?? 'NPR';
const reservePaisa = (type) => RESERVE_MINUTES * rate(type);
const insufficient = (type) => spendable.value !== null && spendable.value < reservePaisa(type);
const anyInsufficient = computed(() => insufficient('chat'));

const submitting = ref(null); // 'chat'|'audio'|'video'|'free_intro'|'scheduled'
const error = ref(null);
const message = ref('');

function create(payload, key) {
    error.value = null;
    submitting.value = key;
    router.post('/consultations', {
        astrologer_slug: props.astrologer.slug,
        message: message.value || undefined,
        ...payload,
    }, {
        preserveScroll: true,
        onError: (errors) => {
            error.value = Object.values(errors).flat().filter(Boolean).join(' ') || t('app.consultation.error_generic');
        },
        onFinish: () => { submitting.value = null; },
    });
}

const startInstant = (type) => create({ type, mode: 'instant' }, type);
const startFreeIntro = () => create({ type: 'chat', mode: 'free_intro' }, 'free_intro');

// ---- Schedule picker (slots API, viewer timezone) ----
const scheduleOpen = ref(false);
const slots = ref([]);
const slotsLoading = ref(false);
const slotsError = ref(null);
const selectedSlot = ref(null);
const scheduleType = ref('chat');
const estimatedMinutes = ref(30);

const slotsByDay = computed(() => {
    const groups = new Map();
    for (const slot of slots.value) {
        const day = slot.starts_at.slice(0, 10);
        if (!groups.has(day)) groups.set(day, []);
        groups.get(day).push(slot);
    }
    return [...groups.entries()].map(([day, daySlots]) => ({ day, slots: daySlots }));
});

function dayLabel(day) {
    return new Intl.DateTimeFormat(locale.value, { weekday: 'short', day: 'numeric', month: 'short' })
        .format(new Date(`${day}T12:00:00`));
}

async function openSchedule() {
    scheduleOpen.value = true;
    if (slots.value.length || slotsLoading.value) return;
    slotsLoading.value = true;
    slotsError.value = null;
    try {
        const from = new Date().toISOString();
        const to = new Date(Date.now() + 14 * 24 * 3600 * 1000).toISOString();
        const data = await apiFetch(
            `/api/v1/astrologers/${props.astrologer.slug}/slots?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}&timezone=${encodeURIComponent(props.viewerTimezone)}`,
        );
        slots.value = data?.slots ?? [];
    } catch {
        slotsError.value = t('app.consultation.slots_error');
    } finally {
        slotsLoading.value = false;
    }
}

function confirmSchedule() {
    if (!selectedSlot.value) return;
    create({
        type: scheduleType.value,
        mode: 'scheduled',
        scheduled_at: selectedSlot.value.starts_at_utc,
        estimated_minutes: Number(estimatedMinutes.value) || undefined,
    }, 'scheduled');
}
</script>

<template>
    <div>
        <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.consultation.book_title') }}</h2>

        <p v-if="actions?.is_own_profile" class="mt-3 rounded-control bg-ivory-100 p-3 text-sm text-navy-600">
            {{ t('app.consultation.own_profile_note') }}
        </p>

        <template v-else>
            <p v-if="!online" class="mt-3 rounded-control bg-warning-50 p-3 text-sm text-warning-700" role="status">
                {{ busy ? t('app.consultation.busy_note') : t('app.consultation.offline_note') }}
            </p>
            <p v-if="online && !agoraConfigured" class="mt-3 rounded-control bg-ivory-100 p-3 text-sm text-navy-600">
                {{ t('app.consultation.call_unavailable_note') }}
            </p>

            <div v-if="user && wallet" class="mt-4 flex items-center justify-between gap-3 text-sm">
                <span class="inline-flex items-center gap-1.5 text-navy-600">
                    <Wallet class="h-4 w-4 text-gold-600" aria-hidden="true" />
                    {{ t('app.consultation.wallet_balance') }}
                </span>
                <span class="font-bold text-navy-900">{{ formatMoney(spendable, wallet.currency, locale) }}</span>
            </div>
            <p v-if="user && anyInsufficient" class="mt-2 rounded-control bg-danger-50 p-3 text-sm text-danger-700" role="alert">
                {{ t('app.consultation.wallet_insufficient', { amount: formatMoney(reservePaisa('chat'), currency('chat'), locale) }) }}
                <Link href="/wallet" class="font-semibold underline">{{ t('app.finance.recharge') }}</Link>
            </p>

            <p v-if="error" class="mt-3 rounded-control bg-danger-50 p-3 text-sm text-danger-700" role="alert">{{ error }}</p>

            <template v-if="user">
                <FormField id="booking-message" class="mt-4" :label="t('app.consultation.message_label')">
                    <textarea id="booking-message" v-model="message" rows="2" maxlength="1000" :class="inputClass" :placeholder="t('app.consultation.message_placeholder')" />
                </FormField>
                <div class="mt-4 space-y-2">
                    <AppButton
                        v-if="freeIntro.eligible && online"
                        block
                        variant="secondary"
                        :loading="submitting === 'free_intro'"
                        :disabled="submitting !== null"
                        @click="startFreeIntro"
                    >
                        <Sparkles class="h-4 w-4" aria-hidden="true" />
                        {{ t('app.consultation.free_intro_button', { minutes: freeIntro.minutes }) }}
                    </AppButton>
                    <AppButton
                        v-if="online"
                        block
                        :loading="submitting === 'chat'"
                        :disabled="submitting !== null || insufficient('chat')"
                        @click="startInstant('chat')"
                    >
                        <MessageCircle class="h-4 w-4" aria-hidden="true" />
                        {{ t('app.consultation.start_chat') }} ·
                        {{ formatMoney(rate('chat'), currency('chat'), locale) }}{{ t('app.astrologer.per_minute') }}
                    </AppButton>
                    <template v-if="online && agoraConfigured">
                        <AppButton
                            block
                            variant="outline"
                            :loading="submitting === 'audio'"
                            :disabled="submitting !== null || insufficient('audio')"
                            @click="startInstant('audio')"
                        >
                            <Phone class="h-4 w-4" aria-hidden="true" />
                            {{ t('app.consultation.start_audio') }} ·
                            {{ formatMoney(rate('audio'), currency('audio'), locale) }}{{ t('app.astrologer.per_minute') }}
                        </AppButton>
                        <AppButton
                            block
                            variant="outline"
                            :loading="submitting === 'video'"
                            :disabled="submitting !== null || insufficient('video')"
                            @click="startInstant('video')"
                        >
                            <Video class="h-4 w-4" aria-hidden="true" />
                            {{ t('app.consultation.start_video') }} ·
                            {{ formatMoney(rate('video'), currency('video'), locale) }}{{ t('app.astrologer.per_minute') }}
                        </AppButton>
                    </template>
                    <AppButton block variant="outline" :disabled="submitting !== null" @click="openSchedule">
                        <CalendarClock class="h-4 w-4" aria-hidden="true" />
                        {{ t('app.consultation.schedule_button') }}
                    </AppButton>
                </div>

                <p v-if="freeIntro.eligible && online" class="mt-3 text-sm text-navy-600">
                    {{ t('app.consultation.free_intro_note', { minutes: freeIntro.minutes }) }}
                </p>
                <p class="mt-3 text-sm text-navy-600">
                    {{ t('app.consultation.reserve_note', {
                        amount: formatMoney(reservePaisa('chat'), currency('chat'), locale),
                        minutes: RESERVE_MINUTES,
                    }) }}
                </p>

                <!-- Schedule picker -->
                <div v-if="scheduleOpen" class="mt-5 border-t border-navy-100 pt-5">
                    <h3 class="font-display text-lg font-semibold text-navy-900">{{ t('app.consultation.schedule_title') }}</h3>
                    <p class="mt-1 text-sm text-navy-600">
                        {{ t('app.consultation.schedule_note', { timezone: viewerTimezone }) }}
                    </p>

                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <FormField id="schedule-type" :label="t('app.consultation.consultation_type')">
                            <select id="schedule-type" v-model="scheduleType" :class="inputClass">
                                <option value="chat">{{ t('app.consultation.types.chat') }}</option>
                                <option v-if="agoraConfigured" value="audio">{{ t('app.consultation.types.audio') }}</option>
                                <option v-if="agoraConfigured" value="video">{{ t('app.consultation.types.video') }}</option>
                            </select>
                        </FormField>
                        <FormField id="schedule-minutes" :label="t('app.consultation.estimated_minutes')">
                            <input id="schedule-minutes" v-model.number="estimatedMinutes" type="number" min="5" max="480" step="5" :class="inputClass" />
                        </FormField>
                    </div>
                    <p v-if="!agoraConfigured" class="mt-2 text-sm text-navy-500">{{ t('app.consultation.call_unavailable_note') }}</p>

                    <fieldset class="mt-4">
                        <legend class="text-sm font-semibold text-navy-800">{{ t('app.consultation.choose_slot') }}</legend>
                        <p v-if="slotsLoading" class="mt-2 text-sm text-navy-600" role="status">{{ t('app.consultation.loading_slots') }}</p>
                        <p v-else-if="slotsError" class="mt-2 text-sm text-danger-700" role="alert">{{ slotsError }}</p>
                        <p v-else-if="!slots.length" class="mt-2 text-sm text-navy-600">{{ t('app.consultation.no_slots') }}</p>
                        <div v-else class="mt-2 max-h-72 space-y-4 overflow-y-auto pr-1">
                            <div v-for="group in slotsByDay" :key="group.day">
                                <p class="text-xs font-bold uppercase tracking-wider text-navy-500">{{ dayLabel(group.day) }}</p>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    <button
                                        v-for="slot in group.slots"
                                        :key="slot.starts_at_utc"
                                        type="button"
                                        :aria-pressed="selectedSlot?.starts_at_utc === slot.starts_at_utc"
                                        :class="[
                                            'min-h-11 rounded-control px-3 py-2 text-sm font-semibold ring-1',
                                            selectedSlot?.starts_at_utc === slot.starts_at_utc
                                                ? 'bg-royal-800 text-white ring-royal-800'
                                                : 'bg-white text-navy-800 ring-navy-200 hover:ring-gold-500',
                                        ]"
                                        @click="selectedSlot = slot"
                                    >
                                        {{ slot.starts_at.slice(11) }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    <p v-if="insufficient(scheduleType)" class="mt-3 rounded-control bg-danger-50 p-3 text-sm text-danger-700" role="alert">
                        {{ t('app.consultation.wallet_insufficient', { amount: formatMoney(reservePaisa(scheduleType), currency(scheduleType), locale) }) }}
                        <Link href="/wallet" class="font-semibold underline">{{ t('app.finance.recharge') }}</Link>
                    </p>

                    <AppButton
                        block
                        class="mt-4"
                        :loading="submitting === 'scheduled'"
                        :disabled="!selectedSlot || submitting !== null || insufficient(scheduleType)"
                        @click="confirmSchedule"
                    >
                        {{ t('app.consultation.confirm_booking') }}
                    </AppButton>
                </div>
            </template>

            <AppButton v-else href="/login" block class="mt-4">{{ t('app.consultation.login_to_book') }}</AppButton>
        </template>
    </div>
</template>
