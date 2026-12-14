<script setup>
import { Head } from '@inertiajs/vue3';
import { Wrench } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';

defineProps({ message: { type: String, default: '' } });
const { t } = useI18n();

function retry() {
    window.location.reload();
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.maintenance.title')" />
        <div class="mx-auto max-w-md animate-fade-up">
            <AppCard class="text-center shadow-raised">
                <Wrench class="mx-auto h-10 w-10 text-gold-600" aria-hidden="true" />
                <h1 class="mt-4 font-display text-3xl font-semibold text-navy-900">{{ t('app.maintenance.title') }}</h1>
                <div class="gold-rule mx-auto mt-3 w-20" aria-hidden="true" />
                <p class="mt-3 text-sm text-navy-600">{{ message || t('app.maintenance.body') }}</p>
                <AppButton class="mt-6" size="lg" @click="retry">{{ t('app.maintenance.retry') }}</AppButton>
            </AppCard>
        </div>
    </AppLayout>
</template>
