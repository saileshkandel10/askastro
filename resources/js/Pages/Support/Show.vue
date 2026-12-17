<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Star } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
const props = defineProps({ ticket: Object });
const { t } = useI18n();
const form = useForm({ message: '' });
const rating = ref(props.ticket.satisfaction_rating || 0);
</script>
<template>
    <AppLayout>
        <Head :title="ticket.subject" />
        <div class="mx-auto max-w-3xl">
            <h1 class="font-display text-3xl font-semibold text-navy-900">{{ ticket.subject }}</h1>
            <p class="mt-2 text-sm text-navy-500">{{ ticket.reference }} · {{ ticket.status }} · {{ ticket.priority }}
                <span v-if="ticket.sla_due_at">· {{ t('app.phase10.support.sla_due') }} {{ ticket.sla_due_at.slice(0,16).replace('T',' ') }}</span></p>
            <div class="mt-8 space-y-4">
                <AppCard v-for="m in ticket.messages" :key="m.id" :class="m.is_staff ? 'border-gold-300 bg-gold-50' : ''">
                    <p class="text-xs font-semibold text-navy-500">{{ m.author_name || '—' }} · {{ m.created_at?.slice(0,16).replace('T',' ') }}</p>
                    <p class="mt-2 whitespace-pre-line text-navy-800">{{ m.body }}</p>
                    <p v-for="a in m.attachments" :key="a.id" class="mt-2 text-sm">
                        <a :href="`/support/attachments/${a.id}`" class="text-royal-800 underline">{{ a.original_name }}</a>
                    </p>
                </AppCard>
            </div>
            <form class="mt-8 space-y-3" @submit.prevent="form.post(`/support/${ticket.uuid}/reply`, { onSuccess: () => form.reset() })">
                <textarea v-model="form.message" required rows="4" class="w-full rounded-control border border-navy-200 px-3 py-2" />
                <AppButton type="submit" :disabled="form.processing">{{ t('app.phase10.support.reply') }}</AppButton>
            </form>
            <div v-if="['resolved','closed'].includes(ticket.status)" class="mt-8">
                <p class="font-medium">{{ t('app.phase10.support.rate') }}</p>
                <div class="mt-2 flex gap-1">
                    <button v-for="n in 5" :key="n" type="button" @click="rating = n; router.post(`/support/${ticket.uuid}/rate`, { rating: n })">
                        <Star class="h-7 w-7" :class="n <= rating ? 'fill-gold-500 text-gold-500' : 'text-navy-300'" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
