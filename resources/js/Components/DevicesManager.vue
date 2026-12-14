<script setup>
import { ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { MonitorSmartphone } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    devices: { type: Array, default: () => [] },
    baseUrl: { type: String, default: '/profile' },
});
const { t, locale } = useI18n();
const revokeTarget = ref(null);
const busy = ref(false);
const logoutOpen = ref(false);
const logoutDialog = ref(null);
const logoutForm = useForm({ password: '' });

watch(logoutOpen, (open) => {
    if (open && logoutDialog.value && !logoutDialog.value.open) logoutDialog.value.showModal();
    if (!open && logoutDialog.value?.open) logoutDialog.value.close();
});

function confirmRevoke() {
    busy.value = true;
    router.delete(`${props.baseUrl}/devices/${revokeTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => { busy.value = false; revokeTarget.value = null; },
    });
}
function logoutOthers() {
    logoutForm.post(`${props.baseUrl}/devices/logout-others`, {
        preserveScroll: true,
        onSuccess: () => { logoutOpen.value = false; },
        onFinish: () => logoutForm.reset('password'),
    });
}
</script>

<template>
    <div>
        <EmptyState v-if="!devices.length" :icon="MonitorSmartphone" :title="t('auth.devices.empty')" />
        <ul v-else class="divide-y divide-navy-100">
            <li v-for="device in devices" :key="device.id" class="flex items-center justify-between gap-3 py-3">
                <div class="flex items-center gap-3">
                    <MonitorSmartphone class="h-5 w-5 shrink-0 text-royal-800" aria-hidden="true" />
                    <div>
                        <p class="text-sm font-semibold text-navy-900">
                            {{ device.device_name || t('auth.devices.unknown_device') }}
                            <AppBadge v-if="device.is_current" tone="gold" class="ml-2">{{ t('auth.devices.current') }}</AppBadge>
                            <AppBadge tone="neutral" class="ml-1">
                                {{ device.is_api_token ? t('auth.devices.api_token') : t('auth.devices.web_session') }}
                            </AppBadge>
                        </p>
                        <p class="text-xs text-navy-500">
                            <span v-if="device.platform">{{ t('auth.devices.platform') }}: {{ device.platform }} · </span>
                            <span v-if="device.browser">{{ t('auth.devices.browser') }}: {{ device.browser }} · </span>
                            {{ device.ip_address }} · {{ t('auth.devices.last_seen') }}:
                            {{ formatDateTime(device.last_seen_at, locale) }}
                        </p>
                    </div>
                </div>
                <AppButton v-if="!device.is_current" variant="danger" size="sm" @click="revokeTarget = device">
                    {{ t('auth.devices.revoke') }}
                </AppButton>
            </li>
        </ul>

        <div v-if="devices.length > 1" class="mt-5 border-t border-navy-100 pt-5">
            <AppButton variant="secondary" @click="logoutOpen = true">{{ t('auth.devices.logout_others') }}</AppButton>
        </div>

        <ConfirmDialog :open="!!revokeTarget" danger :title="t('auth.devices.revoke_title')"
            :body="revokeTarget ? `${revokeTarget.device_name || t('auth.devices.unknown_device')}. ${t('auth.devices.revoke_body')}` : ''"
            :confirm-label="t('auth.devices.revoke')" :cancel-label="t('app.common.cancel')"
            :loading="busy" @confirm="confirmRevoke" @cancel="revokeTarget = null" />

        <dialog ref="logoutDialog"
            class="w-[calc(100%-2rem)] max-w-md rounded-card bg-white p-0 text-navy-900 shadow-raised backdrop:bg-navy-950/60"
            aria-labelledby="logout-others-title" @cancel.prevent="logoutOpen = false" @close="logoutOpen = false">
            <form class="p-6" @submit.prevent="logoutOthers">
                <h2 id="logout-others-title" class="font-display text-xl font-semibold">{{ t('auth.devices.logout_others_title') }}</h2>
                <p class="mt-1 text-sm text-navy-600">{{ t('auth.devices.confirm_password') }}</p>
                <FormField id="logout-password" class="mt-4" :label="t('auth.fields.password')" :error="logoutForm.errors.password">
                    <input id="logout-password" v-model="logoutForm.password" type="password"
                        autocomplete="current-password" :class="inputClass" required />
                </FormField>
                <div class="mt-6 flex flex-wrap justify-end gap-2">
                    <AppButton variant="outline" @click="logoutOpen = false">{{ t('app.common.cancel') }}</AppButton>
                    <AppButton type="submit" variant="danger" :loading="logoutForm.processing">
                        {{ t('auth.devices.logout_others') }}
                    </AppButton>
                </div>
            </form>
        </dialog>
    </div>
</template>
