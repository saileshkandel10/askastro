<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Crown } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import SectionHeading from '@/Components/ui/SectionHeading.vue';
const props = defineProps({ plans: Array, current: Object, history: Array });
const { t } = useI18n();
const user = usePage().props.auth?.user;
const coupon = ref('');
const npr = (p) => 'NPR ' + (p / 100).toLocaleString();
function purchase(plan) {
    router.post('/membership/purchase', { plan_slug: plan.slug, coupon_code: coupon.value || null, idempotency_key: crypto.randomUUID() });
}
</script>
<template>
    <AppLayout>
        <Head :title="t('app.phase10.membership.title')" />
        <SectionHeading align="center" :title="t('app.phase10.membership.title')" />
        <AppCard v-if="current" class="mx-auto mt-8 max-w-2xl text-center">
            <Crown class="mx-auto h-8 w-8 text-gold-600" aria-hidden="true" />
            <p class="mt-2 font-semibold">{{ t('app.phase10.membership.current') }}: {{ current.plan?.name }} ({{ current.status }})</p>
            <p class="text-sm text-navy-600">{{ t('app.phase10.membership.ends_at') }}: {{ current.ends_at?.slice(0, 10) }}</p>
            <AppButton v-if="current.status === 'active'" variant="secondary" class="mt-4" @click="router.post(`/membership/${current.uuid}/cancel`)">
                {{ t('app.phase10.membership.cancel') }}
            </AppButton>
        </AppCard>
        <div v-if="user" class="mx-auto mt-8 max-w-sm">
            <label class="block text-sm font-medium">{{ t('app.phase10.coupon.code') }}
                <input v-model="coupon" class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2 uppercase" />
            </label>
        </div>
        <div class="mt-10 grid gap-6 md:grid-cols-3">
            <AppCard v-for="plan in plans" :key="plan.id" class="h-full text-center">
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ plan.name }}</h2>
                <p class="mt-3 text-3xl font-bold">{{ plan.price_paisa ? npr(plan.price_paisa) : t('app.phase10.membership.free') }}</p>
                <p class="text-sm text-navy-500">{{ t('app.phase10.membership.per_days', { days: plan.duration_days }) }}</p>
                <ul class="mt-5 space-y-2 text-left text-sm text-navy-700">
                    <li v-if="plan.benefits?.ai_daily_allowance">{{ t('app.phase10.membership.ai_allowance') }}: {{ plan.benefits.ai_daily_allowance }}</li>
                    <li v-if="plan.benefits?.course_discount_percent">{{ t('app.phase10.membership.course_discount') }}: {{ plan.benefits.course_discount_percent }}%</li>
                    <li v-if="plan.benefits?.shop_discount_percent">{{ t('app.phase10.membership.shop_discount') }}: {{ plan.benefits.shop_discount_percent }}%</li>
                    <li v-if="plan.benefits?.consultation_discount_percent">{{ t('app.phase10.membership.consultation_discount') }}: {{ plan.benefits.consultation_discount_percent }}%</li>
                    <li v-if="plan.benefits?.free_reports_per_month">{{ t('app.phase10.membership.free_reports') }}: {{ plan.benefits.free_reports_per_month }}</li>
                </ul>
                <AppButton v-if="user && plan.price_paisa > 0" class="mt-6 w-full" @click="purchase(plan)">{{ t('app.phase10.membership.purchase') }}</AppButton>
                <AppButton v-else-if="!user" href="/register" class="mt-6 w-full">{{ t('app.nav.register') }}</AppButton>
            </AppCard>
        </div>
        <section v-if="history.length" class="mx-auto mt-12 max-w-3xl">
            <AppCard v-for="m in history" :key="m.id" class="mb-3 flex justify-between text-sm">
                <span>{{ m.plan?.name }} · {{ m.status }}</span><span>{{ m.starts_at?.slice(0,10) }} → {{ m.ends_at?.slice(0,10) }}</span>
            </AppCard>
        </section>
    </AppLayout>
</template>
