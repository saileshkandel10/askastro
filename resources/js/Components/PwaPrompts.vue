<script setup>
import { Download, RefreshCw, X } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import {
    applyUpdate,
    dismissInstall,
    dismissUpdate,
    installPromptEvent,
    promptInstall,
    updateRegistration,
} from '@/composables/pwa';

const { t } = useI18n();
</script>

<template>
    <div v-if="updateRegistration" class="fixed inset-x-4 bottom-4 z-50 mx-auto max-w-md rounded-card bg-navy-900 p-4 text-white shadow-raised" role="status">
        <p class="text-sm font-medium">{{ t('app.phase11.pwa.update_available') }}</p>
        <div class="mt-3 flex items-center gap-2">
            <button type="button" class="inline-flex min-h-11 items-center gap-1.5 rounded-control bg-gold-500 px-4 py-2 text-sm font-semibold text-navy-950 hover:bg-gold-400" @click="applyUpdate">
                <RefreshCw class="h-4 w-4" aria-hidden="true" />{{ t('app.phase11.pwa.update_now') }}
            </button>
            <button type="button" class="inline-flex min-h-11 items-center rounded-control px-3 py-2 text-sm text-navy-100 hover:bg-white/10" @click="dismissUpdate">
                {{ t('app.phase11.pwa.later') }}
            </button>
        </div>
    </div>
    <div v-else-if="installPromptEvent" class="fixed inset-x-4 bottom-4 z-50 mx-auto max-w-md rounded-card bg-navy-900 p-4 text-white shadow-raised" role="status">
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm font-medium">{{ t('app.phase11.pwa.install_prompt') }}</p>
            <button type="button" class="rounded-control p-1 text-navy-100 hover:bg-white/10" :aria-label="t('app.phase11.pwa.dismiss')" @click="dismissInstall">
                <X class="h-4 w-4" aria-hidden="true" />
            </button>
        </div>
        <button type="button" class="mt-3 inline-flex min-h-11 items-center gap-1.5 rounded-control bg-gold-500 px-4 py-2 text-sm font-semibold text-navy-950 hover:bg-gold-400" @click="promptInstall">
            <Download class="h-4 w-4" aria-hidden="true" />{{ t('app.phase11.pwa.install') }}
        </button>
    </div>
</template>
