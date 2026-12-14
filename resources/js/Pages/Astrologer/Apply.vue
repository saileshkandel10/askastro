<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { FileUp, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    profile: { type: Object, required: true },
    specializations: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    languages: { type: Array, default: () => [] },
    timezones: { type: Array, default: () => [] },
    agreement: { type: Object, required: true },
    editable: { type: Boolean, default: true },
});
const { t } = useI18n();
const step = ref(0);
const steps = computed(() => [
    t('app.astrologer.step_personal'),
    t('app.astrologer.step_professional'),
    t('app.astrologer.step_expertise'),
    t('app.astrologer.step_documents'),
    t('app.astrologer.step_payout'),
    t('app.astrologer.step_review'),
]);

const pricingMap = Object.fromEntries((props.profile.pricing ?? []).map((p) => [p.service, p]));
const form = useForm({
    display_name: props.profile.display_name ?? '',
    headline: props.profile.headline ?? '',
    bio: props.profile.bio ?? '',
    experience_years: props.profile.experience_years ?? 0,
    qualifications: props.profile.qualifications ?? '',
    timezone: props.profile.timezone ?? 'Asia/Kathmandu',
    country_id: props.profile.country_id ?? '',
    specializations: [...(props.profile.specialization_slugs ?? [])],
    languages: (props.profile.languages ?? []).map((l) => ({ code: l.code, name: l.name, proficiency: l.proficiency })),
    pricing: ['chat', 'audio', 'video'].map((service) => ({
        service,
        rate_npr: pricingMap[service] ? pricingMap[service].rate_paisa / 100 : '',
        is_active: pricingMap[service]?.is_active ?? true,
    })),
    payout_method: props.profile.payout?.method ?? '',
    payout_account_name: props.profile.payout?.account_name ?? '',
    payout_account_number: '',
    payout_bank_name: props.profile.payout?.bank_name ?? '',
    payout_branch: props.profile.payout?.branch ?? '',
    accept_agreement: !!props.profile.agreement_accepted_at,
});

function payload() {
    return {
        display_name: form.display_name,
        headline: form.headline,
        bio: form.bio,
        experience_years: Number(form.experience_years) || 0,
        qualifications: form.qualifications,
        timezone: form.timezone,
        country_id: form.country_id || null,
        specializations: form.specializations,
        languages: form.languages.filter((l) => l.code && l.name),
        pricing: form.pricing
            .filter((p) => p.rate_npr !== '' && p.rate_npr !== null)
            .map((p) => ({ service: p.service, rate_paisa: Math.round(Number(p.rate_npr) * 100), is_active: p.is_active })),
        payout_method: form.payout_method || null,
        payout_account_name: form.payout_account_name,
        payout_account_number: form.payout_account_number,
        payout_bank_name: form.payout_bank_name,
        payout_branch: form.payout_branch,
        accept_agreement: form.accept_agreement,
    };
}

function saveDraft(nextStep = null) {
    router.put('/astrologer/apply', payload(), {
        preserveScroll: true,
        onSuccess: () => { if (nextStep !== null) step.value = nextStep; },
    });
}
function submit() {
    router.post('/astrologer/apply/submit', payload(), { preserveScroll: true });
}

const docForm = useForm({ type: 'certificate', file: null });
function uploadDocument() {
    docForm.post('/astrologer/apply/documents', {
        forceFormData: true, preserveScroll: true,
        onSuccess: () => docForm.reset('file'),
    });
}
function deleteDocument(id) {
    router.delete(`/astrologer/apply/documents/${id}`, { preserveScroll: true });
}
function addLanguage() {
    form.languages.push({ code: '', name: '', proficiency: 'fluent' });
}
const statusTone = computed(() => ({
    approved: 'success', pending: 'warning', rejected: 'danger',
    suspended: 'danger', corrections_requested: 'warning', draft: 'neutral',
}[props.profile.status] ?? 'neutral'));
</script>

