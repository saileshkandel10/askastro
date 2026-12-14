<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { MailCheck } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import BrandMark from '@/Components/ui/BrandMark.vue';

defineProps({ email: { type: String, default: '' } });
const { t } = useI18n();
const form = useForm({});

function resend() {
    form.post('/email/verification-notification');
}
</script>

<template>
    <AppLayout>
        <Head :title="t('auth.verify.title')" />
        <div class="mx-auto max-w-md animate-fade-up">
            <AppCard class="shadow-raised">
                <div class="text-center">
                    <BrandMark :name="t('app.name')" :dark="false" />
                    <h1 class="mt-5 font-display text-3xl font-semibold text-navy-900">{{ t('auth.verify.title') }}</h1>
                    <div class="gold-rule mx-auto mt-3 w-20" aria-hidden="true" />
                    <p class="mt-3 text-sm text-navy-600">{{ t('auth.verify.subtitle') }}</p>
                    <p v-if="email" class="mt-1 text-sm font-semibold text-navy-800">{{ email }}</p>
                </div>
                <form class="mt-7" @submit.prevent="resend">
                    <AppButton type="submit" block size="lg" :loading="form.processing">
                        <MailCheck class="h-4 w-4" aria-hidden="true" />{{ t('auth.verify.resend') }}
                    </AppButton>
                </form>
            </AppCard>
        </div>
    </AppLayout>
</template>
