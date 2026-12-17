<script setup>
import { Head } from '@inertiajs/vue3';
import { Copy, Gift } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import SectionHeading from '@/Components/ui/SectionHeading.vue';
defineProps({ referral: Object });
const { t } = useI18n();
const npr = (p) => 'NPR ' + (p / 100).toLocaleString();
</script>
<template>
    <AppLayout>
        <Head :title="t('app.phase10.referral.title')" />
        <SectionHeading align="center" :title="t('app.phase10.referral.title')" />
        <AppCard class="mx-auto mt-8 max-w-2xl text-center">
            <Gift class="mx-auto h-10 w-10 text-gold-600" aria-hidden="true" />
            <p class="mt-4 text-navy-700">{{ t('app.phase10.referral.reward_info', { referrer: npr(referral.referrer_reward_paisa), referee: npr(referral.referee_reward_paisa) }) }}</p>
            <p class="mt-5 text-sm font-medium">{{ t('app.phase10.referral.your_code') }}: <strong class="text-lg tracking-widest">{{ referral.code }}</strong></p>
            <p class="mt-2 break-all text-sm text-royal-800">{{ referral.link }}</p>
            <AppButton class="mt-4" @click="navigator.clipboard?.writeText(referral.link)"><Copy class="mr-2 h-4 w-4" aria-hidden="true" />{{ t('app.phase10.referral.copy') }}</AppButton>
            <div class="mt-8 grid grid-cols-2 gap-4 text-center sm:grid-cols-4">
                <div><p class="text-2xl font-bold">{{ referral.total }}</p><p class="text-xs">{{ t('app.phase10.referral.total') }}</p></div>
                <div><p class="text-2xl font-bold">{{ referral.rewarded }}</p><p class="text-xs">{{ t('app.phase10.referral.rewarded') }}</p></div>
                <div><p class="text-2xl font-bold">{{ referral.pending }}</p><p class="text-xs">{{ t('app.phase10.referral.pending') }}</p></div>
                <div><p class="text-2xl font-bold">{{ npr(referral.earned_paisa) }}</p><p class="text-xs">{{ t('app.phase10.referral.earned') }}</p></div>
            </div>
        </AppCard>
        <div class="mx-auto mt-8 max-w-2xl space-y-3">
            <AppCard v-for="r in referral.referrals" :key="r.id" class="flex justify-between text-sm">
                <span>{{ r.referee_name || r.referee_id }}</span><span>{{ r.status }} · {{ npr(r.referrer_reward_paisa) }}</span>
            </AppCard>
        </div>
    </AppLayout>
</template>
