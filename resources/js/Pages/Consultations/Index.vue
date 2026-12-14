<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { MessageCircle } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import ConsultationListItem from '@/Components/Consultations/ConsultationListItem.vue';
import { CONSULTATION_STATES } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    consultations: { type: Array, default: () => [] },
    pagination: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const stateFilter = ref(props.filters?.state ?? '');

function applyFilter() {
    router.get('/consultations', stateFilter.value ? { state: stateFilter.value } : {}, {
        preserveState: true,
        preserveScroll: true,
    });
}
</script>

<template>
    <CustomerLayout active="consultations">
        <Head :title="t('app.consultation.title')" />
        <PageHeader :title="t('app.consultation.title')" :subtitle="t('app.consultation.subtitle')">
            <template #actions>
                <AppButton href="/astrologers">{{ t('app.astrologer.browse_astrologers') }}</AppButton>
            </template>
        </PageHeader>

        <form class="mt-6 flex flex-wrap items-end gap-3" @submit.prevent="applyFilter">
            <div>
                <label for="state-filter" class="block text-sm font-semibold text-navy-800">
                    {{ t('app.consultation.filter_state') }}
                </label>
                <select id="state-filter" v-model="stateFilter" :class="[inputClass, 'mt-1.5 w-auto']" @change="applyFilter">
                    <option value="">{{ t('app.consultation.all_states') }}</option>
                    <option v-for="s in CONSULTATION_STATES" :key="s" :value="s">
                        {{ t(`app.consultation.states.${s}`, s) }}
                    </option>
                </select>
            </div>
            <AppButton v-if="stateFilter" type="button" variant="ghost" @click="stateFilter = ''; applyFilter()">
                {{ t('app.common.clear_filters') }}
            </AppButton>
        </form>

        <AppCard v-if="consultations.length" :padded="false" class="mt-5 overflow-hidden">
            <ul class="divide-y divide-navy-50">
                <ConsultationListItem
                    v-for="c in consultations"
                    :key="c.uuid"
                    :consultation="c"
                    counterparty="astrologer"
                    :href="`/consultations/${c.uuid}`"
                />
            </ul>
        </AppCard>
        <EmptyState
            v-else
            class="mt-5"
            :icon="MessageCircle"
            :title="t('app.consultation.no_consultations')"
            :body="t('app.consultation.no_consultations_body')"
        >
            <template #actions>
                <AppButton href="/astrologers">{{ t('app.astrologer.browse_astrologers') }}</AppButton>
            </template>
        </EmptyState>

        <div class="mt-5">
            <Pagination
                :links="pagination.links"
                :previous-label="t('app.common.previous')"
                :next-label="t('app.common.next')"
                :nav-label="t('app.common.pagination')"
            />
        </div>
    </CustomerLayout>
</template>
