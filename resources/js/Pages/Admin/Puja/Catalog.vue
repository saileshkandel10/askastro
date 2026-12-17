<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Flame, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();

const categoryForm = useForm({ name_en: '', name_ne: '', name_hi: '', slug: '', icon: '', sort_order: 0, is_active: true });
const editingCategory = ref(null);
function submitCategory() {
    const done = { preserveScroll: true, onSuccess: () => { categoryForm.reset(); editingCategory.value = null; } };
    if (editingCategory.value) categoryForm.put(`/admin/puja/categories/${editingCategory.value}`, done);
    else categoryForm.post('/admin/puja/categories', done);
}
function editCategory(c) {
    editingCategory.value = c.id;
    Object.assign(categoryForm, { name_en: c.name_en, name_ne: c.name_ne || '', name_hi: c.name_hi || '', slug: c.slug, icon: c.icon || '', sort_order: c.sort_order, is_active: c.is_active });
}

const serviceForm = useForm({
    category_id: props.categories[0]?.id || null, name_en: '', name_ne: '', name_hi: '', slug: '',
    description_en: '', duration_minutes: 60, base_price_paisa: 0, modes: ['online', 'offline'],
    materials_en: '', location_requirements: '', regions: '', cancellation_policy: '', sort_order: 0, is_active: true,
});
const editingService = ref(null);
function submitService() {
    serviceForm.transform((data) => ({
        ...data, regions: data.regions ? String(data.regions).split(',').map((s) => s.trim()).filter(Boolean) : [],
        base_price_paisa: Number(data.base_price_paisa) || 0, duration_minutes: Number(data.duration_minutes) || 60,
    }));
    const done = { preserveScroll: true, onSuccess: () => { serviceForm.reset(); editingService.value = null; } };
    if (editingService.value) serviceForm.put(`/admin/puja/services/${editingService.value}`, done);
    else serviceForm.post('/admin/puja/services', done);
}
function editService(s) {
    editingService.value = s.id;
    Object.assign(serviceForm, {
        category_id: s.category_id, name_en: s.name_en, name_ne: s.name_ne || '', name_hi: s.name_hi || '', slug: s.slug,
        description_en: s.description_en || '', duration_minutes: s.duration_minutes, base_price_paisa: s.base_price_paisa,
        modes: s.modes, materials_en: s.materials_en || '', location_requirements: s.location_requirements || '',
        regions: (s.regions || []).join(', '), cancellation_policy: s.cancellation_policy || '', sort_order: s.sort_order, is_active: s.is_active,
    });
}

const packageForm = useForm({ service_id: null, name_en: '', name_ne: '', name_hi: '', price_paisa: 0, duration_minutes: null, is_active: true, sort_order: 0 });
const addonForm = useForm({ service_id: null, name_en: '', name_ne: '', name_hi: '', price_paisa: 0, is_active: true, sort_order: 0 });
function submitPackage() {
    packageForm.post(`/admin/puja/services/${packageForm.service_id}/packages`, { preserveScroll: true, onSuccess: () => packageForm.reset('name_en', 'name_ne', 'name_hi', 'price_paisa') });
}
function submitAddon() {
    addonForm.post(`/admin/puja/services/${addonForm.service_id}/addons`, { preserveScroll: true, onSuccess: () => addonForm.reset('name_en', 'name_ne', 'name_hi', 'price_paisa') });
}
</script>

