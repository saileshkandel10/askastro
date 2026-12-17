<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    booking: { type: Object, required: true },
    wallet: { type: Object, default: () => ({}) },
    refund_percent_now: { type: Number, default: 0 },
});
const { t, locale } = useI18n();
const cancelForm = useForm({ reason: '' });
const disputeForm = useForm({ reason: '' });
const showDispute = ref(false);
const canCancel = computed(() => ['PENDING_PAYMENT', 'CONFIRMED', 'AWAITING_ASSIGNMENT', 'ASSIGNED', 'SCHEDULED'].includes(props.booking.status));
const canDispute = computed(() => ['ASSIGNED', 'SCHEDULED', 'IN_PROGRESS', 'COMPLETED'].includes(props.booking.status) && !props.booking.customer_confirmed_at);
function post(action) { router.post(`/e-puja/bookings/${props.booking.uuid}/${action}`, {}, { preserveScroll: true }); }
</script>

<template>
    <CustomerLayout active="puja-bookings">
        <Head :title="booking.reference" />
        <PageHeader :title="booking.service_snapshot?.name_en" :subtitle="`${booking.reference} · ${formatDateTime(booking.scheduled_start_at, locale)} (${booking.timezone})`" />
        <div class="mt-6 grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                <AppCard>
                    <div class="flex flex-wrap gap-2">
                        <AppBadge tone="royal">{{ t(`app.puja.status.${booking.status}`) }}</AppBadge>
                        <AppBadge tone="gold">{{ t(`app.puja.payment.${booking.payment_status}`) }}</AppBadge>
                        <AppBadge tone="neutral">{{ t(`app.puja.${booking.mode}`) }}</AppBadge>
                    </div>
                    <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-navy-500">{{ t('app.puja.provider_label') }}</dt><dd class="font-medium text-navy-900">{{ booking.provider?.display_name || t('app.puja.awaiting_provider') }}</dd></div>
                        <div><dt class="text-navy-500">{{ t('app.puja.scheduled_label') }}</dt><dd class="font-medium text-navy-900">{{ formatDateTime(booking.scheduled_start_at, locale) }} – {{ formatDateTime(booking.scheduled_end_at, locale) }}</dd></div>
                        <div v-if="booking.location_address"><dt class="text-navy-500">{{ t('app.puja.location_address') }}</dt><dd class="font-medium text-navy-900">{{ booking.location_address }}, {{ booking.location_city }}</dd></div>
                        <div v-if="booking.sankalp_details?.purpose"><dt class="text-navy-500">{{ t('app.puja.sankalp_purpose') }}</dt><dd class="font-medium text-navy-900">{{ booking.sankalp_details.purpose }}</dd></div>
                    </dl>
                    <ul v-if="booking.addons.length" class="mt-4 divide-y divide-navy-100 text-sm">
                        <li v-for="addon in booking.addons" :key="addon.id" class="flex justify-between py-2"><span>{{ addon.name }} × {{ addon.quantity }}</span><span>{{ formatMoney(addon.price_paisa * addon.quantity, booking.currency, locale) }}</span></li>
                    </ul>
                    <div class="mt-4 flex justify-between border-t border-navy-100 pt-4 font-semibold text-navy-900">
                        <span>{{ t('app.puja.total') }}</span><span>{{ formatMoney(booking.total_paisa, booking.currency, locale) }}</span>
                    </div>
                    <p v-if="booking.refund_paisa" class="mt-2 text-sm text-navy-700">{{ t('app.puja.refund_label') }}: {{ formatMoney(booking.refund_paisa, booking.currency, locale) }}</p>
                    <p v-if="booking.cancellation_fee_paisa" class="mt-1 text-sm text-navy-700">{{ t('app.puja.cancellation_fee') }}: {{ formatMoney(booking.cancellation_fee_paisa, booking.currency, locale) }}</p>
                </AppCard>

                <AppCard v-if="booking.evidence.length">
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.evidence') }}</h2>
                    <ul class="mt-3 space-y-2 text-sm text-navy-700">
                        <li v-for="item in booking.evidence" :key="item.id">
                            <span class="font-medium">{{ item.type }}</span>
                            <span v-if="item.note"> — {{ item.note }}</span>
                            <a v-if="item.url" :href="item.url" target="_blank" rel="noopener noreferrer" class="ml-2 font-semibold text-royal-700 underline">{{ item.url }}</a>
                            <a v-if="item.has_file" :href="`/e-puja/provider/bookings/${booking.uuid}/evidence/${item.id}/download`" class="ml-2 font-semibold text-royal-700 underline">{{ t('app.puja.admin.download') }}</a>
                        </li>
                    </ul>
                </AppCard>

                <AppCard>
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.timeline') }}</h2>
                    <ol class="mt-3 space-y-2 text-sm text-navy-700">
                        <li v-for="(event, i) in booking.events" :key="i" class="flex flex-wrap justify-between gap-2">
                            <span>{{ t(`app.puja.status.${event.to_status}`) }}<span v-if="event.note" class="text-navy-500"> · {{ event.note }}</span></span>
                            <span class="text-navy-500">{{ formatDateTime(event.created_at, locale) }}</span>
                        </li>
                    </ol>
                </AppCard>
            </div>

            <div class="space-y-5">
                <AppCard v-if="booking.status === 'PENDING_PAYMENT'">
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.pay_from_wallet') }}</h2>
                    <p class="mt-2 text-sm text-navy-700">{{ t('app.puja.wallet_balance') }}: {{ formatMoney(wallet.available_paisa || 0, booking.currency, locale) }}</p>
                    <p class="text-sm text-navy-700">{{ t('app.puja.wallet_promo') }}: {{ formatMoney(wallet.promo_paisa || 0, booking.currency, locale) }}</p>
                    <p class="mt-2 text-sm text-navy-600">{{ t('app.puja.held_notice') }}</p>
                    <button type="button" class="mt-4 min-h-11 w-full rounded-control bg-gold-500 px-5 font-semibold text-navy-950 hover:bg-gold-400" @click="post('pay')">{{ t('app.puja.pay_from_wallet') }}</button>
                    <Link href="/wallet" class="mt-2 inline-flex min-h-11 w-full items-center justify-center rounded-control border border-navy-200 px-5 font-semibold text-navy-900">{{ t('app.puja.recharge_wallet') }}</Link>
                </AppCard>
                <AppCard v-if="booking.status === 'COMPLETED' && !booking.customer_confirmed_at">
                    <button type="button" class="min-h-11 w-full rounded-control bg-success-600 px-5 font-semibold text-white hover:bg-success-700" @click="post('confirm')">{{ t('app.puja.confirm_completion') }}</button>
                </AppCard>
                <AppCard v-if="canCancel">
                    <p v-if="booking.paid_at" class="text-sm text-navy-700">{{ t('app.puja.refund_percent_now', { percent: refund_percent_now }) }}</p>
                    <form class="mt-3 space-y-3" @submit.prevent="cancelForm.post(`/e-puja/bookings/${booking.uuid}/cancel`, { preserveScroll: true })">
                        <FormField :label="t('app.puja.cancel_reason')" :error="cancelForm.errors.puja"><input v-model="cancelForm.reason" :class="inputClass" /></FormField>
                        <button type="submit" :disabled="cancelForm.processing" class="min-h-11 w-full rounded-control border border-danger-300 px-5 font-semibold text-danger-700 hover:bg-danger-50">{{ t('app.puja.cancel_booking') }}</button>
                    </form>
                </AppCard>
                <AppCard v-if="canDispute">
                    <button v-if="!showDispute" type="button" class="min-h-11 w-full rounded-control border border-navy-200 px-5 font-semibold text-navy-900" @click="showDispute = true">{{ t('app.puja.dispute') }}</button>
                    <form v-else class="space-y-3" @submit.prevent="disputeForm.post(`/e-puja/bookings/${booking.uuid}/dispute`, { preserveScroll: true })">
                        <FormField :label="t('app.puja.dispute_reason')" :error="disputeForm.errors.reason || disputeForm.errors.puja"><textarea v-model="disputeForm.reason" required rows="3" :class="inputClass" /></FormField>
                        <button type="submit" :disabled="disputeForm.processing" class="min-h-11 w-full rounded-control bg-navy-900 px-5 font-semibold text-ivory-50">{{ t('app.puja.dispute') }}</button>
                    </form>
                </AppCard>
            </div>
        </div>
    </CustomerLayout>
</template>
