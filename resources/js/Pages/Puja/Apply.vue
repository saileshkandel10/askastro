<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    provider: { type: Object, required: true },
    services: { type: Array, default: () => [] },
    terms_version: { type: String, default: '1.0' },
    terms_text: { type: String, default: '' },
});
const { t } = useI18n();
const join = (v) => (v || []).join(', ');
const split = (v) => v.split(',').map((s) => s.trim()).filter(Boolean);

const form = useForm({
    display_name: props.provider.display_name || '', bio: props.provider.bio || '',
    skills: join(props.provider.skills), languages: join(props.provider.languages),
    service_areas: join(props.provider.service_areas), modes: props.provider.modes || [],
    timezone: props.provider.timezone || 'Asia/Kathmandu',
    payout_method: props.provider.payout_method || '', payout_details: '',
    terms_accepted: !!props.provider.terms_accepted_at,
    service_ids: props.provider.service_ids || [],
});
const docForm = useForm({ type: 'identity', document: null });
const editable = ['draft', 'needs_correction', 'rejected'].includes(props.provider.status);

function save() {
    form.transform((data) => ({
        display_name: data.display_name, bio: data.bio || null,
        skills: split(data.skills), languages: split(data.languages), service_areas: split(data.service_areas),
        modes: data.modes, timezone: data.timezone, payout_method: data.payout_method || null,
        payout_details: data.payout_details || null, terms_accepted: data.terms_accepted,
        service_ids: data.service_ids,
    })).put('/e-puja/provider/apply', { preserveScroll: true });
}
function uploadDocument() {
    docForm.post('/e-puja/provider/apply/documents', { preserveScroll: true, forceFormData: true, onSuccess: () => docForm.reset('document') });
}
</script>

<template>
    <CustomerLayout active="puja-apply">
        <Head :title="t('app.puja.provider.apply_title')" />
        <PageHeader :title="t('app.puja.provider.apply_title')" :subtitle="t('app.puja.provider.apply_subtitle')" />
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <AppBadge tone="royal">{{ t(`app.puja.provider.status.${provider.status}`) }}</AppBadge>
            <p v-if="provider.review_reason" class="text-sm text-navy-700">{{ t('app.puja.provider.review_reason') }}: {{ provider.review_reason }}</p>
        </div>

        <div class="mt-6 grid gap-5 lg:grid-cols-3">
            <AppCard class="lg:col-span-2">
                <form class="space-y-4" @submit.prevent="save">
                    <FormField :label="t('app.puja.provider.display_name')" :error="form.errors.display_name || form.errors.puja"><input v-model="form.display_name" :disabled="!editable" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.provider.bio')"><textarea v-model="form.bio" :disabled="!editable" rows="3" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.provider.skills')"><input v-model="form.skills" :disabled="!editable" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.provider.languages')"><input v-model="form.languages" :disabled="!editable" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.provider.service_areas')"><input v-model="form.service_areas" :disabled="!editable" :class="inputClass" /></FormField>
                    <fieldset>
                        <legend class="text-sm font-medium text-navy-800">{{ t('app.puja.provider.modes') }}</legend>
                        <label v-for="m in ['online', 'offline']" :key="m" class="mt-2 flex items-center gap-2 text-sm text-navy-700">
                            <input v-model="form.modes" type="checkbox" :value="m" :disabled="!editable" class="h-4 w-4 rounded border-navy-300" />{{ t(`app.puja.${m}`) }}
                        </label>
                    </fieldset>
                    <fieldset v-if="services.length">
                        <legend class="text-sm font-medium text-navy-800">{{ t('app.puja.provider.offered_services') }}</legend>
                        <label v-for="service in services" :key="service.id" class="mt-2 flex items-center gap-2 text-sm text-navy-700">
                            <input v-model="form.service_ids" type="checkbox" :value="service.id" :disabled="!editable" class="h-4 w-4 rounded border-navy-300" />{{ service.name }}
                        </label>
                    </fieldset>
                    <FormField :label="t('app.puja.timezone_label')"><input v-model="form.timezone" :disabled="!editable" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.provider.payout_method')"><input v-model="form.payout_method" :disabled="!editable" :class="inputClass" /></FormField>
                    <FormField :label="t('app.puja.provider.payout_details')">
                        <input v-model="form.payout_details" :disabled="!editable" autocomplete="off" :class="inputClass" />
                    </FormField>
                    <p v-if="provider.payout_details_masked" class="text-sm text-navy-600">{{ t('app.puja.provider.payout_masked') }}: {{ provider.payout_details_masked }}</p>
                    <p v-if="terms_text" class="whitespace-pre-line rounded-control bg-ivory-100 px-4 py-3 text-sm text-navy-700">{{ terms_text }}</p>
                    <label class="flex items-center gap-2 text-sm text-navy-800">
                        <input v-model="form.terms_accepted" type="checkbox" :disabled="!editable" class="h-4 w-4 rounded border-navy-300" />
                        {{ t('app.puja.provider.terms_accept') }} (v{{ terms_version }})
                    </label>
                    <div v-if="editable" class="flex flex-wrap gap-3">
                        <button type="submit" :disabled="form.processing" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50">{{ t('app.puja.provider.save_application') }}</button>
                        <button type="button" class="min-h-11 rounded-control bg-gold-500 px-5 font-semibold text-navy-950" @click="router.post('/e-puja/provider/apply/submit', {}, { preserveScroll: true })">{{ t('app.puja.provider.submit_application') }}</button>
                    </div>
                </form>
            </AppCard>

            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.provider.documents') }}</h2>
                <ul class="mt-3 space-y-2 text-sm text-navy-700">
                    <li v-for="doc in provider.documents" :key="doc.id" class="flex items-center justify-between gap-2">
                        <span>{{ doc.type }} · {{ doc.original_name }}</span>
                        <span class="flex gap-2">
                            <a :href="`/e-puja/provider/apply/documents/${doc.id}/download`" class="font-semibold text-royal-700 underline">{{ t('app.puja.admin.download') }}</a>
                            <button v-if="editable" type="button" class="font-semibold text-danger-700" @click="router.delete(`/e-puja/provider/apply/documents/${doc.id}`, { preserveScroll: true })">{{ t('app.common.delete') }}</button>
                        </span>
                    </li>
                </ul>
                <form v-if="editable" class="mt-4 space-y-3" @submit.prevent="uploadDocument">
                    <FormField :label="t('app.puja.provider.document_type')">
                        <select v-model="docForm.type" :class="inputClass">
                            <option value="identity">identity</option>
                            <option value="certificate">certificate</option>
                            <option value="other">other</option>
                        </select>
                    </FormField>
                    <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" required class="block w-full text-sm" @input="docForm.document = $event.target.files[0]" />
                    <p v-if="docForm.errors.document" class="text-sm text-danger-700">{{ docForm.errors.document }}</p>
                    <button type="submit" :disabled="docForm.processing" class="min-h-11 w-full rounded-control border border-navy-200 px-5 font-semibold text-navy-900">{{ t('app.puja.provider.upload_document') }}</button>
                </form>
            </AppCard>
        </div>
    </CustomerLayout>
</template>
