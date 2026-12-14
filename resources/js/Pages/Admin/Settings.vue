<script setup>
import { computed, ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Save, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    groupedSettings: { type: Object, required: true },
    settingGroups: { type: Array, default: () => [] },
    editableKeys: { type: Array, default: () => [] },
    options: { type: Object, default: () => ({}) },
    canUpdate: { type: Boolean, default: false },
});
const { t } = useI18n();
const page = usePage();

const groups = computed(() => {
    const meta = Object.fromEntries(props.settingGroups.map((g) => [g.key, g]));
    return Object.keys(props.groupedSettings)
        .sort((a, b) => (meta[a]?.sort_order ?? 999) - (meta[b]?.sort_order ?? 999))
        .map((key) => ({ key, name: meta[key]?.name ?? key, description: meta[key]?.description ?? null }));
});
const activeGroup = ref(groups.value[0]?.key ?? 'general');
const confirmOpen = ref(false);
const pendingGroup = ref(null);
const previews = ref({});

const initial = {};
for (const items of Object.values(props.groupedSettings)) {
    for (const item of items) {
        initial[item.key] = item.is_encrypted
            ? ''
            : item.type === 'boolean'
              ? !!item.value
              : item.type === 'json'
                ? (item.value ? JSON.stringify(item.value, null, 2) : '')
                : (item.value ?? '');
    }
}
const form = useForm({ settings: { ...initial } });
const errors = computed(() => page.props.errors ?? {});

function groupLabel(key) {
    return t(`app.admin.group_${key}`, groups.value.find((g) => g.key === key)?.name ?? key);
}
function settingLabel(item) {
    return t(`app.admin.setting_${item.key.replaceAll('.', '_')}`, item.label || item.key);
}
function selectOptions(item) {
    switch (item.key) {
        case 'platform.default_locale': return props.options.locales ?? [];
        case 'platform.default_currency': return props.options.currencies ?? [];
        case 'platform.timezone':
            return (props.options.timezones ?? []).map((tz) => ({ value: tz, label: tz }));
        case 'localization.date_format':
            return (props.options.dateFormats ?? []).map((v) => ({ value: v, label: v }));
        case 'localization.time_format':
            return (props.options.timeFormats ?? []).map((v) => ({ value: v, label: v }));
        case 'email.mailer':
            return (props.options.mailers ?? []).map((v) => ({ value: v, label: v }));
        case 'email.smtp_encryption':
            return (props.options.smtpEncryption ?? []).map((v) => ({ value: v, label: v || t('app.common.none') }));
        case 'registration.default_role': return props.options.roles ?? [];
        default: return null;
    }
}
function isSensitiveGroup(key) {
    return ['maintenance', 'registration'].includes(key);
}
function sensitiveChanged(key) {
    return (props.groupedSettings[key] ?? []).some(
        (item) => item.type === 'boolean' && !!form.settings[item.key] !== !!item.value,
    );
}
function requestSave(key) {
    if (isSensitiveGroup(key) && sensitiveChanged(key)) {
        pendingGroup.value = key;
        confirmOpen.value = true;
        return;
    }
    saveGroup(key);
}
function saveGroup(key) {
    confirmOpen.value = false;
    const subset = {};
    for (const item of props.groupedSettings[key] ?? []) {
        subset[item.key] = form.settings[item.key];
    }
    form.transform(() => ({ settings: subset }));
    form.post('/admin/settings', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            // Encrypted fields are write-only: clear them after a save.
            for (const item of props.groupedSettings[key] ?? []) {
                if (item.is_encrypted) form.settings[item.key] = '';
            }
        },
    });
}
function onFile(item, event) {
    const file = event.target.files?.[0];
    if (!file) return;
    form.settings[item.key] = file;
    previews.value[item.key] = URL.createObjectURL(file);
}
function removeImage(item) {
    form.settings[item.key] = '';
    previews.value[item.key] = null;
}
function imagePreview(item) {
    if (previews.value[item.key]) return previews.value[item.key];
    if (form.settings[item.key] === '') return null;
    return item.value_url ?? null;
}
</script>

