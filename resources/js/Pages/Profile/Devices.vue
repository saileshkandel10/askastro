<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import DevicesManager from '@/Components/DevicesManager.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';

const props = defineProps({
    layout: { type: String, default: 'customer' },
    devices: { type: Array, default: () => [] },
    profileBaseUrl: { type: String, default: '/profile' },
});
const { t } = useI18n();
const Layout = computed(() => ({ admin: AdminLayout, astrologer: AstrologerLayout }[props.layout] ?? CustomerLayout));
</script>

<template>
    <component :is="Layout" :active="layout === 'admin' ? 'profile' : 'devices'">
        <Head :title="t('auth.devices.title')" />
        <PageHeader :title="t('auth.devices.title')" :subtitle="t('auth.devices.subtitle')" />
        <AppCard class="mt-8 max-w-3xl">
            <DevicesManager :devices="devices" :base-url="profileBaseUrl" />
        </AppCard>
    </component>
</template>
