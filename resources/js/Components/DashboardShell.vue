<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Home, LogOut, Menu, X } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue';
import FlashMessages from '@/Components/ui/FlashMessages.vue';
import BrandMark from '@/Components/ui/BrandMark.vue';
import { syncLocale } from '@/i18n';

/**
 * Shared dashboard chrome: navy sidebar (desktop) / top bar + drawer
 * (mobile), header with language + account. Nav items are passed in by
 * each role layout and must only contain real, permitted routes.
 */
const props = defineProps({
    title: { type: String, required: true },
    navItems: { type: Array, required: true }, // [{ href, label, icon, active, badge? }]
});

const page = usePage();
const { t } = useI18n();
const drawerOpen = ref(false);
const user = computed(() => page.props.auth?.user ?? null);
const platformName = computed(() => page.props.platformSettings?.name || page.props.platform?.['platform.name'] || t('app.name'));
const logoUrl = computed(() => page.props.platformSettings?.logo_url ?? null);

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
    <div class="flex min-h-screen bg-ivory-100 text-navy-900">
        <!-- Sidebar (desktop) -->
        <aside class="astro-hero sticky top-0 hidden h-screen w-72 shrink-0 flex-col text-white lg:flex">
            <div class="px-5 py-5">
                <Link href="/" :aria-label="t('app.nav.home')"><BrandMark :name="platformName" :logo-url="logoUrl" /></Link>
                <p class="mt-3 text-xs font-bold uppercase tracking-[0.18em] text-gold-300">{{ title }}</p>
            </div>
            <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-2" :aria-label="title">
                <Link
                    v-for="item in navItems"
                    :key="item.href"
                    :href="item.href"
                    :aria-current="item.active ? 'page' : undefined"
                    :class="[
                        'flex min-h-11 items-center gap-3 rounded-control px-3 py-2.5 text-sm font-medium',
                        item.active ? 'bg-gold-500 text-navy-950' : 'text-navy-100 hover:bg-white/10 hover:text-white',
                    ]"
                >
                    <component :is="item.icon" class="h-5 w-5 shrink-0" aria-hidden="true" />
                    {{ item.label }}
                    <span
                        v-if="item.badge"
                        class="ml-auto inline-flex min-h-6 min-w-6 items-center justify-center rounded-full bg-danger-600 px-1.5 text-xs font-bold text-white"
                    >{{ item.badge }}</span>
                </Link>
            </nav>
            <div class="space-y-1 border-t border-white/10 px-3 py-4">
                <Link href="/" class="flex min-h-11 items-center gap-3 rounded-control px-3 py-2.5 text-sm text-navy-100 hover:bg-white/10">
                    <Home class="h-5 w-5" aria-hidden="true" />{{ t('app.nav.home') }}
                </Link>
                <button type="button" class="flex min-h-11 w-full items-center gap-3 rounded-control px-3 py-2.5 text-left text-sm text-navy-100 hover:bg-white/10" @click="logout">
                    <LogOut class="h-5 w-5" aria-hidden="true" />{{ t('app.nav.logout') }}
                </button>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <!-- Header -->
            <header class="sticky top-0 z-40 border-b border-ivory-200 bg-ivory-50/95 backdrop-blur">
                <div class="flex items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <div class="flex items-center gap-3 lg:hidden">
                        <button
                            type="button"
                            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-navy-900 hover:bg-ivory-200"
                            :aria-expanded="drawerOpen"
                            :aria-label="t('app.nav.menu')"
                            @click="drawerOpen = !drawerOpen"
                        >
                            <X v-if="drawerOpen" class="h-5 w-5" aria-hidden="true" />
                            <Menu v-else class="h-5 w-5" aria-hidden="true" />
                        </button>
                        <BrandMark :name="platformName" :logo-url="logoUrl" :dark="false" />
                    </div>
                    <p class="hidden font-display text-lg font-semibold text-navy-900 lg:block">{{ title }}</p>
                    <div class="flex items-center gap-3">
                        <slot name="header-actions" />
                        <LanguageSwitcher />
                        <div v-if="user" class="hidden text-right sm:block">
                            <p class="text-sm font-semibold leading-tight text-navy-900">{{ user.name }}</p>
                            <p class="text-xs leading-tight text-navy-500">{{ user.email }}</p>
                        </div>
                    </div>
                </div>
                <!-- Mobile drawer -->
                <nav v-if="drawerOpen" class="astro-hero space-y-1 px-3 pb-4 pt-2 text-white lg:hidden" :aria-label="title">
                    <Link
                        v-for="item in navItems"
                        :key="item.href"
                        :href="item.href"
                        :aria-current="item.active ? 'page' : undefined"
                        :class="[
                            'flex min-h-11 items-center gap-3 rounded-control px-3 py-2.5 text-sm font-medium',
                            item.active ? 'bg-gold-500 text-navy-950' : 'text-navy-100 hover:bg-white/10',
                        ]"
                    >
                        <component :is="item.icon" class="h-5 w-5" aria-hidden="true" />{{ item.label }}
                        <span
                        v-if="item.badge"
                            class="ml-auto inline-flex min-h-6 min-w-6 items-center justify-center rounded-full bg-danger-600 px-1.5 text-xs font-bold text-white"
                    >{{ item.badge }}</span>
                    </Link>
                    <Link href="/" class="flex min-h-11 items-center gap-3 rounded-control px-3 py-2.5 text-sm text-navy-100 hover:bg-white/10">
                        <Home class="h-5 w-5" aria-hidden="true" />{{ t('app.nav.home') }}
                    </Link>
                    <button type="button" class="flex min-h-11 w-full items-center gap-3 rounded-control px-3 py-2.5 text-left text-sm text-navy-100 hover:bg-white/10" @click="logout">
                        <LogOut class="h-5 w-5" aria-hidden="true" />{{ t('app.nav.logout') }}
                    </button>
                </nav>
            </header>

            <FlashMessages />

            <main id="main" class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
                <slot />
            </main>
        </div>
    </div>
</template>
