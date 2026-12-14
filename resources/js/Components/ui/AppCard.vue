<script setup>
defineProps({
    padded: { type: Boolean, default: true },
    tone: { type: String, default: 'light' }, // light|dark|ivory
});
</script>

<template>
    <section
        :class="[
            'rounded-card shadow-card ring-1',
            padded ? 'p-5 sm:p-6' : '',
            tone === 'dark'
                ? 'astro-hero text-white ring-white/10'
                : tone === 'ivory'
                  ? 'bg-ivory-50 text-navy-900 ring-ivory-200'
                  : 'bg-white text-navy-900 ring-navy-100',
        ]"
    >
        <slot />
    </section>
</template>
