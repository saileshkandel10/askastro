<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { KeyRound } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AuthField from '@/Components/AuthField.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import BrandMark from '@/Components/ui/BrandMark.vue';

const props = defineProps({
    token: { type: String, required: true },
    email: { type: String, default: '' },
});
const { t } = useI18n();
const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

function submit() {
    form.post('/reset-password', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('auth.reset.title')" />
        <div class="mx-auto max-w-md animate-fade-up">
            <AppCard class="shadow-raised">
                <div class="text-center">
                    <BrandMark :name="t('app.name')" :dark="false" />
                    <h1 class="mt-5 font-display text-3xl font-semibold text-navy-900">{{ t('auth.reset.title') }}</h1>
                    <div class="gold-rule mx-auto mt-3 w-20" aria-hidden="true" />
                    <p class="mt-3 text-sm text-navy-600">{{ t('auth.reset.subtitle') }}</p>
                </div>
                <form class="mt-7 space-y-4" @submit.prevent="submit">
                    <AuthField id="email" v-model="form.email" type="email" autocomplete="email"
                        :label="t('auth.fields.email')" :error="form.errors.email" />
                    <AuthField id="password" v-model="form.password" type="password" autocomplete="new-password"
                        :label="t('auth.fields.new_password')" :error="form.errors.password" />
                    <AuthField id="password_confirmation" v-model="form.password_confirmation" type="password"
                        autocomplete="new-password" :label="t('auth.fields.password_confirmation')"
                        :error="form.errors.password_confirmation" />
                    <AppButton type="submit" block size="lg" :loading="form.processing">
                        <KeyRound class="h-4 w-4" aria-hidden="true" />{{ t('auth.reset.button') }}
                    </AppButton>
                </form>
            </AppCard>
        </div>
    </AppLayout>
</template>
