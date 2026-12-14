<script setup>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Languages } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';

const page = usePage();
const { t } = useI18n();

const locales = computed(() => page.props.locales || {});
const current = computed(() => page.props.locale || 'en');

function change(event) {
    router.post('/locale', { locale: event.target.value }, { preserveScroll: true });
}
</script>

<template>
    <label class="inline-flex items-center gap-1.5 text-sm">
        <Languages class="h-4 w-4 shrink-0" aria-hidden="true" />
        <span class="sr-only">{{ t('app.nav.language') }}</span>
        <select
            :value="current"
            :aria-label="t('app.nav.language')"
            class="min-h-11 rounded-control border border-navy-200 bg-white px-2.5 py-2 text-sm font-medium text-navy-900 focus:border-gold-500 focus:outline-none focus:ring-2 focus:ring-gold-500/40"
            @change="change"
        >
            <option v-for="(name, code) in locales" :key="code" :value="code">
                {{ name }}
            </option>
        </select>
    </label>
</template>
