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

const props = defineProps({ specializations: { type: Array, required: true } });
const { t } = useI18n();
const rows = ref(props.specializations.map((s) => ({ ...s })));
const blank = () => ({ slug: '', name_en: '', name_ne: '', name_hi: '', icon: '', sort_order: 0, is_active: true });
const draft = ref(blank());

function save(row) {
    if (row.id) router.put(`/admin/specializations/${row.id}`, row, { preserveScroll: true });
    else router.post('/admin/specializations', row, { preserveScroll: true, onSuccess: () => { draft.value = blank(); } });
}
function remove(row) {
    router.delete(`/admin/specializations/${row.id}`, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="specializations">
        <Head :title="t('app.astrologer.admin_specializations')" />
        <PageHeader :title="t('app.astrologer.admin_specializations')" />
        <AppCard class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.astrologer.add_specialization') }}</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                <FormField id="new-slug" :label="t('app.astrologer.slug')"><input id="new-slug" v-model="draft.slug" :class="inputClass" /></FormField>
                <FormField id="new-en" :label="`${t('app.astrologer.name')} (EN)`"><input id="new-en" v-model="draft.name_en" :class="inputClass" /></FormField>
                <FormField id="new-ne" :label="`${t('app.astrologer.name')} (NE)`"><input id="new-ne" v-model="draft.name_ne" :class="inputClass" /></FormField>
                <FormField id="new-hi" :label="`${t('app.astrologer.name')} (HI)`"><input id="new-hi" v-model="draft.name_hi" :class="inputClass" /></FormField>
                <FormField id="new-icon" :label="t('app.astrologer.icon')"><input id="new-icon" v-model="draft.icon" :class="inputClass" /></FormField>
                <div class="self-end"><AppButton type="button" @click="save(draft)">{{ t('app.common.add') }}</AppButton></div>
            </div>
        </AppCard>
        <AppCard class="mt-6 overflow-x-auto">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead><tr class="border-b border-navy-100 text-navy-500">
                    <th class="py-2 pr-3">{{ t('app.astrologer.slug') }}</th>
                    <th class="py-2 pr-3">EN</th><th class="py-2 pr-3">NE</th><th class="py-2 pr-3">HI</th>
                    <th class="py-2 pr-3">{{ t('app.astrologer.sort_order') }}</th>
                    <th class="py-2 pr-3">{{ t('app.astrologer.active') }}</th>
                    <th class="py-2">{{ t('app.common.actions') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id" class="border-b border-navy-50">
                        <td class="py-2 pr-3"><input v-model="row.slug" :class="inputClass" /></td>
                        <td class="py-2 pr-3"><input v-model="row.name_en" :class="inputClass" /></td>
                        <td class="py-2 pr-3"><input v-model="row.name_ne" :class="inputClass" /></td>
                        <td class="py-2 pr-3"><input v-model="row.name_hi" :class="inputClass" /></td>
                        <td class="py-2 pr-3"><input v-model.number="row.sort_order" type="number" :class="inputClass" /></td>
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
