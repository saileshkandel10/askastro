<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: undefined },
});
</script>

<template>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <h1 class="font-display text-3xl font-semibold leading-tight text-navy-900">{{ title }}</h1>
            <div class="gold-rule mt-3 w-20" aria-hidden="true" />
            <p v-if="subtitle" class="mt-3 max-w-2xl text-sm text-navy-600">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.actions" class="flex shrink-0 flex-wrap gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
