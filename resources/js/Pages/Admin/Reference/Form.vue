<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    resource: { type: String, required: true },
    fields: { type: Array, required: true },
    row: { type: Object, default: null },
});
const { t } = useI18n();
const isEdit = computed(() => !!props.row);
const resourceTitle = computed(() => t(`app.admin.${props.resource === 'locales' ? 'languages' : props.resource}`));
const title = computed(() => `${isEdit.value ? t('app.admin.edit_record') : t('app.admin.create_record')} — ${resourceTitle.value}`);
const base = computed(() => `/admin/${props.resource}`);

const initial = {};
for (const field of props.fields) {
    initial[field.name] = props.row?.[field.name]
        ?? (field.type === 'checkbox' ? field.name === 'is_active' : field.type === 'number' ? 0 : '');
}
const form = useForm(initial);

function submit() {
    if (isEdit.value) form.put(`${base.value}/${props.row.id}`, { preserveScroll: true });
    else form.post(base.value, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout :active="resource">
        <Head :title="title" />
        <PageHeader :title="title" :subtitle="t(`app.admin.${resource}_subtitle`)">
            <template #actions><AppButton :href="base" variant="outline">{{ t('app.common.back') }}</AppButton></template>
        </PageHeader>

        <AppCard class="mt-8 max-w-2xl">
            <form class="space-y-5" @submit.prevent="submit">
                <template v-for="field in fields" :key="field.name">
                    <label v-if="field.type === 'checkbox'"
                        class="flex min-h-11 items-center gap-2.5 rounded-control border border-navy-100 bg-ivory-50 px-3 py-2 text-sm font-medium">
                        <input v-model="form[field.name]" type="checkbox"
                            class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                        {{ t(field.label) }}
                    </label>
                    <FormField v-else :id="field.name" :label="t(field.label)" :error="form.errors[field.name]">
                        <select v-if="field.type === 'select'" :id="field.name" v-model="form[field.name]" :class="inputClass">
                            <option v-for="(label, value) in field.options" :key="value" :value="value">{{ label }}</option>
                        </select>
                        <input v-else :id="field.name" v-model="form[field.name]"
                            :type="field.type === 'number' ? 'number' : 'text'" :class="inputClass" />
                    </FormField>
                    <p v-if="field.type === 'checkbox' && form.errors[field.name]" role="alert" class="text-sm text-danger-700">
                        {{ form.errors[field.name] }}
                    </p>
                </template>

                <div class="flex gap-2">
                    <AppButton type="submit" :loading="form.processing">
                        <Save class="h-4 w-4" aria-hidden="true" />{{ t('app.common.save') }}
                    </AppButton>
                    <AppButton :href="base" variant="ghost">{{ t('app.common.cancel') }}</AppButton>
                </div>
            </form>
        </AppCard>
    </AdminLayout>
</template>
