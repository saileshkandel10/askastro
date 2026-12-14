<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';
import { usePermissions } from '@/composables/permissions';

const props = defineProps({
    astrologer: { type: Object, required: true },
    history: { type: Array, default: () => [] },
});
const { t } = useI18n();
const { can } = usePermissions();
const reason = ref('');
const pendingAction = ref(null);

function run(action) {
    const needsReason = ['reject', 'request-corrections', 'suspend'].includes(action);
    router.post(`/admin/astrologers/${props.astrologer.id}/${action}`,
        needsReason ? { reason: reason.value } : {}, { preserveScroll: true });
    pendingAction.value = null;
}
const tone = (s) => ({ approved: 'success', pending: 'warning', rejected: 'danger', suspended: 'danger', corrections_requested: 'warning', draft: 'neutral' }[s] ?? 'neutral');
</script>

<template>
    <AdminLayout active="astrologers">
        <Head :title="astrologer.display_name ?? t('app.astrologer.admin_astrologers')" />
        <PageHeader :title="astrologer.display_name ?? ''" :subtitle="astrologer.headline ?? ''">
            <template #actions>
                <AppBadge :tone="tone(astrologer.status)">{{ t(`app.astrologer.status_${astrologer.status}`) }}</AppBadge>
            </template>
        </PageHeader>

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.about') }}</h2>
                    <p class="mt-2 whitespace-pre-line text-navy-700">{{ astrologer.bio }}</p>
                    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="font-semibold text-navy-500">{{ t('app.dashboard.email') }}</dt><dd>{{ astrologer.email }}</dd></div>
                        <div><dt class="font-semibold text-navy-500">{{ t('app.astrologer.experience_years') }}</dt><dd>{{ astrologer.experience_years }}</dd></div>
                        <div><dt class="font-semibold text-navy-500">{{ t('app.astrologer.timezone') }}</dt><dd>{{ astrologer.timezone }}</dd></div>
                        <div><dt class="font-semibold text-navy-500">{{ t('app.astrologer.completion') }}</dt><dd>{{ astrologer.profile_completion }}%</dd></div>
                    </dl>
                    <h3 class="mt-5 text-sm font-semibold text-navy-800">{{ t('app.astrologer.specializations') }}</h3>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <AppBadge v-for="s in astrologer.specializations" :key="s.slug" tone="royal">{{ s.name }}</AppBadge>
                    </div>
                    <h3 class="mt-5 text-sm font-semibold text-navy-800">{{ t('app.astrologer.languages') }}</h3>
                    <p class="mt-1 text-navy-700">{{ astrologer.languages.map((l) => l.name).join(' · ') }}</p>
                    <h3 class="mt-5 text-sm font-semibold text-navy-800">{{ t('app.astrologer.qualifications') }}</h3>
                    <p class="mt-1 whitespace-pre-line text-navy-700">{{ astrologer.qualifications }}</p>
                </AppCard>

                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.documents') }}</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        <li v-for="doc in astrologer.documents" :key="doc.id" class="flex flex-wrap items-center justify-between gap-2 rounded-control bg-ivory-100 px-3 py-2">
                            <span><strong>{{ doc.type }}</strong> · {{ doc.original_name }}
                                <AppBadge tone="neutral" class="ml-2">{{ doc.verification_status }}</AppBadge>
                            </span>
                            <a :href="`/admin/astrologer-documents/${doc.id}`" target="_blank" rel="noopener" class="font-semibold text-royal-800 hover:underline">
                                {{ t('app.astrologer.view_document') }}
                            </a>
                        </li>
                    </ul>
                </AppCard>

                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.verification_history') }}</h2>
                    <table class="mt-3 w-full text-left text-sm">
                        <thead><tr class="border-b border-navy-100 text-navy-500">
                            <th class="py-2 pr-3">{{ t('app.astrologer.from_status') }}</th>
                            <th class="py-2 pr-3">{{ t('app.astrologer.to_status') }}</th>
                            <th class="py-2 pr-3">{{ t('app.astrologer.actor') }}</th>
                            <th class="py-2 pr-3">{{ t('app.astrologer.reason') }}</th>
                            <th class="py-2">{{ t('app.astrologer.when') }}</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="h in history" :key="h.id" class="border-b border-navy-50">
                                <td class="py-2 pr-3">{{ h.from_status ? t(`app.astrologer.status_${h.from_status}`) : '—' }}</td>
                                <td class="py-2 pr-3">{{ t(`app.astrologer.status_${h.to_status}`) }}</td>
                                <td class="py-2 pr-3">{{ h.actor ?? '—' }}</td>
                                <td class="py-2 pr-3">{{ h.reason ?? '—' }}</td>
                                <td class="py-2">{{ h.created_at }}</td>
                            </tr>
                        </tbody>
                    </table>
                </AppCard>
            </div>

            <div class="space-y-6">
                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.step_payout') }}</h2>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div><dt class="font-semibold text-navy-500">{{ t('app.astrologer.payout_method') }}</dt><dd>{{ astrologer.payout.method ?? '—' }}</dd></div>
                        <div><dt class="font-semibold text-navy-500">{{ t('app.astrologer.account_name') }}</dt><dd>{{ astrologer.payout.account_name ?? '—' }}</dd></div>
                        <div><dt class="font-semibold text-navy-500">{{ t('app.astrologer.account_number') }}</dt><dd>{{ astrologer.payout.account_number_masked ?? '—' }}</dd></div>
                        <div><dt class="font-semibold text-navy-500">{{ t('app.astrologer.bank_name') }}</dt><dd>{{ astrologer.payout.bank_name ?? '—' }}</dd></div>
                    </dl>
                    <p class="mt-3 text-xs text-navy-500">{{ t('app.astrologer.payout_masked_note') }}</p>
                </AppCard>

                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.common.actions') }}</h2>
                    <FormField id="reason" :label="t('app.astrologer.reason')" class="mt-3">
                        <textarea id="reason" v-model="reason" rows="3" :class="inputClass" />
                    </FormField>
                    <div class="mt-4 flex flex-col gap-2">
                        <AppButton v-if="astrologer.status === 'pending' && can('astrologers.approve')" type="button" @click="pendingAction = 'approve'">
                            {{ t('app.astrologer.approve') }}
                        </AppButton>
                        <AppButton v-if="astrologer.status === 'pending' && can('astrologers.request-corrections')" type="button" variant="secondary" @click="run('request-corrections')">
                            {{ t('app.astrologer.request_corrections') }}
                        </AppButton>
                        <AppButton v-if="astrologer.status === 'pending' && can('astrologers.reject')" type="button" variant="danger" @click="run('reject')">
                            {{ t('app.astrologer.reject') }}
                        </AppButton>
                        <AppButton v-if="astrologer.status === 'approved' && can('astrologers.suspend')" type="button" variant="danger" @click="run('suspend')">
                            {{ t('app.astrologer.suspend') }}
                        </AppButton>
                        <AppButton v-if="astrologer.status === 'suspended' && can('astrologers.reactivate')" type="button" @click="pendingAction = 'reactivate'">
                            {{ t('app.astrologer.reactivate') }}
                        </AppButton>
                    </div>
                </AppCard>
            </div>
        </div>

        <ConfirmDialog
            :open="pendingAction !== null"
            :title="t('app.astrologer.confirm_action')"
            :confirm-label="t('app.common.confirm')"
            :cancel-label="t('app.common.cancel')"
            @confirm="run(pendingAction)"
            @cancel="pendingAction = null"
        />
    </AdminLayout>
</template>
