<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Ban, Crown, Eye, Flame, Flower2, Gem, Gift as GiftIcon, Mic, MicOff,
    Radio, Send, Trash2, TriangleAlert, Video, VideoOff, VolumeX,
} from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import { apiFetch, formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

/**
 * Live room: Agora video (lazy SDK, host publishes / audience plays),
 * heartbeat viewer count, chat + gifts with Reverb when available and
 * HTTP polling always. When Agora is unconfigured the video area shows
 * an honest unavailable banner — chat and gifts keep working.
 */
const props = defineProps({
    session: { type: Object, required: true },
    messages: { type: Array, default: () => [] },
    messages_cursor: { type: Number, default: null },
    gifts: { type: Array, default: () => [] },
    recent_gifts: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const page = usePage();
const currentUser = computed(() => page.props.auth?.user ?? null);

const session = ref({ ...props.session });
const messages = ref([...props.messages]);
const messageCursor = ref(props.messages_cursor);
const giftCursor = ref(props.recent_gifts.at(-1)?.id ?? null);
const chatBody = ref('');
const actionError = ref(null);
const sendingGiftId = ref(null);
const overlayGifts = ref([]);
const seenGiftIds = new Set(props.recent_gifts.map((g) => g.id));
const slowMode = ref(props.session.slow_mode_seconds ?? 0);
const replayForm = ref({ replay_url: '', replay_visibility: props.session.replay_visibility || 'none' });
const chatScrollEl = ref(null);

let guestToken = sessionStorage.getItem('live-guest-token') || null;
let pollTimer = null;
let heartbeatTimer = null;
let echoChannel = null;

const giftIcons = { 'flower-2': Flower2, flame: Flame, gem: Gem, crown: Crown, gift: GiftIcon };
const giftIcon = (gift) => giftIcons[gift?.icon] || GiftIcon;
const isLive = computed(() => session.value.status === 'live');
const canChat = computed(() => !!currentUser.value && session.value.can?.chat);
const canGift = computed(() => !!currentUser.value && session.value.can?.gift);

function showOverlayGift(txn) {
    if (!txn || seenGiftIds.has(txn.id)) return;
    seenGiftIds.add(txn.id);
    giftCursor.value = Math.max(giftCursor.value ?? 0, txn.id);
    const entry = { ...txn, overlayKey: `${txn.id}-${Date.now()}` };
    overlayGifts.value = [...overlayGifts.value.slice(-2), entry];
    setTimeout(() => {
        overlayGifts.value = overlayGifts.value.filter((g) => g.overlayKey !== entry.overlayKey);
    }, 4500);
}

function mergeMessages(incoming) {
    const known = new Map(messages.value.map((m) => [m.id, m]));
    for (const message of incoming || []) known.set(message.id, message);
    messages.value = [...known.values()].sort((a, b) => a.id - b.id).slice(-200);
    if (messages.value.length) messageCursor.value = messages.value.at(-1).id;
    nextTick(() => {
        if (chatScrollEl.value) chatScrollEl.value.scrollTop = chatScrollEl.value.scrollHeight;
    });
}

async function joinRoom() {
    try {
        const data = await apiFetch(`/live/${session.value.id}/join`, {
            method: 'POST', body: { guest_token: guestToken },
        });
        if (data.guest_token) {
            guestToken = data.guest_token;
            sessionStorage.setItem('live-guest-token', guestToken);
        }
        if (data.session) session.value = data.session;
    } catch {
        // Ended/cancelled rooms simply show their final state.
    }
}

async function poll() {
    try {
        const params = new URLSearchParams();
        if (messageCursor.value) params.set('after_message_id', messageCursor.value);
        if (giftCursor.value) params.set('after_gift_id', giftCursor.value);
        const data = await apiFetch(`/live/${session.value.id}/state?${params}`);
        session.value = data.session;
        mergeMessages(data.messages);
        (data.recent_gifts || []).forEach(showOverlayGift);
        if (!isLive.value && videoStatus.value === 'connected') leaveVideo();
    } catch {
        // Transient poll failures retry on the next tick.
    }
}

async function heartbeat() {
    try {
        const data = await apiFetch(`/live/${session.value.id}/heartbeat`, {
            method: 'POST', body: { guest_token: guestToken },
        });
        if (data.guest_token) guestToken = data.guest_token;
        session.value = { ...session.value, viewer_count: data.viewer_count };
    } catch { /* next heartbeat retries */ }
}

async function sendChat() {
    const body = chatBody.value.trim();
    if (!body) return;
    actionError.value = null;
    try {
        const data = await apiFetch(`/live/${session.value.id}/messages`, {
            method: 'POST', body: { body },
        });
        chatBody.value = '';
        mergeMessages([data.message]);
    } catch (e) {
        actionError.value = e.message;
    }
}

async function deleteMessage(message) {
    try {
        const data = await apiFetch(`/live/${session.value.id}/messages/${message.id}`, { method: 'DELETE' });
        mergeMessages([data.message]);
    } catch (e) {
        actionError.value = e.message;
    }
}

async function restrict(message, type) {
    try {
        await apiFetch(`/live/${session.value.id}/restrict`, {
            method: 'POST', body: { user_id: message.user_id, type },
        });
        await poll();
    } catch (e) {
        actionError.value = e.message;
    }
}

async function sendGift(gift) {
    if (sendingGiftId.value) return;
    sendingGiftId.value = gift.id;
    actionError.value = null;
    try {
        const data = await apiFetch(`/live/${session.value.id}/gifts`, {
            method: 'POST',
            // Price is never sent: the server reads it from the catalog.
            body: { gift_id: gift.id, idempotency_key: crypto.randomUUID() },
        });
        showOverlayGift(data.gift_transaction);
    } catch (e) {
        actionError.value = e.message;
    } finally {
        sendingGiftId.value = null;
    }
}

function hostAction(action) {
    router.post(`/live/${session.value.id}/${action}`, {}, {
        preserveScroll: true,
        onSuccess: () => poll(),
    });
}

async function saveSlowMode() {
    try {
        const data = await apiFetch(`/live/${session.value.id}/slow-mode`, {
            method: 'POST', body: { slow_mode_seconds: Number(slowMode.value) || 0 },
        });
        session.value = data;
    } catch (e) {
        actionError.value = e.message;
    }
}

function attachReplay() {
    router.post(`/live/${session.value.id}/replay`, replayForm.value, { preserveScroll: true });
}

// ---- Agora video (lazy-loaded SDK) ----
const videoStatus = ref('idle'); // idle|connecting|connected|unavailable|failed
const videoError = ref(null);
const muted = ref(false);
const cameraOff = ref(false);
const remotePresent = ref(false);
const localVideoEl = ref(null);
const remoteVideoEl = ref(null);
let agoraClient = null;
let localAudio = null;
let localVideo = null;

async function fetchToken() {
    return apiFetch(`/live/${session.value.id}/token`, {
        method: 'POST', body: { guest_token: guestToken },
    });
}

async function joinVideo() {
    if (['connecting', 'connected'].includes(videoStatus.value)) return;
    videoError.value = null;
    videoStatus.value = 'connecting';
    try {
        const token = await fetchToken();
        const { default: AgoraRTC } = await import('agora-rtc-sdk-ng');
        agoraClient = AgoraRTC.createClient({ mode: 'live', codec: 'vp8' });
        await agoraClient.setClientRole(token.role === 'host' ? 'host' : 'audience');

        agoraClient.on('user-published', async (user, mediaType) => {
            await agoraClient.subscribe(user, mediaType);
            remotePresent.value = true;
            if (mediaType === 'video') {
                await nextTick();
                if (remoteVideoEl.value) user.videoTrack?.play(remoteVideoEl.value);
            }
            if (mediaType === 'audio') user.audioTrack?.play();
        });
        agoraClient.on('user-left', () => { remotePresent.value = false; });
        agoraClient.on('token-privilege-will-expire', async () => {
            try {
                const renewed = await fetchToken();
                await agoraClient.renewToken(renewed.token);
            } catch { /* session may have ended */ }
        });

        await agoraClient.join(token.app_id, token.channel, token.token, token.uid);

        if (token.role === 'host') {
            localAudio = await AgoraRTC.createMicrophoneAudioTrack();
            localVideo = await AgoraRTC.createCameraVideoTrack();
            await agoraClient.publish([localAudio, localVideo]);
            if (localVideoEl.value) localVideo.play(localVideoEl.value);
        }
        videoStatus.value = 'connected';
    } catch (e) {
        await teardownVideo();
        if (e?.status === 503 || e?.code === 'feature_unavailable') {
            videoStatus.value = 'unavailable';
            videoError.value = t('app.live.video_unavailable', 'Video is unavailable: the streaming provider is not configured yet. Chat and gifts still work.');
        } else {
            videoStatus.value = 'failed';
            videoError.value = e?.message || t('app.live.video_failed', 'Could not join the video stream.');
        }
    }
}

async function teardownVideo() {
    localAudio?.close();
    localVideo?.close();
    localAudio = null;
    localVideo = null;
    if (agoraClient) {
        try { await agoraClient.leave(); } catch { /* already left */ }
        agoraClient.removeAllListeners?.();
        agoraClient = null;
    }
    remotePresent.value = false;
}

async function leaveVideo() {
    await teardownVideo();
    videoStatus.value = 'idle';
}

async function toggleMute() {
    if (!localAudio) return;
    muted.value = !muted.value;
    await localAudio.setEnabled(!muted.value);
}

async function toggleCamera() {
    if (!localVideo) return;
    cameraOff.value = !cameraOff.value;
    await localVideo.setEnabled(!cameraOff.value);
}

onMounted(async () => {
    await joinRoom();
    pollTimer = setInterval(poll, 4000);
    heartbeatTimer = setInterval(heartbeat, 15000);
    if (window.Echo && currentUser.value) {
        echoChannel = window.Echo.private(`live.${session.value.id}`);
        echoChannel.listen('.live.message-sent', (e) => mergeMessages([e.message]));
        echoChannel.listen('.live.gift-sent', (e) => showOverlayGift(e.gift));
        echoChannel.listen('.live.state-changed', () => poll());
    }
    nextTick(() => {
        if (chatScrollEl.value) chatScrollEl.value.scrollTop = chatScrollEl.value.scrollHeight;
    });
});

onBeforeUnmount(() => {
    clearInterval(pollTimer);
    clearInterval(heartbeatTimer);
    if (echoChannel && window.Echo) window.Echo.leave(`live.${session.value.id}`);
    teardownVideo();
    fetch(`/live/${session.value.id}/leave`, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(
                document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/)?.[1] || '',
            ),
        },
        body: JSON.stringify({ guest_token: guestToken }),
    }).catch(() => {});
});
</script>

