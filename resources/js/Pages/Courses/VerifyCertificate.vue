<script setup>
import { Head } from '@inertiajs/vue3';
import { Award, ShieldAlert } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';

defineProps({
    code: { type: String, default: '' },
    certificate: { type: Object, default: null },
});
const { t } = useI18n();
</script>

<template>
    <AppLayout>
        <Head :title="t('app.courses.verify_title')" />
        <main class="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.courses.verify_title')" />
            <div v-if="certificate" class="mt-8 rounded-card border border-gold-300 bg-white p-8 text-center shadow-sm">
                <Award class="mx-auto h-14 w-14 text-gold-600" aria-hidden="true" />
                <p class="mt-4 font-semibold text-success-700">{{ t('app.courses.verify_valid') }}</p>
                <h2 class="mt-4 font-display text-3xl font-semibold text-navy-900">{{ certificate.student_name }}</h2>
                <p class="mt-2 text-lg text-navy-700">{{ certificate.course_title }}</p>
                <p v-if="certificate.instructor_name" class="mt-2 text-sm text-navy-500">{{ t('app.courses.instructor_label') }}: {{ certificate.instructor_name }}</p>
                <p class="mt-2 text-sm text-navy-500">{{ t('app.courses.issued_at') }}: {{ certificate.issued_at?.slice(0, 10) }}</p>
                <p class="mt-4 text-sm font-medium text-royal-700">{{ t('app.courses.certificate_code') }}: {{ certificate.verification_code }}</p>
            </div>
            <div v-else class="mt-8 rounded-card border border-navy-100 bg-white p-8 text-center shadow-sm">
                <ShieldAlert class="mx-auto h-14 w-14 text-warning-600" aria-hidden="true" />
                <p class="mt-4 font-medium text-navy-800">{{ t('app.courses.verify_invalid') }}</p>
                <p class="mt-2 text-sm text-navy-500">{{ code }}</p>
            </div>
        </main>
    </AppLayout>
</template>
