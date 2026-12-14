<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

const props = defineProps({
    variant: { type: String, default: 'primary' }, // primary|secondary|ghost|danger|outline-light
    size: { type: String, default: 'md' }, // sm|md|lg
    href: { type: String, default: undefined },
    type: { type: String, default: 'button' },
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
});

const classes = computed(() => {
    const base = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-control font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold-500 disabled:cursor-not-allowed disabled:opacity-60';
    const sizes = { sm: 'px-3 py-1.5 text-sm min-h-9', md: 'px-4 py-2.5 text-sm', lg: 'px-6 py-3 text-base' };
    const variants = {
        primary: 'bg-gold-500 text-navy-950 shadow-gold hover:bg-gold-400',
        secondary: 'bg-royal-800 text-white hover:bg-royal-700',
        ghost: 'text-navy-800 hover:bg-ivory-200',
        danger: 'bg-danger-600 text-white hover:bg-danger-700',
        'outline-light': 'border border-white/40 text-white hover:bg-white/10',
        outline: 'border border-navy-200 bg-white text-navy-900 hover:border-gold-500 hover:text-royal-800',
    };
    return [base, sizes[props.size], variants[props.variant], props.block ? 'w-full' : ''];
});
</script>

<template>
    <Link v-if="href" :href="href" :class="classes" :aria-disabled="disabled || loading || undefined">
        <LoaderCircle v-if="loading" class="h-4 w-4 animate-spin" aria-hidden="true" />
        <slot />
    </Link>
    <button v-else :type="type" :disabled="disabled || loading" :class="classes">
        <LoaderCircle v-if="loading" class="h-4 w-4 animate-spin" aria-hidden="true" />
        <slot />
    </button>
</template>
