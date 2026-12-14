<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], required: true },
    hint: { type: String, default: undefined },
    icon: { type: [Object, Function], default: undefined },
});
</script>

<template>
    <div class="rounded-card bg-white p-5 shadow-card ring-1 ring-navy-100">
        <div class="flex items-start justify-between gap-3">
            <p class="text-xs font-bold uppercase tracking-wider text-navy-500">{{ label }}</p>
            <span v-if="icon" class="rounded-full bg-gold-100 p-2 text-gold-700">
                <component :is="icon" class="h-4 w-4" aria-hidden="true" />
            </span>
        </div>
        <p class="mt-2 font-display text-3xl font-semibold text-navy-900">{{ value }}</p>
        <p v-if="hint" class="mt-1 text-sm text-navy-500">{{ hint }}</p>
    </div>
</template>
