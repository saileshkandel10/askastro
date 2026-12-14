<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    rules: { type: Array, required: true },
    countries: { type: Array, default: () => [] },
    astrologers: { type: Array, default: () => [] },
});
const { t } = useI18n();
const rows = ref(props.rules.map((r) => ({ ...r, rate_npr: r.rate_paisa / 100 })));
const blank = () => ({ scope: 'global', service: '', country_id: '', astrologer_profile_id: '', rate_npr: '', priority: 0, starts_at: '', ends_at: '', is_active: true, name: '' });
const draft = ref(blank());

function payload(row) {
    return {
        scope: row.scope, service: row.service || null,
        country_id: row.country_id || null,
        astrologer_profile_id: row.astrologer_profile_id || null,
        rate_paisa: Math.round(Number(row.rate_npr) * 100),
        currency: 'NPR', priority: Number(row.priority) || 0,
        starts_at: row.starts_at || null, ends_at: row.ends_at || null,
        is_active: row.is_active, name: row.name || null,
    };
}
function save(row) {
    if (row.id) router.put(`/admin/pricing-rules/${row.id}`, payload(row), { preserveScroll: true });
    else router.post('/admin/pricing-rules', payload(row), { preserveScroll: true, onSuccess: () => { draft.value = blank(); } });
}
function remove(row) {
    router.delete(`/admin/pricing-rules/${row.id}`, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="pricing-rules">
        <Head :title="t('app.astrologer.admin_pricing')" />
        <PageHeader :title="t('app.astrologer.admin_pricing')" :subtitle="t('app.astrologer.pricing_note')" />

        <AppCard class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.astrologer.add_pricing_rule') }}</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                <FormField id="new-scope" :label="t('app.astrologer.scope')">
                    <select id="new-scope" v-model="draft.scope" :class="inputClass">
                        <option v-for="s in ['global','service','country','astrologer','promotional']" :key="s" :value="s">{{ t(`app.astrologer.scope_${s}`) }}</option>
                    </select>
                </FormField>
                <FormField id="new-service" :label="t('app.astrologer.service')">
                    <select id="new-service" v-model="draft.service" :class="inputClass">
                        <option value="">{{ t('app.astrologer.any_service') }}</option>
                        <option v-for="s in ['chat','audio','video']" :key="s" :value="s">{{ t(`app.astrologer.${s}`) }}</option>
                    </select>
                </FormField>
                <FormField id="new-rate" :label="t('app.astrologer.rate_per_minute_npr')">
                    <input id="new-rate" v-model="draft.rate_npr" type="number" min="0" :class="inputClass" />
                </FormField>
                <FormField id="new-country" :label="t('app.astrologer.country')">
                    <select id="new-country" v-model="draft.country_id" :class="inputClass">
                        <option value="">{{ t('app.common.none') }}</option>
                        <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </FormField>
                <FormField id="new-astrologer" :label="t('app.astrologer.nav_astrologers')">
                    <select id="new-astrologer" v-model="draft.astrologer_profile_id" :class="inputClass">
                        <option value="">{{ t('app.common.none') }}</option>
                        <option v-for="a in astrologers" :key="a.id" :value="a.id">{{ a.display_name }}</option>
                    </select>
                </FormField>
                <FormField id="new-priority" :label="t('app.astrologer.priority')">
                    <input id="new-priority" v-model.number="draft.priority" type="number" :class="inputClass" />
                </FormField>
                <FormField id="new-starts" :label="t('app.astrologer.starts_at')">
                    <input id="new-starts" v-model="draft.starts_at" type="datetime-local" :class="inputClass" />
                </FormField>
                <FormField id="new-ends" :label="t('app.astrologer.ends_at')">
                    <input id="new-ends" v-model="draft.ends_at" type="datetime-local" :class="inputClass" />
                </FormField>
                <FormField id="new-name" :label="t('app.astrologer.name')">
                    <input id="new-name" v-model="draft.name" :class="inputClass" />
                </FormField>
            </div>
            <AppButton type="button" class="mt-4" @click="save(draft)">{{ t('app.common.add') }}</AppButton>
        </AppCard>

        <AppCard class="mt-6 overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead><tr class="border-b border-navy-100 text-navy-500">
                    <th class="py-2 pr-3">{{ t('app.astrologer.scope') }}</th>
                    <th class="py-2 pr-3">{{ t('app.astrologer.service') }}</th>
                    <th class="py-2 pr-3">{{ t('app.astrologer.rate_per_minute_npr') }}</th>
                    <th class="py-2 pr-3">{{ t('app.astrologer.priority') }}</th>
                    <th class="py-2 pr-3">{{ t('app.astrologer.active') }}</th>
                    <th class="py-2">{{ t('app.common.actions') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id" class="border-b border-navy-50">
                        <td class="py-2 pr-3">{{ t(`app.astrologer.scope_${row.scope}`) }}<span v-if="row.name" class="block text-xs text-navy-500">{{ row.name }}</span></td>
                        <td class="py-2 pr-3">{{ row.service ? t(`app.astrologer.${row.service}`) : t('app.astrologer.any_service') }}</td>
                        <td class="py-2 pr-3"><input v-model="row.rate_npr" type="number" min="0" :class="inputClass" /></td>
                        <td class="py-2 pr-3"><input v-model.number="row.priority" type="number" :class="inputClass" /></td>
                        <td class="py-2 pr-3"><input v-model="row.is_active" type="checkbox" class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" /></td>
                        <td class="py-2">
                            <div class="flex gap-2">
                                <AppButton type="button" size="sm" @click="save(row)">{{ t('app.astrologer.save') }}</AppButton>
                                <AppButton type="button" size="sm" variant="danger" @click="remove(row)">{{ t('app.astrologer.delete') }}</AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </AppCard>
    </AdminLayout>
</template>
