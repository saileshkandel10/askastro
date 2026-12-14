<script setup>
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

/**
 * Laravel paginator links: [{ url, label, active }] plus prev/next labels
 * passed in already translated (no hardcoded strings in components).
 */
defineProps({
    links: { type: Array, default: () => [] },
    previousLabel: { type: String, required: true },
    nextLabel: { type: String, required: true },
    navLabel: { type: String, required: true },
});
</script>

<template>
    <nav v-if="links.length > 3" class="flex flex-wrap items-center gap-1" :aria-label="navLabel">
        <template v-for="(link, i) in links" :key="i">
            <span
                v-if="!link.url"
                class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-control px-2 text-sm text-navy-300"
                aria-hidden="true"
            >
                <ChevronLeft v-if="i === 0" class="h-4 w-4" />
                <ChevronRight v-else-if="i === links.length - 1" class="h-4 w-4" />
                <template v-else>{{ link.label }}</template>
            </span>
            <Link
                v-else
                :href="link.url"
                preserve-scroll
                :aria-current="link.active ? 'page' : undefined"
                :aria-label="i === 0 ? previousLabel : i === links.length - 1 ? nextLabel : undefined"
                :class="[
                    'inline-flex min-h-9 min-w-9 items-center justify-center rounded-control px-2 text-sm font-medium',
                    link.active
                        ? 'bg-royal-800 text-white'
                        : 'bg-white text-navy-700 ring-1 ring-navy-100 hover:ring-gold-500',
                ]"
            >
                <ChevronLeft v-if="i === 0" class="h-4 w-4" aria-hidden="true" />
                <ChevronRight v-else-if="i === links.length - 1" class="h-4 w-4" aria-hidden="true" />
                <template v-else>{{ link.label }}</template>
            </Link>
        </template>
    </nav>
</template>
