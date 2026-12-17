<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppCard from '@/Components/ui/AppCard.vue';
defineProps({ post: Object, related: Array });
const { t } = useI18n();
</script>
<template>
    <AppLayout>
        <Head :title="post.seo?.title || post.title">
            <meta name="description" :content="post.seo?.description || ''" />
        </Head>
        <article class="mx-auto max-w-3xl">
            <p v-if="post.category" class="text-xs font-bold uppercase tracking-wide text-gold-700">{{ post.category.name }}</p>
            <h1 class="mt-2 font-display text-4xl font-semibold text-navy-900">{{ post.title }}</h1>
            <p class="mt-3 text-sm text-navy-500">{{ t('app.phase10.blog.by') }} {{ post.author?.name }} · {{ post.published_at?.slice(0, 10) }}</p>
            <img v-if="post.featured_image" :src="post.featured_image" alt="" class="mt-6 w-full rounded-card object-cover" />
            <div class="mt-8 whitespace-pre-line leading-relaxed text-navy-700">{{ post.body }}</div>
            <div v-if="post.tags?.length" class="mt-8 flex flex-wrap gap-2">
                <Link v-for="tag in post.tags" :key="tag.slug" :href="`/blog?tag=${tag.slug}`" class="rounded-full bg-royal-100 px-3 py-1 text-xs">{{ tag.name }}</Link>
            </div>
        </article>
        <section v-if="related.length" class="mx-auto mt-14 max-w-5xl">
            <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.phase10.blog.related') }}</h2>
            <div class="mt-6 grid gap-5 sm:grid-cols-3">
                <AppCard v-for="r in related" :key="r.id">
                    <h3 class="font-display text-lg font-semibold"><Link :href="`/blog/${r.slug}`">{{ r.title }}</Link></h3>
                    <p class="mt-2 text-sm text-navy-600">{{ r.excerpt }}</p>
                </AppCard>
            </div>
        </section>
    </AppLayout>
</template>
