<script setup>
import { computed } from 'vue';
import {
    Activity, BellRing, Coins, Flag, Globe, KeyRound, Languages, LayoutDashboard,
    MessageCircle, Scale, ScrollText, Settings, ShieldCheck, Sparkles, SunMoon, UserCog, Users, Wallet,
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
</template>
