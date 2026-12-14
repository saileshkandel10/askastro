<script setup>
import { MoonStar } from 'lucide-vue-next';

defineProps({
    name: { type: String, required: true },
    dark: { type: Boolean, default: true },
    logoUrl: { type: String, default: null },
});
</script>

<template>
    <span class="inline-flex items-center gap-2.5">
        <img v-if="logoUrl" :src="logoUrl" :alt="name" class="h-9 w-9 rounded-full object-contain ring-1 ring-gold-500/50" />
        <span v-else class="flex h-9 w-9 items-center justify-center rounded-full bg-gold-500/15 ring-1 ring-gold-500/50">
            <MoonStar class="h-5 w-5 text-gold-400" aria-hidden="true" />
        </span>
        <span :class="['font-display text-lg font-bold tracking-wide', dark ? 'text-white' : 'text-navy-900']">
            {{ name }}
        </span>
    </span>
</template>
