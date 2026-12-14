<script setup>
import { Head } from '@inertiajs/vue3';
import { WifiOff } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';

const { t } = useI18n();
</script>

<template>
    <AppLayout>
        <Head :title="t('app.offline.title')" />
        <div class="mx-auto max-w-md">
            <EmptyState :icon="WifiOff" :title="t('app.offline.title')" :body="t('app.offline.body')">
                <template #actions>
                    <AppButton href="/">{{ t('app.offline.retry') }}</AppButton>
                </template>
            </EmptyState>
        </div>
    </AppLayout>
</template>
