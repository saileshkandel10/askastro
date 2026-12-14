<script setup>
import { reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Scale } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import { disputeTone, formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    disputes: { type: Array, default: () => [] },
    pagination: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();

const statusFilter = ref(props.filters?.status ?? '');
function applyFilter() {
    router.get('/admin/consultations/disputes', statusFilter.value ? { status: statusFilter.value } : {}, {
        preserveState: true,
        preserveScroll: true,
    });
}

// Per-dispute resolve forms (consultations.disputes.resolve).
const forms = reactive({});
const resolvingId = ref(null);
const resolveError = ref(null);
function formFor(dispute) {
    if (!forms[dispute.id]) forms[dispute.id] = { resolution: '', refund_npr: '' };
    return forms[dispute.id];
}
const isOpen = (d) => ['open', 'under_review'].includes(d.status);

function submitResolve(dispute) {
    const form = formFor(dispute);
    resolveError.value = null;
    resolvingId.value = dispute.id;
    router.post(`/admin/consultations/disputes/${dispute.id}/resolve`, {
        resolution: form.resolution,
        refund_paisa: form.refund_npr === '' ? undefined : Math.round(Number(form.refund_npr) * 100),
    }, {
        preserveScroll: true,
        onError: (errors) => {
            resolveError.value = Object.values(errors).flat().filter(Boolean).join(' ')
                || t('app.consultation.error_generic');
        },
        onFinish: () => { resolvingId.value = null; },
    });
}
</script>

<template>
    <AdminLayout active="consultation-disputes">
        <Head :title="t('app.consultation.disputes_title')" />
        <PageHeader :title="t('app.consultation.disputes_title')" :subtitle="t('app.consultation.disputes_subtitle')">
            <template #actions>
                <AppButton href="/admin/consultations" variant="outline">
                    <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                    {{ t('app.consultation.back_to_consultations') }}
                </AppButton>
            </template>
        </PageHeader>

        <form class="mt-6 flex flex-wrap items-end gap-3" @submit.prevent="applyFilter">
            <div>
                <label for="status-filter" class="block text-sm font-semibold text-navy-800">
                    {{ t('app.common.status') }}
                </label>
                <select id="status-filter" v-model="statusFilter" :class="[inputClass, 'mt-1.5 w-auto']" @change="applyFilter">
                    <option value="">{{ t('app.consultation.all_dispute_statuses') }}</option>
                    <option v-for="s in ['open', 'under_review', 'resolved', 'rejected']" :key="s" :value="s">
                        {{ t(`app.consultation.dispute_statuses.${s}`, s) }}
                    </option>
                </select>
            </div>
            <AppButton v-if="statusFilter" type="button" variant="ghost" @click="statusFilter = ''; applyFilter()">
                {{ t('app.common.clear_filters') }}
            </AppButton>
        </form>

        <p v-if="resolveError" class="mt-5 rounded-control bg-danger-50 px-4 py-3 text-sm text-danger-700" role="alert">
            {{ resolveError }}
        </p>

        <div v-if="disputes.length" class="mt-5 space-y-5">
            <AppCard v-for="d in disputes" :key="d.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="flex flex-wrap items-center gap-2 font-semibold text-navy-900">
                            {{ d.customer?.name }}
                            <span class="font-normal text-navy-500">·</span>
                            {{ d.astrologer?.name }}
                            <AppBadge :tone="disputeTone(d.status)">
                                {{ t(`app.consultation.dispute_statuses.${d.status}`, d.status) }}
                            </AppBadge>
                        </p>
                        <p class="mt-1 text-sm text-navy-600">
                            {{ t(`app.consultation.types.${d.type}`, d.type) }} ·
                            {{ t(`app.consultation.modes.${d.mode}`, d.mode) }} ·
                            {{ formatDateTime(d.created_at, locale) }} ·
                            {{ t('app.consultation.raised_by') }}: {{ d.raised_by }}
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="text-xs font-bold uppercase tracking-wider text-navy-500">{{ t('app.consultation.gross') }}</p>
                        <p class="font-bold text-navy-900">{{ formatMoney(d.gross_paisa, d.currency, locale) }}</p>
                        <Link
                            v-if="d.session_uuid"
                            :href="`/admin/consultations/${d.session_uuid}`"
                            class="text-sm font-semibold text-royal-800 underline"
                        >
                            {{ t('app.consultation.view_session') }}
                        </Link>
                    </div>
                </div>

                <div class="mt-4 rounded-control bg-ivory-100 p-4 text-sm">
                    <p class="font-semibold text-navy-900">{{ d.reason }}</p>
                    <p v-if="d.details" class="mt-1 whitespace-pre-line text-navy-700">{{ d.details }}</p>
                    <p v-if="d.resolution" class="mt-2 text-navy-700">
                        <span class="font-semibold">{{ t('app.consultation.resolution') }}:</span> {{ d.resolution }}
                    </p>
                    <p v-if="d.refund_paisa" class="mt-1 font-semibold text-navy-900">
                        {{ t('app.consultation.dispute_refund') }}: {{ formatMoney(d.refund_paisa, d.currency, locale) }}
                    </p>
                </div>

                <form
                    v-if="can.disputes_resolve && isOpen(d)"
                    class="mt-4 grid gap-4 sm:grid-cols-2"
                    @submit.prevent="submitResolve(d)"
                >
                    <FormField :id="`resolution-${d.id}`" :label="t('app.consultation.resolution')">
                        <textarea :id="`resolution-${d.id}`" v-model="formFor(d).resolution" rows="2" required maxlength="2000" :class="inputClass" />
                    </FormField>
                    <FormField :id="`refund-${d.id}`" :label="t('app.consultation.refund_amount')">
                        <input
                            :id="`refund-${d.id}`"
                            v-model="formFor(d).refund_npr"
                            type="number"
                            min="0"
                            step="0.01"
                            :class="inputClass"
                            placeholder="0.00"
                        />
                    </FormField>
                    <div>
                        <AppButton type="submit" :loading="resolvingId === d.id">
                            {{ t('app.consultation.resolve_submit') }}
                        </AppButton>
                    </div>
                </form>
            </AppCard>
        </div>
        <EmptyState v-else class="mt-5" :icon="Scale" :title="t('app.consultation.no_disputes')" />

        <div class="mt-5">
            <Pagination
                :links="pagination.links"
                :previous-label="t('app.common.previous')"
                :next-label="t('app.common.next')"
                :nav-label="t('app.common.pagination')"
            />
        </div>
    </AdminLayout>
</template>
