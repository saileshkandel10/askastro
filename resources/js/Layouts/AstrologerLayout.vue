<script setup>
import { computed } from 'vue';
import { Bell, CalendarClock, Coins, History, LayoutDashboard, MapPin, MonitorSmartphone, MoonStar, ShieldCheck, Star, UserRound, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import DashboardShell from '@/Components/DashboardShell.vue';
import { usePermissions } from '@/composables/permissions';

const props = defineProps({ active: { type: String, default: 'dashboard' } });
const { t } = useI18n();
const { can } = usePermissions();

const navItems = computed(() => {
    const items = [
        { href: '/astrologer/dashboard', label: t('app.nav.astrologer_dashboard'), icon: MoonStar, active: props.active === 'dashboard' },
        { href: '/astrologer/apply', label: t('app.astrologer.my_profile'), icon: UserRound, active: props.active === 'profile-edit' },
        { href: '/astrologer/availability', label: t('app.astrologer.availability'), icon: CalendarClock, active: props.active === 'availability' },
        { href: '/astrologer/pricing', label: t('app.astrologer.pricing'), icon: Coins, active: props.active === 'pricing' },
        { href: '/astrologer/earnings', label: t('app.finance.earnings'), icon: Wallet, active: props.active === 'earnings' },
        { href: '/astrologer/history', label: t('app.astrologer.consultation_history'), icon: History, active: props.active === 'history' },
        { href: '/astrologer/reviews', label: t('app.astrologer.reviews'), icon: Star, active: props.active === 'reviews' },
        { href: '/astrologer/notifications', label: t('app.astrologer.notifications'), icon: Bell, active: props.active === 'notifications' },
        { href: '/profile', label: t('app.nav.profile'), icon: UserRound, active: props.active === 'profile' },
        { href: '/profile/addresses', label: t('app.nav.addresses'), icon: MapPin, active: props.active === 'addresses' },
        { href: '/profile/devices', label: t('app.nav.devices'), icon: MonitorSmartphone, active: props.active === 'devices' },
        { href: '/dashboard', label: t('app.nav.dashboard'), icon: LayoutDashboard, active: false },
    ];
    if (can('dashboard.admin.view')) {
        items.push({ href: '/admin', label: t('app.nav.admin'), icon: ShieldCheck, active: false });
    }
    return items;
});
</script>

<template>
    <DashboardShell :title="t('app.astrologer.dashboard_title')" :nav-items="navItems">
        <slot />
    </DashboardShell>
</template>
