<script setup>
import { Head, router } from '@inertiajs/vue3';
import { CalendarClock, Hourglass, MessageCircle, Star } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';

const props = defineProps({
    profile: { type: Object, required: true },
    astrologer: { type: Object, required: true },
    is_approved: { type: Boolean, default: false },
    stats: { type: Object, default: null },
});
const { t } = useI18n();
function setStatus(status) {
    router.post('/astrologer/online-status', { online_status: status }, { preserveScroll: true });
}
</script>

<template>
    <AstrologerLayout active="dashboard">
        <Head :title="t('app.astrologer.dashboard_title')" />
        <PageHeader :title="t('app.astrologer.welcome', { name: profile.name })">
            <template #actions>
                <AppButton href="/astrologer/apply" variant="secondary">{{ t('app.astrologer.my_profile') }}</AppButton>
            </template>
        </PageHeader>

        <template v-if="is_approved && stats">
            <AppCard class="mt-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.astrologer.online_switch') }}</h2>
                        <AppBadge :tone="astrologer.online_status">{{ t(`app.astrologer.${astrologer.online_status}`) }}</AppBadge>
                    </div>
                    <div class="flex gap-2">
                        <AppButton type="button" size="sm" @click="setStatus('online')">{{ t('app.astrologer.go_online') }}</AppButton>
                        <AppButton type="button" size="sm" variant="secondary" @click="setStatus('busy')">{{ t('app.astrologer.go_busy') }}</AppButton>
                        <AppButton type="button" size="sm" variant="ghost" @click="setStatus('offline')">{{ t('app.astrologer.go_offline') }}</AppButton>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="flex justify-between text-sm font-medium text-navy-700">
                        <span>{{ t('app.astrologer.completion') }}</span><span>{{ astrologer.profile_completion }}%</span>
                    </div>
                    <div class="mt-1 h-2.5 rounded-full bg-navy-100" role="progressbar" :aria-valuenow="astrologer.profile_completion" aria-valuemin="0" aria-valuemax="100">
                        <div class="h-2.5 rounded-full bg-gold-500" :style="{ width: `${astrologer.profile_completion}%` }" />
                    </div>
                </div>
            </AppCard>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard :label="t('app.astrologer.consultation_history')" :value="stats.upcoming_reservations" :icon="CalendarClock" />
                <StatCard :label="t('app.astrologer.reviews')" :value="stats.reviews" :icon="Star" />
                <StatCard :label="t('app.astrologer.notifications')" :value="stats.unread_notifications" :icon="Hourglass" />
                <AppCard>
                    <p class="text-xs font-bold uppercase tracking-wider text-navy-500">{{ t('app.consultation.incoming_title') }}</p>
                    <AppButton href="/astrologer/consultations" class="mt-3">
                        <MessageCircle class="h-4 w-4" aria-hidden="true" />
                        {{ t('app.consultation.title') }}
                    </AppButton>
                </AppCard>
            </div>
        </template>
        <EmptyState
            v-else class="mt-8" :icon="Hourglass"
            :title="t('app.astrologer.onboarding_title')"
            :body="`${t('app.astrologer.application_status_note', { status: t(`app.astrologer.status_${astrologer.status}`) })} ${t('app.astrologer.onboarding_body')}`"
        >
            <template #actions><AppButton href="/astrologer/apply">{{ t('app.astrologer.application_title') }}</AppButton></template>
        </EmptyState>
    </AstrologerLayout>
</template>
