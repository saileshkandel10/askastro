<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AddressManager from '@/Components/AddressManager.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';

const props = defineProps({
    layout: { type: String, default: 'customer' },
    addresses: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    profileBaseUrl: { type: String, default: '/profile' },
});
const { t } = useI18n();
const Layout = computed(() => (props.layout === 'astrologer' ? AstrologerLayout : CustomerLayout));
</script>

<template>
    <component :is="Layout" active="addresses">
        <Head :title="t('app.nav.addresses')" />
        <PageHeader :title="t('app.profile.addresses')" :subtitle="t('app.profile.addresses_subtitle')" />
        <AppCard class="mt-8 max-w-3xl">
            <AddressManager :addresses="addresses" :countries="countries" :base-url="profileBaseUrl" />
        </AppCard>
    </component>
</template>
