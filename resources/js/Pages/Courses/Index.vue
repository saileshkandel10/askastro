<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { GraduationCap, Search } from 'lucide-vue-next';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    courses: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    instructors: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
    enabled: { type: Boolean, default: true },
});
const { t, locale } = useI18n();
const form = reactive({
    search: props.filters.search || '', category: props.filters.category || '',
    instructor: props.filters.instructor || '', difficulty: props.filters.difficulty || '',
    language: props.filters.language || '', sort: props.filters.sort || '',
    free: !!props.filters.free,
});
function applyFilters() {
    const query = { ...form, free: form.free ? 1 : '' };
    router.get('/courses', Object.fromEntries(Object.entries(query).filter(([, v]) => v !== '' && v !== false)), { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.courses.title')" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.courses.title')" :subtitle="t('app.courses.subtitle')" />
            <p v-if="!enabled" class="mt-4 rounded-control bg-warning-50 px-4 py-3 text-sm text-warning-800">{{ t('app.courses.disabled_notice') }}</p>

            <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="applyFilters">
                <label class="relative lg:col-span-2">
                    <Search class="pointer-events-none absolute left-3 top-3.5 h-4 w-4 text-navy-400" aria-hidden="true" />
                    <input v-model="form.search" :class="[inputClass, 'pl-9']" :placeholder="t('app.courses.search_placeholder')" />
                </label>
                <select v-model="form.category" :class="inputClass" :aria-label="t('app.courses.category')">
                    <option value="">{{ t('app.courses.all_categories') }}</option>
                    <option v-for="c in categories" :key="c.id" :value="c.slug">{{ c.name }}</option>
                </select>
                <select v-model="form.instructor" :class="inputClass" :aria-label="t('app.courses.instructor_label')">
                    <option value="">{{ t('app.courses.all_instructors') }}</option>
                    <option v-for="i in instructors" :key="i.id" :value="i.slug">{{ i.display_name }}</option>
                </select>
                <select v-model="form.difficulty" :class="inputClass" :aria-label="t('app.courses.difficulty')">
                    <option value="">{{ t('app.courses.all_levels') }}</option>
                    <option v-for="d in ['beginner','intermediate','advanced','all_levels']" :key="d" :value="d">{{ t('app.courses.difficulty_' + d) }}</option>
                </select>
                <select v-model="form.language" :class="inputClass" :aria-label="t('app.courses.language')">
                    <option value="">{{ t('app.courses.language') }}</option>
                    <option v-for="l in ['en','ne','hi']" :key="l" :value="l">{{ t('app.courses.language_' + l) }}</option>
                </select>
                <select v-model="form.sort" :class="inputClass" :aria-label="t('app.courses.sort_label')">
                    <option value="">{{ t('app.courses.sort_default') }}</option>
                    <option value="price_asc">{{ t('app.courses.sort_price_asc') }}</option>
                    <option value="price_desc">{{ t('app.courses.sort_price_desc') }}</option>
                    <option value="rating">{{ t('app.courses.sort_rating') }}</option>
                    <option value="newest">{{ t('app.courses.sort_newest') }}</option>
                    <option value="name">{{ t('app.courses.sort_name') }}</option>
                </select>
                <label class="flex min-h-11 items-center gap-2 text-sm text-navy-700">
                    <input v-model="form.free" type="checkbox" class="h-4 w-4 accent-gold-600" />
                    {{ t('app.courses.free_only') }}
                </label>
                <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.common.filter') }}</button>
                <Link href="/courses/my-learning" class="inline-flex min-h-11 items-center justify-center rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">{{ t('app.courses.my_learning') }}</Link>
                <Link href="/courses/instructor/apply" class="inline-flex min-h-11 items-center justify-center rounded-control border border-navy-200 px-5 font-semibold text-navy-900 hover:bg-ivory-100">{{ t('app.courses.become_instructor') }}</Link>
            </form>

            <EmptyState v-if="courses.length === 0" class="mt-8" :icon="GraduationCap" :title="t('app.courses.empty_title')" :body="t('app.courses.empty_body')" />
            <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <article v-for="course in courses" :key="course.id" class="overflow-hidden rounded-card border border-navy-100 bg-white shadow-sm">
                    <Link :href="`/courses/${course.slug}`" class="block">
                        <img v-if="course.thumbnail_url" :src="course.thumbnail_url" :alt="course.title" class="aspect-video w-full object-cover" loading="lazy" />
                        <div v-else class="flex aspect-video w-full items-center justify-center bg-royal-800">
                            <GraduationCap class="h-14 w-14 text-gold-400" aria-hidden="true" />
                        </div>
                    </Link>
                    <div class="p-5">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gold-700">{{ course.category?.name }}</p>
                        <h2 class="mt-1 font-display text-xl font-semibold text-navy-900">
                            <Link :href="`/courses/${course.slug}`" class="hover:text-royal-700">{{ course.title }}</Link>
                        </h2>
                        <p v-if="course.subtitle" class="mt-1 line-clamp-2 text-sm text-navy-600">{{ course.subtitle }}</p>
                        <p class="mt-2 text-sm text-navy-500">{{ course.instructor?.display_name }} · {{ t('app.courses.difficulty_' + course.difficulty) }} · {{ t('app.courses.language_' + course.language) }}</p>
                        <p class="mt-1 text-sm text-navy-500">
                            {{ t('app.courses.lessons_count', { count: course.lessons_count ?? 0 }) }}
                            <span v-if="course.rating_avg"> · {{ course.rating_avg }} ({{ t('app.courses.reviews_count', { count: course.reviews_count ?? 0 }) }})</span>
                        </p>
                        <p class="mt-3 font-semibold text-navy-900">
                            <span v-if="course.is_free" class="text-success-700">{{ t('app.courses.free') }}</span>
                            <span v-else>{{ formatMoney(course.price_paisa, course.currency, locale) }}</span>
                            <span v-if="course.compare_price_paisa > course.price_paisa" class="ml-2 text-sm font-normal text-navy-400 line-through">{{ formatMoney(course.compare_price_paisa, course.currency, locale) }}</span>
                        </p>
                    </div>
                </article>
            </div>
            <nav v-if="pagination.last_page > 1" class="mt-8 flex gap-2">
                <Link v-if="pagination.current_page > 1" :href="`/courses?page=${pagination.current_page - 1}`" class="rounded-control border border-navy-200 px-4 py-2 text-sm font-medium">&larr;</Link>
                <span class="px-2 py-2 text-sm text-navy-600">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
                <Link v-if="pagination.current_page < pagination.last_page" :href="`/courses?page=${pagination.current_page + 1}`" class="rounded-control border border-navy-200 px-4 py-2 text-sm font-medium">&rarr;</Link>
            </nav>
        </main>
    </AppLayout>
</template>
