<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { Flame, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    provider: { type: Object, required: true },
    bookings: { type: Array, default: () => [] },
    wallet: { type: Object, default: () => ({}) },
    earnings: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const availability = useForm({
    is_available: props.provider.is_available,
    unavailable_dates: (props.provider.unavailable_dates || []).join(', '),
    service_ids: props.provider.service_ids || [],
});
const evidenceForms = {};
function evidenceForm(uuid) {
    if (!evidenceForms[uuid]) evidenceForms[uuid] = useForm({ type: 'note', file: null, url: '', note: '' });
    return evidenceForms[uuid];
}
function saveAvailability() {
    availability.transform((data) => ({
        is_available: data.is_available,
        unavailable_dates: data.unavailable_dates.split(',').map((s) => s.trim()).filter(Boolean),
        service_ids: data.service_ids,
    })).put('/e-puja/provider/availability', { preserveScroll: true });
}
function act(uuid, action) { router.post(`/e-puja/provider/bookings/${uuid}/${action}`, {}, { preserveScroll: true }); }
function submitEvidence(uuid) {
    evidenceForm(uuid).post(`/e-puja/provider/bookings/${uuid}/evidence`, { preserveScroll: true, forceFormData: true });
}
</script>

<template>
    <CustomerLayout active="puja-provider">
        <Head :title="t('app.puja.provider.dashboard')" />
        <PageHeader :title="t('app.puja.provider.dashboard')" :subtitle="provider.display_name" />
        <div class="mt-6 grid gap-5 sm:grid-cols-2">
            <StatCard :label="t('app.puja.provider.pending_earnings')" :value="formatMoney(wallet.pending_paisa || 0, 'NPR', locale)" :icon="Wallet" />
            <StatCard :label="t('app.puja.provider.available_earnings')" :value="formatMoney(wallet.available_paisa || 0, 'NPR', locale)" :icon="Wallet" />
        </div>

        <AppCard class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.provider.availability') }}</h2>
            <form class="mt-4 space-y-4" @submit.prevent="saveAvailability">
                <label class="flex items-center gap-2 text-sm text-navy-800">
                    <input v-model="availability.is_available" type="checkbox" class="h-4 w-4 rounded border-navy-300" />
                    {{ t('app.puja.provider.is_available') }}
                </label>
                <FormField :label="t('app.puja.provider.unavailable_dates')"><input v-model="availability.unavailable_dates" :class="inputClass" /></FormField>
                <fieldset v-if="services.length">
                    <legend class="text-sm font-medium text-navy-800">{{ t('app.puja.provider.offered_services') }}</legend>
                    <label v-for="service in services" :key="service.id" class="mt-2 flex items-center gap-2 text-sm text-navy-700">
                        <input v-model="availability.service_ids" type="checkbox" :value="service.id" class="h-4 w-4 rounded border-navy-300" />{{ service.name }}
                    </label>
                </fieldset>
                <button type="submit" :disabled="availability.processing" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50">{{ t('app.puja.provider.save_availability') }}</button>
            </form>
        </AppCard>

        <h2 class="mt-8 font-display text-xl font-semibold text-navy-900">{{ t('app.puja.provider.assigned_bookings') }}</h2>
        <EmptyState v-if="bookings.length === 0" class="mt-4" :icon="Flame" :title="t('app.puja.no_bookings')" />
        <div v-else class="mt-4 space-y-4">
            <AppCard v-for="booking in bookings" :key="booking.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-display text-lg font-semibold text-navy-900">{{ booking.service_snapshot?.name_en }}</p>
                        <p class="mt-1 text-sm text-navy-600">{{ booking.reference }} · {{ formatDateTime(booking.scheduled_start_at, locale) }} ({{ booking.timezone }}) · {{ t(`app.puja.${booking.mode}`) }}</p>
                        <p v-if="booking.location_address" class="text-sm text-navy-600">{{ booking.location_address }}, {{ booking.location_city }}</p>
                        <p v-if="booking.sankalp_details?.purpose" class="text-sm text-navy-600">{{ t('app.puja.sankalp_purpose') }}: {{ booking.sankalp_details.purpose }}</p>
                        <p v-if="booking.instructions" class="text-sm text-navy-600">{{ booking.instructions }}</p>
                    </div>
                    <div class="text-right">
                        <AppBadge tone="royal">{{ t(`app.puja.status.${booking.status}`) }}</AppBadge>
                        <p class="mt-2 font-semibold text-navy-900">{{ formatMoney(booking.total_paisa, booking.currency, locale) }}</p>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button v-if="booking.status === 'ASSIGNED'" type="button" class="min-h-11 rounded-control bg-gold-500 px-4 font-semibold text-navy-950" @click="act(booking.uuid, 'accept')">{{ t('app.puja.provider.accept') }}</button>
                    <button v-if="['ASSIGNED', 'SCHEDULED'].includes(booking.status)" type="button" class="min-h-11 rounded-control border border-danger-300 px-4 font-semibold text-danger-700" @click="act(booking.uuid, 'decline')">{{ t('app.puja.provider.decline') }}</button>
                    <button v-if="booking.status === 'SCHEDULED'" type="button" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50" @click="act(booking.uuid, 'start')">{{ t('app.puja.provider.start') }}</button>
                    <button v-if="booking.status === 'IN_PROGRESS'" type="button" class="min-h-11 rounded-control bg-success-600 px-4 font-semibold text-white" @click="act(booking.uuid, 'complete')">{{ t('app.puja.provider.complete') }}</button>
                </div>
                <form v-if="['SCHEDULED', 'IN_PROGRESS', 'COMPLETED'].includes(booking.status)" class="mt-4 grid gap-3 border-t border-navy-100 pt-4 sm:grid-cols-4" @submit.prevent="submitEvidence(booking.uuid)">
                    <select v-model="evidenceForm(booking.uuid).type" :class="inputClass" :aria-label="t('app.puja.provider.evidence_type')">
                        <option value="note">note</option><option value="photo">photo</option>
                        <option value="video">video</option><option value="video_link">video_link</option>
                    </select>
                    <input type="file" accept=".jpg,.jpeg,.png,.webp,.mp4,.webm" class="text-sm" @input="evidenceForm(booking.uuid).file = $event.target.files[0]" />
                    <input v-model="evidenceForm(booking.uuid).url" :placeholder="t('app.puja.provider.evidence_url')" :class="inputClass" />
                    <input v-model="evidenceForm(booking.uuid).note" :placeholder="t('app.puja.provider.evidence_note')" :class="inputClass" />
                    <button type="submit" class="min-h-11 rounded-control border border-navy-200 px-4 font-semibold text-navy-900">{{ t('app.puja.provider.add_evidence') }}</button>
                </form>
            </AppCard>
        </div>

        <AppCard v-if="earnings.length" class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.provider.earnings') }}</h2>
            <ul class="mt-3 divide-y divide-navy-100 text-sm">
                <li v-for="earning in earnings" :key="earning.id" class="flex flex-wrap justify-between gap-2 py-2">
                    <span>{{ formatDateTime(earning.created_at, locale) }} · {{ earning.status }}</span>
                    <span>{{ formatMoney(earning.net_paisa, 'NPR', locale) }}</span>
                </li>
            </ul>
        </AppCard>
    </CustomerLayout>
</template>
