<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { CalendarClock, MapPin, Pencil, Plus, Trash2, UserRound } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    profiles: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    timezones: { type: Array, default: () => [] },
});

const { t } = useI18n();

const editingId = ref(null);
const showForm = ref(false);
const deleting = ref(null);
const deleteProcessing = ref(false);

const form = useForm({
    name: '',
    gender: '',
    birth_date: '',
    birth_time: '',
    time_unknown: false,
    time_accuracy: 'exact',
    birth_place: '',
    country_id: '',
    latitude: '',
    longitude: '',
    timezone: '',
});

const timezoneOptions = computed(() => {
    const list = [...props.timezones];
    if (form.timezone && !list.includes(form.timezone)) list.unshift(form.timezone);
    return list;
});

function countryName(profile) {
    return profile.country?.name
        || props.countries.find((c) => Number(c.id) === Number(profile.country_id))?.name
        || '';
}

function startCreate() {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    showForm.value = true;
}

function startEdit(profile) {
    editingId.value = profile.id;
    form.name = profile.name || '';
    form.gender = profile.gender || '';
    form.birth_date = profile.birth_date || '';
    form.birth_time = profile.birth_time ? String(profile.birth_time).slice(0, 5) : '';
    form.time_unknown = !!profile.time_unknown;
    form.time_accuracy = profile.time_accuracy || 'exact';
    form.birth_place = profile.birth_place || '';
    form.country_id = profile.country_id ?? '';
    form.latitude = profile.latitude ?? '';
    form.longitude = profile.longitude ?? '';
    form.timezone = profile.timezone || '';
    form.clearErrors();
    showForm.value = true;
}

function cancelForm() {
    showForm.value = false;
    editingId.value = null;
    form.reset();
    form.clearErrors();
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => cancelForm(),
    };
    const payload = (data) => ({
        ...data,
        birth_time: data.time_unknown ? null : (data.birth_time || null),
        country_id: data.country_id === '' ? null : Number(data.country_id),
        latitude: data.latitude === '' ? null : Number(data.latitude),
        longitude: data.longitude === '' ? null : Number(data.longitude),
    });
    if (editingId.value) {
        form.transform(payload).put(`/birth-profiles/${editingId.value}`, options);
    } else {
        form.transform(payload).post('/birth-profiles', options);
    }
}

