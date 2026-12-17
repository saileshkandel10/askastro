<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { KeyRound, ShieldCheck, ShieldOff } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AuthField from '@/Components/AuthField.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';

const props = defineProps({
    mfa_enabled: { type: Boolean, default: false },
    mfa_pending: { type: Boolean, default: false },
    mfa_required: { type: Boolean, default: false },
    confirmed_at: { type: String, default: null },
    enrollment: { type: Object, default: null },
    recovery_codes: { type: Array, default: null },
});

const { t } = useI18n();
const enrollForm = useForm({ password: '' });
const confirmForm = useForm({ code: '' });
const disableForm = useForm({ password: '', code: '' });
const recoveryForm = useForm({ password: '' });
</script>

<template>
    <CustomerLayout>
        <Head :title="t('app.phase11.mfa.title')" />
        <div class="mx-auto max-w-2xl space-y-6">
            <h1 class="font-display text-3xl font-semibold text-navy-900">{{ t('app.phase11.mfa.title') }}</h1>

            <p v-if="mfa_required" class="rounded-card bg-gold-500/15 p-4 text-sm text-navy-900" role="alert">
                {{ t('app.phase11.mfa.enrollment_required') }}
            </p>

            <AppCard>
                <div class="flex items-center gap-3">
                    <ShieldCheck v-if="mfa_enabled" class="h-6 w-6 text-gold-600" aria-hidden="true" />
                    <ShieldOff v-else class="h-6 w-6 text-navy-400" aria-hidden="true" />
                    <p class="font-medium text-navy-900">
                        {{ mfa_enabled ? t('app.phase11.mfa.status_enabled') : t('app.phase11.mfa.status_disabled') }}
                    </p>
                </div>
                <p class="mt-2 text-sm text-navy-600">{{ t('app.phase11.mfa.help') }}</p>

                <div v-if="enrollment" class="mt-5 space-y-3 rounded-card bg-ivory-100 p-4">
                    <p class="text-sm text-navy-700">{{ t('app.phase11.mfa.enroll_help') }}</p>
                    <p class="break-all font-mono text-sm font-semibold text-navy-900">{{ enrollment.secret }}</p>
                    <p class="break-all font-mono text-xs text-navy-500">{{ enrollment.otpauth_uri }}</p>
                </div>

                <div v-if="recovery_codes?.length" class="mt-5 space-y-2 rounded-card bg-ivory-100 p-4">
                    <p class="text-sm font-medium text-navy-900">{{ t('app.phase11.mfa.recovery_codes') }}</p>
                    <p class="text-sm text-navy-600">{{ t('app.phase11.mfa.recovery_help') }}</p>
                    <ul class="grid grid-cols-2 gap-1 font-mono text-sm text-navy-900">
                        <li v-for="code in recovery_codes" :key="code">{{ code }}</li>
                    </ul>
                </div>

                <form v-if="!mfa_enabled && !enrollment" class="mt-5 space-y-4" @submit.prevent="enrollForm.post('/profile/security/mfa/enroll', { onFinish: () => enrollForm.reset('password') })">
                    <AuthField id="enroll-password" v-model="enrollForm.password" type="password" autocomplete="current-password"
                        :label="t('app.phase11.mfa.current_password')" :error="enrollForm.errors.password" />
                    <AppButton type="submit" :disabled="enrollForm.processing">
                        <KeyRound class="h-4 w-4" aria-hidden="true" />{{ t('app.phase11.mfa.enroll') }}
                    </AppButton>
                </form>

                <form v-if="!mfa_enabled && (enrollment || mfa_pending)" class="mt-5 space-y-4" @submit.prevent="confirmForm.post('/profile/security/mfa/confirm', { onFinish: () => confirmForm.reset('code') })">
                    <AuthField id="confirm-code" v-model="confirmForm.code" type="text" autocomplete="one-time-code" inputmode="numeric"
                        :label="t('app.phase11.mfa.code')" :error="confirmForm.errors.code" />
                    <AppButton type="submit" :disabled="confirmForm.processing">{{ t('app.phase11.mfa.confirm') }}</AppButton>
                </form>

                <template v-if="mfa_enabled">
                    <form class="mt-5 space-y-4" @submit.prevent="recoveryForm.post('/profile/security/mfa/recovery-codes', { onFinish: () => recoveryForm.reset('password') })">
                        <AuthField id="recovery-password" v-model="recoveryForm.password" type="password" autocomplete="current-password"
                            :label="t('app.phase11.mfa.current_password')" :error="recoveryForm.errors.password" />
                        <AppButton type="submit" variant="secondary" :disabled="recoveryForm.processing">
                            {{ t('app.phase11.mfa.regenerate_recovery') }}
                        </AppButton>
                    </form>
                    <form class="mt-6 space-y-4 border-t border-navy-100 pt-5" @submit.prevent="disableForm.post('/profile/security/mfa/disable', { onFinish: () => disableForm.reset() })">
                        <AuthField id="disable-password" v-model="disableForm.password" type="password" autocomplete="current-password"
                            :label="t('app.phase11.mfa.current_password')" :error="disableForm.errors.password" />
                        <AuthField id="disable-code" v-model="disableForm.code" type="text" autocomplete="one-time-code"
                            :label="t('app.phase11.mfa.code_or_recovery')" :error="disableForm.errors.code" />
                        <AppButton type="submit" variant="danger" :disabled="disableForm.processing">
                            {{ t('app.phase11.mfa.disable') }}
                        </AppButton>
                    </form>
                </template>
            </AppCard>
        </div>
    </CustomerLayout>
</template>