<template>
    <AdminLayout active="puja-catalog">
        <Head :title="t('app.puja.admin.catalog')" />
        <PageHeader :title="t('app.puja.admin.catalog')" :subtitle="t('app.puja.admin.subtitle')">
            <template #actions>
                <Link href="/admin/puja" class="inline-flex min-h-11 items-center rounded-control border border-navy-200 px-4 font-semibold text-navy-900">{{ t('app.puja.admin.bookings') }}</Link>
                <Link href="/admin/puja/providers" class="inline-flex min-h-11 items-center rounded-control border border-navy-200 px-4 font-semibold text-navy-900">{{ t('app.puja.admin.providers') }}</Link>
            </template>
        </PageHeader>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.admin.categories') }}</h2>
                <ul class="mt-3 divide-y divide-navy-100 text-sm">
                    <li v-for="category in categories" :key="category.id" class="flex items-center justify-between gap-2 py-2">
                        <span>{{ category.name }} <span class="text-navy-500">({{ category.slug }})</span>
                            <AppBadge :tone="category.is_active ? 'success' : 'neutral'">{{ category.is_active ? t('app.common.active') : t('app.common.inactive') }}</AppBadge>
                        </span>
                        <span class="flex gap-2">
                            <button type="button" class="text-royal-700" @click="editCategory(category)"><Pencil class="h-4 w-4" aria-hidden="true" /></button>
                            <button type="button" class="text-danger-700" @click="router.delete(`/admin/puja/categories/${category.id}`, { preserveScroll: true })"><Trash2 class="h-4 w-4" aria-hidden="true" /></button>
                        </span>
                    </li>
                </ul>
                <form class="mt-4 space-y-3 border-t border-navy-100 pt-4" @submit.prevent="submitCategory">
                    <FormField :label="t('app.puja.admin.name_en')" :error="categoryForm.errors.name_en"><input v-model="categoryForm.name_en" required :class="inputClass" /></FormField>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField :label="t('app.puja.admin.name_ne')"><input v-model="categoryForm.name_ne" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.name_hi')"><input v-model="categoryForm.name_hi" :class="inputClass" /></FormField>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input v-model="categoryForm.is_active" type="checkbox" class="h-4 w-4 rounded border-navy-300" />{{ t('app.common.active') }}</label>
                    <button type="submit" :disabled="categoryForm.processing" class="inline-flex min-h-11 items-center gap-2 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50"><Plus class="h-4 w-4" aria-hidden="true" />{{ editingCategory ? t('app.common.save') : t('app.puja.admin.new_category') }}</button>
                </form>
            </AppCard>

            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ editingService ? t('app.common.edit') : t('app.puja.admin.new_service') }}</h2>
                <form class="mt-4 space-y-3" @submit.prevent="submitService">
                    <FormField :label="t('app.puja.admin.category_label')" :error="serviceForm.errors.category_id">
                        <select v-model="serviceForm.category_id" :class="inputClass">
                            <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                        </select>
                    </FormField>
                    <FormField :label="t('app.puja.admin.name_en')" :error="serviceForm.errors.name_en"><input v-model="serviceForm.name_en" required :class="inputClass" /></FormField>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField :label="t('app.puja.admin.name_ne')"><input v-model="serviceForm.name_ne" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.name_hi')"><input v-model="serviceForm.name_hi" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.price_paisa')"><input v-model.number="serviceForm.base_price_paisa" type="number" min="0" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.duration_minutes')"><input v-model.number="serviceForm.duration_minutes" type="number" min="15" :class="inputClass" /></FormField>
                    </div>
                    <fieldset>
                        <legend class="text-sm font-medium text-navy-800">{{ t('app.puja.mode_label') }}</legend>
                        <label v-for="m in ['online', 'offline']" :key="m" class="mt-1 flex items-center gap-2 text-sm"><input v-model="serviceForm.modes" type="checkbox" :value="m" class="h-4 w-4 rounded border-navy-300" />{{ t(`app.puja.${m}`) }}</label>
                    </fieldset>
                    <FormField :label="t('app.puja.admin.description_en')"><textarea v-model="serviceForm.description_en" rows="2" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.materials')"><textarea v-model="serviceForm.materials_en" rows="2" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.location_requirements')"><input v-model="serviceForm.location_requirements" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.regions')"><input v-model="serviceForm.regions" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.cancellation_policy')"><textarea v-model="serviceForm.cancellation_policy" rows="2" :class="inputClass" /></FormField>
                    <label class="flex items-center gap-2 text-sm"><input v-model="serviceForm.is_active" type="checkbox" class="h-4 w-4 rounded border-navy-300" />{{ t('app.common.active') }}</label>
                    <button type="submit" :disabled="serviceForm.processing" class="inline-flex min-h-11 items-center gap-2 rounded-control bg-gold-500 px-4 font-semibold text-navy-950"><Flame class="h-4 w-4" aria-hidden="true" />{{ t('app.common.save') }}</button>
                </form>
            </AppCard>
        </div>

        <AppCard class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.admin.services') }}</h2>
            <ul class="mt-3 divide-y divide-navy-100">
                <li v-for="service in services" :key="service.id" class="py-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-medium text-navy-900">{{ service.name }} <span class="text-sm text-navy-500">({{ service.slug }})</span>
                            <AppBadge :tone="service.is_active ? 'success' : 'neutral'">{{ service.is_active ? t('app.common.active') : t('app.common.inactive') }}</AppBadge>
                        </span>
                        <span class="flex items-center gap-3 text-sm">
                            <span>{{ formatMoney(service.base_price_paisa, service.currency, locale) }}</span>
                            <button type="button" class="text-royal-700" @click="editService(service)"><Pencil class="h-4 w-4" aria-hidden="true" /></button>
                            <button type="button" class="text-danger-700" @click="router.delete(`/admin/puja/services/${service.id}`, { preserveScroll: true })"><Trash2 class="h-4 w-4" aria-hidden="true" /></button>
                        </span>
                    </div>
                    <p v-if="service.packages.length" class="mt-1 text-sm text-navy-600">{{ t('app.puja.packages') }}: {{ service.packages.map((p) => `${p.name} (${formatMoney(p.price_paisa, service.currency, locale)})`).join(', ') }}</p>
                    <p v-if="service.addons.length" class="text-sm text-navy-600">{{ t('app.puja.addons') }}: {{ service.addons.map((a) => `${a.name} (${formatMoney(a.price_paisa, service.currency, locale)})`).join(', ') }}</p>
                </li>
            </ul>
        </AppCard>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.admin.new_package') }}</h2>
                <form class="mt-4 space-y-3" @submit.prevent="submitPackage">
                    <FormField :label="t('app.puja.service_label')">
                        <select v-model="packageForm.service_id" required :class="inputClass">
                            <option v-for="service in services" :key="service.id" :value="service.id">{{ service.name }}</option>
                        </select>
                    </FormField>
                    <FormField :label="t('app.puja.admin.name_en')"><input v-model="packageForm.name_en" required :class="inputClass" /></FormField>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField :label="t('app.puja.admin.name_ne')"><input v-model="packageForm.name_ne" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.name_hi')"><input v-model="packageForm.name_hi" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.price_paisa')"><input v-model.number="packageForm.price_paisa" type="number" min="0" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.duration_minutes')"><input v-model.number="packageForm.duration_minutes" type="number" min="15" :class="inputClass" /></FormField>
                    </div>
                    <button type="submit" :disabled="packageForm.processing" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.common.create') }}</button>
                </form>
            </AppCard>
            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.admin.new_addon') }}</h2>
                <form class="mt-4 space-y-3" @submit.prevent="submitAddon">
                    <FormField :label="t('app.puja.service_label')">
                        <select v-model="addonForm.service_id" required :class="inputClass">
                            <option v-for="service in services" :key="service.id" :value="service.id">{{ service.name }}</option>
                        </select>
                    </FormField>
                    <FormField :label="t('app.puja.admin.name_en')"><input v-model="addonForm.name_en" required :class="inputClass" /></FormField>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField :label="t('app.puja.admin.name_ne')"><input v-model="addonForm.name_ne" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.name_hi')"><input v-model="addonForm.name_hi" :class="inputClass" /></FormField>
                        <FormField :label="t('app.puja.admin.price_paisa')"><input v-model.number="addonForm.price_paisa" type="number" min="0" :class="inputClass" /></FormField>
                    </div>
                    <button type="submit" :disabled="addonForm.processing" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.common.create') }}</button>
                </form>
            </AppCard>
        </div>
    </AdminLayout>
</template>
