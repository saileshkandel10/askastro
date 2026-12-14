<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from 'lucide-vue-next';

const page = usePage();
const success = computed(() => page.props.flash?.success);
const error = computed(() => page.props.flash?.error);
</script>

<template>
    <div v-if="success" role="status" class="flex items-center justify-center gap-2 bg-success-50 px-4 py-2.5 text-center text-sm font-medium text-success-700">
        <CircleCheck class="h-4 w-4 shrink-0" aria-hidden="true" />{{ success }}
    </div>
    <div v-if="error" role="alert" class="flex items-center justify-center gap-2 bg-danger-50 px-4 py-2.5 text-center text-sm font-medium text-danger-700">
        <CircleAlert class="h-4 w-4 shrink-0" aria-hidden="true" />{{ error }}
    </div>
</template>
