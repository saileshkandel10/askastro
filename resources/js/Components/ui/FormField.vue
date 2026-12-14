<script setup>
defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    error: { type: String, default: undefined },
    hint: { type: String, default: undefined },
});
</script>

<template>
    <div>
        <label :for="id" class="block text-sm font-semibold text-navy-800">{{ label }}</label>
        <div class="mt-1.5">
            <slot :described-by="error ? `${id}-error` : hint ? `${id}-hint` : undefined" :invalid="!!error" />
        </div>
        <p v-if="hint && !error" :id="`${id}-hint`" class="mt-1 text-xs text-navy-500">{{ hint }}</p>
        <p v-if="error" :id="`${id}-error`" role="alert" class="mt-1 text-sm text-danger-700">{{ error }}</p>
    </div>
</template>
