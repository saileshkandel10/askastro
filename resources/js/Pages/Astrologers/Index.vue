<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AstrologerCard from '@/Components/AstrologerCard.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    astrologers: { type: Array, required: true },
    pagination: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    specializations: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    languages: { type: Array, default: () => [] },
});
const { t } = useI18n();
const form = ref({
    q: '', specialization: '', language: '', online: '', service: '',
    max_price: '', min_rating: '', min_experience: '', country_id: '', sort: 'recommended',
    ...props.filters,
});

function apply() {
    router.get('/astrologers', Object.fromEntries(
        Object.entries(form.value).filter(([, v]) => v !== '' && v !== null && v !== false),
    ), { preserveState: true, preserveScroll: true });
}
function clear() {
    router.get('/astrologers', {}, { preserveState: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.astrologer.marketplace_title')" />
        <PageHeader :title="t('app.astrologer.marketplace_title')" :subtitle="t('app.astrologer.marketplace_subtitle')" />

        <form class="mt-6 grid gap-3 rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="apply">
            <FormField id="q" :label="t('app.astrologer.search')" class="sm:col-span-2">
                <input id="q" v-model="form.q" type="search" :placeholder="t('app.astrologer.search_placeholder')" :class="inputClass" />
            </FormField>
            <FormField id="specialization" :label="t('app.astrologer.specializations')">
                <select id="specialization" v-model="form.specialization" :class="inputClass">
                    <option value="">{{ t('app.astrologer.all_specializations') }}</option>
                    <option v-for="s in specializations" :key="s.slug" :value="s.slug">{{ s.name }}</option>
                </select>
            </FormField>
            <FormField id="language" :label="t('app.astrologer.languages')">
                <select id="language" v-model="form.language" :class="inputClass">
                    <option value="">{{ t('app.astrologer.all_languages') }}</option>
                    <option v-for="l in languages" :key="l.code" :value="l.code">{{ l.name }}</option>
                </select>
            </FormField>
            <FormField id="service" :label="t('app.astrologer.service')">
                <select id="service" v-model="form.service" :class="inputClass">
                    <option value="">{{ t('app.astrologer.all_services') }}</option>
                    <option value="chat">{{ t('app.astrologer.chat') }}</option>
                    <option value="audio">{{ t('app.astrologer.audio') }}</option>
                    <option value="video">{{ t('app.astrologer.video') }}</option>
                </select>
            </FormField>
            <FormField id="country_id" :label="t('app.astrologer.country')">
                <select id="country_id" v-model="form.country_id" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </FormField>
            <FormField id="min_rating" :label="t('app.astrologer.min_rating')">
                <input id="min_rating" v-model="form.min_rating" type="number" min="0" max="5" step="0.5" :class="inputClass" />
            </FormField>
            <FormField id="min_experience" :label="t('app.astrologer.min_experience')">
                <input id="min_experience" v-model="form.min_experience" type="number" min="0" :class="inputClass" />
            </FormField>
            <FormField id="max_price" :label="t('app.astrologer.max_price')">
                <input id="max_price" v-model="form.max_price" type="number" min="0" :class="inputClass" />
            </FormField>
            <FormField id="sort" :label="t('app.astrologer.sort')">
                <select id="sort" v-model="form.sort" :class="inputClass">
                    <option value="recommended">{{ t('app.astrologer.sort_recommended') }}</option>
                    <option value="price_asc">{{ t('app.astrologer.sort_price_asc') }}</option>
                    <option value="price_desc">{{ t('app.astrologer.sort_price_desc') }}</option>
                    <option value="rating">{{ t('app.astrologer.sort_rating') }}</option>
                    <option value="experience">{{ t('app.astrologer.sort_experience') }}</option>
                    <option value="newest">{{ t('app.astrologer.sort_newest') }}</option>
                </select>
            </FormField>
            <label class="flex min-h-11 items-center gap-2 self-end text-sm font-medium text-navy-800">
                <input v-model="form.online" type="checkbox" value="1" class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                {{ t('app.astrologer.online_only') }}
            </label>
            <div class="flex items-end gap-2">
                <AppButton type="submit"><Search class="h-4 w-4" aria-hidden="true" />{{ t('app.astrologer.apply_filters') }}</AppButton>
                <AppButton type="button" variant="ghost" @click="clear">{{ t('app.astrologer.clear_filters') }}</AppButton>
            </div>
        </form>

        <div v-if="astrologers.length" class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <AstrologerCard v-for="a in astrologers" :key="a.id" :astrologer="a" />
        </div>
        <EmptyState v-else class="mt-8" :icon="Search" :title="t('app.astrologer.no_astrologers')" />

        <div class="mt-8 flex justify-center">
            <Pagination
                :links="pagination.links"
                :previous-label="t('app.common.previous')"
                :next-label="t('app.common.next')"
                :nav-label="t('app.common.pagination')"
            />
        </div>
    </AppLayout>
</template>
