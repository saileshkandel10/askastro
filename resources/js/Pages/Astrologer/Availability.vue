<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Plus, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    astrologer: { type: Object, required: true },
    timezones: { type: Array, default: () => [] },
});
const { t } = useI18n();
const timezone = ref(props.astrologer.timezone);
const schedule = ref({ ...(props.astrologer.schedule ?? { slot_duration_minutes: 30, buffer_minutes: 0, minimum_notice_minutes: 60, max_advance_days: 30 }) });
const windows = ref((props.astrologer.availability ?? []).map((w) => ({ ...w })));
const exceptions = ref((props.astrologer.exceptions ?? []).map((e) => ({ ...e })));

function save() {
    router.put('/astrologer/availability', {
        timezone: timezone.value,
        schedule: schedule.value,
        windows: windows.value,
        exceptions: exceptions.value.map((e) => ({ ...e, start_time: e.start_time || null, end_time: e.end_time || null })),
    }, { preserveScroll: true });
}
</script>

<template>
    <AstrologerLayout active="availability">
        <Head :title="t('app.astrologer.availability')" />
        <PageHeader :title="t('app.astrologer.availability')" />

        <AppCard class="mt-6">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <FormField id="timezone" :label="t('app.astrologer.timezone')">
                    <select id="timezone" v-model="timezone" :class="inputClass">
                        <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
                    </select>
                </FormField>
                <FormField id="slot_duration" :label="t('app.astrologer.slot_duration')">
                    <select id="slot_duration" v-model.number="schedule.slot_duration_minutes" :class="inputClass">
                        <option v-for="m in [15, 20, 30, 45, 60, 90]" :key="m" :value="m">{{ m }}</option>
                    </select>
                </FormField>
                <FormField id="buffer" :label="t('app.astrologer.buffer_minutes')">
                    <input id="buffer" v-model.number="schedule.buffer_minutes" type="number" min="0" :class="inputClass" />
                </FormField>
                <FormField id="notice" :label="t('app.astrologer.minimum_notice')">
                    <input id="notice" v-model.number="schedule.minimum_notice_minutes" type="number" min="0" :class="inputClass" />
                </FormField>
                <FormField id="advance" :label="t('app.astrologer.max_advance_days')">
                    <input id="advance" v-model.number="schedule.max_advance_days" type="number" min="1" max="90" :class="inputClass" />
                </FormField>
            </div>
        </AppCard>

        <AppCard class="mt-6">
            <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.weekly_availability') }}</h2>
            <div v-for="(w, i) in windows" :key="i" class="mt-3 grid gap-2 sm:grid-cols-5">
                <select v-model.number="w.weekday" :class="inputClass" :aria-label="t('app.astrologer.weekly_availability')">
                    <option v-for="d in [0,1,2,3,4,5,6]" :key="d" :value="d">{{ t(`app.astrologer.weekday_${d}`) }}</option>
                </select>
                <input v-model="w.start_time" type="time" :class="inputClass" :aria-label="t('app.astrologer.start_time')" />
                <input v-model="w.end_time" type="time" :class="inputClass" :aria-label="t('app.astrologer.end_time')" />
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input v-model="w.is_break" type="checkbox" class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                    {{ t('app.astrologer.break_time') }}
                </label>
                <AppButton type="button" variant="ghost" @click="windows.splice(i, 1)">
                    <Trash2 class="h-4 w-4" aria-hidden="true" />{{ t('app.astrologer.remove') }}
                </AppButton>
            </div>
            <AppButton type="button" variant="secondary" class="mt-4"
                @click="windows.push({ weekday: 1, start_time: '09:00', end_time: '17:00', is_break: false })">
                <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.astrologer.add_window') }}
            </AppButton>
        </AppCard>

        <AppCard class="mt-6">
            <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.exceptions') }}</h2>
            <div v-for="(e, i) in exceptions" :key="i" class="mt-3 grid gap-2 sm:grid-cols-6">
                <input v-model="e.date" type="date" :class="inputClass" :aria-label="t('app.astrologer.date')" />
                <select v-model="e.type" :class="inputClass">
                    <option value="holiday">{{ t('app.astrologer.exception_holiday') }}</option>
                    <option value="custom">{{ t('app.astrologer.exception_custom') }}</option>
                    <option value="break">{{ t('app.astrologer.exception_break') }}</option>
                </select>
                <input v-model="e.start_time" type="time" :class="inputClass" :aria-label="t('app.astrologer.start_time')" />
                <input v-model="e.end_time" type="time" :class="inputClass" :aria-label="t('app.astrologer.end_time')" />
                <input v-model="e.reason" :class="inputClass" :aria-label="t('app.astrologer.reason')" :placeholder="t('app.astrologer.reason')" />
                <AppButton type="button" variant="ghost" @click="exceptions.splice(i, 1)">
                    <Trash2 class="h-4 w-4" aria-hidden="true" />{{ t('app.astrologer.remove') }}
                </AppButton>
            </div>
            <AppButton type="button" variant="secondary" class="mt-4"
                @click="exceptions.push({ date: '', type: 'holiday', start_time: '', end_time: '', reason: '' })">
                <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.astrologer.add_exception') }}
            </AppButton>
        </AppCard>

        <div class="mt-6">
            <AppButton type="button" @click="save">{{ t('app.astrologer.save') }}</AppButton>
        </div>
    </AstrologerLayout>
</template>