<template>
    <AdminLayout active="settings">
        <Head :title="t('app.admin.configuration')" />
        <PageHeader :title="t('app.admin.configuration')" :subtitle="t('app.admin.settings_subtitle')" />

        <p v-if="!canUpdate" class="mt-6 rounded-card bg-warning-50 px-4 py-3 text-sm font-medium text-warning-700 ring-1 ring-warning-600/20">
            {{ t('app.admin.settings_read_only') }}
        </p>

        <div class="mt-8 flex flex-wrap gap-2" role="tablist" :aria-label="t('app.admin.configuration')">
            <button v-for="group in groups" :key="group.key" type="button" role="tab"
                :aria-selected="activeGroup === group.key"
                :class="[
                    'min-h-11 rounded-control px-4 py-2 text-sm font-semibold transition',
                    activeGroup === group.key
                        ? 'bg-royal-800 text-white'
                        : 'bg-white text-navy-800 ring-1 ring-navy-100 hover:ring-gold-500',
                ]"
                @click="activeGroup = group.key">
                {{ groupLabel(group.key) }}
            </button>
        </div>

        <AppCard v-for="group in groups" v-show="activeGroup === group.key" :key="group.key" class="mt-6 max-w-3xl">
            <h2 class="font-display text-2xl font-semibold text-navy-900">{{ groupLabel(group.key) }}</h2>
            <p v-if="group.description" class="mt-1 text-sm text-navy-500">{{ group.description }}</p>

            <form class="mt-6 space-y-5" @submit.prevent="requestSave(group.key)">
                <template v-for="item in groupedSettings[group.key]" :key="item.key">
                    <label v-if="item.type === 'boolean'"
                        class="flex min-h-11 items-start gap-3 rounded-control border border-navy-100 bg-ivory-50 px-3 py-2.5">
                        <input v-model="form.settings[item.key]" type="checkbox" :disabled="!canUpdate"
                            class="mt-0.5 h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                        <span>
                            <span class="block text-sm font-semibold text-navy-900">{{ settingLabel(item) }}</span>
                            <span v-if="item.description" class="block text-xs text-navy-500">{{ item.description }}</span>
                        </span>
                    </label>

                    <FormField v-else :id="`setting-${item.key}`" :label="settingLabel(item)"
                        :error="errors[`settings.${item.key}`]" :hint="item.description || undefined">
                        <select v-if="selectOptions(item)" :id="`setting-${item.key}`"
                            v-model="form.settings[item.key]" :class="inputClass" :disabled="!canUpdate">
                            <option value="">{{ t('app.admin.select_placeholder') }}</option>
                            <option v-for="option in selectOptions(item)" :key="option.value" :value="option.value">
                                {{ option.label }}
                            </option>
                        </select>

                        <div v-else-if="item.type === 'image'" class="space-y-3">
                            <div v-if="imagePreview(item)" class="flex items-center gap-3">
                                <img :src="imagePreview(item)" :alt="t('app.admin.current_image')"
                                    class="h-16 w-16 rounded-control bg-ivory-100 object-contain ring-1 ring-navy-100" />
                                <span class="text-sm text-navy-500">{{ t('app.admin.current_image') }}</span>
                                <AppButton v-if="canUpdate" variant="ghost" size="sm" @click="removeImage(item)">
                                    <Trash2 class="h-4 w-4 text-danger-700" aria-hidden="true" />{{ t('app.admin.remove_image') }}
                                </AppButton>
                            </div>
                            <input :id="`setting-${item.key}`" type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/x-icon"
                                :disabled="!canUpdate" :aria-label="t('app.admin.upload_image')"
                                class="block w-full text-sm text-navy-700 file:mr-3 file:min-h-11 file:rounded-control file:border-0 file:bg-royal-800 file:px-4 file:py-2 file:font-semibold file:text-white"
                                @change="onFile(item, $event)" />
                        </div>

                        <input v-else-if="item.is_encrypted" :id="`setting-${item.key}`"
                            v-model="form.settings[item.key]" type="password" autocomplete="new-password"
                            :placeholder="t('app.admin.encrypted_placeholder')" :class="inputClass" :disabled="!canUpdate" />

                        <input v-else-if="item.key === 'pwa.theme_color' || item.key === 'pwa.background_color'"
                            :id="`setting-${item.key}`" v-model="form.settings[item.key]" type="color"
                            class="h-11 w-24 cursor-pointer rounded-control border border-navy-200 bg-white p-1" :disabled="!canUpdate" />

                        <textarea v-else-if="item.type === 'text' || item.type === 'json'"
                            :id="`setting-${item.key}`" v-model="form.settings[item.key]" rows="3"
                            :class="inputClass" :disabled="!canUpdate" />

                        <input v-else-if="item.type === 'integer' || item.type === 'decimal'"
                            :id="`setting-${item.key}`" v-model="form.settings[item.key]" type="number"
                            :step="item.type === 'decimal' ? 'any' : '1'" :class="inputClass" :disabled="!canUpdate" />

                        <input v-else :id="`setting-${item.key}`" v-model="form.settings[item.key]"
                            type="text" :class="inputClass" :disabled="!canUpdate" />
                    </FormField>
                </template>

                <AppButton v-if="canUpdate" type="submit" :loading="form.processing">
                    <Save class="h-4 w-4" aria-hidden="true" />{{ t('app.admin.save_group') }}
                </AppButton>
            </form>
        </AppCard>

        <ConfirmDialog :open="confirmOpen" :title="t('app.admin.confirm_sensitive_title')"
            :body="t('app.admin.confirm_sensitive_body')"
            :confirm-label="t('app.common.confirm')" :cancel-label="t('app.common.cancel')"
            :loading="form.processing"
            @confirm="saveGroup(pendingGroup)" @cancel="confirmOpen = false" />
    </AdminLayout>
</template>
