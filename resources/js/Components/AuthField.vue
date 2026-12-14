<script setup>
defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    type: { type: String, default: 'text' },
    autocomplete: { type: String, default: undefined },
    error: { type: String, default: undefined },
});

const model = defineModel({ type: String, default: '' });
</script>

<template>
    <div>
        <label :for="id" class="block text-sm font-semibold text-navy-800">{{ label }}</label>
        <input
            :id="id"
            v-model="model"
            :type="type"
            :autocomplete="autocomplete"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="error ? `${id}-error` : undefined"
            required
            class="mt-1.5 min-h-11 w-full rounded-control border border-navy-200 bg-white px-3.5 py-2.5 text-navy-900 placeholder:text-navy-300 focus:border-gold-500 focus:outline-none focus:ring-2 focus:ring-gold-500/40"
        />
        <p v-if="error" :id="`${id}-error`" role="alert" class="mt-1 text-sm text-danger-700">{{ error }}</p>
    </div>
</template>
