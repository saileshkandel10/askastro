<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MessageSquareText } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AuthField from '@/Components/AuthField.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import BrandMark from '@/Components/ui/BrandMark.vue';

const { t } = useI18n();
const codeSent = ref(false);
const requestForm = useForm({ phone: '', purpose: 'login' });
const verifyForm = useForm({ phone: '', code: '', purpose: 'login' });

function requestCode() {
    requestForm.post('/login/otp/request', {
        preserveScroll: true,
        onSuccess: () => {
            verifyForm.phone = requestForm.phone;
            codeSent.value = true;
        },
    });
}

function verifyCode() {
    verifyForm.post('/login/otp/verify');
}
</script>

<template>
    <AppLayout>
        <Head :title="t('auth.otp.title')" />
        <div class="mx-auto max-w-md animate-fade-up">
            <AppCard class="shadow-raised">
                <div class="text-center">
                    <BrandMark :name="t('app.name')" :dark="false" />
                    <h1 class="mt-5 font-display text-3xl font-semibold text-navy-900">{{ t('auth.otp.title') }}</h1>
                    <div class="gold-rule mx-auto mt-3 w-20" aria-hidden="true" />
                    <p class="mt-3 text-sm text-navy-600">{{ t('auth.otp.subtitle') }}</p>
                </div>
                <form v-if="!codeSent" class="mt-7 space-y-4" @submit.prevent="requestCode">
                    <AuthField id="phone" v-model="requestForm.phone" type="tel" autocomplete="tel"
                        :label="t('auth.fields.phone')" :error="requestForm.errors.phone" />
                    <AppButton type="submit" block size="lg" :loading="requestForm.processing">
                        <MessageSquareText class="h-4 w-4" aria-hidden="true" />{{ t('auth.otp.request') }}
                    </AppButton>
                </form>
                <form v-else class="mt-7 space-y-4" @submit.prevent="verifyCode">
                    <AuthField id="code" v-model="verifyForm.code" type="text" autocomplete="one-time-code"
                        :label="t('auth.fields.code')" :error="verifyForm.errors.code" />
                    <AppButton type="submit" block size="lg" :loading="verifyForm.processing">
                        {{ t('auth.otp.verify') }}
                    </AppButton>
                </form>
                <p class="mt-6 text-center text-sm">
                    <Link href="/login" class="font-semibold text-royal-800 hover:text-gold-700 hover:underline">
                        {{ t('auth.forgot.back_login') }}
                    </Link>
                </p>
            </AppCard>
        </div>
    </AppLayout>
</template>
