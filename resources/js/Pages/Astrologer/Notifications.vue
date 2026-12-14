<script setup>
import { Head, router } from '@inertiajs/vue3';
import { Bell } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';

defineProps({
    notifications: { type: Array, required: true },
    pagination: { type: Object, required: true },
});
const { t } = useI18n();
function markRead() {
    router.post('/astrologer/notifications/read', {}, { preserveScroll: true });
}
</script>

<template>
    <AstrologerLayout active="notifications">
        <Head :title="t('app.astrologer.notifications')" />
        <PageHeader :title="t('app.astrologer.notifications')">
            <template #actions>
                <AppButton type="button" variant="secondary" @click="markRead">{{ t('app.astrologer.mark_all_read') }}</AppButton>
            </template>
        </PageHeader>
        <AppCard v-if="notifications.length" class="mt-6">
            <article v-for="n in notifications" :key="n.id" class="border-b border-navy-100 py-4 last:border-0">
                <p :class="['font-semibold', n.read_at ? 'text-navy-600' : 'text-navy-900']">{{ n.data?.subject }}</p>
                <p class="mt-1 text-navy-700">{{ n.data?.body }}</p>
                <p class="mt-1 text-sm text-navy-500">{{ n.created_at }}</p>
            </article>
        </AppCard>
        <EmptyState v-else class="mt-8" :icon="Bell" :title="t('app.astrologer.no_notifications')" />
        <div class="mt-6">
            <Pagination :links="pagination.links" :previous-label="t('app.common.previous')" :next-label="t('app.common.next')" :nav-label="t('app.common.pagination')" />
        </div>
    </AstrologerLayout>
</template>
