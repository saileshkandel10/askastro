<script setup>
import PwaPrompts from '@/Components/PwaPrompts.vue';
import { computed } from 'vue';
import { Bot, CalendarDays, GraduationCap, Flame, Gift, Heart, HeartHandshake, LayoutDashboard, MapPin, MessageCircle, MonitorSmartphone, MoonStar, Package, Radio, ShieldCheck, ShoppingBag, Sparkles, SunMoon, UserRound, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import DashboardShell from '@/Components/DashboardShell.vue';
import { usePermissions } from '@/composables/permissions';

const props = defineProps({ active: { type: String, default: 'dashboard' } });
const { t } = useI18n();
const { can, hasRole } = usePermissions();

const navItems = computed(() => {
    const items = [
        { href: '/dashboard', label: t('app.nav.dashboard'), icon: LayoutDashboard, active: props.active === 'dashboard' },
        { href: '/astrologers', label: t('app.astrologer.browse_astrologers'), icon: Sparkles, active: props.active === 'astrologers' },
        { href: '/consultations', label: t('app.consultation.title'), icon: MessageCircle, active: props.active === 'consultations' },
        { href: '/wallet', label: t('app.finance.wallet'), icon: Wallet, active: props.active === 'wallet' },
        { href: '/favorites', label: t('app.astrologer.favorites_title'), icon: Heart, active: props.active === 'favorites' },
        { href: '/kundli', label: t('app.astrology.kundli'), icon: SunMoon, active: props.active === 'astrology' },
        { href: '/matchmaking', label: t('app.astrology.matchmaking_title'), icon: HeartHandshake, active: props.active === 'matchmaking' },
        { href: '/birth-profiles', label: t('app.astrology.birth_profiles'), icon: CalendarDays, active: props.active === 'birth-profiles' },
        { href: '/ai-astro', label: t('app.ai.nav'), icon: Bot, active: props.active === 'ai' },
        { href: '/live', label: t('app.nav.live'), icon: Radio, active: props.active === 'live' },
        { href: '/stories', label: t('app.stories.title'), icon: MoonStar, active: props.active === 'stories' },
        { href: '/gifts/history', label: t('app.nav.gift_history'), icon: Gift, active: props.active === 'gifts' },
        { href: '/e-puja', label: t('app.puja.nav'), icon: Flame, active: props.active === 'puja' },
        { href: '/e-puja/bookings', label: t('app.puja.my_bookings'), icon: CalendarDays, active: props.active === 'puja-bookings' },
        { href: '/e-puja/provider/apply', label: t('app.puja.become_provider'), icon: Flame, active: props.active === 'puja-apply' },
        { href: '/shop', label: t('app.shop.nav'), icon: ShoppingBag, active: props.active === 'shop' },
        { href: '/shop/orders', label: t('app.shop.my_orders'), icon: Package, active: props.active === 'shop-orders' },
        { href: '/shop/wishlist', label: t('app.shop.wishlist'), icon: Heart, active: props.active === 'shop-wishlist' },
        { href: '/shop/vendor/apply', label: t('app.shop.become_vendor'), icon: ShoppingBag, active: props.active === 'shop-vendor-apply' },
        { href: '/courses', label: t('app.courses.nav'), icon: GraduationCap, active: props.active === 'courses' },
        { href: '/courses/my-learning', label: t('app.courses.my_learning'), icon: GraduationCap, active: props.active === 'courses-my-learning' },
        { href: '/courses/instructor/apply', label: t('app.courses.become_instructor'), icon: GraduationCap, active: props.active === 'courses-instructor-apply' },
        { href: '/astrologer/apply', label: t('app.astrologer.become'), icon: MoonStar, active: props.active === 'apply' },
        { href: '/profile', label: t('app.nav.profile'), icon: UserRound, active: props.active === 'profile' },
        { href: '/profile/addresses', label: t('app.nav.addresses'), icon: MapPin, active: props.active === 'addresses' },
        { href: '/profile/devices', label: t('app.nav.devices'), icon: MonitorSmartphone, active: props.active === 'devices' },
    ];
    if (can('courses.instructor.operate')) {
        items.push({ href: '/courses/instructor', label: t('app.courses.instructor.dashboard'), icon: GraduationCap, active: props.active === 'courses-instructor' });
    }
    if (can('shop.vendor.operate')) {
        items.push({ href: '/shop/vendor', label: t('app.shop.vendor.dashboard'), icon: ShoppingBag, active: props.active === 'shop-vendor' });
    }
    if (can('puja.provider.operate')) {
        items.push({ href: '/e-puja/provider', label: t('app.puja.provider.dashboard'), icon: Flame, active: props.active === 'puja-provider' });
    }
    if (hasRole('astrologer')) {
        items.push({ href: '/astrologer/dashboard', label: t('app.nav.astrologer_dashboard'), icon: MoonStar, active: false });
    }
    if (can('dashboard.admin.view')) {
        items.push({ href: '/admin', label: t('app.nav.admin'), icon: ShieldCheck, active: false });
    }
    return items;
});
</script>

<template>
    <DashboardShell :title="t('app.dashboard.title')" :nav-items="navItems">
        <slot />
    </DashboardShell>
    <PwaPrompts />
</template>
