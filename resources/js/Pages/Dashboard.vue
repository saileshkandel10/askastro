<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { CalendarClock, Languages, Mail, MessageCircle, ShieldCheck, Sparkles } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';

const props = defineProps({
    roles: { type: Array, default: () => [] },
    profile: { type: Object, required: true },
});

const { t } = useI18n();
const page = usePage();
const isAdmin = computed(() => props.roles.some((r) => ['super_admin', 'admin'].includes(r)));
const isAstrologer = computed(() => props.roles.includes('astrologer'));
const localeName = computed(() => page.props.locales?.[props.profile.locale] || props.profile.locale);
</script>

<template>
    <CustomerLayout>
        <Head :title="t('app.dashboard.title')" />

        <PageHeader :title="t('app.dashboard.welcome', { name: profile.name })" :subtitle="t('app.dashboard.note')">
            <template #actions>
                <AppButton v-if="isAstrologer" href="/astrologer/dashboard" variant="secondary">
                    {{ t('app.dashboard.open_astrologer') }}
                </AppButton>
                <AppButton v-if="isAdmin" href="/admin">{{ t('app.dashboard.open_admin') }}</AppButton>
            </template>
        </PageHeader>

        <div class="mt-8 grid gap-5 lg:grid-cols-3">
            <AppCard class="lg:col-span-1">
                <h2 class="flex items-center gap-2 font-display text-xl font-semibold text-navy-900">
                    <ShieldCheck class="h-5 w-5 text-gold-600" aria-hidden="true" />
                    {{ t('app.dashboard.account') }}
                </h2>
                <dl class="mt-5 space-y-4 text-sm">
                    <div>
                        <dt class="flex items-center gap-1.5 font-semibold text-navy-500">
                            <Mail class="h-4 w-4" aria-hidden="true" />{{ t('app.dashboard.email') }}
                        </dt>
                        <dd class="mt-0.5 text-navy-900">{{ profile.email }}</dd>
                    </div>
                    <div>
                        <dt class="flex items-center gap-1.5 font-semibold text-navy-500">
                            <Languages class="h-4 w-4" aria-hidden="true" />{{ t('app.dashboard.your_locale') }}
                        </dt>
                        <dd class="mt-0.5 text-navy-900">{{ localeName }}</dd>
                    </div>
                    <div v-if="profile.member_since">
                        <dt class="flex items-center gap-1.5 font-semibold text-navy-500">
                            <CalendarClock class="h-4 w-4" aria-hidden="true" />{{ t('app.dashboard.member_since') }}
                        </dt>
                        <dd class="mt-0.5 text-navy-900">{{ profile.member_since }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-navy-500">{{ t('app.dashboard.your_roles') }}</dt>
                        <dd class="mt-2 flex flex-wrap gap-2">
                            <AppBadge v-for="role in roles" :key="role" tone="gold">{{ t(`app.roles.${role}`) }}</AppBadge>
                        </dd>
                    </div>
                </dl>
            </AppCard>

            <div class="space-y-5 lg:col-span-2">
                <AppCard>
                    <h2 class="flex items-center gap-2 font-display text-xl font-semibold text-navy-900">
                        <MessageCircle class="h-5 w-5 text-gold-600" aria-hidden="true" />
                        {{ t('app.consultation.title') }}
                    </h2>
                    <p class="mt-2 text-sm text-navy-600">{{ t('app.consultation.subtitle') }}</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <AppButton href="/consultations">{{ t('app.consultation.title') }}</AppButton>
                        <AppButton href="/astrologers" variant="outline">
                            <Sparkles class="h-4 w-4" aria-hidden="true" />
                            {{ t('app.astrologer.browse_astrologers') }}
                        </AppButton>
                    </div>
                </AppCard>
            </div>
        </div>
    </CustomerLayout>
</template>
