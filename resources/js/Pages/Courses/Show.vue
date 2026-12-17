<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Award, GraduationCap, Lock, PlayCircle } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    course: { type: Object, required: true },
    enrollment: { type: Object, default: null },
    wallet: { type: Object, default: null },
    enabled: { type: Boolean, default: true },
});
const { t, locale } = useI18n();
const page = usePage();
const isAuthed = computed(() => !!page.props.auth?.user);
const previewLesson = ref(null);
const reviewForm = reactive({ rating: 5, title: '', body: '' });

function enroll() {
    router.post(`/courses/${props.course.slug}/enroll`, { idempotency_key: `web-${Date.now()}-${Math.random().toString(36).slice(2)}` });
}
function submitReview() {
    router.post(`/courses/${props.course.slug}/review`, { ...reviewForm }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="course.title" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <div class="grid gap-10 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gold-700">{{ course.category?.name }}</p>
                    <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 sm:text-4xl">{{ course.title }}</h1>
                    <p v-if="course.subtitle" class="mt-2 text-lg text-navy-600">{{ course.subtitle }}</p>
                    <p class="mt-3 text-sm text-navy-500">
                        {{ t('app.courses.instructor_label') }}: <span class="font-medium text-navy-800">{{ course.instructor?.display_name }}</span>
                        · {{ t('app.courses.difficulty_' + course.difficulty) }}
                        · {{ t('app.courses.language_' + course.language) }}
                        · {{ t('app.courses.lessons_count', { count: course.lessons_count ?? 0 }) }}
                        · {{ t('app.courses.students_count', { count: course.enrollments_count ?? 0 }) }}
                        <span v-if="course.rating_avg"> · {{ course.rating_avg }} ({{ t('app.courses.reviews_count', { count: course.reviews_count ?? 0 }) }})</span>
                    </p>

                    <div v-if="course.trailer_embed_url" class="mt-6 aspect-video w-full overflow-hidden rounded-card bg-navy-900">
                        <iframe :src="course.trailer_embed_url" class="h-full w-full" allowfullscreen :title="t('app.courses.trailer')" />
                    </div>
                    <img v-else-if="course.thumbnail_url" :src="course.thumbnail_url" :alt="course.title" class="mt-6 aspect-video w-full rounded-card object-cover" />

                    <section v-if="previewLesson" class="mt-6 rounded-card border border-gold-300 bg-ivory-50 p-5">
                        <h2 class="font-display text-xl font-semibold text-navy-900">{{ previewLesson.title }}</h2>
                        <AppBadge tone="gold" class="mt-2">{{ t('app.courses.preview') }}</AppBadge>
                        <div v-if="previewLesson.embed_url" class="mt-4 aspect-video w-full overflow-hidden rounded-control bg-navy-900">
                            <iframe :src="previewLesson.embed_url" class="h-full w-full" allowfullscreen :title="previewLesson.title" />
                        </div>
                        <video v-else-if="previewLesson.file_url && previewLesson.type === 'video_upload'" :src="previewLesson.file_url" controls class="mt-4 w-full rounded-control" />
                        <p v-if="previewLesson.content" class="mt-4 whitespace-pre-line text-navy-700">{{ previewLesson.content }}</p>
                        <a v-if="previewLesson.file_url && previewLesson.type === 'pdf'" :href="previewLesson.file_url" target="_blank" rel="noopener" class="mt-4 inline-block font-medium text-royal-700 underline">{{ t('app.courses.download_pdf') }}</a>
                    </section>

                    <section v-if="course.description" class="mt-8">
                        <p class="whitespace-pre-line leading-relaxed text-navy-700">{{ course.description }}</p>
                    </section>
                    <section v-if="course.outcomes" class="mt-8">
                        <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.courses.what_you_learn') }}</h2>
                        <p class="mt-3 whitespace-pre-line text-navy-700">{{ course.outcomes }}</p>
                    </section>
                    <section v-if="course.requirements" class="mt-8">
                        <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.courses.requirements') }}</h2>
                        <p class="mt-3 whitespace-pre-line text-navy-700">{{ course.requirements }}</p>
                    </section>
                    <section v-if="course.instructor" class="mt-8 rounded-card border border-navy-100 bg-white p-5">
                        <h2 class="font-display text-xl font-semibold text-navy-900">{{ course.instructor.display_name }}</h2>
                        <p v-if="course.instructor.headline" class="mt-1 text-sm font-medium text-gold-700">{{ course.instructor.headline }}</p>
                        <p v-if="course.instructor.bio" class="mt-2 whitespace-pre-line text-navy-700">{{ course.instructor.bio }}</p>
                    </section>

                    <section class="mt-10">
                        <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.courses.curriculum') }}</h2>
                        <div v-for="section in course.sections" :key="section.id" class="mt-4 rounded-card border border-navy-100 bg-white">
                            <h3 class="border-b border-navy-50 px-5 py-3 font-semibold text-navy-900">{{ section.title }}</h3>
                            <ul class="divide-y divide-navy-50">
                                <li v-for="lesson in section.lessons" :key="lesson.id" class="flex items-center justify-between gap-3 px-5 py-3">
                                    <span class="flex items-center gap-2 text-navy-800">
                                        <PlayCircle v-if="lesson.is_preview || enrollment" class="h-4 w-4 text-gold-600" aria-hidden="true" />
                                        <Lock v-else class="h-4 w-4 text-navy-300" aria-hidden="true" />
                                        {{ lesson.title }}
                                        <span class="text-xs text-navy-400">{{ t('app.courses.lesson_type_' + lesson.type) }}</span>
                                    </span>
                                    <button v-if="lesson.is_preview" type="button" class="text-sm font-medium text-royal-700 underline" @click="previewLesson = lesson">
                                        {{ t('app.courses.preview') }}
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section class="mt-10">
                        <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.courses.reviews') }}</h2>
                        <p v-if="!course.reviews?.length" class="mt-3 text-navy-500">{{ t('app.courses.no_reviews') }}</p>
                        <article v-for="review in course.reviews" :key="review.id" class="mt-4 rounded-card border border-navy-100 bg-white p-5">
                            <p class="font-semibold text-navy-900">{{ review.student_name }} · {{ review.rating }}/5</p>
                            <p v-if="review.title" class="mt-1 font-medium text-navy-800">{{ review.title }}</p>
                            <p v-if="review.body" class="mt-1 whitespace-pre-line text-navy-700">{{ review.body }}</p>
                        </article>
                        <form v-if="enrollment" class="mt-6 grid gap-3 rounded-card border border-navy-100 bg-white p-5" @submit.prevent="submitReview">
                            <h3 class="font-semibold text-navy-900">{{ t('app.courses.write_review') }}</h3>
                            <label class="text-sm text-navy-700">{{ t('app.courses.your_rating') }}
                                <select v-model.number="reviewForm.rating" :class="inputClass">
                                    <option v-for="n in [5,4,3,2,1]" :key="n" :value="n">{{ n }}</option>
                                </select>
                            </label>
                            <input v-model="reviewForm.title" :class="inputClass" :placeholder="t('app.courses.review_title')" />
                            <textarea v-model="reviewForm.body" :class="inputClass" rows="3" :placeholder="t('app.courses.review_body')" />
                            <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.courses.submit_review') }}</button>
                        </form>
                    </section>
                </div>

                <aside class="h-fit rounded-card border border-navy-100 bg-white p-6 shadow-sm lg:sticky lg:top-24">
                    <p class="font-display text-3xl font-semibold text-navy-900">
                        <span v-if="course.is_free" class="text-success-700">{{ t('app.courses.free') }}</span>
                        <span v-else>{{ formatMoney(course.price_paisa, course.currency, locale) }}</span>
                    </p>
                    <p v-if="course.compare_price_paisa > course.price_paisa" class="mt-1 text-navy-400 line-through">{{ formatMoney(course.compare_price_paisa, course.currency, locale) }}</p>
                    <p v-if="course.certificate_enabled" class="mt-4 flex items-center gap-2 text-sm text-navy-700">
                        <Award class="h-4 w-4 text-gold-600" aria-hidden="true" />{{ t('app.courses.certificate_included') }}
                    </p>
                    <p class="mt-2 flex items-center gap-2 text-sm text-navy-700">
                        <GraduationCap class="h-4 w-4 text-gold-600" aria-hidden="true" />{{ t('app.courses.lessons_count', { count: course.lessons_count ?? 0 }) }}
                    </p>
                    <div v-if="enrollment" class="mt-6">
                        <p class="text-sm text-navy-600">{{ t('app.courses.progress') }}: {{ enrollment.progress_percent }}%</p>
                        <div class="mt-2 h-2 rounded-full bg-navy-100"><div class="h-2 rounded-full bg-gold-500" :style="{ width: enrollment.progress_percent + '%' }" /></div>
                        <Link :href="`/courses/learn/${course.slug}`" class="mt-4 flex min-h-11 items-center justify-center rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.courses.continue_learning') }}</Link>
                    </div>
                    <div v-else-if="isAuthed" class="mt-6">
                        <p v-if="wallet && !course.is_free" class="text-sm text-navy-600">
                            {{ t('app.courses.wallet_balance') }}: {{ formatMoney(wallet.available_paisa + wallet.promo_paisa, 'NPR', locale) }}
                        </p>
                        <button type="button" :disabled="!enabled" class="mt-3 min-h-11 w-full rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800 disabled:opacity-50" @click="enroll">
                            {{ t('app.courses.enroll_now') }}
                        </button>
                        <p v-if="!course.is_free" class="mt-3 text-xs leading-relaxed text-navy-500">{{ t('app.courses.wallet_note') }}</p>
                        <Link v-if="!course.is_free" href="/wallet" class="mt-2 inline-block text-sm font-medium text-royal-700 underline">{{ t('app.courses.recharge_wallet') }}</Link>
                    </div>
                    <Link v-else href="/login" class="mt-6 flex min-h-11 items-center justify-center rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.courses.login_to_enroll') }}</Link>
                </aside>
            </div>
        </main>
    </AppLayout>
</template>
