<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { ShieldCheck } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AuthField from '@/Components/AuthField.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';

const { t } = useI18n();
const form = useForm({ code: '' });

function submit() {
    form.post('/login/two-factor', { onFinish: () => form.reset('code') });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.phase11.mfa.challenge_title')" />
        <div class="mx-auto max-w-md animate-fade-up">
            <AppCard class="shadow-raised">
                <div class="text-center">
                    <ShieldCheck class="mx-auto h-10 w-10 text-gold-600" aria-hidden="true" />
                    <h1 class="mt-4 font-display text-3xl font-semibold text-navy-900">{{ t('app.phase11.mfa.challenge_title') }}</h1>
                    <p class="mt-3 text-sm text-navy-600">{{ t('app.phase11.mfa.challenge_help') }}</p>
                </div>
                <form class="mt-7 space-y-4" @submit.prevent="submit">
                    <AuthField
                        id="code"
                        v-model="form.code"
                        type="text"
                        autocomplete="one-time-code"
                        inputmode="numeric"
                        :label="t('app.phase11.mfa.code')"
                        :error="form.errors.code"
                    />
                    <AppButton type="submit" class="w-full" :disabled="form.processing">
                        {{ t('app.phase11.mfa.verify') }}
                    </AppButton>
                </form>
            </AppCard>
        </div>
    </AppLayout>
</template>
