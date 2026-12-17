<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    BookOpen,
    Bot,
    CalendarCheck,
    Flame,
    Languages,
    MessageCircle,
    MoonStar,
    ReceiptText,
    ShoppingBag,
    Sparkles,
    Video,
    Wallet,
} from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import SectionHeading from '@/Components/ui/SectionHeading.vue';
import StoryRail from '@/Components/Stories/StoryRail.vue';

const props = defineProps({ homepage: { type: Object, default: () => ({ hero_banners: [], sections: [] }) } });
const { t } = useI18n();
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const registrationEnabled = computed(() => page.props.platformSettings?.registration_enabled ?? true);

const features = [
    { key: 'consultations', icon: MessageCircle },
    { key: 'ai', icon: Bot },
    { key: 'live', icon: Video },
    { key: 'epuja', icon: Flame },
    { key: 'shop', icon: ShoppingBag },
    { key: 'courses', icon: BookOpen },
];
const steps = [
    { key: 'choose', icon: CalendarCheck },
    { key: 'recharge', icon: Wallet },
    { key: 'consult', icon: Sparkles },
];
const trust = [
    { key: 'verified', icon: BadgeCheck },
    { key: 'transparent', icon: ReceiptText },
    { key: 'languages', icon: Languages },
];
</script>

<template>
    <AppLayout>
        <Head :title="t('app.nav.home')" />

        <!-- Premium hero -->
        <section class="astro-hero animate-fade-up overflow-hidden rounded-card px-6 py-14 text-center text-white shadow-raised sm:px-12 sm:py-20">
            <MoonStar class="mx-auto h-14 w-14 text-gold-400" aria-hidden="true" />
            <p class="mt-5 text-xs font-bold uppercase tracking-[0.25em] text-gold-300">{{ t('app.home.eyebrow') }}</p>
            <h1 class="mx-auto mt-4 max-w-3xl font-display text-4xl font-semibold leading-tight sm:text-5xl">
                {{ t('app.home.hero_title') }}
            </h1>
            <div class="gold-rule mx-auto mt-6 w-32" aria-hidden="true" />
            <p class="mx-auto mt-6 max-w-2xl text-navy-100">{{ t('app.home.hero_subtitle') }}</p>
            <div class="mt-9 flex flex-wrap justify-center gap-3">
                <template v-if="!user">
                    <AppButton v-if="registrationEnabled" href="/register" size="lg">{{ t('app.home.cta_register') }}</AppButton>
                    <AppButton href="/login" variant="outline-light" size="lg">{{ t('app.home.cta_login') }}</AppButton>
                </template>
                <AppButton v-else href="/dashboard" size="lg">{{ t('app.home.cta_dashboard') }}</AppButton>
            </div>
            <p class="mx-auto mt-8 max-w-2xl text-sm text-navy-300">{{ t('app.home.phase_note') }}</p>
        </section>

        <section v-for="banner in homepage.hero_banners" :key="banner.id" class="mt-10 overflow-hidden rounded-card bg-royal-800 px-6 py-10 text-center text-white">
            <img v-if="banner.image" :src="banner.image" alt="" class="mx-auto mb-5 max-h-64 w-full rounded-control object-cover" />
            <h2 class="font-display text-3xl font-semibold">{{ banner.title }}</h2>
            <p v-if="banner.body" class="mx-auto mt-3 max-w-2xl text-navy-100">{{ banner.body }}</p>
            <AppButton v-if="banner.cta_url" :href="banner.cta_url" class="mt-6">{{ banner.cta_label || banner.title }}</AppButton>
        </section>

        <StoryRail class="mt-10" />

        <!-- How it will work (information only until those phases ship) -->
        <section class="mt-16" aria-labelledby="how-heading">
            <SectionHeading
                align="center"
                :eyebrow="t('app.tagline')"
                :title="t('app.home.how_title')"
                :subtitle="t('app.home.how_subtitle')"
            />
            <ol class="mt-10 grid gap-5 md:grid-cols-3">
                <li v-for="(step, i) in steps" :key="step.key">
                    <AppCard class="h-full">
                        <div class="flex items-center justify-between">
                            <span class="rounded-full bg-royal-100 p-3 text-royal-800">
                                <component :is="step.icon" class="h-6 w-6" aria-hidden="true" />
                            </span>
                            <span class="font-display text-4xl font-semibold text-gold-300" aria-hidden="true">{{ i + 1 }}</span>
                        </div>
                        <h3 class="mt-4 font-display text-xl font-semibold text-navy-900">
                            {{ t(`app.home.steps.${step.key}.title`) }}
                        </h3>
                        <p class="mt-2 text-sm text-navy-600">{{ t(`app.home.steps.${step.key}.body`) }}</p>
                    </AppCard>
                </li>
            </ol>
        </section>

        <!-- Services overview -->
        <section class="mt-16" aria-labelledby="features-heading">
            <SectionHeading align="center" :title="t('app.home.features_title')" />
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="feature in features" :key="feature.key" tone="ivory" class="h-full">
                    <span class="inline-flex rounded-full bg-gold-100 p-3 text-gold-700">
                        <component :is="feature.icon" class="h-6 w-6" aria-hidden="true" />
                    </span>
                    <h3 class="mt-4 font-display text-xl font-semibold text-navy-900">
                        {{ t(`app.home.features.${feature.key}.title`) }}
                    </h3>
                    <p class="mt-2 text-sm text-navy-600">{{ t(`app.home.features.${feature.key}.body`) }}</p>
                </AppCard>
            </div>
        </section>

        <section v-for="section in homepage.sections" :key="section.id" class="mt-16 text-center">
            <SectionHeading align="center" :title="section.title" :subtitle="section.body" />
            <AppButton v-if="section.cta_url" :href="section.cta_url" class="mt-6">{{ section.cta_label || section.title }}</AppButton>
        </section>

        <!-- Trust principles -->
        <section class="astro-hero mt-16 rounded-card px-6 py-12 text-white shadow-raised sm:px-12" aria-labelledby="trust-heading">
            <SectionHeading align="center" tone="dark" :title="t('app.home.trust_title')" />
            <div class="mt-10 grid gap-8 md:grid-cols-3">
                <div v-for="item in trust" :key="item.key" class="text-center">
                    <component :is="item.icon" class="mx-auto h-8 w-8 text-gold-400" aria-hidden="true" />
                    <h3 class="mt-3 font-display text-lg font-semibold">{{ t(`app.home.trust.${item.key}.title`) }}</h3>
                    <p class="mx-auto mt-2 max-w-xs text-sm text-navy-100">{{ t(`app.home.trust.${item.key}.body`) }}</p>
                </div>
            </div>
            <div v-if="!user" class="mt-10 text-center">
                <AppButton v-if="registrationEnabled" href="/register" size="lg">{{ t('app.home.cta_register') }}</AppButton>
            </div>
        </section>
    </AppLayout>
</template>
