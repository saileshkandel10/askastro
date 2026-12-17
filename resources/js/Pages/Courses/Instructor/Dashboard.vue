<script setup>
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    instructor: { type: Object, required: true },
    courses: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    enrollments: { type: Array, default: () => [] },
    submissions: { type: Array, default: () => [] },
    attempts: { type: Array, default: () => [] },
    reviews: { type: Array, default: () => [] },
    wallet: { type: Object, default: () => ({}) },
    earnings: { type: Array, default: () => [] },
    payout_methods: { type: Array, default: () => [] },
    withdrawals: { type: Array, default: () => [] },
    min_withdrawal_paisa: { type: Number, default: 50000 },
    stats: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const selectedCourseId = ref(props.courses[0]?.id || null);
const course = computed(() => props.courses.find((c) => c.id === selectedCourseId.value) || null);

const courseForm = reactive({
    category_id: props.categories[0]?.id || '', title_en: '', title_ne: '', title_hi: '',
    subtitle_en: '', description_en: '', outcomes_en: '', requirements_en: '',
    difficulty: 'beginner', language: 'en', price_npr: 0, compare_price_npr: '',
    trailer_url: '', certificate_enabled: true, certificate_min_progress_percent: 100,
    certificate_requires_quiz_pass: true,
});
const sectionForm = reactive({ title_en: '' });
const lessonForm = reactive({
    section_id: '', title_en: '', type: 'text', is_preview: false, content_en: '',
    external_url: '', assignment_max_score: 100, file: null,
    quiz_json: JSON.stringify({ pass_percent: 70, max_attempts: null, show_answers_after_submit: true, questions: [{ question_en: '', type: 'single', points: 1, options: [{ text_en: '', is_correct: true }, { text_en: '', is_correct: false }] }] }, null, 2),
});
const gradeForms = reactive({});
const payoutForm = reactive({ type: 'bank', account_name: '', account_number: '', bank_name: '', is_default: true });
const withdrawForm = reactive({ amount_npr: '', payout_method_id: '' });

