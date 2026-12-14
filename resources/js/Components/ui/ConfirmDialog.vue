<script setup>
import { ref, watch } from 'vue';
import { TriangleAlert } from 'lucide-vue-next';
import AppButton from './AppButton.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    body: { type: String, default: undefined },
    confirmLabel: { type: String, required: true },
    cancelLabel: { type: String, required: true },
    danger: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
});

const emit = defineEmits(['confirm', 'cancel']);
const dialog = ref(null);

watch(
    () => props.open,
    (open) => {
        if (open && dialog.value && !dialog.value.open) dialog.value.showModal();
        if (!open && dialog.value?.open) dialog.value.close();
    },
);
</script>

<template>
    <dialog
        ref="dialog"
        class="w-[calc(100%-2rem)] max-w-md rounded-card bg-white p-0 text-navy-900 shadow-raised backdrop:bg-navy-950/60"
        :aria-labelledby="'confirm-dialog-title'"
        @cancel.prevent="emit('cancel')"
        @close="emit('cancel')"
    >
        <div class="p-6">
            <div class="flex items-start gap-3">
                <span :class="['rounded-full p-2', danger ? 'bg-danger-50 text-danger-700' : 'bg-gold-100 text-gold-700']">
                    <TriangleAlert class="h-5 w-5" aria-hidden="true" />
                </span>
                <div>
                    <h2 id="confirm-dialog-title" class="font-display text-xl font-semibold">{{ title }}</h2>
                    <p v-if="body" class="mt-1 text-sm text-navy-600">{{ body }}</p>
                </div>
            </div>
            <div class="mt-6 flex flex-wrap justify-end gap-2">
                <AppButton variant="outline" @click="emit('cancel')">{{ cancelLabel }}</AppButton>
                <AppButton :variant="danger ? 'danger' : 'primary'" :loading="loading" @click="emit('confirm')">
                    {{ confirmLabel }}
                </AppButton>
            </div>
        </div>
    </dialog>
</template>
