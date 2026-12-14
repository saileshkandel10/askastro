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
    user: { type: Object, default: null },
    roles: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    locales: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const isEdit = computed(() => !!props.user);
const title = computed(() => (isEdit.value ? t('app.admin.edit_user') : t('app.admin.create_user')));

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    phone: props.user?.phone ?? '',
    password: '',
    password_confirmation: '',
    locale: props.user?.locale ?? 'en',
    status: props.user?.status ?? 'active',
    roles: props.user?.roles ?? ['customer'],
});

function submit() {
    if (isEdit.value) {
        form.put(`/admin/users/${props.user.id}`, { preserveScroll: true });
    } else {
        form.post('/admin/users', { preserveScroll: true });
    }
}
</script>

<template>
    <AdminLayout active="users">
        <Head :title="title" />
        <PageHeader :title="title" :subtitle="t('app.admin.users_subtitle')">
            <template #actions>
                <AppButton href="/admin/users" variant="outline">{{ t('app.common.back') }}</AppButton>
            </template>
        </PageHeader>

        <AppCard class="mt-8 max-w-3xl">
            <form class="space-y-5" @submit.prevent="submit">
                <div class="grid gap-5 sm:grid-cols-2">
                    <FormField id="name" :label="t('auth.fields.name')" :error="form.errors.name">
                        <input id="name" v-model="form.name" :class="inputClass" autocomplete="name" required />
                    </FormField>
                    <FormField id="email" :label="t('auth.fields.email')" :error="form.errors.email">
                        <input id="email" v-model="form.email" type="email" :class="inputClass" autocomplete="email" required />
                    </FormField>
                    <FormField id="phone" :label="t('app.profile.phone')" :error="form.errors.phone">
                        <input id="phone" v-model="form.phone" :class="inputClass" autocomplete="tel" />
                    </FormField>
                    <FormField id="locale" :label="t('app.profile.locale')" :error="form.errors.locale">
                        <select id="locale" v-model="form.locale" :class="inputClass">
                            <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
                        </select>
                    </FormField>
                    <FormField id="password" :label="isEdit ? t('auth.fields.new_password') : t('auth.fields.password')"
                        :error="form.errors.password" :hint="isEdit ? t('app.admin.password_optional_hint') : undefined">
                        <input id="password" v-model="form.password" type="password" :class="inputClass"
                            autocomplete="new-password" :required="!isEdit" />
                    </FormField>
                    <FormField id="password_confirmation" :label="t('auth.fields.password_confirmation')"
                        :error="form.errors.password_confirmation">
                        <input id="password_confirmation" v-model="form.password_confirmation" type="password"
                            :class="inputClass" autocomplete="new-password" :required="!isEdit" />
                    </FormField>
                    <FormField id="status" :label="t('app.common.status')" :error="form.errors.status">
                        <select id="status" v-model="form.status" :class="inputClass">
                            <option v-for="status in statuses" :key="status" :value="status">
                                {{ t(`app.admin.status_${status}`) }}
                            </option>
                        </select>
                    </FormField>
                </div>

                <fieldset>
                    <legend class="text-sm font-semibold text-navy-800">{{ t('app.admin.assign_roles') }}</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        <label v-for="role in roles" :key="role.slug"
                            class="flex min-h-11 items-center gap-2.5 rounded-control border border-navy-100 bg-ivory-50 px-3 py-2 text-sm">
                            <input v-model="form.roles" type="checkbox" :value="role.slug"
                                class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                            {{ t(`app.roles.${role.slug}`, role.name) }}
                        </label>
                    </div>
                    <p v-if="form.errors.roles" role="alert" class="mt-1 text-sm text-danger-700">{{ form.errors.roles }}</p>
                </fieldset>

                <div class="flex gap-2">
                    <AppButton type="submit" :loading="form.processing">
                        <Save class="h-4 w-4" aria-hidden="true" />{{ t('app.common.save') }}
                    </AppButton>
                    <AppButton href="/admin/users" variant="ghost">{{ t('app.common.cancel') }}</AppButton>
                </div>
            </form>
        </AppCard>
    </AdminLayout>
</template>
