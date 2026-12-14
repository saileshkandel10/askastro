<script setup>
defineProps({
    title: { type: String, required: true },
    body: { type: String, default: undefined },
    icon: { type: [Object, Function], default: undefined },
});
</script>

<template>
    <div class="rounded-card border border-dashed border-ivory-300 bg-ivory-50 px-6 py-10 text-center">
        <span v-if="icon" class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-royal-100 text-royal-800">
            <component :is="icon" class="h-6 w-6" aria-hidden="true" />
        </span>
        <h3 class="mt-4 font-display text-xl font-semibold text-navy-900">{{ title }}</h3>
        <p v-if="body" class="mx-auto mt-2 max-w-md text-sm text-navy-600">{{ body }}</p>
        <div v-if="$slots.actions" class="mt-5 flex flex-wrap justify-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
