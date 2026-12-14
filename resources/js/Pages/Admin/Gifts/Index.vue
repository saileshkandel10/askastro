<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Crown, Flame, Flower2, Gem, Gift as GiftIcon, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    gifts: { type: Array, default: () => [] },
    commission_percent: { type: Number, default: 20 },
    transactions: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    totals: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();

const giftIcons = { 'flower-2': Flower2, flame: Flame, gem: Gem, crown: Crown, gift: GiftIcon };
const giftIcon = (gift) => giftIcons[gift?.icon] || GiftIcon;

const editingId = ref(null);
const form = useForm({
    slug: '', name_en: '', name_ne: '', name_hi: '', icon: 'gift', color: '#292448',
    price_paisa: 1000, animation: 'float', is_active: true, sort_order: 0,
});
const commissionForm = useForm({ commission_percent: props.commission_percent });

function edit(gift) {
    editingId.value = gift.id;
    Object.assign(form, {
        slug: gift.slug, name_en: gift.name_en, name_ne: gift.name_ne || '',
        name_hi: gift.name_hi || '', icon: gift.icon, color: gift.color || '#292448',
        price_paisa: gift.price_paisa, animation: gift.animation,
        is_active: gift.is_active, sort_order: gift.sort_order,
    });
}
function resetForm() {
    editingId.value = null;
    form.reset();
    form.clearErrors();
}
function submitGift() {
    const payload = (data) => ({
        ...data,
        name_ne: data.name_ne || null,
        name_hi: data.name_hi || null,
        price_paisa: Number(data.price_paisa) || 0,
        sort_order: Number(data.sort_order) || 0,
    });
    if (editingId.value) {
        form.transform(payload).put(`/admin/gifts/${editingId.value}`, {
            preserveScroll: true, onSuccess: resetForm,
        });
    } else {
        form.transform(payload).post('/admin/gifts', {
            preserveScroll: true, onSuccess: resetForm,
        });
    }
}
function deleteGift(gift) {
    router.delete(`/admin/gifts/${gift.id}`, { preserveScroll: true });
}
function submitCommission() {
    commissionForm.transform((data) => ({
        commission_percent: Number(data.commission_percent) || 0,
    })).put('/admin/gifts/commission', { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="gifts">
        <Head :title="t('app.gifts.admin_title', 'Virtual gifts')" />
        <PageHeader
            :title="t('app.gifts.admin_title', 'Virtual gifts')"
            :subtitle="t('app.gifts.admin_subtitle', 'Catalog, platform commission and gift transactions. Prices are server-side only.')"
        />

        <section class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard :label="t('app.gifts.stat_transactions', 'Gift transactions')" :value="totals.transactions ?? 0" :icon="GiftIcon" />
            <StatCard :label="t('app.gifts.stat_gross', 'Gross')" :value="formatMoney(totals.gross_paisa ?? 0, 'NPR', locale)" :icon="GiftIcon" />
            <StatCard :label="t('app.gifts.stat_commission', 'Commission')" :value="formatMoney(totals.commission_paisa ?? 0, 'NPR', locale)" :icon="GiftIcon" />
            <StatCard :label="t('app.gifts.stat_astrologer', 'To astrologers')" :value="formatMoney(totals.astrologer_paisa ?? 0, 'NPR', locale)" :icon="GiftIcon" />
        </section>

        <div class="mt-6 grid gap-5 lg:grid-cols-3">
            <AppCard class="lg:col-span-2">
                <h2 class="font-display text-lg font-semibold text-navy-900">
                    {{ t('app.gifts.catalog', 'Gift catalog') }}
                </h2>
                <EmptyState
                    v-if="gifts.length === 0" class="mt-4" :icon="GiftIcon"
                    :title="t('app.gifts.none_in_catalog', 'No gifts in the catalog yet')"
                />
                <ul v-else class="mt-4 divide-y divide-navy-100">
                    <li v-for="gift in gifts" :key="gift.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 items-center justify-center rounded-full text-white" :style="{ backgroundColor: gift.color || '#292448' }">
                                <component :is="giftIcon(gift)" class="h-5 w-5" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="font-semibold text-navy-900">
                                    {{ gift.name }}
                                    <AppBadge :tone="gift.is_active ? 'success' : 'neutral'" class="ml-1">
                                        {{ gift.is_active ? t('app.gifts.active', 'Active') : t('app.gifts.inactive', 'Inactive') }}
                                    </AppBadge>
                                </p>
                                <p class="text-sm text-navy-600">
                                    {{ gift.slug }} · {{ gift.animation }} · {{ formatMoney(gift.price_paisa, 'NPR', locale) }}
                                </p>
                            </div>
                        </div>
                        <div class="flex gap-1">
                            <button type="button" class="rounded-control p-2 text-navy-600 hover:text-royal-800" :aria-label="t('app.gifts.edit', 'Edit gift')" @click="edit(gift)">
                                <Pencil class="h-4 w-4" aria-hidden="true" />
                            </button>
                            <button type="button" class="rounded-control p-2 text-navy-600 hover:text-danger-600" :aria-label="t('app.gifts.delete', 'Delete gift')" @click="deleteGift(gift)">
                                <Trash2 class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                    </li>
                </ul>

                <form class="mt-6 grid gap-4 border-t border-navy-100 pt-6 sm:grid-cols-2" @submit.prevent="submitGift">
                    <h3 class="font-display text-base font-semibold text-navy-900 sm:col-span-2">
                        {{ editingId ? t('app.gifts.edit', 'Edit gift') : t('app.gifts.create', 'Add gift') }}
                    </h3>
                    <FormField id="gift-slug" :label="t('app.gifts.field_slug', 'Slug')" :error="form.errors.slug">
                        <input id="gift-slug" v-model="form.slug" :class="inputClass" required />
                    </FormField>
                    <FormField id="gift-name-en" :label="t('app.gifts.field_name_en', 'Name (English)')" :error="form.errors.name_en">
                        <input id="gift-name-en" v-model="form.name_en" :class="inputClass" required />
                    </FormField>
                    <FormField id="gift-name-ne" :label="t('app.gifts.field_name_ne', 'Name (Nepali)')" :error="form.errors.name_ne">
                        <input id="gift-name-ne" v-model="form.name_ne" :class="inputClass" />
                    </FormField>
                    <FormField id="gift-name-hi" :label="t('app.gifts.field_name_hi', 'Name (Hindi)')" :error="form.errors.name_hi">
                        <input id="gift-name-hi" v-model="form.name_hi" :class="inputClass" />
                    </FormField>
                    <FormField id="gift-icon" :label="t('app.gifts.field_icon', 'Lucide icon')" :error="form.errors.icon">
                        <input id="gift-icon" v-model="form.icon" :class="inputClass" />
                    </FormField>
                    <FormField id="gift-color" :label="t('app.gifts.field_color', 'Color')" :error="form.errors.color">
                        <input id="gift-color" v-model="form.color" type="color" :class="[inputClass, 'h-11 p-1']" />
                    </FormField>
                    <FormField
                        id="gift-price" :label="t('app.gifts.field_price_paisa', 'Price (paisa)')"
                        :error="form.errors.price_paisa"
                        :hint="t('app.gifts.field_price_hint', '100 paisa = NPR 1. Charged from the sender wallet.')"
                    >
                        <input id="gift-price" v-model.number="form.price_paisa" type="number" min="1" :class="inputClass" required />
                    </FormField>
                    <FormField id="gift-animation" :label="t('app.gifts.field_animation', 'Animation')" :error="form.errors.animation">
                        <select id="gift-animation" v-model="form.animation" :class="inputClass">
                            <option v-for="a in ['float', 'burst', 'rise', 'glow']" :key="a" :value="a">{{ a }}</option>
                        </select>
                    </FormField>
                    <FormField id="gift-sort" :label="t('app.gifts.field_sort_order', 'Sort order')" :error="form.errors.sort_order">
                        <input id="gift-sort" v-model.number="form.sort_order" type="number" min="0" :class="inputClass" />
                    </FormField>
                    <label class="flex min-h-11 items-center gap-2 text-sm font-semibold text-navy-800">
                        <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-navy-300 text-royal-700 focus:ring-gold-500" />
                        {{ t('app.gifts.active', 'Active') }}
                    </label>
                    <div class="flex gap-2 sm:col-span-2">
                        <AppButton type="submit" size="sm" :loading="form.processing">
                            <Plus class="h-4 w-4" aria-hidden="true" />
                            {{ editingId ? t('app.gifts.save', 'Save gift') : t('app.gifts.create', 'Add gift') }}
                        </AppButton>
                        <AppButton v-if="editingId" type="button" size="sm" variant="secondary" @click="resetForm">
                            {{ t('app.gifts.cancel_edit', 'Cancel edit') }}
                        </AppButton>
                    </div>
                </form>
            </AppCard>

            <AppCard class="self-start">
                <h2 class="font-display text-lg font-semibold text-navy-900">
                    {{ t('app.gifts.commission', 'Platform commission') }}
                </h2>
                <form class="mt-4 grid gap-4" @submit.prevent="submitCommission">
                    <FormField
                        id="gift-commission" :label="t('app.gifts.field_commission_percent', 'Commission (percent)')"
                        :error="commissionForm.errors.commission_percent"
                        :hint="t('app.gifts.field_commission_hint', 'Applied to new gifts only; past transactions keep their snapshot.')"
                    >
                        <input
                            id="gift-commission" v-model.number="commissionForm.commission_percent"
                            type="number" min="0" max="100" step="0.5" :class="inputClass" required
                        />
                    </FormField>
                    <AppButton type="submit" size="sm" :loading="commissionForm.processing">
                        {{ t('app.gifts.save_commission', 'Save commission') }}
                    </AppButton>
                </form>
            </AppCard>
        </div>

        <AppCard class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">
                {{ t('app.gifts.transactions', 'Gift transactions') }}
            </h2>
            <p v-if="transactions.length === 0" class="mt-3 text-sm text-navy-500">
                {{ t('app.gifts.no_transactions', 'No gift transactions yet.') }}
            </p>
            <div v-else class="mt-4 overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-navy-100 text-navy-500">
                            <th class="py-2 pr-4 font-semibold">{{ t('app.gifts.col_gift', 'Gift') }}</th>
                            <th class="py-2 pr-4 font-semibold">{{ t('app.gifts.col_sender', 'Sender') }}</th>
                            <th class="py-2 pr-4 font-semibold">{{ t('app.gifts.col_astrologer', 'Astrologer') }}</th>
                            <th class="py-2 pr-4 font-semibold">{{ t('app.gifts.col_amount', 'Amount') }}</th>
                            <th class="py-2 pr-4 font-semibold">{{ t('app.gifts.col_commission', 'Commission') }}</th>
                            <th class="py-2 font-semibold">{{ t('app.gifts.col_date', 'Date') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-navy-100">
                        <tr v-for="txn in transactions" :key="txn.id">
                            <td class="py-2 pr-4 font-semibold text-navy-900">{{ txn.gift?.name }}</td>
                            <td class="py-2 pr-4">{{ txn.sender_name }}</td>
                            <td class="py-2 pr-4">{{ txn.astrologer_name }}</td>
                            <td class="py-2 pr-4">{{ formatMoney(txn.price_paisa, 'NPR', locale) }}</td>
                            <td class="py-2 pr-4">{{ formatMoney(txn.commission_paisa, 'NPR', locale) }}</td>
                            <td class="py-2">{{ formatDateTime(txn.created_at, locale) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </AppCard>
    </AdminLayout>
</template>
