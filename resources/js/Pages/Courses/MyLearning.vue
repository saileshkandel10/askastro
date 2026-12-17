<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Award, GraduationCap } from 'lucide-vue-next';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

defineProps({ enrollments: { type: Array, default: () => [] } });
const { t } = useI18n();
const refundReasons = reactive({});
function requestRefund(enrollment) {
    router.post(`/courses/enrollments/${enrollment.uuid}/refund`, { reason: refundReasons[enrollment.uuid] || '' }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.courses.my_learning')" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.courses.my_learning')" />
            <EmptyState v-if="enrollments.length === 0" class="mt-8" :icon="GraduationCap" :title="t('app.courses.my_learning_empty')" :body="t('app.courses.subtitle')" />
            <div v-else class="mt-8 grid gap-5 sm:grid-cols-2">
                <article v-for="enrollment in enrollments" :key="enrollment.uuid" class="rounded-card border border-navy-100 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="font-display text-xl font-semibold text-navy-900">{{ enrollment.course?.title }}</h2>
                        <span class="rounded-full bg-ivory-100 px-3 py-1 text-xs font-semibold text-navy-700">{{ t('app.courses.status.' + enrollment.status) }}</span>
                    </div>
                    <p class="mt-1 text-sm text-navy-500">{{ enrollment.course?.instructor?.display_name }}</p>
                    <p class="mt-4 text-sm text-navy-600">{{ t('app.courses.progress') }}: {{ enrollment.progress_percent }}%</p>
                    <div class="mt-2 h-2 rounded-full bg-navy-100"><div class="h-2 rounded-full bg-gold-500" :style="{ width: enrollment.progress_percent + '%' }" /></div>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <Link v-if="['active','completed'].includes(enrollment.status)" :href="`/courses/learn/${enrollment.course?.slug}`"
                            class="inline-flex min-h-11 items-center rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                            {{ t('app.courses.continue_learning') }}
                        </Link>
                        <a v-if="enrollment.certificate" :href="`/courses/certificates/${enrollment.certificate.uuid}/pdf`"
                            class="inline-flex min-h-11 items-center gap-2 rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">
                            <Award class="h-4 w-4" aria-hidden="true" />{{ t('app.courses.download_certificate') }}
                        </a>
                    </div>
                    <p v-if="enrollment.certificate" class="mt-3 text-xs text-navy-500">
                        {{ t('app.courses.certificate_code') }}: {{ enrollment.certificate.verification_code }}
                    </p>
                    <form v-if="enrollment.status === 'active'" class="mt-5 border-t border-navy-50 pt-4" @submit.prevent="requestRefund(enrollment)">
                        <p class="text-xs text-navy-500">{{ t('app.courses.refund_policy_note') }}</p>
                        <div class="mt-2 flex gap-2">
                            <input v-model="refundReasons[enrollment.uuid]" :class="inputClass" :placeholder="t('app.courses.refund_reason')" />
                            <button type="submit" class="min-h-11 shrink-0 rounded-control border border-navy-200 px-4 font-medium text-navy-800 hover:bg-ivory-100">{{ t('app.courses.refund') }}</button>
                        </div>
                    </form>
                </article>
            </div>
            <Link href="/courses" class="mt-8 inline-block font-medium text-royal-700 underline">{{ t('app.courses.browse_courses') }}</Link>
        </main>
    </AppLayout>
</template>
