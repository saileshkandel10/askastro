<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { LogIn } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AuthField from '@/Components/AuthField.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import BrandMark from '@/Components/ui/BrandMark.vue';

const { t } = useI18n();
const page = usePage();
// Social buttons render only for configured providers (default: none).
const socialProviders = computed(() => page.props.socialProviders ?? []);
const otpAvailable = computed(() => page.props.features?.otp_login_available ?? false);
const registrationEnabled = computed(
    () => page.props.platformSettings?.registration_enabled ?? true,
);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('auth.login.title')" />

        <div class="mx-auto max-w-md animate-fade-up">
            <AppCard class="shadow-raised">
                <div class="text-center">
                    <BrandMark :name="t('app.name')" :dark="false" />
                    <h1 class="mt-5 font-display text-3xl font-semibold text-navy-900">{{ t('auth.login.title') }}</h1>
                    <div class="gold-rule mx-auto mt-3 w-20" aria-hidden="true" />
                    <p class="mt-3 text-sm text-navy-600">{{ t('auth.login.subtitle') }}</p>
                </div>

                <form class="mt-7 space-y-4" @submit.prevent="submit">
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
                        autocomplete="current-password"
                        :label="t('auth.fields.password')"
                        :error="form.errors.password"
                    />
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex min-h-11 items-center gap-2.5 text-sm text-navy-700">
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            class="h-4 w-4 rounded border-navy-300 accent-royal-800"
                        />
                            {{ t('auth.fields.remember') }}
                        </label>
                        <Link href="/forgot-password" class="text-sm font-semibold text-royal-800 hover:text-gold-700 hover:underline">
                            {{ t('auth.forgot.link') }}
                        </Link>
                    </div>
                    <AppButton type="submit" block size="lg" :loading="form.processing">
                        <LogIn class="h-4 w-4" aria-hidden="true" />
                        {{ t('auth.login.button') }}
                    </AppButton>
                </form>

                <div v-if="socialProviders.length" class="mt-6 space-y-2">
                    <p class="text-center text-xs uppercase tracking-wide text-navy-400">{{ t('auth.social.or') }}</p>
                    <a v-for="provider in socialProviders" :key="provider"
                        :href="`/auth/social/${provider}/redirect`"
                        class="flex min-h-11 items-center justify-center rounded-control border border-navy-200 bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 hover:border-gold-500">
                        {{ t('auth.social.continue_with', { provider: t(`auth.social.${provider}`) }) }}
                    </a>
                </div>
                <p v-if="otpAvailable" class="mt-4 text-center text-sm">
                    <Link href="/login/otp" class="font-semibold text-royal-800 hover:text-gold-700 hover:underline">
                        {{ t('auth.otp.title') }}
                    </Link>
                </p>
                <p v-if="registrationEnabled" class="mt-6 text-center text-sm text-navy-600">
                    {{ t('auth.login.no_account') }}
                    <Link href="/register" class="font-semibold text-royal-800 hover:text-gold-700 hover:underline">
                        {{ t('auth.login.register_link') }}
                    </Link>
                </p>
            </AppCard>
        </div>
    </AppLayout>
</template>
