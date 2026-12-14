<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Activity, Bot, CircleAlert, Crown, KeyRound, Settings2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatDateTime, inputClass } from '@/composables/forms';
import { formatMoney } from '@/composables/consultations';

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    plans: { type: Array, default: () => [] },
    analytics: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();

const form = useForm({
    enabled: !!props.settings.enabled,
    provider: props.settings.provider || 'openai_compatible',
    base_url: props.settings.base_url || '',
    api_key: '',
    model: props.settings.model || '',
    system_prompt: props.settings.system_prompt || '',
    prompt_en: props.settings.prompt_en || '',
    prompt_ne: props.settings.prompt_ne || '',
    prompt_hi: props.settings.prompt_hi || '',
    temperature: props.settings.temperature ?? 0.7,
    max_tokens: props.settings.max_tokens ?? 800,
    max_message_chars: props.settings.max_message_chars ?? 2000,
    daily_cap: props.settings.daily_cap ?? 50,
    price_per_message_paisa: props.settings.price_per_message_paisa ?? 500,
    free_daily_allowance: props.settings.free_daily_allowance ?? 3,
    subscription_enabled: !!props.settings.subscription_enabled,
    cost_per_1k_tokens_paisa: props.settings.cost_per_1k_tokens_paisa ?? 0,
});

const summary = computed(() => props.analytics.summary || {});
const money = (paisa) => formatMoney(paisa, 'NPR', locale.value);

function submitSettings() {
    form.transform((data) => ({
        ...data,
        temperature: Number(data.temperature),
        max_tokens: Number(data.max_tokens) || 0,
        max_message_chars: Number(data.max_message_chars) || 0,
        daily_cap: Number(data.daily_cap) || 0,
        price_per_message_paisa: Number(data.price_per_message_paisa) || 0,
        free_daily_allowance: Number(data.free_daily_allowance) || 0,
        cost_per_1k_tokens_paisa: Number(data.cost_per_1k_tokens_paisa) || 0,
        // Blank credential field means "leave unchanged" server-side.
        api_key: data.api_key || null,
    })).put('/admin/ai/settings', {
        preserveScroll: true,
        onSuccess: () => form.reset('api_key'),
    });
}

// ---- Plans CRUD ----
const editingPlan = ref(null);
const planForm = useForm({
    name: '', slug: '', description: '', price_paisa: 0, duration_days: 30,
    daily_allowance: '', total_allowance: '', premium: false, active: true, sort: 0,
});

function editPlan(plan) {
    editingPlan.value = plan;
    planForm.defaults({
        name: plan.name, slug: plan.slug, description: plan.description || '',
        price_paisa: plan.price_paisa, duration_days: plan.duration_days,
        daily_allowance: plan.daily_allowance ?? '', total_allowance: plan.total_allowance ?? '',
        premium: !!plan.premium, active: !!plan.active, sort: plan.sort ?? 0,
    });
    planForm.reset();
}

function newPlan() {
    editingPlan.value = null;
    planForm.defaults({
        name: '', slug: '', description: '', price_paisa: 0, duration_days: 30,
        daily_allowance: '', total_allowance: '', premium: false, active: true, sort: 0,
    });
    planForm.reset();
}

function submitPlan() {
    const transform = (data) => ({
        ...data,
        price_paisa: Number(data.price_paisa) || 0,
        duration_days: Number(data.duration_days) || 30,
        daily_allowance: data.daily_allowance === '' ? null : Number(data.daily_allowance),
        total_allowance: data.total_allowance === '' ? null : Number(data.total_allowance),
        sort: Number(data.sort) || 0,
    });
    if (editingPlan.value) {
        planForm.transform(transform).put(`/admin/ai/plans/${editingPlan.value.id}`, { preserveScroll: true });
    } else {
        planForm.transform(transform).post('/admin/ai/plans', {
            preserveScroll: true,
            onSuccess: () => newPlan(),
        });
    }
}

