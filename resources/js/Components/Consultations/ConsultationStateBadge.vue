<script setup>
import { useI18n } from 'vue-i18n';
import AppBadge from '@/Components/ui/AppBadge.vue';
import { stateTone } from '@/composables/consultations';

defineProps({
    state: { type: String, required: true },
});
const { t } = useI18n();
</script>

<template>
    <AppBadge :tone="stateTone(state)">{{ t(`app.consultation.states.${state}`, state) }}</AppBadge>
</template>
