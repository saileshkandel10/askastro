<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Mail } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AuthField from '@/Components/AuthField.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import BrandMark from '@/Components/ui/BrandMark.vue';

const { t } = useI18n();
const form = useForm({ email: '' });

function submit() {
    form.post('/forgot-password');
}
</script>

<template>
    <AppLayout>
        <Head :title="t('auth.forgot.title')" />
        <div class="mx-auto max-w-md animate-fade-up">
            <AppCard class="shadow-raised">
                <div class="text-center">
                    <BrandMark :name="t('app.name')" :dark="false" />
                    <h1 class="mt-5 font-display text-3xl font-semibold text-navy-900">{{ t('auth.forgot.title') }}</h1>
                    <div class="gold-rule mx-auto mt-3 w-20" aria-hidden="true" />
                    <p class="mt-3 text-sm text-navy-600">{{ t('auth.forgot.subtitle') }}</p>
                </div>
                <form class="mt-7 space-y-4" @submit.prevent="submit">
                    <AuthField id="email" v-model="form.email" type="email" autocomplete="email"
                        :label="t('auth.fields.email')" :error="form.errors.email" />
                    <AppButton type="submit" block size="lg" :loading="form.processing">
                        <Mail class="h-4 w-4" aria-hidden="true" />{{ t('auth.forgot.button') }}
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