<template>
    <CustomerLayout active="apply">
        <Head :title="t('app.astrologer.become')" />
        <PageHeader :title="t('app.astrologer.become')" :subtitle="t('app.astrologer.become_subtitle')" />

        <AppCard class="mt-6">
            <div class="flex flex-wrap items-center gap-3">
                <AppBadge :tone="statusTone">{{ t(`app.astrologer.status_${profile.status}`) }}</AppBadge>
                <span class="text-sm text-navy-600">
                    {{ t('app.astrologer.application_status_note', { status: t(`app.astrologer.status_${profile.status}`) }) }}
                </span>
            </div>
            <div class="mt-4">
                <div class="flex justify-between text-sm font-medium text-navy-700">
                    <span>{{ t('app.astrologer.completion') }}</span>
                    <span>{{ profile.profile_completion }}%</span>
                </div>
                <div class="mt-1 h-2.5 rounded-full bg-navy-100" role="progressbar" :aria-valuenow="profile.profile_completion" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-2.5 rounded-full bg-gold-500" :style="{ width: `${profile.profile_completion}%` }" />
                </div>
            </div>
            <p v-if="profile.review_notes" class="mt-4 rounded-control bg-warning-50 p-3 text-sm text-warning-700">
                <strong>{{ t('app.astrologer.review_notes') }}:</strong> {{ profile.review_notes }}
            </p>
        </AppCard>

        <ol class="mt-6 flex flex-wrap gap-2" :aria-label="t('app.astrologer.application_title')">
            <li v-for="(label, i) in steps" :key="label">
                <button
                    type="button"
                    :class="['min-h-11 rounded-control px-3 py-2 text-sm font-semibold ring-1', step === i ? 'bg-royal-800 text-white ring-royal-800' : 'bg-white text-navy-700 ring-navy-100 hover:ring-gold-500']"
                    :aria-current="step === i ? 'step' : undefined"
                    @click="step = i"
                >
                    {{ i + 1 }}. {{ label }}
                </button>
            </li>
        </ol>

        <AppCard class="mt-4">
            <fieldset :disabled="!editable">
                <!-- Personal -->
                <div v-if="step === 0" class="grid gap-4 sm:grid-cols-2">
                    <FormField id="display_name" :label="t('app.astrologer.display_name')">
                        <input id="display_name" v-model="form.display_name" :class="inputClass" />
                    </FormField>
                    <FormField id="country_id" :label="t('app.astrologer.country')">
                        <select id="country_id" v-model="form.country_id" :class="inputClass">
                            <option value="">{{ t('app.astrologer.select_country') }}</option>
                            <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </FormField>
                    <FormField id="timezone" :label="t('app.astrologer.timezone')">
                        <select id="timezone" v-model="form.timezone" :class="inputClass">
                            <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
                        </select>
                    </FormField>
                </div>

                <!-- Professional -->
                <div v-if="step === 1" class="grid gap-4">
                    <FormField id="headline" :label="t('app.astrologer.headline')">
                        <input id="headline" v-model="form.headline" :class="inputClass" />
                    </FormField>
                    <FormField id="bio" :label="t('app.astrologer.bio')">
                        <textarea id="bio" v-model="form.bio" rows="5" :class="inputClass" />
                    </FormField>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField id="experience_years" :label="t('app.astrologer.experience_years')">
                            <input id="experience_years" v-model="form.experience_years" type="number" min="0" max="80" :class="inputClass" />
                        </FormField>
                    </div>
                    <FormField id="qualifications" :label="t('app.astrologer.qualifications')">
                        <textarea id="qualifications" v-model="form.qualifications" rows="3" :class="inputClass" />
                    </FormField>
                    <div>
                        <h3 class="text-sm font-semibold text-navy-800">{{ t('app.astrologer.rates') }}</h3>
                        <div class="mt-2 grid gap-3 sm:grid-cols-3">
                            <FormField v-for="p in form.pricing" :key="p.service" :id="`rate-${p.service}`" :label="`${t(`app.astrologer.${p.service}`)} — ${t('app.astrologer.rate_per_minute_npr')}`">
                                <input :id="`rate-${p.service}`" v-model="p.rate_npr" type="number" min="0" step="1" :class="inputClass" />
                            </FormField>
                        </div>
                        <p class="mt-2 text-sm text-navy-500">{{ t('app.astrologer.pricing_note') }}</p>
                    </div>
                </div>

                <!-- Expertise -->
                <div v-if="step === 2" class="grid gap-6">
                    <div>
                        <h3 class="text-sm font-semibold text-navy-800">{{ t('app.astrologer.specializations') }}</h3>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <label
                                v-for="s in specializations" :key="s.slug"
                                :class="['flex min-h-11 cursor-pointer items-center gap-2 rounded-control px-3 py-2 text-sm ring-1', form.specializations.includes(s.slug) ? 'bg-royal-800 text-white ring-royal-800' : 'bg-white text-navy-700 ring-navy-100']"
                            >
                                <input v-model="form.specializations" type="checkbox" :value="s.slug" class="sr-only" />
                                {{ s.name }}
                            </label>
                        </div>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-navy-800">{{ t('app.astrologer.languages') }}</h3>
                        <div v-for="(lang, i) in form.languages" :key="i" class="mt-2 grid gap-2 sm:grid-cols-4">
                            <select v-model="lang.code" :class="inputClass" :aria-label="t('app.astrologer.language_code')"
                                @change="lang.name = languages.find((l) => l.code === lang.code)?.name ?? lang.name">
                                <option value="">{{ t('app.astrologer.language_code') }}</option>
                                <option v-for="l in languages" :key="l.code" :value="l.code">{{ l.name }}</option>
                            </select>
                            <input v-model="lang.name" :class="inputClass" :aria-label="t('app.astrologer.language_name')" :placeholder="t('app.astrologer.language_name')" />
                            <select v-model="lang.proficiency" :class="inputClass">
                                <option value="basic">{{ t('app.astrologer.proficiency_basic') }}</option>
                                <option value="conversational">{{ t('app.astrologer.proficiency_conversational') }}</option>
                                <option value="fluent">{{ t('app.astrologer.proficiency_fluent') }}</option>
                                <option value="native">{{ t('app.astrologer.proficiency_native') }}</option>
                            </select>
                            <AppButton type="button" variant="ghost" @click="form.languages.splice(i, 1)">
                                <Trash2 class="h-4 w-4" aria-hidden="true" />{{ t('app.astrologer.remove') }}
                            </AppButton>
                        </div>
                        <AppButton type="button" variant="secondary" class="mt-3" @click="addLanguage">
                            {{ t('app.astrologer.add_language') }}
                        </AppButton>
                    </div>
                </div>

                <!-- Documents -->
                <div v-if="step === 3" class="grid gap-4">
                    <p class="text-sm text-navy-600">{{ t('app.astrologer.document_hint') }}</p>
                    <ul v-if="profile.documents.length" class="space-y-2">
                        <li v-for="doc in profile.documents" :key="doc.id" class="flex flex-wrap items-center justify-between gap-2 rounded-control bg-ivory-100 px-3 py-2 text-sm">
                            <span>
                                <strong>{{ t(doc.type === 'identity' ? 'app.astrologer.identity_documents' : 'app.astrologer.certificates') }}</strong>
                                · {{ doc.original_name }}
                                <AppBadge tone="neutral" class="ml-2">{{ doc.verification_status }}</AppBadge>
                            </span>
                            <span class="flex gap-2">
                                <a :href="`/astrologer/apply/documents/${doc.id}/download`" class="font-semibold text-royal-800 hover:underline">{{ t('app.astrologer.view_document') }}</a>
                                <button type="button" class="font-semibold text-danger-700 hover:underline" @click="deleteDocument(doc.id)">{{ t('app.astrologer.remove') }}</button>
                            </span>
                        </li>
                    </ul>
                    <form class="grid gap-3 sm:grid-cols-3" @submit.prevent="uploadDocument">
                        <FormField id="doc-type" :label="t('app.astrologer.documents')">
                            <select id="doc-type" v-model="docForm.type" :class="inputClass">
                                <option value="certificate">{{ t('app.astrologer.certificates') }}</option>
                                <option value="identity">{{ t('app.astrologer.identity_documents') }}</option>
                                <option value="payout_proof">{{ t('app.astrologer.step_payout') }}</option>
                                <option value="other">{{ t('app.common.custom') }}</option>
                            </select>
                        </FormField>
                        <FormField id="doc-file" :label="t('app.astrologer.upload_document')" :error="docForm.errors.file">
                            <input id="doc-file" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" :class="inputClass"
                                @input="docForm.file = $event.target.files[0]" />
                        </FormField>
                        <div class="self-end">
                            <AppButton type="submit" :loading="docForm.processing">
                                <FileUp class="h-4 w-4" aria-hidden="true" />{{ t('app.astrologer.upload_document') }}
                            </AppButton>
                        </div>
                    </form>
                </div>

                <!-- Payout -->
                <div v-if="step === 4" class="grid gap-4 sm:grid-cols-2">
                    <FormField id="payout_method" :label="t('app.astrologer.payout_method')">
                        <select id="payout_method" v-model="form.payout_method" :class="inputClass">
                            <option value="">{{ t('app.common.none') }}</option>
                            <option value="bank">{{ t('app.astrologer.payout_bank') }}</option>
                            <option value="wallet">{{ t('app.astrologer.payout_wallet') }}</option>
                        </select>
                    </FormField>
                    <FormField id="payout_account_name" :label="t('app.astrologer.account_name')">
                        <input id="payout_account_name" v-model="form.payout_account_name" :class="inputClass" />
                    </FormField>
                    <FormField id="payout_account_number" :label="t('app.astrologer.account_number')"
                        :hint="profile.payout.account_number_masked ? `${profile.payout.account_number_masked} — ${t('app.astrologer.account_number_hint')}` : t('app.astrologer.account_number_hint')">
                        <input id="payout_account_number" v-model="form.payout_account_number" autocomplete="off" :class="inputClass" />
                    </FormField>
                    <FormField id="payout_bank_name" :label="t('app.astrologer.bank_name')">
                        <input id="payout_bank_name" v-model="form.payout_bank_name" :class="inputClass" />
                    </FormField>
                    <FormField id="payout_branch" :label="t('app.astrologer.branch')">
                        <input id="payout_branch" v-model="form.payout_branch" :class="inputClass" />
                    </FormField>
                </div>

                <!-- Review -->
                <div v-if="step === 5" class="grid gap-4">
                    <div>
                        <h3 class="font-display text-lg font-semibold text-navy-900">{{ t('app.astrologer.agreement_title') }}</h3>
                        <p class="mt-2 whitespace-pre-line rounded-control bg-ivory-100 p-4 text-sm text-navy-700">{{ agreement.text }}</p>
                        <label class="mt-3 flex min-h-11 items-center gap-2 text-sm font-medium text-navy-800">
                            <input v-model="form.accept_agreement" type="checkbox" class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                            {{ t('app.astrologer.agreement_accept', { version: agreement.version }) }}
                        </label>
                    </div>
                </div>
            </fieldset>

            <div v-if="editable" class="mt-6 flex flex-wrap gap-2 border-t border-navy-100 pt-4">
                <AppButton v-if="step > 0" type="button" variant="ghost" @click="step--">{{ t('app.astrologer.back') }}</AppButton>
                <AppButton type="button" variant="secondary" @click="saveDraft()">{{ t('app.astrologer.save_draft') }}</AppButton>
                <AppButton v-if="step < steps.length - 1" type="button" @click="saveDraft(step + 1)">{{ t('app.astrologer.next') }}</AppButton>
                <AppButton
                    v-if="step === steps.length - 1 && ['draft', 'corrections_requested', 'rejected'].includes(profile.status)"
                    type="button" @click="submit"
                >
                    {{ profile.status === 'draft' ? t('app.astrologer.submit_application') : t('app.astrologer.resubmit_application') }}
                </AppButton>
            </div>
        </AppCard>
    </CustomerLayout>
</template>
