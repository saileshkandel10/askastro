<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

defineProps({
    instructors: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const reasons = reactive({});
const commissions = reactive({});

function review(instructor, action) {
    router.post(`/admin/courses/instructors/${instructor.id}/review`, { action, reason: reasons[instructor.id] || null }, { preserveScroll: true });
}
function saveCommission(instructor) {
    const value = commissions[instructor.id];
    router.put(`/admin/courses/instructors/${instructor.id}/commission`, {
        commission_percent_bps: value === '' || value === undefined ? null : Number(value),
    }, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout>
        <Head :title="t('app.courses.admin.instructors')" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.courses.admin.instructors')" />
            <Link href="/admin/courses" class="mt-2 inline-block font-medium text-royal-700 underline">{{ t('app.courses.admin.title') }}</Link>
            <div class="mt-6 grid gap-4">
                <article v-for="instructor in instructors" :key="instructor.id" class="rounded-card border border-navy-100 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-display text-xl font-semibold text-navy-900">{{ instructor.display_name }}</h3>
                            <p class="mt-1 text-sm text-navy-500">
                                {{ instructor.user?.name }} · {{ instructor.user?.email }} · {{ instructor.contact_phone }}
                            </p>
                            <p v-if="instructor.headline" class="mt-1 text-sm font-medium text-gold-700">{{ instructor.headline }}</p>
                            <p v-if="instructor.bio" class="mt-2 max-w-2xl whitespace-pre-line text-sm text-navy-700">{{ instructor.bio }}</p>
                            <p class="mt-2 text-xs text-navy-500">
                                {{ (instructor.languages || []).join(', ') }} · {{ (instructor.expertise || []).join(', ') }}
                                · {{ instructor.payout_method }} {{ instructor.payout_details_masked || '' }}
                            </p>
                            <p v-if="instructor.review_reason" class="mt-1 text-sm text-warning-800">{{ instructor.review_reason }}</p>
                            <ul class="mt-2 text-sm">
                                <li v-for="doc in instructor.documents" :key="doc.id">
                                    <a :href="`/courses/instructor/apply/documents/${doc.id}/download`" class="font-medium text-royal-700 underline">
                                        {{ doc.type }} · {{ doc.original_name }}
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <AppBadge tone="gold">{{ t('app.courses.status.' + instructor.status) }}</AppBadge>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <input v-model="reasons[instructor.id]" :class="[inputClass, 'max-w-xs']" :placeholder="t('app.courses.reason')" />
                        <button v-if="instructor.status === 'submitted'" type="button" class="min-h-11 rounded-control border border-navy-200 px-4 font-medium hover:bg-ivory-100" @click="review(instructor, 'start_review')">{{ t('app.courses.admin.start_review') }}</button>
                        <button v-if="['submitted','under_review'].includes(instructor.status)" type="button" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50 hover:bg-royal-800" @click="review(instructor, 'approve')">{{ t('app.courses.admin.approve') }}</button>
                        <button v-if="['submitted','under_review'].includes(instructor.status)" type="button" class="min-h-11 rounded-control border border-warning-400 px-4 font-medium hover:bg-warning-50" @click="review(instructor, 'needs_correction')">{{ t('app.courses.admin.needs_correction') }}</button>
                        <button v-if="['submitted','under_review'].includes(instructor.status)" type="button" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium hover:bg-danger-50" @click="review(instructor, 'reject')">{{ t('app.courses.admin.reject') }}</button>
                        <button v-if="instructor.status === 'approved'" type="button" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium hover:bg-danger-50" @click="review(instructor, 'suspend')">{{ t('app.courses.admin.suspend') }}</button>
                        <button v-if="instructor.status === 'suspended'" type="button" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50 hover:bg-royal-800" @click="review(instructor, 'reactivate')">{{ t('app.courses.admin.reactivate') }}</button>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <input v-model="commissions[instructor.id]" type="number" min="0" max="10000" :class="[inputClass, 'max-w-xs']"
                            :placeholder="t('app.courses.admin.commission_override_bps')" />
                        <button type="button" class="min-h-11 rounded-control border border-gold-500 px-4 font-semibold text-navy-900 hover:bg-gold-50" @click="saveCommission(instructor)">
                            {{ t('app.courses.save') }}
                        </button>
                        <span v-if="instructor.commission_percent_bps !== null" class="text-sm text-navy-500">{{ instructor.commission_percent_bps }} bps</span>
                    </div>
                </article>
            </div>
        </main>
    </AdminLayout>
</template>