function confirmDelete() {
    if (!deleting.value) return;
    deleteProcessing.value = true;
    router.delete(`/birth-profiles/${deleting.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}
</script>

<template>
    <CustomerLayout active="astrology">
        <Head :title="t('app.astrology.birth_profiles')" />
        <PageHeader :title="t('app.astrology.birth_profiles')" :subtitle="t('app.astrology.birth_profiles_subtitle')">
            <template #actions>
                <AppButton @click="startCreate">
                    <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.new_profile') }}
                </AppButton>
            </template>
        </PageHeader>

        <AppCard v-if="showForm" class="mt-6">
            <h2 class="font-display text-2xl font-semibold text-navy-900">
                {{ editingId ? t('app.astrology.edit_profile') : t('app.astrology.new_profile') }}
            </h2>
            <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <FormField id="profile-name" :label="t('app.astrology.profile_name')" :error="form.errors.name">
                    <input id="profile-name" v-model="form.name" type="text" required :class="inputClass" />
                </FormField>
                <FormField id="profile-gender" :label="t('app.astrology.gender')" :error="form.errors.gender">
                    <select id="profile-gender" v-model="form.gender" :class="inputClass">
                        <option value="">{{ t('app.astrology.gender_unspecified') }}</option>
                        <option value="male">{{ t('app.astrology.gender_male') }}</option>
                        <option value="female">{{ t('app.astrology.gender_female') }}</option>
                        <option value="other">{{ t('app.astrology.gender_other') }}</option>
                    </select>
                </FormField>
                <FormField id="profile-birth-date" :label="t('app.astrology.birth_date')" :error="form.errors.birth_date">
                    <input id="profile-birth-date" v-model="form.birth_date" type="date" required :class="inputClass" />
                </FormField>
                <FormField id="profile-birth-time" :label="t('app.astrology.birth_time')" :error="form.errors.birth_time">
                    <input id="profile-birth-time" v-model="form.birth_time" type="time" :disabled="form.time_unknown" :required="!form.time_unknown" :class="inputClass" />
                </FormField>
                <div class="flex items-center gap-2 sm:col-span-2">
                    <input id="profile-time-unknown" v-model="form.time_unknown" type="checkbox" class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                    <label for="profile-time-unknown" class="text-sm font-medium text-navy-800">{{ t('app.astrology.time_unknown') }}</label>
                </div>
                <FormField id="profile-accuracy" :label="t('app.astrology.time_accuracy')" :error="form.errors.time_accuracy">
                    <select id="profile-accuracy" v-model="form.time_accuracy" :class="inputClass">
                        <option value="exact">{{ t('app.astrology.accuracy_exact') }}</option>
                        <option value="approximate">{{ t('app.astrology.accuracy_approximate') }}</option>
                        <option value="unknown">{{ t('app.astrology.accuracy_unknown') }}</option>
                    </select>
                </FormField>
                <FormField id="profile-place" :label="t('app.astrology.birth_place')" :error="form.errors.birth_place">
                    <input id="profile-place" v-model="form.birth_place" type="text" required :class="inputClass" />
                </FormField>
                <FormField id="profile-country" :label="t('app.astrology.country')" :error="form.errors.country_id">
                    <select id="profile-country" v-model="form.country_id" :class="inputClass">
                        <option value="">{{ t('app.astrology.select_country') }}</option>
                        <option v-for="country in countries" :key="country.id" :value="country.id">
                            {{ country.name }}<template v-if="country.iso2"> ({{ country.iso2 }})</template>
                        </option>
                    </select>
                </FormField>
                <FormField id="profile-timezone" :label="t('app.astrology.timezone')" :error="form.errors.timezone">
                    <select id="profile-timezone" v-model="form.timezone" required :class="inputClass">
                        <option value="" disabled>{{ t('app.astrology.select_timezone') }}</option>
                        <option v-for="tz in timezoneOptions" :key="tz" :value="tz">{{ tz }}</option>
                    </select>
                </FormField>
                <FormField id="profile-latitude" :label="t('app.astrology.latitude')" :error="form.errors.latitude">
                    <input id="profile-latitude" v-model="form.latitude" type="number" step="any" min="-90" max="90" required :class="inputClass" />
                </FormField>
                <FormField id="profile-longitude" :label="t('app.astrology.longitude')" :error="form.errors.longitude">
                    <input id="profile-longitude" v-model="form.longitude" type="number" step="any" min="-180" max="180" required :class="inputClass" />
                </FormField>
                <div class="flex flex-wrap gap-2 sm:col-span-2">
                    <AppButton type="submit" :loading="form.processing">{{ t('app.common.save') }}</AppButton>
                    <AppButton type="button" variant="outline" @click="cancelForm">{{ t('app.common.cancel') }}</AppButton>
                </div>
            </form>
        </AppCard>

        <EmptyState
            v-if="!profiles.length"
            class="mt-6"
            :title="t('app.astrology.no_profiles')"
            :body="t('app.astrology.no_profiles_body')"
            :icon="UserRound"
        >
            <template #actions>
                <AppButton @click="startCreate">
                    <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.new_profile') }}
                </AppButton>
            </template>
        </EmptyState>

        <section v-else class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-3" :aria-label="t('app.astrology.birth_profiles')">
            <AppCard v-for="profile in profiles" :key="profile.id">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ profile.name }}</h2>
                    <AppBadge v-if="profile.time_unknown" tone="warning">{{ t('app.astrology.unknown_time') }}</AppBadge>
                </div>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex items-center gap-2">
                        <CalendarClock class="h-4 w-4 shrink-0 text-gold-600" aria-hidden="true" />
                        <dt class="sr-only">{{ t('app.astrology.birth_date') }}</dt>
                        <dd class="text-navy-800">
                            {{ profile.birth_date }}
                            <template v-if="!profile.time_unknown && profile.birth_time"> · {{ String(profile.birth_time).slice(0, 5) }}</template>
                        </dd>
                    </div>
                    <div class="flex items-center gap-2">
                        <MapPin class="h-4 w-4 shrink-0 text-gold-600" aria-hidden="true" />
                        <dt class="sr-only">{{ t('app.astrology.birth_place') }}</dt>
                        <dd class="text-navy-800">
                            {{ profile.birth_place }}<template v-if="countryName(profile)">, {{ countryName(profile) }}</template>
                        </dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-navy-500">{{ t('app.astrology.coordinates') }}</dt>
                        <dd class="text-navy-800">{{ profile.latitude }}, {{ profile.longitude }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-navy-500">{{ t('app.astrology.timezone') }}</dt>
                        <dd class="text-navy-800">{{ profile.timezone }}</dd>
                    </div>
                    <div v-if="profile.time_accuracy">
                        <dt class="font-semibold text-navy-500">{{ t('app.astrology.time_accuracy') }}</dt>
                        <dd>
                            <AppBadge tone="neutral">
                                {{ t(`app.astrology.accuracy_${profile.time_accuracy}`, profile.time_accuracy) }}
                            </AppBadge>
                        </dd>
                    </div>
                </dl>
                <div class="mt-5 flex flex-wrap gap-2">
                    <AppButton size="sm" variant="outline" @click="startEdit(profile)">
                        <Pencil class="h-4 w-4" aria-hidden="true" />{{ t('app.common.edit') }}
                    </AppButton>
                    <AppButton size="sm" variant="ghost" @click="deleting = profile">
                        <Trash2 class="h-4 w-4 text-danger-600" aria-hidden="true" />{{ t('app.common.delete') }}
                    </AppButton>
                </div>
            </AppCard>
        </section>

        <ConfirmDialog
            :open="!!deleting"
            :title="t('app.astrology.delete_profile_title')"
            :body="t('app.astrology.delete_profile_body', { name: deleting?.name || '' })"
            :confirm-label="t('app.common.delete')"
            :cancel-label="t('app.common.cancel')"
            :loading="deleteProcessing"
            danger
            @confirm="confirmDelete"
            @cancel="deleting = null"
        />
    </CustomerLayout>
</template>
