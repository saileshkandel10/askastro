<script setup>
defineProps({
    eyebrow: { type: String, default: undefined },
    title: { type: String, required: true },
    subtitle: { type: String, default: undefined },
    align: { type: String, default: 'left' }, // left|center
    tone: { type: String, default: 'light' }, // light (on ivory/white) | dark (on navy)
});
</script>

<template>
    <div :class="align === 'center' ? 'mx-auto max-w-2xl text-center' : 'max-w-2xl'">
        <p v-if="eyebrow" class="text-xs font-bold uppercase tracking-[0.2em] text-gold-600">
            {{ eyebrow }}
        </p>
        <h2
            :class="[
                'mt-2 font-display text-3xl font-semibold leading-tight sm:text-4xl',
                tone === 'dark' ? 'text-white' : 'text-navy-900',
            ]"
        >
            {{ title }}
        </h2>
        <div :class="['gold-rule mt-4 w-24', align === 'center' ? 'mx-auto' : '']" aria-hidden="true" />
        <p v-if="subtitle" :class="['mt-4', tone === 'dark' ? 'text-navy-100' : 'text-navy-600']">
            {{ subtitle }}
        </p>
    </div>
</template>
