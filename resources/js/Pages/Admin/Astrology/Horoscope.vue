<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { BookOpenText, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDate, inputClass } from '@/composables/forms';

const props = defineProps({
    contents: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();

const PERIODS = ['daily', 'weekly', 'monthly', 'yearly'];
const SIGNS = [
    'aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo',
    'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces',
];
const LOCALES = ['en', 'ne', 'hi'];

const editingId = ref(null);
const showForm = ref(false);
const deleting = ref(null);
const deleteProcessing = ref(false);

const form = useForm({
    period: props.filters.period || 'daily',
    sign: props.filters.sign || 'aries',
    locale: props.filters.locale || 'en',
    title: '',
    body: '',
    starts_on: '',
    ends_on: '',
    is_published: false,
});

function startCreate() {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    showForm.value = true;
}

function startEdit(item) {
    editingId.value = item.id;
    form.period = item.period || 'daily';
    form.sign = item.sign || 'aries';
    form.locale = item.locale || 'en';
    form.title = item.title || '';
    form.body = item.body || '';
    form.starts_on = item.starts_on ? String(item.starts_on).slice(0, 10) : '';
    form.ends_on = item.ends_on ? String(item.ends_on).slice(0, 10) : '';
    form.is_published = !!item.is_published;
    form.clearErrors();
    showForm.value = true;
}

function cancelForm() {
    showForm.value = false;
    editingId.value = null;
    form.reset();
    form.clearErrors();
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => cancelForm() };
    if (editingId.value) {
        form.put(`/admin/horoscope/${editingId.value}`, options);
    } else {
        form.post('/admin/horoscope', options);
    }
}

function confirmDelete() {
    if (!deleting.value) return;
    deleteProcessing.value = true;
    router.delete(`/admin/horoscope/${deleting.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}
</script>

<template>
    <AdminLayout active="astrology-horoscope">
        <Head :title="t('app.astrology.admin_horoscope')" />
        <PageHeader :title="t('app.astrology.admin_horoscope')" :subtitle="t('app.astrology.admin_horoscope_subtitle')">
            <template #actions>
                <AppButton @click="startCreate">
                    <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.new_content') }}
                </AppButton>
            </template>
        </PageHeader>
        <p class="mt-3">
            <AppBadge tone="royal">
                <BookOpenText class="h-3.5 w-3.5" aria-hidden="true" />{{ t('app.astrology.editorial_label') }}
            </AppBadge>
            <span class="ml-2 text-sm text-navy-600">{{ t('app.astrology.editorial_note') }}</span>
        </p>

        <AppCard v-if="showForm" class="mt-6">
            <h2 class="font-display text-2xl font-semibold text-navy-900">
                {{ editingId ? t('app.astrology.edit_content') : t('app.astrology.new_content') }}
            </h2>
            <form class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
                <FormField id="horoscope-period" :label="t('app.astrology.period')" :error="form.errors.period">
                    <select id="horoscope-period" v-model="form.period" :class="inputClass">
                        <option v-for="item in PERIODS" :key="item" :value="item">{{ t(`app.astrology.period_${item}`) }}</option>
                    </select>
                </FormField>
                <FormField id="horoscope-sign" :label="t('app.astrology.sign')" :error="form.errors.sign">
                    <select id="horoscope-sign" v-model="form.sign" :class="inputClass">
                        <option v-for="item in SIGNS" :key="item" :value="item">{{ t(`app.astrology.signs.${item}`) }}</option>
                    </select>
                </FormField>
                <FormField id="horoscope-locale" :label="t('app.astrology.locale')" :error="form.errors.locale">
                    <select id="horoscope-locale" v-model="form.locale" :class="inputClass">
                        <option v-for="item in LOCALES" :key="item" :value="item">{{ item.toUpperCase() }}</option>
                    </select>
                </FormField>
                <FormField id="horoscope-title" :label="t('app.astrology.content_title')" :error="form.errors.title" class="sm:col-span-2 lg:col-span-3">
                    <input id="horoscope-title" v-model="form.title" type="text" required :class="inputClass" />
                </FormField>
                <FormField id="horoscope-body" :label="t('app.astrology.content_body')" :error="form.errors.body" class="sm:col-span-2 lg:col-span-3">
                    <textarea id="horoscope-body" v-model="form.body" rows="8" required :class="inputClass" />
                </FormField>
                <FormField id="horoscope-starts" :label="t('app.astrology.starts_on')" :error="form.errors.starts_on">
                    <input id="horoscope-starts" v-model="form.starts_on" type="date" required :class="inputClass" />
                </FormField>
                <FormField id="horoscope-ends" :label="t('app.astrology.ends_on')" :error="form.errors.ends_on">
                    <input id="horoscope-ends" v-model="form.ends_on" type="date" required :class="inputClass" />
                </FormField>
                <div class="flex items-center gap-2">
                    <input id="horoscope-published" v-model="form.is_published" type="checkbox" class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                    <label for="horoscope-published" class="text-sm font-medium text-navy-800">{{ t('app.astrology.published') }}</label>
                </div>
                <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-3">
                    <AppButton type="submit" :loading="form.processing">{{ t('app.common.save') }}</AppButton>
                    <AppButton type="button" variant="outline" @click="cancelForm">{{ t('app.common.cancel') }}</AppButton>
                </div>
            </form>
        </AppCard>

        <section class="mt-8" :aria-label="t('app.astrology.admin_horoscope')">
            <DataTable
                :columns="[
                    { key: 'title', label: t('app.astrology.content_title') },
                    { key: 'period', label: t('app.astrology.period') },
                    { key: 'sign', label: t('app.astrology.sign') },
                    { key: 'locale', label: t('app.astrology.locale') },
                    { key: 'dates', label: t('app.astrology.valid_period_label') },
                    { key: 'status', label: t('app.common.status') },
                    { key: 'actions', label: t('app.common.actions'), align: 'right' },
                ]"
                :rows="contents"
                :empty-text="t('app.astrology.no_contents')"
            >
                <template #cell-title="{ row }">
                    <span class="font-semibold text-navy-900">{{ row.title }}</span>
                </template>
                <template #cell-period="{ row }">{{ t(`app.astrology.period_${row.period}`, row.period || '') }}</template>
                <template #cell-sign="{ row }">{{ t(`app.astrology.signs.${row.sign}`, row.sign || '') }}</template>
                <template #cell-locale="{ row }">{{ String(row.locale || '').toUpperCase() }}</template>
                <template #cell-dates="{ row }">
                    {{ formatDate(row.starts_on, locale) }} – {{ formatDate(row.ends_on, locale) }}
                </template>
                <template #cell-status="{ row }">
                    <AppBadge :tone="row.is_published ? 'success' : 'neutral'">
                        {{ row.is_published ? t('app.astrology.published') : t('app.astrology.draft') }}
                    </AppBadge>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-1">
                        <AppButton size="sm" variant="ghost" @click="startEdit(row)">
                            <Pencil class="h-4 w-4" aria-hidden="true" />{{ t('app.common.edit') }}
                        </AppButton>
                        <AppButton size="sm" variant="ghost" @click="deleting = row">
                            <Trash2 class="h-4 w-4 text-danger-600" aria-hidden="true" />{{ t('app.common.delete') }}
                        </AppButton>
                    </div>
                </template>
            </DataTable>
        </section>

        <ConfirmDialog
            :open="!!deleting"
            :title="t('app.astrology.delete_content_title')"
            :body="t('app.astrology.delete_content_body', { title: deleting?.title || '' })"
            :confirm-label="t('app.common.delete')"
            :cancel-label="t('app.common.cancel')"
            :loading="deleteProcessing"
            danger
            @confirm="confirmDelete"
            @cancel="deleting = null"
        />
    </AdminLayout>
</template>
