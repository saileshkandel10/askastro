<script setup>
import PwaPrompts from '@/Components/PwaPrompts.vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Bell, CalendarClock, Coins, History, LayoutDashboard, MapPin, MessageCircle, MonitorSmartphone, MoonStar, Radio, ShieldCheck, Star, UserRound, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import DashboardShell from '@/Components/DashboardShell.vue';
import { usePermissions } from '@/composables/permissions';

const props = defineProps({ active: { type: String, default: 'dashboard' } });
const { t } = useI18n();
const { can } = usePermissions();
const page = usePage();

// Live incoming-request badge: increments on the Echo user channel while
// the astrologer is elsewhere in their dashboard; cleared on the
// consultations page itself (which lists the requests). Without Reverb
// there is no badge — the consultations page polls instead.
const incomingBadge = ref(0);
let channel = null;
const onIncoming = () => {
    if (props.active !== 'consultations') incomingBadge.value += 1;
};
watch(() => props.active, (active) => {
    if (active === 'consultations') incomingBadge.value = 0;
});
onMounted(() => {
    const userId = page.props.auth?.user?.id;
    if (window.Echo && userId) {
        channel = window.Echo.private(`App.Models.User.${userId}`);
        channel.listen('.consultation.incoming-request', onIncoming);
    }
});
onBeforeUnmount(() => {
    channel?.stopListening('.consultation.incoming-request', onIncoming);
});

const navItems = computed(() => {
    const items = [
        { href: '/astrologer/dashboard', label: t('app.nav.astrologer_dashboard'), icon: MoonStar, active: props.active === 'dashboard' },
        {
            href: '/astrologer/consultations',
            label: t('app.consultation.title'),
            icon: MessageCircle,
            active: props.active === 'consultations',
            badge: incomingBadge.value || undefined,
        },
        { href: '/astrologer/apply', label: t('app.astrologer.my_profile'), icon: UserRound, active: props.active === 'profile-edit' },
        { href: '/astrologer/availability', label: t('app.astrologer.availability'), icon: CalendarClock, active: props.active === 'availability' },
        { href: '/astrologer/pricing', label: t('app.astrologer.pricing'), icon: Coins, active: props.active === 'pricing' },
        { href: '/astrologer/earnings', label: t('app.finance.earnings'), icon: Wallet, active: props.active === 'earnings' },
        { href: '/astrologer/history', label: t('app.astrologer.consultation_history'), icon: History, active: props.active === 'history' },
        { href: '/astrologer/reviews', label: t('app.astrologer.reviews'), icon: Star, active: props.active === 'reviews' },
        { href: '/live/manage', label: t('app.live.my_sessions'), icon: Radio, active: props.active === 'live' },
        { href: '/astrologer/stories', label: t('app.stories.my_title'), icon: MoonStar, active: props.active === 'stories' },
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
    <PwaPrompts />
</template>
