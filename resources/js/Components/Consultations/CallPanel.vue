<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Mic, MicOff, Phone, PhoneOff, Video, VideoOff } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppButton from '@/Components/ui/AppButton.vue';
import { apiFetch } from '@/composables/consultations';

/**
 * Audio/video call via Agora RTC. The SDK is dynamically imported on join,
 * so chat-only consultations never download it. Tokens come from
 * POST /consultations/{uuid}/rtc-token (also used for renewal); client
 * call events are reported for presence/observability only — billing is
 * server-side heartbeat truth, never driven from here.
 */
const props = defineProps({
    consultationUuid: { type: String, required: true },
    type: { type: String, required: true }, // audio|video
    agoraConfigured: { type: Boolean, default: false },
    canJoin: { type: Boolean, default: false }, // presenter can.rtc_token
    peerName: { type: String, default: '' },
    peerAvatar: { type: String, default: null },
    sessionState: { type: String, required: true },
});
const emit = defineEmits(['joined', 'left']);
const { t } = useI18n();

const status = ref('idle'); // idle|connecting|connected|failed|permission-denied|unavailable
const muted = ref(false);
const cameraOff = ref(false);
const remotePresent = ref(false);
const remoteVideoOn = ref(false);
const error = ref(null);
const localVideoEl = ref(null);
const remoteVideoEl = ref(null);

let client = null;
let localAudio = null;
let localVideo = null;
let remoteUser = null;
let leaving = false;

const isVideo = computed(() => props.type === 'video');
const inCall = computed(() => ['connecting', 'connected'].includes(status.value));

async function reportEvent(eventType) {
    try {
        await apiFetch(`/consultations/${props.consultationUuid}/call-events`, {
            method: 'POST',
            body: { event_type: eventType, client_event_id: crypto.randomUUID() },
        });
    } catch {
        // Observability only; never block the call on reporting.
    }
}

async function fetchToken() {
    return apiFetch(`/consultations/${props.consultationUuid}/rtc-token`, { method: 'POST', body: {} });
}

async function join() {
    if (inCall.value) return;
    error.value = null;
    status.value = 'connecting';
    leaving = false;
    try {
        const token = await fetchToken();
        const { default: AgoraRTC } = await import('agora-rtc-sdk-ng');
        client = AgoraRTC.createClient({ mode: 'rtc', codec: 'vp8' });

        client.on('user-published', async (user, mediaType) => {
            await client.subscribe(user, mediaType);
            remoteUser = user;
            remotePresent.value = true;
            if (mediaType === 'video') {
                remoteVideoOn.value = true;
                await nextTick();
                if (remoteVideoEl.value) user.videoTrack?.play(remoteVideoEl.value);
            }
            if (mediaType === 'audio') user.audioTrack?.play();
        });
        client.on('user-unpublished', (user, mediaType) => {
            if (mediaType === 'video') remoteVideoOn.value = false;
        });
        client.on('user-left', () => {
            remotePresent.value = false;
            remoteVideoOn.value = false;
            remoteUser = null;
        });
        client.on('connection-state-change', (current) => {
            if (current === 'RECONNECTING') reportEvent('reconnecting');
            if (current === 'CONNECTED' && status.value === 'connected') reportEvent('reconnected');
        });
        client.on('token-privilege-will-expire', async () => {
            try {
                const renewed = await fetchToken();
                await client.renewToken(renewed.token);
            } catch {
                // Session may have ended; the state poll will surface it.
            }
        });

        await client.join(token.app_id, token.channel, token.token, token.uid);

        localAudio = await AgoraRTC.createMicrophoneAudioTrack();
        const tracks = [localAudio];
        if (isVideo.value) {
            localVideo = await AgoraRTC.createCameraVideoTrack();
            tracks.push(localVideo);
        }
        await client.publish(tracks);
        if (localVideo && localVideoEl.value) localVideo.play(localVideoEl.value);

        status.value = 'connected';
        reportEvent('joined');
        emit('joined');
    } catch (e) {
        await teardown();
        if (e?.status === 503 || e?.code === 'agora_not_configured') {
            status.value = 'unavailable';
            error.value = t('app.consultation.call_unavailable');
        } else if (e?.name === 'NotAllowedError' || /permission|denied/i.test(e?.message || '')) {
            status.value = 'permission-denied';
            error.value = t('app.consultation.call_permission_denied');
        } else {
            status.value = 'failed';
            error.value = e?.message && e.status ? e.message : t('app.consultation.call_failed');
        }
    }
}

async function teardown() {
    localAudio?.close();
    localVideo?.close();
    localAudio = null;
    localVideo = null;
    if (client) {
        try { await client.leave(); } catch { /* already left */ }
        client.removeAllListeners?.();
        client = null;
    }
    remotePresent.value = false;
    remoteVideoOn.value = false;
    remoteUser = null;
}

async function leave() {
    if (!inCall.value || leaving) return;
    leaving = true;
    reportEvent('left');
    await teardown();
    status.value = 'idle';
    muted.value = false;
    cameraOff.value = false;
    emit('left');
}

async function toggleMute() {
    if (!localAudio) return;
    muted.value = !muted.value;
    await localAudio.setEnabled(!muted.value);
    reportEvent(muted.value ? 'mute' : 'unmute');
}

