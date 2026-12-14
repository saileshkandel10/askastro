<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { MonitorSmartphone, Save, Upload } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AddressManager from '@/Components/AddressManager.vue';
import DevicesManager from '@/Components/DevicesManager.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDate, inputClass } from '@/composables/forms';

const props = defineProps({
    layout: { type: String, default: 'customer' }, // customer|astrologer|admin
    profile: { type: Object, required: true },
    addresses: { type: Array, default: () => [] },
    consents: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    devices: { type: Array, default: null },
    devicesUrl: { type: String, default: '/profile/devices' },
    profileBaseUrl: { type: String, default: '/profile' },
});
const { t, locale } = useI18n();
const page = usePage();
const Layout = computed(() => ({ admin: AdminLayout, astrologer: AstrologerLayout }[props.layout] ?? CustomerLayout));
const locales = computed(() => page.props.locales ?? {});
const timezones = computed(() => {
    try {
        return Intl.supportedValuesOf('timeZone');
    } catch {
        return ['Asia/Kathmandu', 'Asia/Kolkata', 'UTC'];
    }
});

const form = useForm({
    name: props.profile.name ?? '',
    phone: props.profile.phone ?? '',
    locale: props.profile.locale ?? 'en',
    timezone: props.profile.profile?.timezone ?? 'Asia/Kathmandu',
    country_id: props.profile.profile?.country_id ?? null,
    first_name: props.profile.profile?.first_name ?? '',
    last_name: props.profile.profile?.last_name ?? '',
    display_name: props.profile.profile?.display_name ?? '',
    gender: props.profile.profile?.gender ?? '',
    date_of_birth: props.profile.profile?.date_of_birth ?? '',
    bio: props.profile.profile?.bio ?? '',
});
function submitProfile() {
    form.put(props.profileBaseUrl, { preserveScroll: true });
}

const avatarForm = useForm({ avatar: null });
const avatarPreview = ref(props.profile.avatar_url ?? null);
function onAvatar(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    avatarForm.avatar = file;
    avatarPreview.value = URL.createObjectURL(file);
}
function submitAvatar() {
    avatarForm.post(`${props.profileBaseUrl}/avatar`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => { avatarForm.reset('avatar'); },
    });
}

const passwordForm = useForm({ current_password: '', password: '', password_confirmation: '' });
function submitPassword() {
    passwordForm.put(`${props.profileBaseUrl}/password`, {
        preserveScroll: true,
        onFinish: () => passwordForm.reset(),
    });
}

const optionalConsents = ['marketing', 'cookies', 'data_processing'];
const consentState = ref(Object.fromEntries(
    props.consents.filter((c) => optionalConsents.includes(c.consent_type))
        .map((c) => [c.consent_type, c.granted]),
));
const consentForm = useForm({ consents: {} });
function submitConsents() {
    consentForm.consents = { ...consentState.value };
    consentForm.put(`${props.profileBaseUrl}/consents`, { preserveScroll: true });
}
const consentByType = computed(() => Object.fromEntries(props.consents.map((c) => [c.consent_type, c])));
</script>