function deletePlan(plan) {
    router.delete(`/admin/ai/plans/${plan.id}`, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="ai">
        <Head :title="t('app.ai.admin.title')" />
        <PageHeader :title="t('app.ai.admin.title')" :subtitle="t('app.ai.admin.subtitle')" />

        <div v-if="!settings.available" class="mt-6 flex items-start gap-3 rounded-card bg-warning-50 p-4 ring-1 ring-warning-600/20" role="alert">
            <CircleAlert class="mt-0.5 h-5 w-5 shrink-0 text-warning-700" aria-hidden="true" />
            <p class="text-sm text-navy-800">{{ t('app.ai.unavailable_body') }}</p>
        </div>

        <!-- Analytics -->
        <section class="mt-6">
            <h2 class="flex items-center gap-2 font-display text-xl font-semibold text-navy-900">
                <Activity class="h-5 w-5 text-gold-600" aria-hidden="true" />{{ t('app.ai.admin.analytics') }}
            </h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard :label="t('app.ai.admin.messages_today')" :value="summary.today?.messages ?? 0" :icon="Bot" />
                <StatCard :label="t('app.ai.admin.messages_7d')" :value="summary.last_7d?.messages ?? 0" :icon="Bot" />
                <StatCard :label="t('app.ai.admin.messages_30d')" :value="summary.last_30d?.messages ?? 0" :icon="Bot" />
                <StatCard :label="t('app.ai.admin.failures_30d')" :value="summary.last_30d?.failures ?? 0" :icon="CircleAlert" />
                <StatCard :label="t('app.ai.admin.tokens_30d')" :value="(summary.last_30d?.total_tokens ?? 0).toLocaleString(locale)" :icon="Activity" />
                <StatCard :label="t('app.ai.admin.estimated_cost_30d')" :value="money(summary.last_30d?.estimated_cost_paisa ?? 0)" :icon="Activity" />
                <StatCard :label="t('app.ai.admin.revenue_30d')" :value="money(summary.last_30d?.revenue_charged_paisa ?? 0)" :icon="Activity" />
                <StatCard :label="t('app.ai.admin.active_subscriptions')" :value="analytics.active_subscriptions ?? 0" :icon="Crown" />
            </div>

            <div class="mt-6 grid gap-6 xl:grid-cols-2">
                <AppCard>
                    <h3 class="font-display text-lg font-semibold text-navy-900">{{ t('app.ai.admin.by_day') }}</h3>
                    <DataTable
                        class="mt-3"
                        :columns="[
                            { key: 'date', label: t('app.ai.admin.date') },
                            { key: 'messages', label: t('app.ai.admin.messages'), align: 'right' },
                            { key: 'failures', label: t('app.ai.admin.failures'), align: 'right' },
                            { key: 'total_tokens', label: t('app.ai.admin.tokens'), align: 'right' },
                            { key: 'revenue_charged_paisa', label: t('app.ai.admin.revenue'), align: 'right' },
                        ]"
                        :rows="analytics.by_day || []"
                        row-key="date"
                        :empty-text="t('app.ai.admin.no_data')"
                    >
                        <template #cell-total_tokens="{ value }">{{ value.toLocaleString(locale) }}</template>
                        <template #cell-revenue_charged_paisa="{ value }">{{ money(value) }}</template>
                    </DataTable>
                </AppCard>
                <AppCard>
                    <h3 class="font-display text-lg font-semibold text-navy-900">{{ t('app.ai.admin.top_users') }}</h3>
                    <DataTable
                        class="mt-3"
                        :columns="[
                            { key: 'user_name', label: t('app.ai.admin.user') },
                            { key: 'messages', label: t('app.ai.admin.messages'), align: 'right' },
                            { key: 'total_tokens', label: t('app.ai.admin.tokens'), align: 'right' },
                            { key: 'charged_paisa', label: t('app.ai.admin.revenue'), align: 'right' },
                        ]"
                        :rows="analytics.top_users || []"
                        row-key="user_id"
                        :empty-text="t('app.ai.admin.no_data')"
                    >
                        <template #cell-user_name="{ row }">{{ row.user_name || `#${row.user_id}` }}</template>
                        <template #cell-total_tokens="{ value }">{{ value.toLocaleString(locale) }}</template>
                        <template #cell-charged_paisa="{ value }">{{ money(value) }}</template>
                    </DataTable>
                    <h3 class="mt-6 font-display text-lg font-semibold text-navy-900">{{ t('app.ai.admin.recent_failures') }}</h3>
                    <ul class="mt-2 space-y-2 text-sm text-navy-700">
                        <li v-for="failure in analytics.recent_failures || []" :key="failure.id" class="flex flex-wrap items-center gap-2">
                            <AppBadge tone="danger">{{ failure.status }}</AppBadge>
                            <span>{{ failure.provider }} · {{ failure.model || '—' }}</span>
                            <span class="text-navy-500">{{ formatDateTime(failure.created_at, locale) }}</span>
                            <span class="w-full text-xs text-navy-500">{{ failure.error }}</span>
                        </li>
                        <li v-if="!(analytics.recent_failures || []).length" class="text-navy-500">{{ t('app.ai.admin.no_failures') }}</li>
                    </ul>
                </AppCard>
            </div>
        </section>

        <!-- Settings -->
        <AppCard class="mt-6">
            <h2 class="flex items-center gap-2 font-display text-xl font-semibold text-navy-900">
                <Settings2 class="h-5 w-5 text-gold-600" aria-hidden="true" />{{ t('app.ai.admin.settings') }}
            </h2>
            <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitSettings">
                <label class="flex items-center gap-2 text-sm font-medium text-navy-800">
                    <input v-model="form.enabled" type="checkbox" class="h-4 w-4 accent-royal-800" />
                    {{ t('app.ai.admin.enabled') }}
                </label>
                <label class="flex items-center gap-2 text-sm font-medium text-navy-800">
                    <input v-model="form.subscription_enabled" type="checkbox" class="h-4 w-4 accent-royal-800" />
                    {{ t('app.ai.admin.subscription_enabled') }}
                </label>
                <FormField id="ai-provider" :label="t('app.ai.admin.provider')" :error="form.errors.provider">
                    <select id="ai-provider" v-model="form.provider" :class="inputClass">
                        <option value="openai_compatible">OpenAI-compatible</option>
                    </select>
                </FormField>
                <FormField id="ai-model" :label="t('app.ai.admin.model')" :error="form.errors.model">
                    <input id="ai-model" v-model="form.model" type="text" :class="inputClass" />
                </FormField>
                <FormField id="ai-base-url" :label="t('app.ai.admin.base_url')" :error="form.errors.base_url">
                    <input id="ai-base-url" v-model="form.base_url" type="url" :class="inputClass" />
                </FormField>
                <FormField id="ai-api-key" :label="t('app.ai.admin.api_key')" :error="form.errors.api_key" :hint="settings.api_key_configured ? t('app.ai.admin.api_key_configured') : t('app.ai.admin.api_key_hint')">
                    <span class="relative block">
                        <KeyRound class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-navy-400" aria-hidden="true" />
                        <input id="ai-api-key" v-model="form.api_key" type="password" autocomplete="new-password" :class="`${inputClass} pl-10`" />
                    </span>
                </FormField>
                <FormField id="ai-temperature" :label="t('app.ai.admin.temperature')" :error="form.errors.temperature">
                    <input id="ai-temperature" v-model="form.temperature" type="number" step="0.1" min="0" max="2" :class="inputClass" />
                </FormField>
                <FormField id="ai-max-tokens" :label="t('app.ai.admin.max_tokens')" :error="form.errors.max_tokens">
                    <input id="ai-max-tokens" v-model="form.max_tokens" type="number" min="1" :class="inputClass" />
                </FormField>
                <FormField id="ai-max-chars" :label="t('app.ai.admin.max_message_chars')" :error="form.errors.max_message_chars">
                    <input id="ai-max-chars" v-model="form.max_message_chars" type="number" min="1" :class="inputClass" />
                </FormField>
                <FormField id="ai-daily-cap" :label="t('app.ai.admin.daily_cap')" :error="form.errors.daily_cap">
                    <input id="ai-daily-cap" v-model="form.daily_cap" type="number" min="0" :class="inputClass" />
                </FormField>
                <FormField id="ai-free" :label="t('app.ai.admin.free_daily_allowance')" :error="form.errors.free_daily_allowance">
                    <input id="ai-free" v-model="form.free_daily_allowance" type="number" min="0" :class="inputClass" />
                </FormField>
                <FormField id="ai-price" :label="t('app.ai.admin.price_per_message_paisa')" :error="form.errors.price_per_message_paisa">
                    <input id="ai-price" v-model="form.price_per_message_paisa" type="number" min="0" :class="inputClass" />
                </FormField>
                <FormField id="ai-cost" :label="t('app.ai.admin.cost_per_1k')" :error="form.errors.cost_per_1k_tokens_paisa">
                    <input id="ai-cost" v-model="form.cost_per_1k_tokens_paisa" type="number" min="0" :class="inputClass" />
                </FormField>
                <FormField id="ai-system-prompt" class="sm:col-span-2" :label="t('app.ai.admin.system_prompt')" :error="form.errors.system_prompt">
                    <textarea id="ai-system-prompt" v-model="form.system_prompt" rows="4" :class="inputClass" />
                </FormField>
                <FormField id="ai-prompt-en" :label="t('app.ai.admin.prompt_en')" :error="form.errors.prompt_en">
                    <textarea id="ai-prompt-en" v-model="form.prompt_en" rows="2" :class="inputClass" />
                </FormField>
                <FormField id="ai-prompt-ne" :label="t('app.ai.admin.prompt_ne')" :error="form.errors.prompt_ne">
                    <textarea id="ai-prompt-ne" v-model="form.prompt_ne" rows="2" :class="inputClass" />
                </FormField>
                <FormField id="ai-prompt-hi" :label="t('app.ai.admin.prompt_hi')" :error="form.errors.prompt_hi">
                    <textarea id="ai-prompt-hi" v-model="form.prompt_hi" rows="2" :class="inputClass" />
                </FormField>
                <div class="sm:col-span-2">
                    <AppButton type="submit" :loading="form.processing">{{ t('app.common.save') }}</AppButton>
                </div>
            </form>
        </AppCard>

        <!-- Plans -->
        <AppCard class="mt-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="flex items-center gap-2 font-display text-xl font-semibold text-navy-900">
                    <Crown class="h-5 w-5 text-gold-600" aria-hidden="true" />{{ t('app.ai.admin.plans') }}
                </h2>
                <AppButton size="sm" variant="outline" @click="newPlan">{{ t('app.ai.admin.add_plan') }}</AppButton>
            </div>
            <DataTable
                class="mt-4"
                :columns="[
                    { key: 'name', label: t('app.ai.admin.plan_name') },
                    { key: 'price_paisa', label: t('app.ai.admin.price_paisa'), align: 'right' },
                    { key: 'duration_days', label: t('app.ai.admin.duration_days'), align: 'right' },
                    { key: 'daily_allowance', label: t('app.ai.admin.daily_allowance'), align: 'right' },
                    { key: 'active', label: t('app.common.status') },
                    { key: 'actions', label: t('app.common.actions') },
                ]"
                :rows="plans"
                :empty-text="t('app.ai.admin.no_data')"
            >
                <template #cell-name="{ row }">
                    {{ row.name }}
                    <AppBadge v-if="row.premium" tone="gold" class="ml-2">{{ t('app.ai.premium') }}</AppBadge>
                </template>
                <template #cell-price_paisa="{ value }">{{ money(value) }}</template>
                <template #cell-daily_allowance="{ value }">{{ value ?? t('app.ai.admin.unlimited') }}</template>
                <template #cell-active="{ value }">
                    <AppBadge :tone="value ? 'success' : 'neutral'">{{ value ? t('app.common.active') : t('app.common.inactive') }}</AppBadge>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex gap-2">
                        <AppButton size="sm" variant="ghost" @click="editPlan(row)">{{ t('app.common.edit') }}</AppButton>
                        <AppButton size="sm" variant="ghost" @click="deletePlan(row)">{{ t('app.common.delete') }}</AppButton>
                    </div>
                </template>
            </DataTable>

            <form class="mt-6 grid gap-4 border-t border-navy-100 pt-6 sm:grid-cols-2" @submit.prevent="submitPlan">
                <h3 class="font-display text-lg font-semibold text-navy-900 sm:col-span-2">
                    {{ editingPlan ? t('app.ai.admin.edit_plan') : t('app.ai.admin.add_plan') }}
                </h3>
                <FormField id="plan-name" :label="t('app.ai.admin.plan_name')" :error="planForm.errors.name">
                    <input id="plan-name" v-model="planForm.name" type="text" required :class="inputClass" />
                </FormField>
                <FormField id="plan-slug" :label="t('app.ai.admin.slug')" :error="planForm.errors.slug">
                    <input id="plan-slug" v-model="planForm.slug" type="text" required :class="inputClass" />
                </FormField>
                <FormField id="plan-description" class="sm:col-span-2" :label="t('app.ai.admin.description')" :error="planForm.errors.description">
                    <textarea id="plan-description" v-model="planForm.description" rows="2" :class="inputClass" />
                </FormField>
                <FormField id="plan-price" :label="t('app.ai.admin.price_paisa')" :error="planForm.errors.price_paisa">
                    <input id="plan-price" v-model="planForm.price_paisa" type="number" min="0" required :class="inputClass" />
                </FormField>
                <FormField id="plan-days" :label="t('app.ai.admin.duration_days')" :error="planForm.errors.duration_days">
                    <input id="plan-days" v-model="planForm.duration_days" type="number" min="1" required :class="inputClass" />
                </FormField>
                <FormField id="plan-daily" :label="t('app.ai.admin.daily_allowance')" :error="planForm.errors.daily_allowance" :hint="t('app.ai.admin.allowance_hint')">
                    <input id="plan-daily" v-model="planForm.daily_allowance" type="number" min="1" :class="inputClass" />
                </FormField>
                <FormField id="plan-total" :label="t('app.ai.admin.total_allowance')" :error="planForm.errors.total_allowance" :hint="t('app.ai.admin.allowance_hint')">
                    <input id="plan-total" v-model="planForm.total_allowance" type="number" min="1" :class="inputClass" />
                </FormField>
                <FormField id="plan-sort" :label="t('app.ai.admin.sort')" :error="planForm.errors.sort">
                    <input id="plan-sort" v-model="planForm.sort" type="number" min="0" :class="inputClass" />
                </FormField>
                <div class="flex items-center gap-6">
                    <label class="flex items-center gap-2 text-sm font-medium text-navy-800">
                        <input v-model="planForm.premium" type="checkbox" class="h-4 w-4 accent-royal-800" />{{ t('app.ai.premium') }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-navy-800">
                        <input v-model="planForm.active" type="checkbox" class="h-4 w-4 accent-royal-800" />{{ t('app.common.active') }}
                    </label>
                </div>
                <div class="sm:col-span-2">
                    <AppButton type="submit" :loading="planForm.processing">{{ t('app.common.save') }}</AppButton>
                </div>
            </form>
        </AppCard>
    </AdminLayout>
</template>
