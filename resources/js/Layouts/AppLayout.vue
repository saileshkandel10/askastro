<script setup>
import PwaPrompts from '@/Components/PwaPrompts.vue';
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LayoutDashboard, LogIn, LogOut, Menu, MoonStar, ShieldCheck, UserPlus, X } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue';
import BrandMark from '@/Components/ui/BrandMark.vue';
import FlashMessages from '@/Components/ui/FlashMessages.vue';
import { usePermissions } from '@/composables/permissions';
import { syncLocale } from '@/i18n';

const page = usePage();
const { t } = useI18n();
const menuOpen = ref(false);

const user = computed(() => page.props.auth?.user ?? null);
const roles = computed(() => user.value?.roles ?? []);
const { can } = usePermissions();
const isAdmin = computed(() => can('dashboard.admin.view'));
const isAstrologer = computed(() => roles.value.includes('astrologer'));
const platformName = computed(() => page.props.platformSettings?.name || page.props.platform?.['platform.name'] || t('app.name'));
const logoUrl = computed(() => page.props.platformSettings?.logo_url ?? null);
const registrationEnabled = computed(() => page.props.platformSettings?.registration_enabled ?? true);
const contact = computed(() => page.props.platformSettings?.contact ?? {});
const socialLinks = computed(() => Object.entries(page.props.platformSettings?.social ?? {}));
const announcement = computed(() => page.props.announcement ?? null);

watch(
    () => [page.props.locale, page.props.translations],
    ([locale, translations]) => {
        if (locale) syncLocale(locale, translations);
    },
);

