<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import SectionHeading from '@/Components/ui/SectionHeading.vue';
const props = defineProps({ posts: Array, pagination: Object, categories: Array, filters: Object });
const { t } = useI18n();
const search = ref(props.filters?.search || '');
function apply(params) { router.get('/blog', params, { preserveState: true }); }
</script>
<template>
    <AppLayout>
        <Head :title="t('app.phase10.blog.title')" />
        <SectionHeading align="center" :title="t('app.phase10.blog.title')" />
        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            <button class="rounded-full border border-navy-200 px-4 py-2 text-sm" @click="apply({})">{{ t('app.phase10.blog.all_categories') }}</button>
            <button v-for="c in categories" :key="c.slug" class="rounded-full border border-navy-200 px-4 py-2 text-sm" @click="apply({ category: c.slug })">{{ c.name }}</button>
            <form @submit.prevent="apply({ search })">
                <input v-model="search" :placeholder="t('app.phase10.blog.search')" class="rounded-control border border-navy-200 px-3 py-2 text-sm" />
            </form>
        </div>
        <p v-if="!posts.length" class="mt-12 text-center text-navy-600">{{ t('app.phase10.blog.empty') }}</p>
        <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <AppCard v-for="post in posts" :key="post.id" class="h-full">
                <img v-if="post.featured_image" :src="post.featured_image" alt="" class="mb-4 h-40 w-full rounded-control object-cover"  loading="lazy" decoding="async" />
                <p v-if="post.category" class="text-xs font-bold uppercase tracking-wide text-gold-700">{{ post.category.name }}</p>
                <h2 class="mt-2 font-display text-xl font-semibold text-navy-900"><Link :href="`/blog/${post.slug}`">{{ post.title }}</Link></h2>
                <p class="mt-2 text-sm text-navy-600">{{ post.excerpt }}</p>
                <Link :href="`/blog/${post.slug}`" class="mt-4 inline-block text-sm font-semibold text-royal-800">{{ t('app.phase10.blog.read_more') }}</Link>
            </AppCard>
        </div>
    </AppLayout>
</template>
