<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import SectionHeading from '@/Components/ui/SectionHeading.vue';
defineProps({ tickets: Array, categories: Array });
const { t } = useI18n();
const form = useForm({ category_id: null, subject: '', message: '', priority: 'normal' });
</script>
<template>
    <AppLayout>
        <Head :title="t('app.phase10.support.title')" />
        <SectionHeading :title="t('app.phase10.support.title')" />
        <div class="mt-8 grid gap-8 lg:grid-cols-2">
            <form class="space-y-4" @submit.prevent="form.post('/support')">
                <h2 class="font-display text-xl font-semibold">{{ t('app.phase10.support.new_ticket') }}</h2>
                <label class="block text-sm font-medium">{{ t('app.phase10.support.category') }}
                    <select v-model="form.category_id" class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2">
                        <option :value="null">—</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select></label>
                <label class="block text-sm font-medium">{{ t('app.phase10.support.subject') }}
                    <input v-model="form.subject" required class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2" /></label>
                <label class="block text-sm font-medium">{{ t('app.phase10.support.priority') }}
                    <select v-model="form.priority" class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2">
                        <option v-for="p in ['low','normal','high','urgent']" :key="p" :value="p">{{ p }}</option>
                    </select></label>
                <label class="block text-sm font-medium">{{ t('app.phase10.support.message') }}
                    <textarea v-model="form.message" required rows="6" class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2" /></label>
                <AppButton type="submit" :disabled="form.processing">{{ t('app.phase10.support.new_ticket') }}</AppButton>
            </form>
            <div class="space-y-3">
                <p v-if="!tickets.length" class="text-navy-600">{{ t('app.phase10.support.empty') }}</p>
                <AppCard v-for="ticket in tickets" :key="ticket.id">
                    <Link :href="`/support/${ticket.uuid}`" class="font-semibold text-navy-900">{{ ticket.subject }}</Link>
                    <p class="mt-1 text-sm text-navy-500">{{ ticket.reference }} · {{ ticket.status }} · {{ ticket.priority }}</p>
                </AppCard>
            </div>
        </div>
    </AppLayout>
</template>
