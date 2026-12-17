<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { UserPlus } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AuthField from '@/Components/AuthField.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import BrandMark from '@/Components/ui/BrandMark.vue';

const { t } = useI18n();
const page = usePage();

const registrationEnabled = computed(
    () => page.props.platformSettings?.registration_enabled ?? true,
);
const form = useForm({
    name: '',
    email: '',
    terms: false,
    password: '',
    password_confirmation: '',
    locale: page.props.locale || 'en',
    referral_code: page.props.referralCode || '',
});

function submit() {
    form.post('/register', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('auth.register.title')" />

        <div class="mx-auto max-w-md animate-fade-up">
            <AppCard class="shadow-raised">
                <div class="text-center">
                    <BrandMark :name="t('app.name')" :dark="false" />
                    <h1 class="mt-5 font-display text-3xl font-semibold text-navy-900">{{ t('auth.register.title') }}</h1>
                    <div class="gold-rule mx-auto mt-3 w-20" aria-hidden="true" />
                    <p class="mt-3 text-sm text-navy-600">{{ t('auth.register.subtitle') }}</p>
                </div>

                <p v-if="!registrationEnabled" role="alert" class="mt-7 rounded-control bg-ivory-200 px-4 py-3 text-center text-sm font-medium text-navy-800">
                    {{ t('auth.registration_disabled') }}
                </p>
                <form v-else class="mt-7 space-y-4" @submit.prevent="submit">
                    <AuthField
                        id="name"
                        v-model="form.name"
                        autocomplete="name"
                        :label="t('auth.fields.name')"
                        :error="form.errors.name"
                    />
                    <AuthField
                        id="email"
                        v-model="form.email"
                        type="email"
                        autocomplete="email"
                        :label="t('auth.fields.email')"
                        :error="form.errors.email"
                    />
                    <AuthField
                        id="password"
                        v-model="form.password"
                        type="password"
                        autocomplete="new-password"
                        :label="t('auth.fields.password')"
                        :error="form.errors.password"
                    />
                    <AuthField
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        type="password"
                        autocomplete="new-password"
                        :label="t('auth.fields.password_confirmation')"
                        :error="form.errors.password_confirmation"
                    />
                    <AuthField
                        id="referral_code"
                        v-model="form.referral_code"
                        autocomplete="off"
                        :label="t('app.phase10.referral.code_label')"
                        :error="form.errors.referral_code"
                    />
                    <div>
                        <label class="flex min-h-11 items-start gap-2.5 text-sm text-navy-700">
                            <input v-model="form.terms" type="checkbox" required
                                class="mt-0.5 h-4 w-4 rounded border-navy-300 accent-royal-800" />
                            {{ t('auth.fields.terms') }}
                        </label>
                        <p v-if="form.errors.terms" role="alert" class="mt-1 text-sm text-danger-700">{{ form.errors.terms }}</p>
                    </div>
                    <AppButton type="submit" block size="lg" :loading="form.processing">
                        <UserPlus class="h-4 w-4" aria-hidden="true" />
                        {{ t('auth.register.button') }}
                    </AppButton>
                </form>

                <p class="mt-6 text-center text-sm text-navy-600">
                    {{ t('auth.register.have_account') }}
                    <Link href="/login" class="font-semibold text-royal-800 hover:text-gold-700 hover:underline">
                        {{ t('auth.register.login_link') }}
                    </Link>
                </p>
            </AppCard>
        </div>
    </AppLayout>
</template>
