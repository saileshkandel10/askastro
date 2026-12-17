<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Award, CheckCircle2, Lock, PlayCircle } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    course: { type: Object, required: true },
    enrollment: { type: Object, default: null },
    attempts: { type: Array, default: () => [] },
    submissions: { type: Array, default: () => [] },
    certificate: { type: Object, default: null },
    certificate_eligible: { type: Boolean, default: false },
});
const { t } = useI18n();
const allLessons = computed(() => props.course.sections.flatMap((s) => s.lessons));
const initial = allLessons.value.find((l) => l.id === props.enrollment?.last_lesson_id)
    || allLessons.value.find((l) => l.progress_status !== 'completed')
    || allLessons.value[0] || null;
const selectedId = ref(initial?.id || null);
const lesson = computed(() => allLessons.value.find((l) => l.id === selectedId.value) || null);
const quizAnswers = reactive({});
const assignment = reactive({ content: '', file: null });

const lessonAttempts = computed(() => props.attempts.filter((a) => a.lesson_id === lesson.value?.id));
const latestAttempt = computed(() => lessonAttempts.value[0] || null);
const lessonSubmissions = computed(() => props.submissions.filter((s) => s.lesson_id === lesson.value?.id));

function selectLesson(l) {
    selectedId.value = l.id;
    if (props.enrollment) {
        router.post(`/courses/lessons/${l.id}/progress`, { completed: false }, { preserveScroll: true, preserveState: true });
    }
}
function markComplete() {
    router.post(`/courses/lessons/${lesson.value.id}/progress`, { completed: true }, { preserveScroll: true });
}
function toggleAnswer(question, optionId, checked) {
    const current = quizAnswers[question.id] || [];
    if (question.type === 'multiple') {
        quizAnswers[question.id] = checked ? [...current, optionId] : current.filter((id) => id !== optionId);
    } else {
        quizAnswers[question.id] = [optionId];
    }
}
function submitQuiz() {
    router.post(`/courses/lessons/${lesson.value.id}/quiz-attempt`, { answers: quizAnswers }, { preserveScroll: true });
}
function submitAssignment() {
    const data = new FormData();
    data.append('content', assignment.content || '');
    if (assignment.file) data.append('file', assignment.file);
    router.post(`/courses/lessons/${lesson.value.id}/assignment`, data, { preserveScroll: true, forceFormData: true });
}
function resultFor(questionId) {
    return latestAttempt.value?.results?.find((r) => r.question_id === questionId) || null;
}
</script>