function coursePayload() {
    return {
        category_id: courseForm.category_id, title_en: courseForm.title_en,
        title_ne: courseForm.title_ne || null, title_hi: courseForm.title_hi || null,
        subtitle_en: courseForm.subtitle_en || null, description_en: courseForm.description_en || null,
        outcomes_en: courseForm.outcomes_en || null, requirements_en: courseForm.requirements_en || null,
        difficulty: courseForm.difficulty, language: courseForm.language,
        price_paisa: Math.round(Number(courseForm.price_npr || 0) * 100),
        compare_price_paisa: courseForm.compare_price_npr === '' ? null : Math.round(Number(courseForm.compare_price_npr) * 100),
        trailer_url: courseForm.trailer_url || null,
        certificate_enabled: courseForm.certificate_enabled,
        certificate_min_progress_percent: Number(courseForm.certificate_min_progress_percent),
        certificate_requires_quiz_pass: courseForm.certificate_requires_quiz_pass,
    };
}
function createCourse() {
    router.post('/courses/instructor/courses', coursePayload(), { preserveScroll: true });
}
function editCourse(c) {
    selectedCourseId.value = c.id;
    Object.assign(courseForm, {
        category_id: c.category_id, title_en: c.title_en || '', title_ne: c.title_ne || '', title_hi: c.title_hi || '',
        subtitle_en: c.subtitle_en || '', description_en: c.description_en || '',
        outcomes_en: c.outcomes_en || '', requirements_en: c.requirements_en || '',
        difficulty: c.difficulty, language: c.language, price_npr: c.price_paisa / 100,
        compare_price_npr: c.compare_price_paisa ? c.compare_price_paisa / 100 : '',
        trailer_url: c.trailer_url_raw || '', certificate_enabled: c.certificate_enabled,
        certificate_min_progress_percent: c.certificate_min_progress_percent,
        certificate_requires_quiz_pass: c.certificate_requires_quiz_pass,
    });
}
function updateCourse() {
    if (!course.value) return;
    router.put(`/courses/instructor/courses/${course.value.id}`, coursePayload(), { preserveScroll: true });
}
function transition(action) {
    router.post(`/courses/instructor/courses/${course.value.id}/transition`, { action }, { preserveScroll: true });
}
function uploadCourseFile(kind, event) {
    const file = event.target.files[0];
    if (!file || !course.value) return;
    router.post(`/courses/instructor/courses/${course.value.id}/${kind}`, { file }, { forceFormData: true, preserveScroll: true });
}
function addSection() {
    router.post(`/courses/instructor/courses/${course.value.id}/sections`, { ...sectionForm }, {
        preserveScroll: true, onSuccess: () => { sectionForm.title_en = ''; },
    });
}
function deleteSection(id) {
    router.delete(`/courses/instructor/sections/${id}`, { preserveScroll: true });
}
function addLesson() {
    const data = new FormData();
    data.append('section_id', lessonForm.section_id || course.value.sections[0]?.id || '');
    data.append('title_en', lessonForm.title_en);
    data.append('type', lessonForm.type);
    data.append('is_preview', lessonForm.is_preview ? '1' : '0');
    if (lessonForm.content_en) data.append('content_en', lessonForm.content_en);
    if (lessonForm.external_url) data.append('external_url', lessonForm.external_url);
    data.append('assignment_max_score', lessonForm.assignment_max_score);
    if (lessonForm.file) data.append('file', lessonForm.file);
    if (lessonForm.type === 'quiz') {
        try {
            const quiz = JSON.parse(lessonForm.quiz_json);
            const append = (prefix, value) => {
                if (Array.isArray(value)) value.forEach((v, i) => append(`${prefix}[${i}]`, v));
                else if (value && typeof value === 'object') Object.entries(value).forEach(([k, v]) => append(`${prefix}[${k}]`, v));
                else if (value !== null && value !== undefined) data.append(prefix, typeof value === 'boolean' ? (value ? '1' : '0') : value);
            };
            append('quiz', quiz);
        } catch (e) { /* invalid JSON: server validation will report */ }
    }
    router.post(`/courses/instructor/courses/${course.value.id}/lessons`, data, { forceFormData: true, preserveScroll: true });
}
function deleteLesson(id) {
    router.delete(`/courses/instructor/lessons/${id}`, { preserveScroll: true });
}
function grade(submission) {
    const form = gradeForms[submission.uuid] || { status: 'graded', score: '', feedback: '' };
    router.post(`/courses/instructor/submissions/${submission.uuid}/grade`, {
        status: form.status, score: form.score === '' ? null : Number(form.score), feedback: form.feedback || null,
    }, { preserveScroll: true });
}
function addPayoutMethod() {
    router.post('/courses/instructor/payout-methods', { ...payoutForm }, { preserveScroll: true });
}
function withdraw() {
    router.post('/courses/instructor/withdraw', {
        amount_paisa: Math.round(Number(withdrawForm.amount_npr || 0) * 100),
        payout_method_id: withdrawForm.payout_method_id || null,
        idempotency_key: `web-${Date.now()}-${Math.random().toString(36).slice(2)}`,
    }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.courses.instructor.dashboard')" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.courses.instructor.dashboard')" :subtitle="instructor.display_name" />
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard :label="t('app.courses.instructor.my_courses')" :value="stats.courses ?? 0" />
                <StatCard :label="t('app.courses.status.published')" :value="stats.published ?? 0" />
                <StatCard :label="t('app.courses.enrollments')" :value="stats.enrollments ?? 0" />
                <StatCard :label="t('app.courses.instructor.completion')" :value="stats.completed ?? 0" />
            </div>
            <p class="mt-4 text-sm text-navy-600">
                {{ t('app.courses.earnings') }} · {{ t('app.courses.pending') }}: {{ formatMoney(wallet.pending_paisa || 0, 'NPR', locale) }}
                · {{ t('app.courses.available') }}: {{ formatMoney(wallet.available_paisa || 0, 'NPR', locale) }}
                · {{ t('app.courses.reserved') }}: {{ formatMoney(wallet.reserved_paisa || 0, 'NPR', locale) }}
            </p>

            <section class="mt-10">
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.courses.instructor.my_courses') }}</h2>
                <div class="mt-4 grid gap-4">
                    <article v-for="c in courses" :key="c.id" class="rounded-card border bg-white p-5 shadow-sm"
                        :class="c.id === selectedCourseId ? 'border-gold-400' : 'border-navy-100'">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h3 class="font-display text-xl font-semibold text-navy-900">{{ c.title }}</h3>
                                <p class="mt-1 text-sm text-navy-500">
                                    {{ c.is_free ? t('app.courses.free') : formatMoney(c.price_paisa, c.currency, locale) }}
                                    · {{ t('app.courses.lessons_count', { count: c.lessons_count ?? 0 }) }}
                                    · {{ t('app.courses.students_count', { count: c.enrollments_count ?? 0 }) }}
                                </p>
                                <p v-if="c.moderation_reason" class="mt-1 text-sm text-warning-800">{{ c.moderation_reason }}</p>
                            </div>
                            <AppBadge tone="gold">{{ t('app.courses.status.' + c.status) }}</AppBadge>
                        </div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <button type="button" class="min-h-11 rounded-control border border-navy-200 px-4 font-medium hover:bg-ivory-100" @click="editCourse(c)">{{ t('app.courses.edit') }}</button>
                            <button v-if="['draft','changes_requested','rejected'].includes(c.status)" type="button"
                                class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50 hover:bg-royal-800"
                                @click="selectedCourseId = c.id; transition('submit')">{{ t('app.courses.instructor.submit_review') }}</button>
                            <button v-if="['approved','unpublished'].includes(c.status)" type="button"
                                class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50 hover:bg-royal-800"
                                @click="selectedCourseId = c.id; transition('publish')">{{ t('app.courses.instructor.publish') }}</button>
                            <button v-if="c.status === 'published'" type="button"
                                class="min-h-11 rounded-control border border-navy-200 px-4 font-medium hover:bg-ivory-100"
                                @click="selectedCourseId = c.id; transition('unpublish')">{{ t('app.courses.instructor.unpublish') }}</button>
                        </div>
                    </article>
                </div>
                <p class="mt-3 text-xs text-navy-500">{{ t('app.courses.instructor.edit_published_note') }}</p>
            </section>

            <section class="mt-10 rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ course ? t('app.courses.edit') : t('app.courses.instructor.new_course') }}</h2>
                <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="course ? updateCourse() : createCourse()">
                    <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.courses.instructor.course_title') }} (EN)
                        <input v-model="courseForm.title_en" :class="inputClass" required />
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.course_title') }} (नेपाली)
                        <input v-model="courseForm.title_ne" :class="inputClass" />
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.course_title') }} (हिन्दी)
                        <input v-model="courseForm.title_hi" :class="inputClass" />
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.category') }}
                        <select v-model="courseForm.category_id" :class="inputClass" required>
                            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.difficulty') }}
                        <select v-model="courseForm.difficulty" :class="inputClass">
                            <option v-for="d in ['beginner','intermediate','advanced','all_levels']" :key="d" :value="d">{{ t('app.courses.difficulty_' + d) }}</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.language') }}
                        <select v-model="courseForm.language" :class="inputClass">
                            <option v-for="l in ['en','ne','hi']" :key="l" :value="l">{{ t('app.courses.language_' + l) }}</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.price_npr') }}
                        <input v-model.number="courseForm.price_npr" type="number" min="0" step="0.01" :class="inputClass" />
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.compare_price_npr') }}
                        <input v-model="courseForm.compare_price_npr" type="number" min="0" step="0.01" :class="inputClass" />
                    </label>
                    <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.courses.instructor.trailer_url') }}
                        <input v-model="courseForm.trailer_url" :class="inputClass" placeholder="https://www.youtube.com/watch?v=..." />
                    </label>
                    <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.courses.what_you_learn') }}
                        <textarea v-model="courseForm.outcomes_en" :class="inputClass" rows="3" />
                    </label>
                    <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.courses.requirements') }}
                        <textarea v-model="courseForm.requirements_en" :class="inputClass" rows="2" />
                    </label>
                    <label class="text-sm font-medium text-navy-800 sm:col-span-2">Description (EN)
                        <textarea v-model="courseForm.description_en" :class="inputClass" rows="5" />
                    </label>
                    <label class="flex min-h-11 items-center gap-2 text-sm text-navy-800">
                        <input v-model="courseForm.certificate_enabled" type="checkbox" class="h-4 w-4 accent-gold-600" />
                        {{ t('app.courses.instructor.certificate_enabled') }}
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.certificate_min_progress') }}
                        <input v-model.number="courseForm.certificate_min_progress_percent" type="number" min="0" max="100" :class="inputClass" />
                    </label>
                    <label class="flex min-h-11 items-center gap-2 text-sm text-navy-800 sm:col-span-2">
                        <input v-model="courseForm.certificate_requires_quiz_pass" type="checkbox" class="h-4 w-4 accent-gold-600" />
                        {{ t('app.courses.instructor.certificate_requires_quiz') }}
                    </label>
                    <div class="flex flex-wrap gap-3 sm:col-span-2">
                        <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                            {{ course ? t('app.courses.save') : t('app.courses.instructor.new_course') }}
                        </button>
                        <button v-if="course" type="button" class="min-h-11 rounded-control border border-navy-200 px-5 font-medium hover:bg-ivory-100"
                            @click="selectedCourseId = null; courseForm.title_en = ''">{{ t('app.courses.instructor.new_course') }}</button>
                    </div>
                </form>
                <div v-if="course" class="mt-6 grid gap-4 border-t border-navy-50 pt-5 sm:grid-cols-2">
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.thumbnail') }}
                        <input type="file" accept=".jpg,.jpeg,.png,.webp" class="mt-1 block w-full text-sm" @change="uploadCourseFile('thumbnail', $event)" />
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.trailer_upload') }}
                        <input type="file" accept=".mp4,.webm,.mov" class="mt-1 block w-full text-sm" @change="uploadCourseFile('trailer', $event)" />
                    </label>
                </div>
            </section>

            <section v-if="course" class="mt-10 rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.courses.curriculum') }} — {{ course.title }}</h2>
                <div v-for="section in course.sections" :key="section.id" class="mt-5 rounded-control border border-navy-100">
                    <div class="flex items-center justify-between border-b border-navy-50 px-4 py-3">
                        <h3 class="font-semibold text-navy-900">{{ section.title }}</h3>
                        <button type="button" class="text-sm font-medium text-danger-700 underline" @click="deleteSection(section.id)">{{ t('app.courses.delete') }}</button>
                    </div>
                    <ul class="divide-y divide-navy-50">
                        <li v-for="lesson in section.lessons" :key="lesson.id" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                            <span class="text-navy-800">{{ lesson.title }}
                                <span class="text-xs text-navy-400">{{ t('app.courses.lesson_type_' + lesson.type) }}{{ lesson.is_preview ? ' · ' + t('app.courses.preview') : '' }}</span>
                            </span>
                            <button type="button" class="font-medium text-danger-700 underline" @click="deleteLesson(lesson.id)">{{ t('app.courses.delete') }}</button>
                        </li>
                    </ul>
                </div>
                <form class="mt-5 flex flex-wrap gap-3" @submit.prevent="addSection">
                    <input v-model="sectionForm.title_en" :class="[inputClass, 'max-w-sm']" :placeholder="t('app.courses.instructor.section_title')" required />
                    <button type="submit" class="min-h-11 rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">{{ t('app.courses.instructor.add_section') }}</button>
                </form>
                <form class="mt-6 grid gap-4 border-t border-navy-50 pt-5 sm:grid-cols-2" @submit.prevent="addLesson">
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.section_title') }}
                        <select v-model="lessonForm.section_id" :class="inputClass">
                            <option value="">—</option>
                            <option v-for="s in course.sections" :key="s.id" :value="s.id">{{ s.title }}</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.lesson_title') }}
                        <input v-model="lessonForm.title_en" :class="inputClass" required />
                    </label>
                    <label class="text-sm font-medium text-navy-800">{{ t('app.courses.instructor.lesson_type') }}
                        <select v-model="lessonForm.type" :class="inputClass">
                            <option v-for="type in ['video_upload','video_external','pdf','text','assignment','quiz']" :key="type" :value="type">
                                {{ t('app.courses.lesson_type_' + type) }}
                            </option>
                        </select>
                    </label>
                    <label class="flex min-h-11 items-center gap-2 text-sm text-navy-800">
                        <input v-model="lessonForm.is_preview" type="checkbox" class="h-4 w-4 accent-gold-600" />
                        {{ t('app.courses.instructor.lesson_preview') }}
                    </label>
                    <label v-if="['video_upload','pdf'].includes(lessonForm.type)" class="text-sm font-medium text-navy-800 sm:col-span-2">
                        {{ t('app.courses.instructor.lesson_file') }}
                        <input type="file" class="mt-1 block w-full text-sm" @change="lessonForm.file = $event.target.files[0]" />
                    </label>
                    <label v-if="lessonForm.type === 'video_external'" class="text-sm font-medium text-navy-800 sm:col-span-2">
                        {{ t('app.courses.instructor.external_url') }}
                        <input v-model="lessonForm.external_url" :class="inputClass" placeholder="https://www.youtube.com/watch?v=..." />
                        <span class="mt-1 block text-xs text-navy-500">{{ t('app.courses.instructor.external_note') }}</span>
                    </label>
                    <label v-if="lessonForm.type === 'quiz'" class="text-sm font-medium text-navy-800 sm:col-span-2">
                        {{ t('app.courses.instructor.quiz_json') }}
                        <textarea v-model="lessonForm.quiz_json" :class="[inputClass, 'font-mono text-xs']" rows="10" />
                    </label>
                    <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.courses.instructor.lesson_content') }}
                        <textarea v-model="lessonForm.content_en" :class="inputClass" rows="4" />
                    </label>
                    <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800 sm:col-span-2">
                        {{ t('app.courses.instructor.add_lesson') }}
                    </button>
                </form>
            </section>

            <section class="mt-10 grid gap-8 lg:grid-cols-2">
                <div class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.instructor.students') }}</h2>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="e in enrollments" :key="e.uuid" class="flex justify-between gap-3 py-3">
                            <span class="text-navy-800">{{ e.student?.name }} · {{ e.course?.title }}</span>
                            <span class="text-navy-500">{{ e.progress_percent }}% · {{ t('app.courses.status.' + e.status) }}</span>
                        </li>
                    </ul>
                    <h2 class="mt-8 font-display text-xl font-semibold text-navy-900">{{ t('app.courses.instructor.quiz_results') }}</h2>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="a in attempts" :key="a.uuid" class="flex justify-between gap-3 py-3">
                            <span class="text-navy-800">#{{ a.attempt_number }}</span>
                            <span :class="a.passed ? 'text-success-700' : 'text-warning-700'">{{ a.score_percent }}% · {{ a.passed ? t('app.courses.quiz.passed') : t('app.courses.quiz.failed') }}</span>
                        </li>
                    </ul>
                    <h2 class="mt-8 font-display text-xl font-semibold text-navy-900">{{ t('app.courses.instructor.reviews') }}</h2>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="r in reviews" :key="r.id" class="py-3">
                            <p class="font-medium text-navy-900">{{ r.student_name }} · {{ r.rating }}/5 · {{ r.course_title }}</p>
                            <p v-if="r.body" class="mt-1 text-navy-700">{{ r.body }}</p>
                        </li>
                    </ul>
                </div>

                <div class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.instructor.grading') }}</h2>
                    <div v-for="s in submissions" :key="s.uuid" class="mt-4 rounded-control border border-navy-100 p-4">
                        <p class="text-sm font-medium text-navy-900">{{ s.student?.name }} · {{ s.lesson_title }} · {{ s.course_title }}</p>
                        <p class="mt-1 text-xs text-navy-500">{{ t('app.courses.status.' + s.status) }}<span v-if="s.score !== null"> · {{ s.score }}/{{ s.max_score }}</span></p>
                        <p v-if="s.content" class="mt-2 whitespace-pre-line text-sm text-navy-700">{{ s.content }}</p>
                        <a v-if="s.has_file" :href="`/courses/instructor/submissions/${s.uuid}/file`" class="mt-2 inline-block text-sm font-medium text-royal-700 underline">
                            {{ t('app.courses.assignment.download_file') }}
                        </a>
                        <div class="mt-3 grid gap-2 sm:grid-cols-3">
                            <select :value="gradeForms[s.uuid]?.status || 'graded'" :class="inputClass"
                                @change="gradeForms[s.uuid] = { ...(gradeForms[s.uuid] || {}), status: $event.target.value }">
                                <option value="graded">{{ t('app.courses.status.graded') }}</option>
                                <option value="needs_resubmission">{{ t('app.courses.status.needs_resubmission') }}</option>
                            </select>
                            <input type="number" min="0" :max="s.max_score" :class="inputClass" :placeholder="`0-${s.max_score}`"
                                @input="gradeForms[s.uuid] = { ...(gradeForms[s.uuid] || {}), score: $event.target.value }" />
                            <input :class="inputClass" :placeholder="t('app.courses.assignment.feedback')"
                                @input="gradeForms[s.uuid] = { ...(gradeForms[s.uuid] || {}), feedback: $event.target.value }" />
                        </div>
                        <button type="button" class="mt-3 min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800" @click="grade(s)">
                            {{ t('app.courses.assignment.grade') }}
                        </button>
                    </div>
                </div>
            </section>

            <section class="mt-10 grid gap-8 lg:grid-cols-2">
                <div class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.earnings') }}</h2>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="e in earnings" :key="e.id" class="flex justify-between gap-3 py-3">
                            <span class="text-navy-800">{{ e.reference }} · {{ e.status }}</span>
                            <span class="font-medium text-navy-900">{{ formatMoney(e.net_paisa, 'NPR', locale) }}</span>
                        </li>
                    </ul>
                    <h3 class="mt-6 font-semibold text-navy-900">{{ t('app.courses.withdraw') }}</h3>
                    <p class="mt-1 text-xs text-navy-500">{{ t('app.courses.instructor.min_withdrawal') }}: {{ formatMoney(min_withdrawal_paisa, 'NPR', locale) }}</p>
                    <form class="mt-3 grid gap-3" @submit.prevent="withdraw">
                        <input v-model="withdrawForm.amount_npr" type="number" min="0" step="0.01" :class="inputClass" :placeholder="t('app.courses.amount_npr')" />
                        <select v-model="withdrawForm.payout_method_id" :class="inputClass">
                            <option value="">{{ t('app.courses.instructor.payout_methods') }}</option>
                            <option v-for="m in payout_methods" :key="m.id" :value="m.id">{{ m.type }} · {{ m.masked_account }}</option>
                        </select>
                        <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.courses.withdraw') }}</button>
                    </form>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="w in withdrawals" :key="w.uuid" class="flex justify-between py-2">
                            <span class="text-navy-700">{{ w.status }}</span>
                            <span class="font-medium text-navy-900">{{ formatMoney(w.amount_paisa, 'NPR', locale) }}</span>
                        </li>
                    </ul>
                </div>
                <div class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.instructor.payout_methods') }}</h2>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="m in payout_methods" :key="m.id" class="py-3 text-navy-800">{{ m.type }} · {{ m.account_name }} · {{ m.masked_account }}</li>
                    </ul>
                    <form class="mt-5 grid gap-3" @submit.prevent="addPayoutMethod">
                        <select v-model="payoutForm.type" :class="inputClass">
                            <option value="bank">Bank</option>
                            <option value="esewa">eSewa</option>
                            <option value="khalti">Khalti</option>
                            <option value="fonepay">FonePay</option>
                        </select>
                        <input v-model="payoutForm.account_name" :class="inputClass" :placeholder="t('app.courses.instructor.account_name')" required />
                        <input v-model="payoutForm.account_number" :class="inputClass" :placeholder="t('app.courses.instructor.account_number')" required />
                        <input v-model="payoutForm.bank_name" :class="inputClass" placeholder="Bank name" />
                        <button type="submit" class="min-h-11 rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">
                            {{ t('app.courses.instructor.add_payout_method') }}
                        </button>
                    </form>
                </div>
            </section>
        </main>
    </AppLayout>
</template>
