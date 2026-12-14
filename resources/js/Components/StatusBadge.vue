<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppBadge from '@/Components/ui/AppBadge.vue';

const props = defineProps({ status: { type: String, default: 'active' } });
const { t } = useI18n();
const tone = computed(() => ({ active: 'success', suspended: 'warning', deactivated: 'danger' })[props.status] || 'neutral');
</script>

<template>
    <AppBadge :tone="tone">{{ t(`app.admin.status_${status}`) }}</AppBadge>
</template>