function logout() {
    router.post('/logout');
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-ivory-100 text-navy-900">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-control focus:bg-gold-500 focus:px-4 focus:py-2 focus:font-semibold focus:text-navy-950">
            {{ t('app.nav.home') }}
        </a>
        <div v-if="announcement" class="bg-gold-500 px-4 py-2 text-center text-sm font-medium text-navy-950">
            <span>{{ announcement.title }}<template v-if="announcement.body"> — {{ announcement.body }}</template></span>
            <Link v-if="announcement.cta_url" :href="announcement.cta_url" class="ml-3 font-bold underline">{{ announcement.cta_label || announcement.title }}</Link>
        </div>
        <header class="astro-hero sticky top-0 z-40 text-white shadow-raised">
            <div class="mx-auto flex w-full max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <Link href="/" :aria-label="t('app.nav.home')">
                    <BrandMark :name="platformName" :logo-url="logoUrl" />
                </Link>

                <nav class="hidden items-center gap-5 lg:flex" :aria-label="t('app.nav.menu')">
                    <Link href="/" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.nav.home') }}</Link>
                    <Link href="/astrologers" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.astrologer.nav_astrologers') }}</Link>
                    <Link href="/ai-astro" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.ai.nav') }}</Link>
                    <Link href="/live" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.nav.live') }}</Link>
                    <Link href="/stories" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.stories.title') }}</Link>
                    <Link href="/e-puja" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.puja.nav') }}</Link>
                    <Link href="/shop" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.shop.nav') }}</Link>
                    <Link href="/courses" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.courses.nav') }}</Link>
                    <Link href="/blog" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.phase10.nav_blog') }}</Link>
                    <Link href="/membership" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.phase10.nav_membership') }}</Link>
                    <Link href="/astrologer/apply" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.astrologer.become') }}</Link>
                    <template v-if="user">
                        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-medium text-navy-100 hover:text-gold-300">
                            <LayoutDashboard class="h-4 w-4" aria-hidden="true" />{{ t('app.nav.dashboard') }}
                        </Link>
                        <Link v-if="isAstrologer" href="/astrologer/dashboard" class="inline-flex items-center gap-1.5 text-sm font-medium text-navy-100 hover:text-gold-300">
                            <MoonStar class="h-4 w-4" aria-hidden="true" />{{ t('app.nav.astrologer_dashboard') }}
                        </Link>
                        <Link href="/profile" class="text-sm font-medium text-navy-100 hover:text-gold-300">{{ t('app.nav.profile') }}</Link>
                        <Link v-if="isAdmin" href="/admin" class="inline-flex items-center gap-1.5 text-sm font-medium text-navy-100 hover:text-gold-300">
                            <ShieldCheck class="h-4 w-4" aria-hidden="true" />{{ t('app.nav.admin') }}
                        </Link>
                        <button type="button" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-navy-100 hover:text-gold-300" @click="logout">
                            <LogOut class="h-4 w-4" aria-hidden="true" />{{ t('app.nav.logout') }}
                        </button>
                    </template>
                    <template v-else>
                        <Link href="/login" class="inline-flex items-center gap-1.5 text-sm font-medium text-navy-100 hover:text-gold-300">
                            <LogIn class="h-4 w-4" aria-hidden="true" />{{ t('app.nav.login') }}
                        </Link>
                        <Link v-if="registrationEnabled" href="/register" class="inline-flex min-h-11 items-center gap-1.5 rounded-control bg-gold-500 px-4 py-2 text-sm font-semibold text-navy-950 shadow-gold hover:bg-gold-400">
                            <UserPlus class="h-4 w-4" aria-hidden="true" />{{ t('app.nav.register') }}
                        </Link>
                    </template>
                    <LanguageSwitcher />
                </nav>

                <button
                    type="button"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control hover:bg-white/10 lg:hidden"
                    :aria-expanded="menuOpen"
                    :aria-label="t('app.nav.menu')"
                    @click="menuOpen = !menuOpen"
                >
                    <X v-if="menuOpen" class="h-5 w-5" aria-hidden="true" />
                    <Menu v-else class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <nav v-if="menuOpen" class="space-y-1 border-t border-white/10 px-4 pb-4 pt-2 lg:hidden" :aria-label="t('app.nav.menu')">
                <Link href="/" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.home') }}</Link>
                <Link href="/astrologers" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.astrologer.nav_astrologers') }}</Link>
                <Link href="/ai-astro" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.ai.nav') }}</Link>
                <Link href="/live" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.live') }}</Link>
                <Link href="/stories" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.stories.title') }}</Link>
                <Link href="/e-puja" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.puja.nav') }}</Link>
                <Link href="/shop" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.shop.nav') }}</Link>
                <Link href="/shop/cart" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.shop.cart') }}</Link>
                <Link href="/courses" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.courses.nav') }}</Link>
                <Link href="/courses/my-learning" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.courses.my_learning') }}</Link>
                <Link href="/blog" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.phase10.nav_blog') }}</Link>
                <Link href="/membership" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.phase10.nav_membership') }}</Link>
                <Link href="/support" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.phase10.nav_support') }}</Link>
                <Link href="/referrals" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.phase10.nav_referrals') }}</Link>
                <Link href="/notifications" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.phase10.nav_notifications') }}</Link>
                <Link href="/astrologer/apply" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.astrologer.become') }}</Link>
                <template v-if="user">
                    <Link href="/dashboard" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.dashboard') }}</Link>
                    <Link v-if="isAstrologer" href="/astrologer/dashboard" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.astrologer_dashboard') }}</Link>
                    <Link href="/profile" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.profile') }}</Link>
                    <Link href="/profile/addresses" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.addresses') }}</Link>
                    <Link href="/profile/devices" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.devices') }}</Link>
                    <Link v-if="isAdmin" href="/admin" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.admin') }}</Link>
                    <button type="button" class="block w-full rounded-control px-3 py-2.5 text-left text-sm hover:bg-white/10" @click="logout">{{ t('app.nav.logout') }}</button>
                </template>
                <template v-else>
                    <Link href="/login" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.login') }}</Link>
                    <Link v-if="registrationEnabled" href="/register" class="block rounded-control px-3 py-2.5 text-sm hover:bg-white/10">{{ t('app.nav.register') }}</Link>
                </template>
                <div class="px-3 pt-2"><LanguageSwitcher /></div>
            </nav>
        </header>

        <FlashMessages />

        <main id="main" class="mx-auto w-full max-w-7xl flex-1 px-4 py-8 sm:px-6 sm:py-12">
            <slot />
        </main>

        <footer class="astro-hero text-navy-100">
            <div class="mx-auto flex w-full max-w-7xl flex-col items-center gap-3 px-4 py-8 text-center sm:px-6">
                <BrandMark :name="platformName" :logo-url="logoUrl" />
                <div class="gold-rule w-32" aria-hidden="true" />
                <div v-if="contact.email || contact.phone || contact.address" class="text-sm">
                    <p class="font-semibold">{{ t('app.footer.contact') }}</p>
                    <p v-if="contact.address">{{ contact.address }}</p>
                    <p v-if="contact.email"><a :href="`mailto:${contact.email}`" class="hover:text-gold-300">{{ contact.email }}</a></p>
                    <p v-if="contact.phone"><a :href="`tel:${contact.phone}`" class="hover:text-gold-300">{{ contact.phone }}</a></p>
                </div>
                <nav v-if="socialLinks.length" class="flex flex-wrap justify-center gap-4 text-sm" :aria-label="t('app.footer.follow_us')">
                    <a v-for="[network, url] in socialLinks" :key="network" :href="url" target="_blank" rel="noopener noreferrer"
                        class="capitalize hover:text-gold-300">{{ network }}</a>
                </nav>
                <nav class="flex flex-wrap justify-center gap-4 text-sm" aria-label="Footer">
                    <Link href="/about" class="hover:text-gold-300">{{ t('app.phase10.nav_about') }}</Link>
                    <Link href="/contact" class="hover:text-gold-300">{{ t('app.phase10.nav_contact') }}</Link>
                    <Link href="/faq" class="hover:text-gold-300">{{ t('app.phase10.nav_faq') }}</Link>
                    <Link href="/blog" class="hover:text-gold-300">{{ t('app.phase10.nav_blog') }}</Link>
                    <Link href="/terms" class="hover:text-gold-300">Terms</Link>
                    <Link href="/privacy" class="hover:text-gold-300">Privacy</Link>
                    <Link href="/refund-policy" class="hover:text-gold-300">Refunds</Link>
                    <Link href="/disclaimer" class="hover:text-gold-300">Disclaimer</Link>
                </nav>
                <p class="text-sm">{{ t('app.footer.rights') }}</p>
                <p class="text-xs text-navy-300">{{ t('app.tagline') }}</p>
            </div>
        </footer>
    </div>
    <PwaPrompts />
</template>
