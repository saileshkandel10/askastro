<script setup>
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import SectionHeading from '@/Components/ui/SectionHeading.vue';
const props = defineProps({ preferences: Array, channels: Array, categories: Array, vapid_public_key: String, notifications: Array });
const { t } = useI18n();
const state = reactive(Object.fromEntries(props.preferences.map(p => [`${p.channel}:${p.category}`, p.enabled])));
const configured = Object.fromEntries(props.preferences.map(p => [p.channel, p.configured]));
function save() {
    router.put('/notifications/preferences', { preferences: props.preferences.map(p => ({ channel: p.channel, category: p.category, enabled: !!state[`${p.channel}:${p.category}`] })) });
}
function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(base64);
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}
async function enablePush() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !props.vapid_public_key) return;
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return;
    const reg = await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(props.vapid_public_key),
    });
    router.post('/notifications/push-subscribe', sub.toJSON());
}
async function disablePush() {
    if (!('serviceWorker' in navigator)) return;
    const reg = await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.getSubscription();
    if (!sub) return;
    router.post('/notifications/push-unsubscribe', { endpoint: sub.endpoint });
    await sub.unsubscribe();
}
</script>
<template>
    <AppLayout>
        <Head :title="t('app.phase10.notifications.title')" />
        <SectionHeading :title="t('app.phase10.notifications.preferences')" />
        <AppCard class="mt-8 overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th class="p-2 text-left">{{ t('app.phase10.notifications.category') }}</th>
                    <th v-for="ch in channels" :key="ch" class="p-2">{{ ch }}<span v-if="!configured[ch]" class="block text-xs font-normal text-amber-700">{{ t('app.phase10.notifications.not_configured') }}</span></th></tr></thead>
                <tbody>
                    <tr v-for="cat in categories" :key="cat" class="border-t border-navy-100">
                        <td class="p-2 font-medium">{{ cat }}</td>
                        <td v-for="ch in channels" :key="ch" class="p-2 text-center">
                            <input v-model="state[`${ch}:${cat}`]" type="checkbox" class="h-5 w-5" />
                        </td>
                    </tr>
                </tbody>
            </table>
            <div class="mt-5 flex gap-3">
                <AppButton @click="save">{{ t('app.phase10.admin.save') }}</AppButton>
                <AppButton v-if="vapid_public_key" variant="secondary" @click="enablePush">{{ t('app.phase10.notifications.push_subscribe') }}</AppButton>
                <AppButton v-if="vapid_public_key" variant="ghost" @click="disablePush">{{ t('app.phase11.push.unsubscribe') }}</AppButton>
            </div>
        </AppCard>
        <div class="mt-8 space-y-3">
            <AppCard v-for="n in notifications" :key="n.id" :class="n.read_at ? 'opacity-70' : ''">
                <p class="font-semibold">{{ n.data?.subject || n.data?.key }}</p>
                <p class="text-sm text-navy-600">{{ n.data?.body }}</p>
                <button v-if="!n.read_at" class="mt-2 text-sm text-royal-800 underline" @click="router.post(`/notifications/${n.id}/read`)">{{ t('app.phase11.push.mark_read') }}</button>
            </AppCard>
        </div>
    </AppLayout>
</template>