<template>
    <AppLayout>
        <Head :title="session.title" />

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <AppBadge v-if="isLive" tone="danger" dot>{{ t('app.live.badge_live', 'LIVE') }}</AppBadge>
                    <AppBadge v-else tone="neutral">{{ t(`app.live.status_${session.status}`, session.status) }}</AppBadge>
                    <span class="inline-flex items-center gap-1 text-sm text-navy-600">
                        <Eye class="h-4 w-4" aria-hidden="true" />
                        {{ session.viewer_count }} {{ t('app.live.viewers', 'viewers') }}
                    </span>
                </div>
                <h1 class="mt-2 font-display text-3xl font-semibold text-navy-900">{{ session.title }}</h1>
                <p class="mt-1 text-sm text-navy-600">
                    {{ session.host.display_name }}
                    <Link v-if="session.host.slug" :href="`/astrologers/${session.host.slug}`" class="font-semibold text-royal-700 hover:text-royal-900">
                        {{ t('app.live.view_profile', 'View profile') }}
                    </Link>
                </p>
                <p v-if="session.description" class="mt-2 max-w-2xl text-sm text-navy-600">{{ session.description }}</p>
            </div>
            <div v-if="session.is_host || session.can?.moderate" class="flex flex-wrap gap-2">
                <AppButton v-if="session.can?.go_live" @click="hostAction('go-live')">
                    <Radio class="h-4 w-4" aria-hidden="true" />{{ t('app.live.go_live', 'Go live') }}
                </AppButton>
                <AppButton v-if="session.can?.end" variant="danger" @click="hostAction('end')">
                    {{ t('app.live.end', 'End session') }}
                </AppButton>
                <AppButton v-if="session.can?.cancel" variant="secondary" @click="hostAction('cancel')">
                    {{ t('app.live.cancel', 'Cancel') }}
                </AppButton>
            </div>
        </div>

        <p v-if="actionError" class="mt-4 rounded-control bg-danger-50 px-4 py-3 text-sm font-semibold text-danger-700 ring-1 ring-danger-600/20" role="alert">
            {{ actionError }}
        </p>
        <p v-if="session.restriction" class="mt-4 rounded-control bg-warning-50 px-4 py-3 text-sm font-semibold text-warning-700 ring-1 ring-warning-600/20" role="alert">
            {{ session.restriction.type === 'ban'
                ? t('app.live.banned_from_room', 'You have been banned from this room.')
                : t('app.live.muted_in_room', 'You have been muted in this room.') }}
        </p>

        <div class="mt-6 grid gap-5 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <!-- Video -->
                <section class="astro-hero relative overflow-hidden rounded-card text-white shadow-card ring-1 ring-white/10" :aria-label="t('app.live.video', 'Live video')">
                    <div class="relative flex aspect-video items-center justify-center">
                        <div
                            v-show="videoStatus === 'connected' && (session.is_host || remotePresent)"
                            ref="remoteVideoEl"
                            class="absolute inset-0 [&>div]:h-full [&>div]:w-full [&_video]:h-full [&_video]:w-full [&_video]:object-cover"
                        />
                        <div
                            v-show="videoStatus === 'connected' && session.is_host"
                            ref="localVideoEl"
                            class="absolute bottom-3 right-3 z-10 h-28 w-40 overflow-hidden rounded-control ring-2 ring-white/40 [&>div]:h-full [&>div]:w-full [&_video]:h-full [&_video]:w-full [&_video]:object-cover"
                        />
                        <div v-if="videoStatus !== 'connected'" class="relative z-10 px-6 text-center">
                            <Radio class="mx-auto h-10 w-10 text-gold-400" aria-hidden="true" />
                            <p v-if="!session.agora_configured" class="mx-auto mt-3 max-w-md text-sm text-ivory-100">
                                {{ t('app.live.video_unavailable', 'Video is unavailable: the streaming provider is not configured yet. Chat and gifts still work.') }}
                            </p>
                            <p v-else-if="!isLive" class="mt-3 text-sm text-ivory-100">
                                {{ session.status === 'scheduled'
                                    ? t('app.live.not_started', 'This session has not started yet.')
                                    : t('app.live.session_ended', 'This session has ended.') }}
                            </p>
                            <p v-else-if="videoError" class="mx-auto mt-3 max-w-md text-sm text-ivory-100">{{ videoError }}</p>
                            <AppButton
                                v-if="session.agora_configured && isLive"
                                class="mt-4" :loading="videoStatus === 'connecting'"
                                @click="joinVideo"
                            >
                                <Video class="h-4 w-4" aria-hidden="true" />
                                {{ session.is_host ? t('app.live.start_video', 'Start video') : t('app.live.watch_video', 'Watch video') }}
                            </AppButton>
                        </div>
                        <!-- Gift overlay -->
                        <div class="pointer-events-none absolute bottom-4 left-4 z-20 grid gap-2" aria-live="polite">
                            <div
                                v-for="txn in overlayGifts" :key="txn.overlayKey"
                                class="gift-overlay flex items-center gap-2 rounded-full bg-navy-900/80 py-1.5 pl-2 pr-4 text-sm font-semibold text-white ring-1 ring-gold-400/50"
                            >
                                <span class="flex h-8 w-8 items-center justify-center rounded-full" :style="{ backgroundColor: txn.gift?.color || '#292448' }">
                                    <component :is="giftIcon(txn.gift)" class="h-4 w-4" aria-hidden="true" />
                                </span>
                                {{ txn.sender_name }} · {{ txn.gift?.name }}
                            </div>
                        </div>
                    </div>
                    <div v-if="videoStatus === 'connected'" class="flex flex-wrap items-center gap-2 px-4 py-3">
                        <template v-if="session.is_host">
                            <AppButton size="sm" variant="secondary" @click="toggleMute">
                                <component :is="muted ? MicOff : Mic" class="h-4 w-4" aria-hidden="true" />
                                {{ muted ? t('app.live.unmute', 'Unmute') : t('app.live.mute', 'Mute') }}
                            </AppButton>
                            <AppButton size="sm" variant="secondary" @click="toggleCamera">
                                <component :is="cameraOff ? VideoOff : Video" class="h-4 w-4" aria-hidden="true" />
                                {{ cameraOff ? t('app.live.camera_on', 'Camera on') : t('app.live.camera_off', 'Camera off') }}
                            </AppButton>
                        </template>
                        <AppButton size="sm" variant="danger" @click="leaveVideo">
                            {{ t('app.live.leave_video', 'Leave video') }}
                        </AppButton>
                    </div>
                </section>

                <!-- Gift tray -->
                <AppCard v-if="isLive && gifts.length" class="mt-5">
                    <h2 class="font-display text-lg font-semibold text-navy-900">
                        {{ t('app.gifts.send_gift', 'Send a gift') }}
                    </h2>
                    <p v-if="!currentUser" class="mt-2 text-sm text-navy-600">
                        <Link href="/login" class="font-semibold text-royal-700">{{ t('app.nav.login', 'Log in') }}</Link>
                        {{ t('app.gifts.login_to_send', 'to send gifts.') }}
                    </p>
                    <div v-else class="mt-3 flex flex-wrap gap-2">
                        <button
                            v-for="gift in gifts" :key="gift.id" type="button"
                            :disabled="!canGift || sendingGiftId !== null"
                            class="flex min-h-11 items-center gap-2 rounded-control bg-ivory-50 px-3 py-2 text-sm font-semibold text-navy-900 ring-1 ring-navy-100 transition hover:ring-gold-400 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="sendGift(gift)"
                        >
                            <span class="flex h-8 w-8 items-center justify-center rounded-full text-white" :style="{ backgroundColor: gift.color || '#292448' }">
                                <component :is="giftIcon(gift)" class="h-4 w-4" aria-hidden="true" />
                            </span>
                            {{ gift.name }}
                            <span class="text-navy-500">{{ formatMoney(gift.price_paisa, 'NPR', locale) }}</span>
                        </button>
                    </div>
                </AppCard>

                <!-- Host tools -->
                <AppCard v-if="session.can?.moderate && isLive" class="mt-5">
                    <h2 class="font-display text-lg font-semibold text-navy-900">
                        {{ t('app.live.host_tools', 'Host tools') }}
                    </h2>
                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        <label class="text-sm font-semibold text-navy-800">
                            {{ t('app.live.field_slow_mode', 'Chat slow mode (seconds)') }}
                            <input v-model.number="slowMode" type="number" min="0" :class="[inputClass, 'mt-1.5 w-32']" />
                        </label>
                        <AppButton size="sm" variant="secondary" @click="saveSlowMode">
                            {{ t('app.live.save', 'Save') }}
                        </AppButton>
                    </div>
                </AppCard>

                <AppCard v-if="session.can?.attach_replay" class="mt-5">
                    <h2 class="font-display text-lg font-semibold text-navy-900">
                        {{ t('app.live.attach_replay', 'Attach replay') }}
                    </h2>
                    <form class="mt-3 grid gap-3 sm:grid-cols-3" @submit.prevent="attachReplay">
                        <input
                            v-model="replayForm.replay_url" type="url" required :class="[inputClass, 'sm:col-span-2']"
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

                <p v-if="session.replay_available" class="mt-4 text-sm">
                    <Link :href="`/live/${session.id}/replay`" class="font-semibold text-royal-700 hover:text-royal-900">
                        {{ t('app.live.watch_replay', 'Watch replay') }}
                    </Link>
                </p>
            </div>

            <!-- Chat -->
            <AppCard class="flex max-h-[42rem] flex-col">
                <h2 class="font-display text-lg font-semibold text-navy-900">
                    {{ t('app.live.chat', 'Live chat') }}
                </h2>
                <div ref="chatScrollEl" class="mt-3 flex-1 space-y-3 overflow-y-auto pr-1" aria-live="polite">
                    <p v-if="messages.length === 0" class="text-sm text-navy-500">
                        {{ t('app.live.chat_empty', 'No messages yet. Say namaste!') }}
                    </p>
                    <div v-for="message in messages" :key="message.id" class="group text-sm">
                        <span class="font-semibold text-navy-900">{{ message.user_name }}</span>
                        <span v-if="message.is_deleted" class="ml-2 italic text-navy-400">
                            {{ t('app.live.message_removed', 'Message removed') }}
                        </span>
                        <span v-else class="ml-2 text-navy-700">{{ message.body }}</span>
                        <span v-if="session.can?.moderate && !message.is_deleted" class="ml-2 inline-flex gap-1 align-middle opacity-0 transition group-hover:opacity-100">
                            <button type="button" class="rounded p-1 text-navy-500 hover:text-danger-600" :aria-label="t('app.live.delete_message', 'Delete message')" @click="deleteMessage(message)">
                                <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                            <button
                                v-if="message.user_id !== session.host.user_id" type="button"
                                class="rounded p-1 text-navy-500 hover:text-warning-600"
                                :aria-label="t('app.live.mute_viewer', 'Mute viewer')"
                                @click="restrict(message, 'mute')"
                            >
                                <VolumeX class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                            <button
                                v-if="message.user_id !== session.host.user_id" type="button"
                                class="rounded p-1 text-navy-500 hover:text-danger-600"
                                :aria-label="t('app.live.ban_viewer', 'Ban viewer')"
                                @click="restrict(message, 'ban')"
                            >
                                <Ban class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </span>
                    </div>
                </div>
                <form v-if="canChat" class="mt-3 flex gap-2" @submit.prevent="sendChat">
                    <input
                        v-model="chatBody" :class="inputClass" maxlength="1000"
                        :placeholder="t('app.live.chat_placeholder', 'Write a message…')"
                        :aria-label="t('app.live.chat_placeholder', 'Write a message…')"
                    />
                    <AppButton type="submit" size="sm" :disabled="!chatBody.trim()">
                        <Send class="h-4 w-4" aria-hidden="true" />
                        {{ t('app.live.send', 'Send') }}
                    </AppButton>
                </form>
                <p v-else-if="!currentUser" class="mt-3 text-sm text-navy-600">
                    <Link href="/login" class="font-semibold text-royal-700">{{ t('app.nav.login', 'Log in') }}</Link>
                    {{ t('app.live.login_to_chat', 'to join the chat.') }}
                </p>
                <p v-else-if="!isLive" class="mt-3 inline-flex items-center gap-1 text-sm text-navy-500">
                    <TriangleAlert class="h-4 w-4" aria-hidden="true" />
                    {{ t('app.live.chat_closed', 'Chat opens when the session is live.') }}
                </p>
            </AppCard>
        </div>
    </AppLayout>
</template>

<style scoped>
.gift-overlay {
    animation: gift-rise 4.5s ease-out forwards;
}
@keyframes gift-rise {
    0% { opacity: 0; transform: translateY(16px) scale(0.92); }
    12% { opacity: 1; transform: translateY(0) scale(1); }
    80% { opacity: 1; }
    100% { opacity: 0; transform: translateY(-24px); }
}
</style>
