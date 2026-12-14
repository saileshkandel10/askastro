<script setup>
import { Head } from '@inertiajs/vue3';
import { Heart } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AstrologerCard from '@/Components/AstrologerCard.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';

defineProps({ astrologers: { type: Array, required: true } });
const { t } = useI18n();
</script>

<template>
    <CustomerLayout active="favorites">
        <Head :title="t('app.astrologer.favorites_title')" />
        <PageHeader :title="t('app.astrologer.favorites_title')">
            <template #actions>
                <AppButton href="/astrologers" variant="secondary">{{ t('app.astrologer.browse_astrologers') }}</AppButton>
            </template>
        </PageHeader>
        <div v-if="astrologers.length" class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <AstrologerCard v-for="a in astrologers" :key="a.id" :astrologer="a" />
        </div>
        <EmptyState v-else class="mt-8" :icon="Heart" :title="t('app.astrologer.no_favorites')" />
    </CustomerLayout>
</template>
