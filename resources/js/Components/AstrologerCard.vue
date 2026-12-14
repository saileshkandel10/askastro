<script setup>
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { BadgeCheck, Heart, Star } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';

const props = defineProps({ astrologer: { type: Object, required: true } });
const { t } = useI18n();
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const chatRate = computed(() => props.astrologer.rates?.chat);

function toggleFavorite() {
    router.post(`/astrologers/${props.astrologer.slug}/favorite`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppCard class="flex h-full flex-col">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 class="flex items-center gap-1.5 font-display text-xl font-semibold text-navy-900">
                    <Link :href="`/astrologers/${astrologer.slug}`" class="hover:text-royal-800">{{ astrologer.display_name }}</Link>
                    <BadgeCheck v-if="astrologer.verified" class="h-5 w-5 text-gold-600" :aria-label="t('app.astrologer.verified')" />
                </h3>
                <p v-if="astrologer.headline" class="mt-1 text-sm text-navy-600">{{ astrologer.headline }}</p>
            </div>
            <AppBadge :tone="astrologer.online_status">{{ t(`app.astrologer.${astrologer.online_status}`) }}</AppBadge>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-navy-700">
            <span v-if="astrologer.rating_count" class="inline-flex items-center gap-1 font-semibold">
                <Star class="h-4 w-4 fill-gold-500 text-gold-500" aria-hidden="true" />
                {{ astrologer.rating_average.toFixed(1) }} ({{ astrologer.rating_count }})
            </span>
            <span>{{ t('app.astrologer.years_experience', { years: astrologer.experience_years }) }}</span>
            <span v-if="astrologer.country">{{ astrologer.country.name }}</span>
        </div>

        <div class="mt-3 flex flex-wrap gap-1.5">
            <AppBadge v-for="spec in astrologer.specializations" :key="spec.slug" tone="royal">{{ spec.name }}</AppBadge>
        </div>
        <p v-if="astrologer.languages.length" class="mt-2 text-sm text-navy-500">
            {{ astrologer.languages.map((l) => l.name).join(' · ') }}
        </p>

        <div class="mt-auto flex items-end justify-between gap-3 pt-5">
            <p v-if="chatRate" class="text-sm text-navy-600">
                {{ t('app.astrologer.chat') }}
                <span class="block text-lg font-bold text-navy-900">
                    {{ chatRate.currency }} {{ (chatRate.rate_paisa / 100).toFixed(0) }}<span class="text-sm font-medium text-navy-500">{{ t('app.astrologer.per_minute') }}</span>
                </span>
            </p>
            <div class="flex items-center gap-2">
                <button
                    v-if="user"
                    type="button"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control ring-1 ring-navy-100 hover:ring-gold-500"
                    :aria-label="astrologer.is_favorite ? t('app.astrologer.unfavorite') : t('app.astrologer.favorite')"
                    :aria-pressed="astrologer.is_favorite"
                    @click="toggleFavorite"
                >
                    <Heart :class="['h-5 w-5', astrologer.is_favorite ? 'fill-danger-600 text-danger-600' : 'text-navy-500']" aria-hidden="true" />
                </button>
                <Link
                    :href="`/astrologers/${astrologer.slug}`"
                    class="inline-flex min-h-11 items-center rounded-control bg-gold-500 px-4 py-2 text-sm font-semibold text-navy-950 shadow-gold hover:bg-gold-400"
                >
                    {{ t('app.astrologer.view_profile') }}
                </Link>
            </div>
        </div>
    </AppCard>
</template>
