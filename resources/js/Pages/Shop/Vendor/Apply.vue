<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    vendor: { type: Object, required: true },
    provinces: { type: Array, default: () => [] },
    terms_version: { type: String, default: '1.0' },
    terms_text: { type: String, default: '' },
});
const { t } = useI18n();
const editable = ['draft', 'needs_correction', 'rejected'].includes(props.vendor.status);
const form = useForm({
    shop_name: props.vendor.shop_name || '', description: props.vendor.description || '',
    contact_email: props.vendor.contact_email || '', contact_phone: props.vendor.contact_phone || '',
    province: props.vendor.province || '', district: props.vendor.district || '',
    municipality: props.vendor.municipality || '', ward: props.vendor.ward || '',
    street: props.vendor.street || '', payout_method: props.vendor.payout_method || 'bank',
    payout_details: '', terms_accepted: !!props.vendor.terms_accepted_at,
});
const docType = ref('identity');
const docFile = ref(null);

function save() {
    form.put('/shop/vendor/apply', { preserveScroll: true });
}
function submit() {
    form.put('/shop/vendor/apply', {
        preserveScroll: true,
        onSuccess: () => router.post('/shop/vendor/apply/submit', {}, { preserveScroll: true }),
    });
}
function uploadDocument() {
    if (!docFile.value) return;
    router.post('/shop/vendor/apply/documents', { type: docType.value, document: docFile.value }, {
        forceFormData: true, preserveScroll: true, onSuccess: () => { docFile.value = null; },
    });
}
function deleteDocument(id) {
    router.delete(`/shop/vendor/apply/documents/${id}`, { preserveScroll: true });
}
</script>

<template>
    <CustomerLayout active="shop-vendor-apply">
        <Head :title="t('app.shop.vendor.apply_title')" />
        <PageHeader :title="t('app.shop.vendor.apply_title')" :subtitle="t('app.shop.vendor.apply_subtitle')" />
        <div class="mt-3 flex flex-wrap items-center gap-3">
            <AppBadge tone="gold">{{ t(`app.shop.status.${vendor.status}`) }}</AppBadge>
            <span v-if="vendor.review_reason" class="text-sm text-danger-700">{{ vendor.review_reason }}</span>
            <Link v-if="vendor.status === 'approved'" href="/shop/vendor" class="text-sm font-medium text-royal-800 underline">
                {{ t('app.shop.vendor.dashboard') }}
            </Link>
        </div>

        <AppCard class="mt-6">
            <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="save">
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.shop_name') }}
                    <input v-model="form.shop_name" :disabled="!editable" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.contact_phone') }}
                    <input v-model="form.contact_phone" :disabled="!editable" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.contact_email') }}
                    <input v-model="form.contact_email" type="email" :disabled="!editable" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.province') }}
                    <select v-model="form.province" :disabled="!editable" :class="[inputClass, 'mt-1']">
                        <option value="">{{ t('app.shop.province') }}</option>
                        <option v-for="p in provinces" :key="p.id" :value="p.slug">{{ p.name }}</option>
                    </select></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.district') }}
                    <input v-model="form.district" :disabled="!editable" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.municipality') }}
                    <input v-model="form.municipality" :disabled="!editable" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.ward') }}
                    <input v-model="form.ward" :disabled="!editable" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.street') }}
                    <input v-model="form.street" :disabled="!editable" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.shop.vendor.description') }}
                    <textarea v-model="form.description" :disabled="!editable" rows="3" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.payout_method') }}
                    <select v-model="form.payout_method" :disabled="!editable" :class="[inputClass, 'mt-1']">
                        <option value="bank">bank</option>
                        <option value="esewa">eSewa</option>
                        <option value="khalti">Khalti</option>
                    </select></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.payout_details') }}
                    <input v-model="form.payout_details" :disabled="!editable" :class="[inputClass, 'mt-1']" autocomplete="off" /></label>
                <p v-if="vendor.payout_details_masked" class="text-xs text-navy-500 sm:col-span-2">
                    {{ t('app.shop.vendor.payout_masked', { masked: vendor.payout_details_masked }) }}
                </p>
                <div v-if="terms_text" class="rounded-control bg-ivory-50 p-4 text-sm text-navy-600 sm:col-span-2">{{ terms_text }}</div>
                <label class="flex items-center gap-2 text-sm text-navy-800 sm:col-span-2">
                    <input v-model="form.terms_accepted" type="checkbox" :disabled="!editable" class="h-4 w-4 accent-gold-600" />
                    {{ t('app.shop.vendor.terms_accept', { version: terms_version }) }}
                </label>
                <div v-if="editable" class="flex gap-3 sm:col-span-2">
                    <button type="submit" :disabled="form.processing"
                        class="min-h-11 rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">
                        {{ t('app.shop.vendor.save_application') }}
                    </button>
                    <button type="button" :disabled="form.processing" @click="submit"
                        class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                        {{ t('app.shop.vendor.submit_application') }}
                    </button>
                </div>
            </form>
        </AppCard>

        <AppCard class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.vendor.documents') }}</h2>
            <ul class="mt-3 space-y-2 text-sm">
                <li v-for="doc in vendor.documents" :key="doc.id" class="flex items-center gap-3">
                    <AppBadge>{{ doc.type }}</AppBadge>
                    <a :href="`/shop/vendor/apply/documents/${doc.id}/download`" class="flex-1 text-royal-800 underline">{{ doc.original_name || doc.type }}</a>
                    <button v-if="editable" type="button" @click="deleteDocument(doc.id)" :aria-label="t('app.shop.remove')"
                        class="inline-flex min-h-11 w-11 items-center justify-center rounded-control border border-navy-200 hover:border-danger-500">
                        <Trash2 class="h-4 w-4 text-danger-600" aria-hidden="true" />
                    </button>
                </li>
            </ul>
            <form v-if="editable || ['submitted', 'under_review'].includes(vendor.status)" class="mt-4 flex flex-wrap gap-2" @submit.prevent="uploadDocument">
                <select v-model="docType" :class="[inputClass, 'w-52']" :aria-label="t('app.shop.vendor.document_type')">
                    <option value="identity">identity</option>
                    <option value="pan">pan</option>
                    <option value="business_registration">business_registration</option>
                    <option value="other">other</option>
                </select>
                <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" :class="[inputClass, 'w-auto flex-1']"
                    @change="docFile = $event.target.files[0]" />
                <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                    {{ t('app.shop.vendor.upload_document') }}
                </button>
            </form>
        </AppCard>
    </CustomerLayout>
</template>
