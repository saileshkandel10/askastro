<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, Eye, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    session: { type: Object, required: true },
    messages: { type: Array, default: () => [] },
    recent_gifts: { type: Array, default: () => [] },
    bans: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const replayForm = ref({
    replay_url: props.session.replay_url || '',
    replay_visibility: props.session.replay_visibility || 'none',
});

function deleteMessage(message) {
    router.delete(`/admin/live/${props.session.id}/messages/${message.id}`, { preserveScroll: true });
}
function act(action) {
    router.post(`/admin/live/${props.session.id}/${action}`, {}, { preserveScroll: true });
}
function attachReplay() {
    router.post(`/admin/live/${props.session.id}/replay`, replayForm.value, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="live">
        <Head :title="session.title" />
        <PageHeader :title="session.title" :subtitle="session.host.display_name">
            <template #actions>
                <AppBadge :tone="session.status === 'live' ? 'danger' : 'neutral'" :dot="session.status === 'live'">
                    {{ t(`app.live.status_${session.status}`, session.status) }}
                </AppBadge>
                <AppButton v-if="session.status === 'live'" variant="danger" @click="act('force-end')">
                    {{ t('app.live.force_end', 'Force end') }}
                </AppButton>
                <AppButton v-if="session.status === 'scheduled'" variant="secondary" @click="act('cancel')">
                    {{ t('app.live.cancel', 'Cancel') }}
                </AppButton>
            </template>
        </PageHeader>

        <p class="mt-3 inline-flex items-center gap-1 text-sm text-navy-600">
            <Eye class="h-4 w-4" aria-hidden="true" />
            {{ session.viewer_count }} {{ t('app.live.viewers', 'viewers') }} ·
            {{ t('app.live.peak_viewers', 'Peak viewers') }} {{ session.peak_viewers }} ·
            {{ t('app.live.total_viewers', 'Total viewers') }} {{ session.total_viewers }}
        </p>

        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.live.chat', 'Live chat') }}</h2>
                <p v-if="messages.length === 0" class="mt-3 text-sm text-navy-500">
                    {{ t('app.live.chat_empty', 'No messages yet.') }}
                </p>
                <ul v-else class="mt-3 max-h-96 space-y-2 overflow-y-auto pr-1 text-sm">
                    <li v-for="message in messages" :key="message.id" class="group flex items-start justify-between gap-2">
                        <span>
                            <span class="font-semibold text-navy-900">{{ message.user_name }}</span>
                            <span v-if="message.is_deleted" class="ml-2 italic text-navy-400">
                                {{ t('app.live.message_removed', 'Message removed') }}
                            </span>
                            <span v-else class="ml-2 text-navy-700">{{ message.body }}</span>
                        </span>
                        <button
                            v-if="!message.is_deleted" type="button"
                            class="rounded p-1 text-navy-500 opacity-0 transition hover:text-danger-600 group-hover:opacity-100"
                            :aria-label="t('app.live.delete_message', 'Delete message')"
                            @click="deleteMessage(message)"
                        >
                            <Trash2 class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </li>
                </ul>

                <h3 class="mt-6 font-display text-base font-semibold text-navy-900">
                    {{ t('app.live.restrictions', 'Mutes & bans') }}
                </h3>
                <p v-if="bans.length === 0" class="mt-2 text-sm text-navy-500">
                    {{ t('app.live.no_restrictions', 'No mutes or bans in this room.') }}
                </p>
                <ul v-else class="mt-2 space-y-2 text-sm">
                    <li v-for="ban in bans" :key="ban.id" class="flex items-center gap-2">
                        <Ban class="h-4 w-4 text-danger-600" aria-hidden="true" />
                        <span class="font-semibold text-navy-900">{{ ban.user_name }}</span>
                        <AppBadge :tone="ban.active ? 'danger' : 'neutral'">{{ ban.type }}</AppBadge>
                        <span v-if="ban.reason" class="text-navy-600">{{ ban.reason }}</span>
                    </li>
                </ul>
            </AppCard>

            <div class="grid content-start gap-5">
                <AppCard>
                    <h2 class="font-display text-lg font-semibold text-navy-900">
                        {{ t('app.gifts.recent', 'Recent gifts') }}
                    </h2>
                    <p v-if="recent_gifts.length === 0" class="mt-3 text-sm text-navy-500">
                        {{ t('app.gifts.none_in_room', 'No gifts sent in this room yet.') }}
                    </p>
                    <ul v-else class="mt-3 space-y-2 text-sm">
                        <li v-for="txn in recent_gifts" :key="txn.id" class="flex items-center justify-between gap-2">
                            <span>{{ txn.sender_name }} · {{ txn.gift?.name }}</span>
                            <span class="font-semibold text-navy-900">{{ formatMoney(txn.price_paisa, 'NPR', locale) }}</span>
                        </li>
                    </ul>
                </AppCard>

                <AppCard v-if="session.status === 'ended'">
                    <h2 class="font-display text-lg font-semibold text-navy-900">
                        {{ t('app.live.attach_replay', 'Attach replay') }}
                    </h2>
                    <form class="mt-3 grid gap-3" @submit.prevent="attachReplay">
                        <input
                            v-model="replayForm.replay_url" type="url" required :class="inputClass"
                            :placeholder="t('app.live.replay_url_placeholder', 'https://… recording URL')"
                        />
                        <select v-model="replayForm.replay_visibility" :class="inputClass">
                            <option value="none">{{ t('app.live.replay_none', 'No replay') }}</option>
                            <option value="followers">{{ t('app.live.replay_followers', 'Favoriters only') }}</option>
                            <option value="public">{{ t('app.live.replay_public', 'Public') }}</option>
                        </select>
                        <AppButton type="submit" size="sm">{{ t('app.live.attach_replay', 'Attach replay') }}</AppButton>
                    </form>
                </AppCard>
            </div>
        </div>

        <p class="mt-4 text-sm">
            <Link href="/admin/live" class="font-semibold text-royal-700 hover:text-royal-900">
                {{ t('app.live.back_to_admin', 'Back to live sessions') }}
            </Link>
        </p>
    </AdminLayout>
</template>
