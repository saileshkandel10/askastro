<script setup>
import PwaPrompts from '@/Components/PwaPrompts.vue';
import { computed } from 'vue';
import {
    Activity, BarChart3, BellRing, Bot, Coins, Flag, Flame, Gift, Globe, KeyRound, Languages, LayoutDashboard,
    MessageCircle, MoonStar, Package, Radio, Scale, ScrollText, Settings, ShieldCheck, ShoppingBag, Sparkles, SunMoon, UserCog, Users, Wallet, GraduationCap, FileText, Newspaper, Megaphone, TicketPercent, Crown, LifeBuoy,
} from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import DashboardShell from '@/Components/DashboardShell.vue';
import { usePermissions } from '@/composables/permissions';

const props = defineProps({
    active: { type: String, default: 'dashboard' },
});

const { t } = useI18n();
const { can } = usePermissions();

// Sidebar shows only sections the user is permitted to open; the routes
// themselves are independently permission-guarded server-side.
const sections = [
    { key: 'dashboard', href: '/admin', label: () => t('app.admin.overview'), icon: ShieldCheck, permission: 'dashboard.admin.view' },
    { key: 'users', href: '/admin/users', label: () => t('app.admin.users'), icon: Users, permission: 'users.view' },
    { key: 'roles', href: '/admin/roles', label: () => t('app.admin.total_roles'), icon: KeyRound, permission: 'roles.view' },
    { key: 'permissions', href: '/admin/permissions', label: () => t('app.admin.permissions'), icon: ScrollText, permission: 'permissions.view' },
    { key: 'countries', href: '/admin/countries', label: () => t('app.admin.countries'), icon: Globe, permission: 'countries.view' },
    { key: 'currencies', href: '/admin/currencies', label: () => t('app.admin.currencies'), icon: Coins, permission: 'currencies.view' },
    { key: 'locales', href: '/admin/locales', label: () => t('app.admin.languages'), icon: Languages, permission: 'locales.view' },
    { key: 'astrologers', href: '/admin/astrologers', label: () => t('app.astrologer.admin_astrologers'), icon: Sparkles, permission: 'astrologers.view' },
    { key: 'specializations', href: '/admin/specializations', label: () => t('app.astrologer.admin_specializations'), icon: Sparkles, permission: 'specializations.manage' },
    { key: 'pricing-rules', href: '/admin/pricing-rules', label: () => t('app.astrologer.admin_pricing'), icon: Wallet, permission: 'pricing.manage' },
    { key: 'finance', href: '/admin/finance', label: () => t('app.finance.admin_finance'), icon: Wallet, permission: 'finance.view' },
    { key: 'consultations', href: '/admin/consultations', label: () => t('app.consultation.admin_title'), icon: MessageCircle, anyPermission: ['consultations.view', 'consultations.manage'] },
    { key: 'consultation-disputes', href: '/admin/consultations/disputes', label: () => t('app.consultation.disputes_title'), icon: Scale, anyPermission: ['consultations.view', 'consultations.manage'] },
    { key: 'astrology', href: '/admin/astrology', label: () => t('app.astrology.title'), icon: SunMoon, permission: 'astrology.admin.view' },
    { key: 'horoscope', href: '/admin/horoscope', label: () => t('app.astrology.horoscope_title'), icon: Sparkles, permission: 'horoscope.view' },
    { key: 'ai', href: '/admin/ai', label: () => t('app.ai.admin.title'), icon: Bot, permission: 'ai.admin.view' },
    { key: 'live', href: '/admin/live', label: () => t('app.live.admin_title'), icon: Radio, anyPermission: ['live.admin.view', 'live.moderate'] },
    { key: 'gifts', href: '/admin/gifts', label: () => t('app.gifts.admin_title'), icon: Gift, permission: 'gifts.admin.view' },
    { key: 'stories', href: '/admin/stories', label: () => t('app.stories.admin.title'), icon: MoonStar, permission: 'stories.admin.view' },
    { key: 'puja', href: '/admin/puja', label: () => t('app.puja.admin.title'), icon: Flame, permission: 'puja.bookings.view' },
    { key: 'puja-catalog', href: '/admin/puja/catalog', label: () => t('app.puja.admin.catalog'), icon: Flame, permission: 'puja.catalog.manage' },
    { key: 'puja-providers', href: '/admin/puja/providers', label: () => t('app.puja.admin.providers'), icon: Users, permission: 'puja.providers.view' },
    { key: 'shop', href: '/admin/shop', label: () => t('app.shop.admin.title'), icon: ShoppingBag, permission: 'shop.reports.view' },
    { key: 'shop-vendors', href: '/admin/shop/vendors', label: () => t('app.shop.admin.vendors'), icon: Users, permission: 'shop.vendors.view' },
    { key: 'shop-products', href: '/admin/shop/products', label: () => t('app.shop.admin.products'), icon: Package, permission: 'shop.catalog.manage' },
    { key: 'shop-orders', href: '/admin/shop/orders', label: () => t('app.shop.admin.orders'), icon: ShoppingBag, permission: 'shop.orders.view' },
    { key: 'courses', href: '/admin/courses', label: () => t('app.courses.admin.title'), icon: GraduationCap, permission: 'courses.reports.view' },
    { key: 'courses-instructors', href: '/admin/courses/instructors', label: () => t('app.courses.admin.instructors'), icon: Users, permission: 'courses.instructors.view' },
    { key: 'pages', href: '/admin/cms/pages', label: () => t('app.phase10.admin.pages'), icon: FileText, permission: 'cms.pages.view' },
    { key: 'blog', href: '/admin/blog', label: () => t('app.phase10.admin.blog'), icon: Newspaper, permission: 'blog.view' },
    { key: 'banners', href: '/admin/banners', label: () => t('app.phase10.admin.banners'), icon: Megaphone, permission: 'marketing.banners.manage' },
    { key: 'coupons', href: '/admin/marketing/coupons', label: () => t('app.phase10.admin.coupons'), icon: TicketPercent, permission: 'marketing.coupons.manage' },
    { key: 'referrals', href: '/admin/marketing/referrals', label: () => t('app.phase10.admin.referrals'), icon: Gift, permission: 'marketing.referrals.view' },
    { key: 'memberships', href: '/admin/marketing/memberships', label: () => t('app.phase10.admin.memberships'), icon: Crown, permission: 'marketing.memberships.manage' },
    { key: 'support', href: '/admin/support', label: () => t('app.phase10.admin.support'), icon: LifeBuoy, permission: 'support.tickets.view' },
    { key: 'analytics', href: '/admin/analytics', label: () => t('app.phase10.admin.analytics'), icon: BarChart3, permission: 'analytics.view' },
    { key: 'deliveries', href: '/admin/notifications/deliveries', label: () => t('app.phase10.admin.deliveries'), icon: BellRing, permission: 'notifications.deliveries.view' },
    { key: 'reports-phase6', href: '/admin/reports/phase6', label: () => t('app.reports6.title'), icon: BarChart3, anyPermission: ['ai.admin.view', 'live.admin.view', 'stories.admin.view'] },
    { key: 'settings', href: '/admin/settings', label: () => t('app.admin.configuration'), icon: Settings, permission: 'settings.view' },
    { key: 'feature-flags', href: '/admin/feature-flags', label: () => t('app.admin.feature_flags'), icon: Flag, permission: 'feature-flags.view' },
    { key: 'notification-templates', href: '/admin/notification-templates', label: () => t('app.admin.notification_templates'), icon: BellRing, permission: 'notification-templates.view' },
    { key: 'translations', href: '/admin/translations', label: () => t('app.admin.translations'), icon: Languages, permission: 'translations.view' },
    { key: 'audit-logs', href: '/admin/audit-logs', label: () => t('app.admin.audit_logs'), icon: Activity, permission: 'audit-logs.view' },
    { key: 'profile', href: '/admin/profile', label: () => t('app.admin.my_profile'), icon: UserCog, permission: 'profile.view' },
];

const navItems = computed(() => [
    ...sections
        .filter((section) => (section.anyPermission ? section.anyPermission.some((perm) => can(perm)) : can(section.permission)))
        .map((section) => ({
            href: section.href,
            label: section.label(),
            icon: section.icon,
            active: props.active === section.key,
        })),
    { href: '/dashboard', label: t('app.nav.dashboard'), icon: LayoutDashboard, active: false },
]);
</script>

<template>
    <DashboardShell :title="t('app.admin.dashboard_title')" :nav-items="navItems">
        <template #header-actions>
            <slot name="header-actions" />
        </template>
        <slot />
    </DashboardShell>
    <PwaPrompts />
</template>
