<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Check, Eye, MoonStar, ShieldX, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDate, inputClass } from '@/composables/forms';
import { usePermissions } from '@/composables/permissions';

const props = defineProps({
    stories: { type: Array, default: () => [] },
    counts: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
    pagination: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const { can } = usePermissions();
const STATUSES = ['pending', 'approved', 'rejected', 'removed'];
const statusTone = { pending: 'warning', approved: 'success', rejected: 'danger', removed: 'neutral' };

const filterForm = ref({
    status: props.filters.status ?? '',
    media_type: props.filters.media_type ?? '',
    search: props.filters.search ?? '',
});

function applyFilters() {
    router.get('/admin/stories', filterForm.value, { preserveState: true, preserveScroll: true });
}

const reasonFor = ref(null); // { story, action }
const reasonForm = useForm({ reason: '' });

function approve(story) {
    router.post(`/admin/stories/${story.id}/approve`, {}, { preserveScroll: true });
}

function submitReason() {
    reasonForm.post(`/admin/stories/${reasonFor.value.story.id}/${reasonFor.value.action}`, {
        preserveScroll: true,
        onSuccess: () => {
            reasonFor.value = null;
            reasonForm.reset();
        },
    });
}
</script>

<template>
    <AdminLayout active="stories">
        <Head :title="t('app.stories.admin.title')" />
        <PageHeader :title="t('app.stories.admin.title')" :subtitle="t('app.stories.admin.subtitle')" />

        <div class="mt-6 flex flex-wrap gap-2">
            <AppBadge v-for="status in STATUSES" :key="status" :tone="statusTone[status]">
                {{ t(`app.stories.status.${status}`) }}: {{ counts[status] ?? 0 }}
            </AppBadge>
        </div>

        <AppCard class="mt-6">
            <form class="grid gap-4 sm:grid-cols-4" @submit.prevent="applyFilters">
                <FormField :label="t('app.stories.admin.filter_status')">
                    <select v-model="filterForm.status" :class="inputClass">
                        <option value="">{{ t('app.stories.admin.all') }}</option>
                        <option v-for="status in STATUSES" :key="status" :value="status">
                            {{ t(`app.stories.status.${status}`) }}
                        </option>
                    </select>
                </FormField>
                <FormField :label="t('app.stories.admin.filter_media')">
                    <select v-model="filterForm.media_type" :class="inputClass">
                        <option value="">{{ t('app.stories.admin.all') }}</option>
                        <option value="photo">{{ t('app.stories.media.photo') }}</option>
                        <option value="video">{{ t('app.stories.media.video') }}</option>
                    </select>
                </FormField>
                <FormField :label="t('app.stories.admin.filter_search')">
                    <input v-model="filterForm.search" type="search" :class="inputClass">
                </FormField>
                <div class="flex items-end">
                    <AppButton type="submit" variant="secondary">{{ t('app.stories.admin.apply') }}</AppButton>
                </div>
            </form>
        </AppCard>

        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <AppCard v-for="story in stories" :key="story.id" :padded="false" class="overflow-hidden">
                <div class="relative aspect-[4/5] bg-navy-900">
                    <img
                        v-if="story.thumbnail_url || story.media_type === 'photo'"
                        :src="story.thumbnail_url || story.media_url"
                        :alt="story.caption || t('app.stories.photo_alt')"
                        class="h-full w-full object-cover"
                    >
                    <video v-else :src="story.media_url" class="h-full w-full object-cover" controls playsinline preload="metadata" />
                    <AppBadge class="absolute left-3 top-3" :tone="statusTone[story.status] ?? 'neutral'">
                        {{ t(`app.stories.status.${story.status}`) }}
                    </AppBadge>
                </div>
                <div class="space-y-2 p-4">
                    <Link v-if="story.astrologer" :href="story.astrologer.profile_url" class="font-semibold text-royal-800 hover:underline">
                        {{ story.astrologer.display_name }}
                    </Link>
                    <p v-if="story.caption" class="text-sm text-navy-800">{{ story.caption }}</p>
                    <p v-if="story.moderation_reason" class="text-sm text-danger-700">
                        {{ t('app.stories.moderation_reason') }}: {{ story.moderation_reason }}
                    </p>
                    <p class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-navy-500">
                        <span class="inline-flex items-center gap-1"><Eye class="h-3.5 w-3.5" aria-hidden="true" /> {{ story.view_count }}</span>
                        <span>{{ formatDate(story.created_at, locale) }}</span>
                        <span v-if="story.expires_at">{{ t('app.stories.expires_at') }}: {{ formatDate(story.expires_at, locale) }}</span>
                    </p>

                    <div v-if="can('stories.moderate')" class="flex flex-wrap gap-2 pt-1">
                        <AppButton v-if="story.status !== 'approved'" size="sm" @click="approve(story)">
                            <Check class="h-4 w-4" aria-hidden="true" /> {{ t('app.stories.admin.approve') }}
                        </AppButton>
                        <AppButton v-if="story.status === 'pending'" size="sm" variant="outline" @click="reasonFor = { story, action: 'reject' }">
                            <ShieldX class="h-4 w-4" aria-hidden="true" /> {{ t('app.stories.admin.reject') }}
                        </AppButton>
                        <AppButton v-if="story.status === 'approved'" size="sm" variant="danger" @click="reasonFor = { story, action: 'remove' }">
                            <Trash2 class="h-4 w-4" aria-hidden="true" /> {{ t('app.stories.admin.remove') }}
                        </AppButton>
                    </div>

                    <form
                        v-if="reasonFor?.story.id === story.id"
                        class="grid gap-2 pt-2"
                        @submit.prevent="submitReason"
                    >
                        <FormField :label="t('app.stories.admin.reason_label')" :error="reasonForm.errors.reason">
                            <textarea v-model="reasonForm.reason" rows="2" maxlength="500" required :class="inputClass" />
                        </FormField>
                        <div class="flex gap-2">
                            <AppButton type="submit" size="sm" variant="danger" :loading="reasonForm.processing">
                                {{ t(`app.stories.admin.${reasonFor.action}`) }}
                            </AppButton>
                            <AppButton size="sm" variant="ghost" @click="reasonFor = null">
                                {{ t('app.common.cancel') }}
                            </AppButton>
                        </div>
                    </form>
                </div>
            </AppCard>
        </div>

        <EmptyState
            v-if="!stories.length"
            class="mt-6"
            :icon="MoonStar"
            :title="t('app.stories.admin.empty_title')"
            :body="t('app.stories.admin.empty_body')"
        />

        <nav v-if="pagination.last_page > 1" class="mt-6 flex items-center gap-3" :aria-label="t('app.stories.admin.pagination')">
            <AppButton
                v-if="pagination.current_page > 1"
                variant="outline" size="sm"
                :href="`/admin/stories?page=${pagination.current_page - 1}`"
            >{{ t('app.stories.admin.previous') }}</AppButton>
            <span class="text-sm text-navy-600">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
            <AppButton
                v-if="pagination.current_page < pagination.last_page"
                variant="outline" size="sm"
                :href="`/admin/stories?page=${pagination.current_page + 1}`"
            >{{ t('app.stories.admin.next') }}</AppButton>
        </nav>
    </AdminLayout>
</template>