async function toggleCamera() {
    if (!localVideo) return;
    cameraOff.value = !cameraOff.value;
    await localVideo.setEnabled(!cameraOff.value);
    reportEvent(cameraOff.value ? 'camera_off' : 'camera_on');
    if (!cameraOff.value && localVideoEl.value) localVideo.play(localVideoEl.value);
}

// Session ended (by either side / system): leave the channel promptly.
watch(() => props.sessionState, (state) => {
    if (['ending', 'completed', 'cancelled', 'failed', 'disputed'].includes(state) && inCall.value) {
        leave();
    }
});

onBeforeUnmount(() => {
    if (inCall.value) reportEvent('left');
    teardown();
});

defineExpose({ leave });
</script>

<template>
    <section class="astro-hero overflow-hidden rounded-card text-white shadow-card ring-1 ring-white/10" :aria-label="t('app.consultation.call_title')">
        <div class="relative flex min-h-64 items-center justify-center sm:min-h-80">
            <!-- Remote video -->
            <div
                v-show="isVideo && remotePresent && remoteVideoOn"
                ref="remoteVideoEl"
                class="absolute inset-0 [&>div]:h-full [&>div]:w-full [&_video]:h-full [&_video]:w-full [&_video]:object-cover"
            />
            <!-- Peer placeholder (audio call / camera off / waiting) -->
            <div v-if="!isVideo || !remotePresent || !remoteVideoOn" class="relative z-10 px-6 py-10 text-center">
                <img
                    v-if="peerAvatar"
                    :src="peerAvatar"
                    :alt="peerName"
                    class="mx-auto h-24 w-24 rounded-full object-cover ring-2 ring-gold-500/60"
                />
                <span v-else class="mx-auto flex h-24 w-24 items-center justify-center rounded-full bg-royal-800 font-display text-4xl font-semibold ring-2 ring-gold-500/60" aria-hidden="true">
                    {{ (peerName || '?').slice(0, 1) }}
                </span>
                <p class="mt-4 font-display text-2xl font-semibold">{{ peerName }}</p>
                <p class="mt-1 text-sm text-navy-200" role="status">
                    <template v-if="status === 'connecting'">{{ t('app.consultation.call_connecting') }}</template>
                    <template v-else-if="status === 'connected' && !remotePresent">{{ t('app.consultation.call_waiting_peer') }}</template>
                    <template v-else-if="status === 'connected' && isVideo && !remoteVideoOn">{{ t('app.consultation.peer_video_off') }}</template>
                    <template v-else-if="status === 'connected'">{{ t('app.consultation.call_connected') }}</template>
                </p>
            </div>

            <!-- Local preview -->
            <div
                v-show="isVideo && inCall"
                class="absolute bottom-4 right-4 z-20 h-32 w-24 overflow-hidden rounded-control bg-navy-950/70 ring-1 ring-white/30 sm:h-40 sm:w-32"
            >
                <div ref="localVideoEl" class="h-full w-full [&>div]:h-full [&>div]:w-full [&_video]:h-full [&_video]:w-full [&_video]:object-cover" />
                <p v-if="cameraOff" class="absolute inset-0 flex items-center justify-center text-xs text-navy-200">
                    {{ t('app.consultation.peer_video_off') }}
                </p>
                <p class="absolute bottom-1 left-2 text-[11px] font-semibold text-white">{{ t('app.consultation.you') }}</p>
            </div>
        </div>

        <p v-if="error" class="mx-4 mb-3 rounded-control bg-danger-600/20 px-3 py-2 text-sm text-danger-50" role="alert">{{ error }}</p>
        <p v-else-if="!agoraConfigured" class="mx-4 mb-3 rounded-control bg-white/10 px-3 py-2 text-sm text-navy-100" role="status">
            {{ t('app.consultation.call_unavailable') }}
        </p>

        <div class="flex flex-wrap items-center justify-center gap-2 px-4 pb-5">
            <AppButton
                v-if="!inCall"
                :disabled="!agoraConfigured || !canJoin"
                :loading="status === 'connecting'"
                @click="join"
            >
                <Phone class="h-4 w-4" aria-hidden="true" />
                {{ t('app.consultation.join_call') }}
            </AppButton>
            <template v-else>
                <button
                    type="button"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full bg-white/10 px-4 text-sm font-semibold text-white ring-1 ring-white/30 hover:bg-white/20"
                    :aria-pressed="muted"
                    :aria-label="muted ? t('app.consultation.unmute') : t('app.consultation.mute')"
                    @click="toggleMute"
                >
                    <MicOff v-if="muted" class="h-5 w-5" aria-hidden="true" />
                    <Mic v-else class="h-5 w-5" aria-hidden="true" />
                </button>
                <button
                    v-if="isVideo"
                    type="button"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full bg-white/10 px-4 text-sm font-semibold text-white ring-1 ring-white/30 hover:bg-white/20"
                    :aria-pressed="cameraOff"
                    :aria-label="cameraOff ? t('app.consultation.camera_on') : t('app.consultation.camera_off')"
                    @click="toggleCamera"
                >
                    <VideoOff v-if="cameraOff" class="h-5 w-5" aria-hidden="true" />
                    <Video v-else class="h-5 w-5" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-2 rounded-full bg-danger-600 px-5 text-sm font-semibold text-white hover:bg-danger-700"
                    @click="leave"
                >
                    <PhoneOff class="h-5 w-5" aria-hidden="true" />
                    {{ t('app.consultation.leave_call') }}
                </button>
            </template>
        </div>
    </section>
</template>
