<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    reports: { type: Object, default: () => ({}) },
    courses: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    enrollments: { type: Array, default: () => [] },
    reviews: { type: Array, default: () => [] },
    settings: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const reasons = reactive({});
const categoryForm = reactive({ name_en: '', name_ne: '', name_hi: '', commission_percent_bps: '' });
const settingsForm = reactive({ ...props.settings });

function reviewCourse(course, action) {
    router.post(`/admin/courses/courses/${course.id}/review`, { action, reason: reasons[course.id] || null }, { preserveScroll: true });
}
function addCategory() {
    router.post('/admin/courses/categories', {
        ...categoryForm,
        commission_percent_bps: categoryForm.commission_percent_bps === '' ? null : Number(categoryForm.commission_percent_bps),
    }, { preserveScroll: true, onSuccess: () => { categoryForm.name_en = ''; categoryForm.name_ne = ''; categoryForm.name_hi = ''; } });
}
function deleteCategory(id) {
    router.delete(`/admin/courses/categories/${id}`, { preserveScroll: true });
}
function refundEnrollment(e) {
    router.post(`/admin/courses/enrollments/${e.uuid}/refund`, { reason: reasons[e.uuid] || null }, { preserveScroll: true });
}
function moderateReview(review, status) {
    router.post(`/admin/courses/reviews/${review.id}/moderate`, { status }, { preserveScroll: true });
}
function saveSettings() {
    router.put('/admin/courses/settings', { ...settingsForm }, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout>
        <Head :title="t('app.courses.admin.title')" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.courses.admin.title')" />
            <div class="mt-4 flex gap-4">
                <Link href="/admin/courses/instructors" class="font-medium text-royal-700 underline">{{ t('app.courses.admin.instructors') }}</Link>
            </div>
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard :label="t('app.courses.admin.courses')" :value="reports.courses_total ?? 0" />
                <StatCard :label="t('app.courses.status.published')" :value="reports.courses_published ?? 0" />
                <StatCard :label="t('app.courses.admin.enrollments')" :value="reports.enrollments_active ?? 0" />
                <StatCard :label="t('app.courses.admin.gross')" :value="formatMoney(reports.gross_paisa || 0, 'NPR', locale)" />
                <StatCard :label="t('app.courses.admin.commission')" :value="formatMoney(reports.commission_paisa || 0, 'NPR', locale)" />
                <StatCard :label="t('app.courses.admin.instructor_net')" :value="formatMoney(reports.instructor_net_paisa || 0, 'NPR', locale)" />
                <StatCard :label="t('app.courses.admin.refunded')" :value="formatMoney(reports.refunded_paisa || 0, 'NPR', locale)" />
                <StatCard :label="t('app.courses.rating')" :value="reports.rating_avg ?? '—'" />
            </div>

            <section class="mt-10">
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.courses.admin.courses') }}</h2>
                <div class="mt-4 grid gap-4">
                    <article v-for="course in courses" :key="course.id" class="rounded-card border border-navy-100 bg-white p-5 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-display text-xl font-semibold text-navy-900">{{ course.title }}</h3>
                                <p class="mt-1 text-sm text-navy-500">
                                    {{ course.instructor?.display_name }} · {{ course.category?.name }}
                                    · {{ course.is_free ? t('app.courses.free') : formatMoney(course.price_paisa, course.currency, locale) }}
                                    · {{ t('app.courses.lessons_count', { count: course.lessons_count ?? 0 }) }}
                                    · {{ t('app.courses.students_count', { count: course.enrollments_count ?? 0 }) }}
                                </p>
                                <p v-if="course.moderation_reason" class="mt-1 text-sm text-warning-800">{{ course.moderation_reason }}</p>
                                <ul v-if="course.events?.length" class="mt-2 text-xs text-navy-500">
                                    <li v-for="(event, i) in course.events" :key="i">
                                        {{ event.from_status || '—' }} → {{ event.to_status }}<span v-if="event.note"> · {{ event.note }}</span>
                                    </li>
                                </ul>
                            </div>
                            <AppBadge tone="gold">{{ t('app.courses.status.' + course.status) }}</AppBadge>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            <input v-model="reasons[course.id]" :class="[inputClass, 'max-w-xs']" :placeholder="t('app.courses.reason')" />
                            <button v-if="course.status === 'submitted'" type="button" class="min-h-11 rounded-control border border-navy-200 px-4 font-medium hover:bg-ivory-100" @click="reviewCourse(course, 'start_review')">{{ t('app.courses.admin.start_review') }}</button>
                            <button v-if="['submitted','under_review'].includes(course.status)" type="button" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50 hover:bg-royal-800" @click="reviewCourse(course, 'approve')">{{ t('app.courses.admin.approve') }}</button>
                            <button v-if="['submitted','under_review'].includes(course.status)" type="button" class="min-h-11 rounded-control border border-warning-400 px-4 font-medium hover:bg-warning-50" @click="reviewCourse(course, 'changes_requested')">{{ t('app.courses.admin.changes_requested') }}</button>
                            <button v-if="['submitted','under_review'].includes(course.status)" type="button" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium hover:bg-danger-50" @click="reviewCourse(course, 'reject')">{{ t('app.courses.admin.reject') }}</button>
                            <button v-if="course.status === 'published'" type="button" class="min-h-11 rounded-control border border-navy-200 px-4 font-medium hover:bg-ivory-100" @click="reviewCourse(course, 'unpublish')">{{ t('app.courses.admin.unpublish') }}</button>
                        </div>
                    </article>
                </div>
            </section>

            <section class="mt-10 grid gap-8 lg:grid-cols-2">
                <div class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.admin.categories') }}</h2>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="c in categories" :key="c.id" class="flex items-center justify-between gap-3 py-3">
                            <span class="text-navy-800">{{ c.name }} <span class="text-navy-400">({{ c.courses_count ?? 0 }})</span>
                                <span v-if="!c.is_active" class="text-warning-700">· {{ t('app.courses.status.hidden') }}</span>
                            </span>
                            <button type="button" class="font-medium text-danger-700 underline" @click="deleteCategory(c.id)">{{ t('app.courses.delete') }}</button>
                        </li>
                    </ul>
                    <form class="mt-5 grid gap-3" @submit.prevent="addCategory">
                        <input v-model="categoryForm.name_en" :class="inputClass" placeholder="Name (EN)" required />
                        <input v-model="categoryForm.name_ne" :class="inputClass" placeholder="नाम (नेपाली)" />
                        <input v-model="categoryForm.name_hi" :class="inputClass" placeholder="नाम (हिन्दी)" />
                        <input v-model="categoryForm.commission_percent_bps" type="number" min="0" max="10000" :class="inputClass" :placeholder="t('app.courses.admin.commission_override_bps')" />
                        <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.courses.admin.add_category') }}</button>
                    </form>
                </div>

                <div class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.admin.settings') }}</h2>
                    <form class="mt-5 grid gap-4" @submit.prevent="saveSettings">
                        <label class="flex min-h-11 items-center gap-2 text-sm text-navy-800">
                            <input v-model="settingsForm.enabled" type="checkbox" class="h-4 w-4 accent-gold-600" /> {{ t('app.courses.title') }}
                        </label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.courses.admin.commission_percent') }}
                            <input v-model.number="settingsForm.commission_percent" type="number" min="0" max="100" step="0.01" :class="inputClass" />
                        </label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.courses.admin.refund_window_days') }}
                            <input v-model.number="settingsForm.refund_window_days" type="number" min="0" max="365" :class="inputClass" />
                        </label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.courses.admin.refund_max_progress') }}
                            <input v-model.number="settingsForm.refund_max_progress_percent" type="number" min="0" max="100" :class="inputClass" />
                        </label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.courses.admin.settlement_days') }}
                            <input v-model.number="settingsForm.earning_settlement_days" type="number" min="0" max="365" :class="inputClass" />
                        </label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.courses.admin.signed_url_minutes') }}
                            <input v-model.number="settingsForm.signed_url_minutes" type="number" min="1" max="10080" :class="inputClass" />
                        </label>
                        <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.courses.save') }}</button>
                    </form>
                </div>
            </section>

            <section class="mt-10 grid gap-8 lg:grid-cols-2">
                <div class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.admin.enrollments') }}</h2>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="e in enrollments" :key="e.uuid" class="py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-navy-800">{{ e.student?.name }} · {{ e.course?.title }}</span>
                                <span class="text-navy-500">{{ formatMoney(e.price_paisa, e.currency, locale) }} · {{ e.progress_percent }}% · {{ t('app.courses.status.' + e.status) }}</span>
                            </div>
                            <div v-if="['active','completed'].includes(e.status)" class="mt-2 flex gap-2">
                                <input v-model="reasons[e.uuid]" :class="inputClass" :placeholder="t('app.courses.refund_reason')" />
                                <button type="button" class="min-h-11 shrink-0 rounded-control border border-danger-300 px-4 font-medium hover:bg-danger-50" @click="refundEnrollment(e)">
                                    {{ t('app.courses.admin.refund') }}
                                </button>
                            </div>
                        </li>
                    </ul>
                </div>
                <div class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.admin.reviews') }}</h2>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="r in reviews" :key="r.id" class="py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium text-navy-900">{{ r.student_name }} · {{ r.rating }}/5 · {{ r.course_title }}</span>
                                <button type="button" class="font-medium text-royal-700 underline"
                                    @click="moderateReview(r, r.status === 'published' ? 'hidden' : 'published')">
                                    {{ r.status === 'published' ? t('app.courses.admin.hide_review') : t('app.courses.admin.show_review') }}
                                </button>
                            </div>
                            <p v-if="r.body" class="mt-1 text-navy-700">{{ r.body }}</p>
                        </li>
                    </ul>
                </div>
            </section>
        </main>
    </AdminLayout>
</template>
