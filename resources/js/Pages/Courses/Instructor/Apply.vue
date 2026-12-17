<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    instructor: { type: Object, required: true },
    terms_version: { type: String, default: '1.0' },
    terms_text: { type: String, default: '' },
});
const { t } = useI18n();
const form = useForm({
    display_name: props.instructor.display_name || '',
    headline: props.instructor.headline || '',
    bio: props.instructor.bio || '',
    expertise: (props.instructor.expertise || []).join(', '),
    languages: props.instructor.languages || [],
    contact_email: props.instructor.contact_email || '',
    contact_phone: props.instructor.contact_phone || '',
    payout_method: props.instructor.payout_method || 'bank',
    payout_details: '',
    terms_accepted: !!props.instructor.terms_accepted_at,
});
const docType = ref('identity');
const docFile = ref(null);

function payload() {
    return {
        ...form.data(),
        expertise: form.expertise ? form.expertise.split(',').map((s) => s.trim()).filter(Boolean) : [],
    };
}
function save() {
    router.put('/courses/instructor/apply', payload(), { preserveScroll: true });
}
function saveAndSubmit() {
    router.put('/courses/instructor/apply', payload(), {
        preserveScroll: true,
        onSuccess: () => router.post('/courses/instructor/apply/submit', {}, { preserveScroll: true }),
    });
}
function uploadDocument() {
    if (!docFile.value) return;
    router.post('/courses/instructor/apply/documents', { type: docType.value, file: docFile.value }, {
        forceFormData: true, preserveScroll: true, onSuccess: () => { docFile.value = null; },
    });
}
function deleteDocument(id) {
    router.delete(`/courses/instructor/apply/documents/${id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.courses.instructor.apply_title')" />
        <main class="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.courses.instructor.apply_title')" :subtitle="t('app.courses.instructor.apply_subtitle')" />
            <div class="mt-4 flex items-center gap-3">
                <AppBadge tone="gold">{{ t('app.courses.status.' + instructor.status) }}</AppBadge>
                <Link v-if="instructor.status === 'approved'" href="/courses/instructor" class="font-medium text-royal-700 underline">
                    {{ t('app.courses.instructor.dashboard') }}
                </Link>
            </div>
            <p v-if="instructor.review_reason" class="mt-4 rounded-control bg-warning-50 px-4 py-3 text-sm text-warning-800">{{ instructor.review_reason }}</p>

            <form class="mt-8 grid gap-4 rounded-card border border-navy-100 bg-white p-6 shadow-sm" @submit.prevent="save">
                <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.display_name') }}
                    <input v-model="form.display_name" :class="inputClass" required />
                </label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.headline') }}
                    <input v-model="form.headline" :class="inputClass" />
                </label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.bio') }}
                    <textarea v-model="form.bio" :class="inputClass" rows="5" />
                </label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.expertise') }}
                    <input v-model="form.expertise" :class="inputClass" />
                </label>
                <fieldset>
                    <legend class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.languages') }}</legend>
                    <label v-for="l in ['en','ne','hi']" :key="l" class="mr-4 inline-flex min-h-11 items-center gap-2 text-sm text-navy-700">
                        <input v-model="form.languages" type="checkbox" :value="l" class="h-4 w-4 accent-gold-600" />
                        {{ t('app.courses.language_' + l) }}
                    </label>
                </fieldset>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.contact_email') }}
                        <input v-model="form.contact_email" type="email" :class="inputClass" />
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.contact_phone') }}
                        <input v-model="form.contact_phone" :class="inputClass" />
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.payout_method') }}
                        <select v-model="form.payout_method" :class="inputClass">
                            <option value="bank">Bank</option>
                            <option value="esewa">eSewa</option>
                            <option value="khalti">Khalti</option>
                            <option value="fonepay">FonePay</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.payout_details') }}
                        <input v-model="form.payout_details" :class="inputClass" autocomplete="off" />
                        <span v-if="instructor.payout_details_masked" class="mt-1 block text-xs text-navy-500">
                            {{ t('app.courses.instructor.payout_masked', { masked: instructor.payout_details_masked }) }}
                        </span>
                    </label>
                </div>
                <p v-if="terms_text" class="max-h-40 overflow-y-auto whitespace-pre-line rounded-control bg-ivory-50 p-4 text-sm text-navy-700">{{ terms_text }}</p>
                <label class="flex min-h-11 items-center gap-2 text-sm text-navy-800">
                    <input v-model="form.terms_accepted" type="checkbox" class="h-4 w-4 accent-gold-600" />
                    {{ t('app.courses.instructor.terms_accept', { version: terms_version }) }}
                </label>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="min-h-11 rounded-control border border-navy-200 px-5 font-semibold text-navy-900 hover:bg-ivory-100">
                        {{ t('app.courses.instructor.save_application') }}
                    </button>
                    <button type="button" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800" @click="saveAndSubmit">
                        {{ t('app.courses.instructor.submit_application') }}
                    </button>
                </div>
            </form>

            <section class="mt-8 rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.instructor.documents') }}</h2>
                <ul class="mt-4 divide-y divide-navy-50">
                    <li v-for="doc in instructor.documents" :key="doc.id" class="flex items-center justify-between gap-3 py-3">
                        <span class="text-sm text-navy-800">{{ doc.type }} · {{ doc.original_name }}</span>
                        <span class="flex gap-3">
                            <a :href="`/courses/instructor/apply/documents/${doc.id}/download`" class="text-sm font-medium text-royal-700 underline">{{ t('app.courses.download_pdf') }}</a>
                            <button type="button" class="text-sm font-medium text-danger-700 underline" @click="deleteDocument(doc.id)">{{ t('app.courses.delete') }}</button>
                        </span>
                    </li>
                </ul>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <select v-model="docType" :class="inputClass" :aria-label="t('app.courses.instructor.document_type')">
                        <option value="identity">Identity</option>
                        <option value="certificate">Certificate</option>
                        <option value="other">Other</option>
                    </select>
                    <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" class="text-sm" @change="docFile = $event.target.files[0]" />
                    <button type="button" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800" @click="uploadDocument">
                        {{ t('app.courses.instructor.upload_document') }}
                    </button>
                </div>
            </section>
        </main>
    </AppLayout>
</template>