<template>
    <component :is="Layout" active="profile">
        <Head :title="t('app.profile.title')" />
        <PageHeader :title="t('app.profile.title')" :subtitle="t('app.profile.subtitle')" />

        <div class="mt-8 grid gap-6 xl:grid-cols-3">
            <div class="space-y-6 xl:col-span-2">
                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.profile.personal_details') }}</h2>

                    <form class="mt-5 flex flex-wrap items-center gap-4 border-b border-navy-100 pb-5" @submit.prevent="submitAvatar">
                        <img v-if="avatarPreview" :src="avatarPreview" :alt="t('app.profile.avatar')"
                            class="h-20 w-20 rounded-full object-cover ring-2 ring-gold-500/60" />
                        <span v-else class="flex h-20 w-20 items-center justify-center rounded-full bg-royal-100 font-display text-2xl font-bold text-royal-800">
                            {{ profile.name?.charAt(0) }}
                        </span>
                        <div>
                            <FormField id="avatar" :label="t('app.profile.avatar')" :error="avatarForm.errors.avatar"
                                :hint="t('app.profile.avatar_hint')">
                                <input id="avatar" type="file" accept="image/png,image/jpeg,image/webp"
                                    class="block text-sm text-navy-700 file:mr-3 file:min-h-11 file:rounded-control file:border-0 file:bg-royal-800 file:px-4 file:py-2 file:font-semibold file:text-white"
                                    @change="onAvatar" />
                            </FormField>
                            <AppButton type="submit" size="sm" class="mt-2" :disabled="!avatarForm.avatar" :loading="avatarForm.processing">
                                <Upload class="h-4 w-4" aria-hidden="true" />{{ t('app.profile.upload_avatar') }}
                            </AppButton>
                        </div>
                    </form>

                    <form class="mt-5 space-y-5" @submit.prevent="submitProfile">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <FormField id="name" :label="t('auth.fields.name')" :error="form.errors.name">
                                <input id="name" v-model="form.name" :class="inputClass" autocomplete="name" required />
                            </FormField>
                            <FormField id="email" :label="t('auth.fields.email')">
                                <input id="email" :value="profile.email" :class="inputClass" disabled />
                            </FormField>
                            <FormField id="phone" :label="t('app.profile.phone')" :error="form.errors.phone">
                                <input id="phone" v-model="form.phone" :class="inputClass" autocomplete="tel" />
                            </FormField>
                            <FormField id="display_name" :label="t('app.profile.display_name')" :error="form.errors.display_name">
                                <input id="display_name" v-model="form.display_name" :class="inputClass" />
                            </FormField>
                            <FormField id="first_name" :label="t('app.profile.first_name')" :error="form.errors.first_name">
                                <input id="first_name" v-model="form.first_name" :class="inputClass" autocomplete="given-name" />
                            </FormField>
                            <FormField id="last_name" :label="t('app.profile.last_name')" :error="form.errors.last_name">
                                <input id="last_name" v-model="form.last_name" :class="inputClass" autocomplete="family-name" />
                            </FormField>
                            <FormField id="gender" :label="t('app.profile.gender')" :error="form.errors.gender">
                                <select id="gender" v-model="form.gender" :class="inputClass">
                                    <option value="">{{ t('app.admin.select_placeholder') }}</option>
                                    <option value="female">{{ t('app.profile.gender_female') }}</option>
                                    <option value="male">{{ t('app.profile.gender_male') }}</option>
                                    <option value="other">{{ t('app.profile.gender_other') }}</option>
                                    <option value="prefer_not_say">{{ t('app.profile.gender_prefer_not_say') }}</option>
                                </select>
                            </FormField>
                            <FormField id="date_of_birth" :label="t('app.profile.date_of_birth')" :error="form.errors.date_of_birth">
                                <input id="date_of_birth" v-model="form.date_of_birth" type="date" :class="inputClass" autocomplete="bday" />
                            </FormField>
                            <FormField id="locale" :label="t('app.profile.language_preference')" :error="form.errors.locale">
                                <select id="locale" v-model="form.locale" :class="inputClass">
                                    <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
                                </select>
                            </FormField>
                            <FormField id="timezone" :label="t('app.profile.timezone')" :error="form.errors.timezone">
                                <select id="timezone" v-model="form.timezone" :class="inputClass">
                                    <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
                                </select>
                            </FormField>
                            <FormField id="country_id" :label="t('app.profile.country')" :error="form.errors.country_id">
                                <select id="country_id" v-model="form.country_id" :class="inputClass">
                                    <option :value="null">{{ t('app.profile.select_country') }}</option>
                                    <option v-for="country in countries" :key="country.id" :value="country.id">{{ country.name }}</option>
                                </select>
                            </FormField>
                        </div>
                        <FormField id="bio" :label="t('app.profile.bio')" :error="form.errors.bio">
                            <textarea id="bio" v-model="form.bio" rows="3" :class="inputClass" />
                        </FormField>
                        <AppButton type="submit" :loading="form.processing">
                            <Save class="h-4 w-4" aria-hidden="true" />{{ t('app.common.save') }}
                        </AppButton>
                    </form>
                </AppCard>

                <AppCard>
                    <AddressManager :addresses="addresses" :countries="countries" :base-url="profileBaseUrl" />
                </AppCard>

                <AppCard v-if="devices">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('auth.devices.title') }}</h2>
                    <p class="mb-3 mt-1 text-sm text-navy-500">{{ t('auth.devices.subtitle') }}</p>
                    <DevicesManager :devices="devices" :base-url="profileBaseUrl" />
                </AppCard>
            </div>

            <div class="space-y-6">
                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.profile.account_details') }}</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="font-semibold text-navy-500">{{ t('app.dashboard.your_roles') }}</dt>
                            <dd class="flex flex-wrap justify-end gap-1.5">
                                <AppBadge v-for="role in profile.roles" :key="role" tone="gold">
                                    {{ t(`app.roles.${role}`, role) }}
                                </AppBadge>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="font-semibold text-navy-500">{{ t('app.admin.email_verified') }}</dt>
                            <dd>{{ profile.email_verified_at ? formatDate(profile.email_verified_at, locale) : t('app.admin.not_verified') }}</dd>
                        </div>
                        <div v-if="profile.created_at" class="flex justify-between gap-3">
                            <dt class="font-semibold text-navy-500">{{ t('app.dashboard.member_since') }}</dt>
                            <dd>{{ formatDate(profile.created_at, locale) }}</dd>
                        </div>
                    </dl>
                    <Link v-if="!devices" :href="devicesUrl"
                        class="mt-5 inline-flex items-center gap-2 font-semibold text-royal-800 hover:underline">
                        <MonitorSmartphone class="h-4 w-4" aria-hidden="true" />{{ t('app.profile.devices_link') }}
                    </Link>
                </AppCard>

                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.profile.consents') }}</h2>
                    <p class="mt-1 text-sm text-navy-500">{{ t('app.profile.consents_subtitle') }}</p>
                    <form class="mt-4 space-y-3" @submit.prevent="submitConsents">
                        <label v-for="type in optionalConsents" :key="type"
                            class="flex min-h-11 items-center justify-between gap-3 rounded-control border border-navy-100 bg-ivory-50 px-3 py-2">
                            <span class="text-sm font-medium">{{ t(`app.profile.${type}`) }}</span>
                            <input v-model="consentState[type]" type="checkbox" role="switch"
                                class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                        </label>
                        <AppButton type="submit" size="sm" :loading="consentForm.processing">
                            {{ t('app.profile.save_consents') }}
                        </AppButton>
                    </form>
                    <div class="mt-5 border-t border-navy-100 pt-4">
                        <p class="text-xs text-navy-500">{{ t('app.profile.terms_privacy_readonly') }}</p>
                        <ul class="mt-2 space-y-2 text-sm">
                            <li v-for="type in ['terms', 'privacy']" :key="type" class="flex items-center justify-between gap-3">
                                <span>{{ t(`app.profile.${type}`) }}
                                    <span v-if="consentByType[type]?.version" class="text-xs text-navy-400">
                                        ({{ t('app.profile.consent_version', { version: consentByType[type].version }) }})
                                    </span>
                                </span>
                                <AppBadge :tone="consentByType[type]?.granted ? 'success' : 'neutral'">
                                    {{ consentByType[type]?.granted ? t('app.profile.consent_granted') : t('app.profile.consent_revoked') }}
                                </AppBadge>
                            </li>
                        </ul>
                    </div>
                </AppCard>

                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.profile.change_password') }}</h2>
                    <p class="mt-1 text-sm text-navy-500">{{ t('app.profile.password_subtitle') }}</p>
                    <form class="mt-4 space-y-4" @submit.prevent="submitPassword">
                        <FormField id="current_password" :label="t('auth.fields.current_password')" :error="passwordForm.errors.current_password">
                            <input id="current_password" v-model="passwordForm.current_password" type="password"
                                autocomplete="current-password" :class="inputClass" required />
                        </FormField>
                        <FormField id="new_password" :label="t('auth.fields.new_password')" :error="passwordForm.errors.password">
                            <input id="new_password" v-model="passwordForm.password" type="password"
                                autocomplete="new-password" :class="inputClass" required />
                        </FormField>
                        <FormField id="password_confirmation" :label="t('auth.fields.password_confirmation')"
                            :error="passwordForm.errors.password_confirmation">
                            <input id="password_confirmation" v-model="passwordForm.password_confirmation" type="password"
                                autocomplete="new-password" :class="inputClass" required />
                        </FormField>
                        <AppButton type="submit" variant="secondary" :loading="passwordForm.processing">
                            {{ t('app.profile.change_password') }}
                        </AppButton>
                    </form>
                </AppCard>
            </div>
        </div>
    </component>
</template>