<template>
    <AppLayout>
        <Head :title="course.title" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="font-display text-3xl font-semibold text-navy-900">{{ course.title }}</h1>
                    <p class="mt-1 text-sm text-navy-500">{{ course.instructor?.display_name }}</p>
                </div>
                <div v-if="enrollment" class="min-w-48">
                    <p class="text-sm text-navy-600">{{ t('app.courses.progress') }}: {{ enrollment.progress_percent }}%</p>
                    <div class="mt-2 h-2 rounded-full bg-navy-100"><div class="h-2 rounded-full bg-gold-500" :style="{ width: enrollment.progress_percent + '%' }" /></div>
                </div>
            </div>

            <div v-if="certificate" class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-card border border-gold-300 bg-ivory-50 p-5">
                <p class="flex items-center gap-2 font-medium text-navy-900">
                    <Award class="h-5 w-5 text-gold-600" aria-hidden="true" />
                    {{ t('app.courses.certificate') }} · {{ certificate.verification_code }}
                </p>
                <a :href="`/courses/certificates/${certificate.uuid}/pdf`" class="inline-flex min-h-11 items-center rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                    {{ t('app.courses.download_certificate') }}
                </a>
            </div>
            <p v-else-if="enrollment && course.certificate_enabled" class="mt-6 rounded-control bg-ivory-100 px-4 py-3 text-sm text-navy-700">
                {{ t('app.courses.certificate_not_yet') }}
            </p>

            <div class="mt-8 grid gap-8 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <article v-if="lesson" class="rounded-card border border-navy-100 bg-white p-6 shadow-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-2xl font-semibold text-navy-900">{{ lesson.title }}</h2>
                            <AppBadge v-if="lesson.is_preview" tone="gold">{{ t('app.courses.preview') }}</AppBadge>
                            <AppBadge v-if="lesson.progress_status === 'completed'" tone="success">{{ t('app.courses.completed') }}</AppBadge>
                        </div>

                        <div v-if="lesson.embed_url" class="mt-5 aspect-video w-full overflow-hidden rounded-control bg-navy-900">
                            <iframe :src="lesson.embed_url" class="h-full w-full" allowfullscreen :title="lesson.title" />
                        </div>
                        <p v-if="lesson.type === 'video_external'" class="mt-3 text-xs text-navy-500">{{ t('app.courses.external_video_note') }}</p>
                        <video v-if="lesson.type === 'video_upload' && lesson.file_url" :src="lesson.file_url" controls class="mt-5 w-full rounded-control bg-navy-900" />
                        <a v-if="lesson.type === 'pdf' && lesson.file_url" :href="lesson.file_url" target="_blank" rel="noopener"
                            class="mt-5 inline-flex min-h-11 items-center rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">
                            {{ t('app.courses.download_pdf') }}
                        </a>
                        <div v-if="lesson.content" class="mt-5 whitespace-pre-line leading-relaxed text-navy-700">{{ lesson.content }}</div>

                        <section v-if="lesson.type === 'quiz' && lesson.quiz" class="mt-6">
                            <p class="text-sm text-navy-600">
                                {{ t('app.courses.quiz.pass_percent', { percent: lesson.quiz.pass_percent }) }}
                                · {{ lesson.quiz.max_attempts ? t('app.courses.quiz.max_attempts', { count: lesson.quiz.max_attempts }) : t('app.courses.quiz.unlimited_attempts') }}
                            </p>
                            <p v-if="latestAttempt" class="mt-3 rounded-control px-4 py-3 text-sm font-medium"
                                :class="latestAttempt.passed ? 'bg-success-50 text-success-800' : 'bg-warning-50 text-warning-800'">
                                {{ t('app.courses.quiz.your_score', { percent: latestAttempt.score_percent }) }}
                                · {{ latestAttempt.passed ? t('app.courses.quiz.passed') : t('app.courses.quiz.failed') }}
                            </p>
                            <div v-for="(question, qi) in lesson.quiz.questions" :key="question.id" class="mt-5 rounded-control border border-navy-100 p-4">
                                <p class="font-medium text-navy-900">{{ qi + 1 }}. {{ question.question }}
                                    <span class="text-xs text-navy-400">({{ t('app.courses.quiz.points', { count: question.points }) }})</span>
                                </p>
                                <label v-for="option in question.options" :key="option.id" class="mt-2 flex min-h-11 items-center gap-2 text-navy-800">
                                    <input :type="question.type === 'multiple' ? 'checkbox' : 'radio'"
                                        :name="`q-${question.id}`" class="h-4 w-4 accent-gold-600"
                                        :checked="(quizAnswers[question.id] || []).includes(option.id)"
                                        @change="toggleAnswer(question, option.id, $event.target.checked)" />
                                    {{ option.text }}
                                    <span v-if="resultFor(question.id)?.correct_option_ids?.includes(option.id)" class="text-xs font-semibold text-success-700">
                                        {{ t('app.courses.quiz.correct_answer') }}
                                    </span>
                                </label>
                                <p v-if="resultFor(question.id)?.explanation" class="mt-2 text-sm text-navy-600">
                                    {{ t('app.courses.quiz.explanation') }}: {{ resultFor(question.id).explanation }}
                                </p>
                            </div>
                            <button v-if="enrollment" type="button" class="mt-5 min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800" @click="submitQuiz">
                                {{ t('app.courses.quiz.submit_answers') }}
                            </button>
                            <p v-if="lessonAttempts.length" class="mt-3 text-sm text-navy-500">
                                {{ t('app.courses.quiz.attempts') }}: {{ lessonAttempts.map((a) => a.score_percent + '%').join(', ') }}
                            </p>
                        </section>

                        <section v-if="lesson.type === 'assignment'" class="mt-6">
                            <div v-for="submission in lessonSubmissions" :key="submission.uuid" class="mb-4 rounded-control border border-navy-100 p-4">
                                <p class="text-sm font-medium text-navy-800">
                                    {{ t('app.courses.status.' + submission.status) }}
                                    <span v-if="submission.score !== null"> · {{ t('app.courses.assignment.score', { score: submission.score, max: submission.max_score }) }}</span>
                                </p>
                                <p v-if="submission.content" class="mt-2 whitespace-pre-line text-navy-700">{{ submission.content }}</p>
                                <p v-if="submission.feedback" class="mt-2 text-sm text-navy-600">
                                    {{ t('app.courses.assignment.feedback') }}: {{ submission.feedback }}
                                </p>
                            </div>
                            <form v-if="enrollment" class="grid gap-3" @submit.prevent="submitAssignment">
                                <textarea v-model="assignment.content" :class="inputClass" rows="5" :placeholder="t('app.courses.assignment.your_submission')" />
                                <label class="text-sm text-navy-700">{{ t('app.courses.assignment.attach_file') }}
                                    <input type="file" class="mt-1 block w-full text-sm" @change="assignment.file = $event.target.files[0]" />
                                </label>
                                <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                                    {{ t('app.courses.assignment.submit') }}
                                </button>
                            </form>
                        </section>

                        <div v-if="enrollment && !['quiz','assignment'].includes(lesson.type)" class="mt-6">
                            <button type="button" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800" @click="markComplete">
                                {{ t('app.courses.mark_complete') }}
                            </button>
                        </div>
                        <p v-else-if="enrollment" class="mt-6 text-xs text-navy-500">{{ t('app.courses.mark_incomplete_note') }}</p>
                        <Link v-else :href="`/courses/${course.slug}`" class="mt-6 inline-flex min-h-11 items-center rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                            {{ t('app.courses.enroll_now') }}
                        </Link>
                    </article>
                </div>

                <aside>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.courses.curriculum') }}</h2>
                    <div v-for="section in course.sections" :key="section.id" class="mt-4 rounded-card border border-navy-100 bg-white">
                        <h3 class="border-b border-navy-50 px-4 py-3 font-semibold text-navy-900">{{ section.title }}</h3>
                        <ul class="divide-y divide-navy-50">
                            <li v-for="l in section.lessons" :key="l.id">
                                <button type="button" class="flex w-full items-center gap-2 px-4 py-3 text-left text-sm hover:bg-ivory-50"
                                    :class="l.id === selectedId ? 'bg-gold-50 font-semibold text-navy-900' : 'text-navy-700'"
                                    :disabled="!enrollment && !l.is_preview" @click="selectLesson(l)">
                                    <CheckCircle2 v-if="l.progress_status === 'completed'" class="h-4 w-4 shrink-0 text-success-600" aria-hidden="true" />
                                    <PlayCircle v-else-if="enrollment || l.is_preview" class="h-4 w-4 shrink-0 text-gold-600" aria-hidden="true" />
                                    <Lock v-else class="h-4 w-4 shrink-0 text-navy-300" aria-hidden="true" />
                                    <span class="flex-1">{{ l.title }}</span>
                                    <span class="text-xs text-navy-400">{{ t('app.courses.lesson_type_' + l.type) }}</span>
                                </button>
                            </li>
                        </ul>
                    </div>
                </aside>
            </div>
        </main>
    </AppLayout>
</template>
