<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { MapPin, Pencil, Plus, Star, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    addresses: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    baseUrl: { type: String, default: '/profile' },
});
const { t } = useI18n();
const editingId = ref(null);
const showForm = ref(false);
const deleteTarget = ref(null);
const busy = ref(false);

const blank = {
    type: 'home', label: '', recipient_name: '', phone: '', line1: '', line2: '',
    city: '', district: '', postal_code: '', country_id: null, is_default: false,
};
const form = useForm({ ...blank });

function startCreate() {
    editingId.value = null;
    form.defaults({ ...blank });
    form.reset();
    form.clearErrors();
    showForm.value = true;
}
function startEdit(address) {
    editingId.value = address.id;
    form.defaults({
        type: address.type ?? 'home', label: address.label ?? '',
        recipient_name: address.recipient_name ?? '', phone: address.phone ?? '',
        line1: address.line1 ?? '', line2: address.line2 ?? '', city: address.city ?? '',
        district: address.district ?? '', postal_code: address.postal_code ?? '',
        country_id: address.country_id ?? null, is_default: !!address.is_default,
    });
    form.reset();
    form.clearErrors();
    showForm.value = true;
}
function submit() {
    const options = { preserveScroll: true, onSuccess: () => { showForm.value = false; editingId.value = null; } };
    if (editingId.value) form.put(`${props.baseUrl}/addresses/${editingId.value}`, options);
    else form.post(`${props.baseUrl}/addresses`, options);
}
function setDefault(address) {
    router.put(`${props.baseUrl}/addresses/${address.id}`, { is_default: true }, { preserveScroll: true });
}
function confirmDelete() {
    busy.value = true;
    router.delete(`${props.baseUrl}/addresses/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => { busy.value = false; deleteTarget.value = null; },
    });
}
function countryName(id) {
    return props.countries.find((c) => c.id === id)?.name ?? '';
}
</script>

<template>
    <div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.profile.addresses') }}</h2>
            <AppButton v-if="!showForm" size="sm" variant="secondary" @click="startCreate">
                <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.profile.add_address') }}
            </AppButton>
        </div>
        <p class="mt-1 text-sm text-navy-500">{{ t('app.profile.addresses_subtitle') }}</p>

        <EmptyState v-if="!addresses.length && !showForm" class="mt-4" :icon="MapPin"
            :title="t('app.profile.no_addresses')" />

        <ul v-if="addresses.length" class="mt-4 space-y-3">
            <li v-for="address in addresses" :key="address.id"
                class="rounded-card border border-navy-100 bg-ivory-50 p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="text-sm">
                        <p class="font-semibold text-navy-900">
                            {{ address.label || t(`app.profile.${address.type}`) }}
                            <AppBadge v-if="address.is_default" tone="gold" class="ml-2">{{ t('app.profile.is_default') }}</AppBadge>
                        </p>
                        <p v-if="address.recipient_name" class="mt-1">{{ address.recipient_name }}<span v-if="address.phone"> · {{ address.phone }}</span></p>
                        <p class="text-navy-600">
                            {{ address.line1 }}<span v-if="address.line2">, {{ address.line2 }}</span>,
                            {{ address.city }}<span v-if="address.district">, {{ address.district }}</span>
                            <span v-if="address.postal_code"> {{ address.postal_code }}</span>
                            <span v-if="address.country_id">, {{ countryName(address.country_id) }}</span>
                        </p>
                    </div>
                    <div class="flex gap-1">
                        <AppButton v-if="!address.is_default" variant="ghost" size="sm"
                            :aria-label="t('app.profile.set_default_address')" @click="setDefault(address)">
                            <Star class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton variant="ghost" size="sm" :aria-label="t('app.profile.edit_address')" @click="startEdit(address)">
                            <Pencil class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton variant="ghost" size="sm" :aria-label="t('app.common.delete')" @click="deleteTarget = address">
                            <Trash2 class="h-4 w-4 text-danger-700" aria-hidden="true" />
                        </AppButton>
                    </div>
                </div>
            </li>
        </ul>

        <form v-if="showForm" class="mt-5 space-y-4 rounded-card border border-gold-300 bg-gold-50 p-4" @submit.prevent="submit">
            <h3 class="font-display text-lg font-semibold text-navy-900">
                {{ editingId ? t('app.profile.edit_address') : t('app.profile.add_address') }}
            </h3>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField id="address-type" :label="t('app.profile.type')" :error="form.errors.type">
                    <select id="address-type" v-model="form.type" :class="inputClass">
                        <option value="home">{{ t('app.profile.home') }}</option>
                        <option value="work">{{ t('app.profile.work') }}</option>
                        <option value="other">{{ t('app.profile.other') }}</option>
                    </select>
                </FormField>
                <FormField id="address-label" :label="t('app.profile.label')" :error="form.errors.label">
                    <input id="address-label" v-model="form.label" :class="inputClass" />
                </FormField>
                <FormField id="address-recipient" :label="t('app.profile.recipient_name')" :error="form.errors.recipient_name">
                    <input id="address-recipient" v-model="form.recipient_name" :class="inputClass" autocomplete="name" />
                </FormField>
                <FormField id="address-phone" :label="t('app.profile.phone')" :error="form.errors.phone">
                    <input id="address-phone" v-model="form.phone" :class="inputClass" autocomplete="tel" />
                </FormField>
                <FormField id="address-line1" :label="t('app.profile.line1')" :error="form.errors.line1" class="sm:col-span-2">
                    <input id="address-line1" v-model="form.line1" :class="inputClass" autocomplete="address-line1" required />
                </FormField>
                <FormField id="address-line2" :label="t('app.profile.line2')" :error="form.errors.line2" class="sm:col-span-2">
                    <input id="address-line2" v-model="form.line2" :class="inputClass" autocomplete="address-line2" />
                </FormField>
                <FormField id="address-city" :label="t('app.profile.city')" :error="form.errors.city">
                    <input id="address-city" v-model="form.city" :class="inputClass" autocomplete="address-level2" required />
                </FormField>
                <FormField id="address-district" :label="t('app.profile.district')" :error="form.errors.district">
                    <input id="address-district" v-model="form.district" :class="inputClass" autocomplete="address-level1" />
                </FormField>
                <FormField id="address-postal" :label="t('app.profile.postal_code')" :error="form.errors.postal_code">
                    <input id="address-postal" v-model="form.postal_code" :class="inputClass" autocomplete="postal-code" />
                </FormField>
                <FormField id="address-country" :label="t('app.profile.country')" :error="form.errors.country_id">
                    <select id="address-country" v-model="form.country_id" :class="inputClass">
                        <option :value="null">{{ t('app.profile.select_country') }}</option>
                        <option v-for="country in countries" :key="country.id" :value="country.id">{{ country.name }}</option>
                    </select>
                </FormField>
            </div>
            <label class="flex min-h-11 items-center gap-2.5 text-sm font-medium">
                <input v-model="form.is_default" type="checkbox"
                    class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                {{ t('app.profile.is_default') }}
            </label>
            <div class="flex gap-2">
                <AppButton type="submit" :loading="form.processing">{{ t('app.common.save') }}</AppButton>
                <AppButton variant="ghost" @click="showForm = false">{{ t('app.common.cancel') }}</AppButton>
            </div>
        </form>

        <ConfirmDialog :open="!!deleteTarget" danger :title="t('app.profile.delete_address_title')"
            :body="deleteTarget ? `${deleteTarget.line1}, ${deleteTarget.city}. ${t('app.profile.delete_address_body')}` : ''"
            :confirm-label="t('app.common.delete')" :cancel-label="t('app.common.cancel')"
            :loading="busy" @confirm="confirmDelete" @cancel="deleteTarget = null" />
    </div>
</template>
