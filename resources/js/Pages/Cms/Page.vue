<script setup>
import { ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown, Send } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';

const props = defineProps({ page: { type: Object, required: true }, supportCategories: { type: Array, default: () => [] } });
const { t, locale } = useI18n();
const user = usePage().props.auth?.user;
const openFaq = ref(null);
const form = useForm({ name: '', email: '', category_id: null, subject: '', message: '', priority: 'normal' });
const faqText = (item, field) => item[`${field}_${locale.value}`] || item[`${field}_en`] || item[field] || '';
</script>
<template>
    <AppLayout>
        <Head :title="page.seo?.title || page.title">
            <meta name="description" :content="page.seo?.description || ''" />
            <meta name="robots" :content="page.seo?.robots || 'index,follow'" />
        </Head>
        <article class="mx-auto max-w-3xl">
            <h1 class="font-display text-4xl font-semibold text-navy-900">{{ page.title }}</h1>
            <div class="gold-rule mt-4 w-24" aria-hidden="true" />
            <p v-if="page.needs_legal_review" role="alert" class="mt-6 rounded-control bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">
                {{ t('app.phase10.legal_draft_banner') }}
            </p>
            <div class="mt-6 whitespace-pre-line leading-relaxed text-navy-700">{{ page.body }}</div>

            <section v-if="page.faq_items?.length" class="mt-10 space-y-3">
                <AppCard v-for="(item, i) in page.faq_items" :key="i">
                    <button type="button" class="flex w-full items-center justify-between text-left font-semibold text-navy-900" @click="openFaq = openFaq === i ? null : i">
                        {{ faqText(item, 'question') }}
                        <ChevronDown class="h-5 w-5 shrink-0" aria-hidden="true" />
                    </button>
                    <p v-if="openFaq === i" class="mt-3 whitespace-pre-line text-navy-700">{{ faqText(item, 'answer') }}</p>
                </AppCard>
            </section>

            <form v-if="page.slug === 'contact'" class="mt-10 space-y-4" @submit.prevent="form.post('/contact', { onSuccess: () => form.reset() })">
                <div v-if="!user" class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-medium">{{ t('app.phase10.contact.name') }}
                        <input v-model="form.name" required class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2" />
                    </label>
                    <label class="block text-sm font-medium">{{ t('app.phase10.contact.email') }}
                        <input v-model="form.email" type="email" required class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2" />
                    </label>
                </div>
                <label class="block text-sm font-medium">{{ t('app.phase10.contact.category') }}
                    <select v-model="form.category_id" class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2">
                        <option :value="null">—</option>
                        <option v-for="c in supportCategories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
                <label class="block text-sm font-medium">{{ t('app.phase10.contact.subject') }}
                    <input v-model="form.subject" required class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2" />
                </label>
                <label class="block text-sm font-medium">{{ t('app.phase10.contact.message') }}
                    <textarea v-model="form.message" required rows="6" class="mt-1 w-full rounded-control border border-navy-200 px-3 py-2" />
                </label>
                <p v-if="Object.keys(form.errors).length" class="text-sm text-red-700">{{ Object.values(form.errors)[0] }}</p>
                <AppButton type="submit" :disabled="form.processing"><Send class="mr-2 h-4 w-4" aria-hidden="true" />{{ t('app.phase10.contact.send') }}</AppButton>
            </form>
        </article>
    </AppLayout>
</template>
