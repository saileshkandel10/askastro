<script setup>
import { Head } from '@inertiajs/vue3';
import { Gift as GiftIcon } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime } from '@/composables/forms';

defineProps({
    sent: { type: Object, default: null },
    received: { type: Object, default: null },
    gifts: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
</script>

<template>
    <AppLayout>
        <Head :title="t('app.gifts.history_title', 'Gift history')" />
        <PageHeader
            :title="t('app.gifts.history_title', 'Gift history')"
            :subtitle="t('app.gifts.history_subtitle', 'Gifts you sent and gifts you received, with the exact amounts from your ledger.')"
        />

        <section class="mt-8" :aria-label="t('app.gifts.sent_by_you', 'Sent by you')">
            <h2 class="font-display text-2xl font-semibold text-navy-900">
                {{ t('app.gifts.sent_by_you', 'Sent by you') }}
            </h2>
            <EmptyState
                v-if="!sent?.items?.length" class="mt-4" :icon="GiftIcon"
                :title="t('app.gifts.none_sent', 'You have not sent any gifts yet')"
            />
            <AppCard v-else class="mt-4">
                <ul class="divide-y divide-navy-100">
                    <li v-for="txn in sent.items" :key="txn.id" class="flex flex-wrap items-center justify-between gap-2 py-3">
                        <div>
                            <p class="font-semibold text-navy-900">{{ txn.gift?.name }} → {{ txn.astrologer_name }}</p>
                            <p class="text-sm text-navy-600">{{ formatDateTime(txn.created_at, locale) }}</p>
                        </div>
                        <p class="font-semibold text-navy-900">{{ formatMoney(txn.price_paisa, 'NPR', locale) }}</p>
                    </li>
                </ul>
            </AppCard>
        </section>

        <section v-if="received" class="mt-10" :aria-label="t('app.gifts.received_by_you', 'Received by you')">
            <h2 class="font-display text-2xl font-semibold text-navy-900">
                {{ t('app.gifts.received_by_you', 'Received by you') }}
            </h2>
            <EmptyState
                v-if="!received.items?.length" class="mt-4" :icon="GiftIcon"
                :title="t('app.gifts.none_received', 'No gifts received yet')"
            />
            <AppCard v-else class="mt-4">
                <ul class="divide-y divide-navy-100">
                    <li v-for="txn in received.items" :key="txn.id" class="flex flex-wrap items-center justify-between gap-2 py-3">
                        <div>
                            <p class="font-semibold text-navy-900">{{ txn.gift?.name }} ← {{ txn.sender_name }}</p>
                            <p class="text-sm text-navy-600">
                                {{ formatDateTime(txn.created_at, locale) }} ·
                                {{ t('app.gifts.your_share', 'Your share') }} {{ formatMoney(txn.astrologer_amount_paisa, 'NPR', locale) }}
                            </p>
                        </div>
                        <p class="font-semibold text-navy-900">{{ formatMoney(txn.price_paisa, 'NPR', locale) }}</p>
                    </li>
                </ul>
            </AppCard>
        </section>
    </AppLayout>
</template>
