<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { BadgeCheck, CalendarClock, Heart, Star } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import Pagination from '@/Components/ui/Pagination.vue';

const props = defineProps({
    astrologer: { type: Object, required: true },
    next_slots: { type: Array, default: () => [] },
    viewer_timezone: { type: String, default: 'Asia/Kathmandu' },
    reviews: { type: Array, default: () => [] },
    reviews_pagination: { type: Object, required: true },
});
const { t } = useI18n();
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

function toggleFavorite() {
    router.post(`/astrologers/${props.astrologer.slug}/favorite`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="astrologer.display_name" />
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <AppCard>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 class="flex items-center gap-2 font-display text-3xl font-semibold text-navy-900">
                                {{ astrologer.display_name }}
                                <BadgeCheck v-if="astrologer.verified" class="h-6 w-6 text-gold-600" :aria-label="t('app.astrologer.verified')" />
                            </h1>
                            <p v-if="astrologer.headline" class="mt-1 text-navy-600">{{ astrologer.headline }}</p>
                        </div>
                        <AppBadge :tone="astrologer.online_status">{{ t(`app.astrologer.${astrologer.online_status}`) }}</AppBadge>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-3 text-sm text-navy-700">
                        <span v-if="astrologer.rating_count" class="inline-flex items-center gap-1 font-semibold">
                            <Star class="h-4 w-4 fill-gold-500 text-gold-500" aria-hidden="true" />
                            {{ astrologer.rating_average.toFixed(1) }} ({{ astrologer.rating_count }})
                        </span>
                        <span>{{ t('app.astrologer.years_experience', { years: astrologer.experience_years }) }}</span>
                        <span v-if="astrologer.country">{{ astrologer.country.name }}</span>
                        <span>{{ astrologer.timezone }}</span>
                    </div>
                    <h2 class="mt-6 font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.about') }}</h2>
                    <p class="mt-2 whitespace-pre-line text-navy-700">{{ astrologer.bio }}</p>
                    <template v-if="astrologer.qualifications">
                        <h2 class="mt-6 font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.qualifications') }}</h2>
                        <p class="mt-2 whitespace-pre-line text-navy-700">{{ astrologer.qualifications }}</p>
                    </template>
                    <h2 class="mt-6 font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.specializations') }}</h2>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <AppBadge v-for="s in astrologer.specializations" :key="s.slug" tone="royal">{{ s.name }}</AppBadge>
                    </div>
                    <h2 class="mt-6 font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.languages') }}</h2>
                    <p class="mt-2 text-navy-700">{{ astrologer.languages.map((l) => l.name).join(' · ') }}</p>
                </AppCard>

                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.reviews') }}</h2>
                    <div v-if="reviews.length" class="mt-4 space-y-4">
                        <article v-for="r in reviews" :key="r.id" class="border-b border-navy-100 pb-4 last:border-0">
                            <p class="flex items-center gap-2 font-semibold text-navy-900">
                                <Star class="h-4 w-4 fill-gold-500 text-gold-500" aria-hidden="true" />{{ r.rating }}/5
                                <span v-if="r.title">{{ r.title }}</span>
                            </p>
                            <p v-if="r.body" class="mt-1 text-navy-700">{{ r.body }}</p>
                            <p class="mt-1 text-sm text-navy-500">{{ r.customer_name }} · {{ r.created_at }}</p>
                        </article>
                    </div>
                    <p v-else class="mt-3 text-navy-600">{{ t('app.astrologer.no_reviews') }}</p>
                    <div class="mt-4">
                        <Pagination :links="reviews_pagination.links" :previous-label="t('app.common.previous')" :next-label="t('app.common.next')" :nav-label="t('app.common.pagination')" />
                    </div>
                </AppCard>
            </div>

            <div class="space-y-6">
                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.rates') }}</h2>
                    <dl class="mt-4 space-y-3">
                        <div v-for="service in ['chat', 'audio', 'video']" :key="service" class="flex items-center justify-between">
                            <dt class="text-navy-600">{{ t(`app.astrologer.${service}`) }}</dt>
                            <dd class="font-bold text-navy-900">
                                {{ astrologer.rates[service].currency }} {{ (astrologer.rates[service].rate_paisa / 100).toFixed(0) }}{{ t('app.astrologer.per_minute') }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-4 rounded-control bg-ivory-100 p-3 text-sm text-navy-600">{{ t('app.astrologer.booking_note') }}</p>
                    <button
                        v-if="user"
                        type="button"
                        class="mt-4 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-control bg-gold-500 px-4 py-2.5 text-sm font-semibold text-navy-950 shadow-gold hover:bg-gold-400"
                        :aria-pressed="astrologer.is_favorite"
                        @click="toggleFavorite"
                    >
                        <Heart :class="['h-4 w-4', astrologer.is_favorite ? 'fill-danger-600 text-danger-600' : '']" aria-hidden="true" />
                        {{ astrologer.is_favorite ? t('app.astrologer.unfavorite') : t('app.astrologer.favorite') }}
                    </button>
                    <Link
                        v-else
                        href="/login"
                        class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-control bg-gold-500 px-4 py-2.5 text-sm font-semibold text-navy-950 shadow-gold hover:bg-gold-400"
                    >
                        {{ t('app.astrologer.login_to_favorite') }}
                    </Link>
                </AppCard>

                <AppCard>
                    <h2 class="flex items-center gap-2 font-display text-xl font-semibold text-navy-900">
                        <CalendarClock class="h-5 w-5 text-gold-600" aria-hidden="true" />
                        {{ t('app.astrologer.availability_preview') }}
                    </h2>
                    <p class="mt-1 text-sm text-navy-500">{{ viewer_timezone }}</p>
                    <ul v-if="next_slots.length" class="mt-3 space-y-2 text-sm">
                        <li v-for="slot in next_slots" :key="slot.starts_at_utc" class="rounded-control bg-ivory-100 px-3 py-2 text-navy-800">
                            {{ slot.starts_at }} – {{ slot.ends_at.slice(11) }}
                        </li>
                    </ul>
                    <EmptyState v-else class="mt-3" :icon="CalendarClock" :title="t('app.astrologer.no_slots')" />
                </AppCard>
            </div>
        </div>
    </AppLayout>
</template>
