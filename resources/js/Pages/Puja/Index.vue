<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Clock, Flame, MapPin, Search, Video } from 'lucide-vue-next';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    services: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
    enabled: { type: Boolean, default: true },
});
const { t, locale } = useI18n();
const form = reactive({
    search: props.filters.search || '', category: props.filters.category || '',
    mode: props.filters.mode || '', region: props.filters.region || '', sort: props.filters.sort || '',
});
function applyFilters() {
    router.get('/e-puja', Object.fromEntries(Object.entries(form).filter(([, v]) => v)), { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.puja.title')" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.puja.title')" :subtitle="t('app.puja.subtitle')" />
            <p v-if="!enabled" class="mt-4 rounded-control bg-warning-50 px-4 py-3 text-sm text-warning-800">{{ t('app.puja.disabled_notice') }}</p>

            <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="applyFilters">
                <label class="relative lg:col-span-2">
                    <Search class="pointer-events-none absolute left-3 top-3.5 h-4 w-4 text-navy-400" aria-hidden="true" />
                    <input v-model="form.search" :class="[inputClass, 'pl-9']" :placeholder="t('app.puja.search_placeholder')" />
                </label>
                <select v-model="form.category" :class="inputClass" :aria-label="t('app.puja.admin.category_label')">
                    <option value="">{{ t('app.puja.all_categories') }}</option>
                    <option v-for="c in categories" :key="c.id" :value="c.slug">{{ c.name }}</option>
                </select>
                <select v-model="form.mode" :class="inputClass" :aria-label="t('app.puja.mode_label')">
                    <option value="">{{ t('app.puja.all_modes') }}</option>
                    <option value="online">{{ t('app.puja.online') }}</option>
                    <option value="offline">{{ t('app.puja.offline') }}</option>
                </select>
                <select v-model="form.sort" :class="inputClass" :aria-label="t('app.puja.sort_label')">
                    <option value="">{{ t('app.puja.sort_default') }}</option>
                    <option value="price_asc">{{ t('app.puja.sort_price_asc') }}</option>
                    <option value="price_desc">{{ t('app.puja.sort_price_desc') }}</option>
                    <option value="duration_asc">{{ t('app.puja.sort_duration') }}</option>
                </select>
                <input v-model="form.region" :class="inputClass" :placeholder="t('app.puja.region_placeholder')" />
                <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.common.filter') }}</button>
                <Link href="/e-puja/provider/apply" class="inline-flex min-h-11 items-center justify-center rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">{{ t('app.puja.become_provider') }}</Link>
            </form>

            <EmptyState v-if="services.length === 0" class="mt-8" :icon="Flame" :title="t('app.puja.empty_title')" :body="t('app.puja.empty_body')" />
            <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="service in services" :key="service.id" class="flex flex-col">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="font-display text-lg font-semibold text-navy-900">{{ service.name }}</h2>
                        <AppBadge v-if="service.category" tone="gold">{{ service.category.name }}</AppBadge>
                    </div>
                    <p v-if="service.description" class="mt-2 line-clamp-3 text-sm text-navy-600">{{ service.description }}</p>
                    <ul class="mt-4 space-y-1.5 text-sm text-navy-700">
                        <li class="flex items-center gap-2"><Clock class="h-4 w-4 text-gold-600" aria-hidden="true" />{{ t('app.puja.minutes', { count: service.duration_minutes }) }}</li>
                        <li class="flex items-center gap-2">
                            <Video v-if="service.modes.includes('online')" class="h-4 w-4 text-gold-600" aria-hidden="true" />
                            <MapPin v-else class="h-4 w-4 text-gold-600" aria-hidden="true" />
                            {{ service.modes.map((m) => t(`app.puja.${m}`)).join(' · ') }}
                        </li>
                    </ul>
                    <div class="mt-auto flex items-center justify-between pt-5">
                        <span class="font-display text-lg font-semibold text-navy-900">{{ formatMoney(service.base_price_paisa, service.currency, locale) }}</span>
                        <Link :href="`/e-puja/${service.slug}`" class="rounded-control bg-gold-500 px-4 py-2 text-sm font-semibold text-navy-950 hover:bg-gold-400">{{ t('app.puja.view_details') }}</Link>
                    </div>
                </AppCard>
            </div>
            <nav v-if="pagination.last_page > 1" class="mt-8 flex items-center justify-between text-sm">
                <Link v-if="pagination.current_page > 1" :href="`/e-puja?page=${pagination.current_page - 1}`" class="font-semibold text-royal-700">{{ t('app.common.previous') }}</Link><span v-else />
                <span class="text-navy-500">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
                <Link v-if="pagination.current_page < pagination.last_page" :href="`/e-puja?page=${pagination.current_page + 1}`" class="font-semibold text-royal-700">{{ t('app.common.next') }}</Link><span v-else />
            </nav>
        </main>
    </AppLayout>
</template>
