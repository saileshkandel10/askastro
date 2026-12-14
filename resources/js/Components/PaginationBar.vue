<script setup>
import { useI18n } from 'vue-i18n';
import Pagination from '@/Components/ui/Pagination.vue';

defineProps({ paginator: { type: Object, required: true } });
const { t } = useI18n();
</script>

<template>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <p v-if="paginator.total" class="text-sm text-navy-500">
            {{ t('app.common.showing', { from: paginator.from ?? 0, to: paginator.to ?? 0, total: paginator.total }) }}
        </p>
        <Pagination
            :links="paginator.links"
            :previous-label="t('app.common.previous')"
            :next-label="t('app.common.next')"
            :nav-label="t('app.common.pagination')"
        />
    </div>
</template>
