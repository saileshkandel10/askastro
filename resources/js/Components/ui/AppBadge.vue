<script setup>
import { computed } from 'vue';

const props = defineProps({
    tone: { type: String, default: 'royal' }, // royal|gold|success|warning|danger|neutral|online|busy|offline
    dot: { type: Boolean, default: false },
});

const tones = {
    royal: 'bg-royal-100 text-royal-800 ring-royal-200',
    gold: 'bg-gold-100 text-gold-800 ring-gold-200',
    success: 'bg-success-50 text-success-700 ring-success-600/20',
    warning: 'bg-warning-50 text-warning-700 ring-warning-600/20',
    danger: 'bg-danger-50 text-danger-700 ring-danger-600/20',
    neutral: 'bg-navy-50 text-navy-700 ring-navy-100',
    online: 'bg-success-50 text-success-700 ring-success-600/20',
    busy: 'bg-warning-50 text-warning-700 ring-warning-600/20',
    offline: 'bg-navy-50 text-navy-500 ring-navy-100',
};
const dots = { online: 'bg-success-600', busy: 'bg-warning-600', offline: 'bg-navy-300' };
const showDot = computed(() => props.dot || ['online', 'busy', 'offline'].includes(props.tone));
</script>

<template>
    <span :class="['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1', tones[tone]]">
        <span v-if="showDot" :class="['h-1.5 w-1.5 rounded-full', dots[tone] || 'bg-current']" aria-hidden="true" />
        <slot />
    </span>
</template>
