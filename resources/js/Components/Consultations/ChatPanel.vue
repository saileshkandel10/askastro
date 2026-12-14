<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Check, CheckCheck, Download, FileText, Paperclip, Send } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { apiFetch } from '@/composables/consultations';

/**
 * Consultation chat: optimistic send (deduped by client_uuid/id against the
 * MessageSent broadcast), attachments, delivery/read ticks, typing whisper,
 * cursor history. The message row on the server is the truth; this panel
 * reconciles via broadcast + refetchLatest() (poll fallback / reconnect).
 */
const props = defineProps({
    consultationUuid: { type: String, required: true },
    broadcastChannel: { type: String, required: true },
    currentUserId: { type: Number, required: true },
    peerName: { type: String, default: '' },
    canChat: { type: Boolean, default: false },
    initialMessages: { type: Array, default: () => [] }, // newest-first
    initialHasMore: { type: Boolean, default: false },
    initialNextCursor: { type: Number, default: null },
});
const { t, locale } = useI18n();

const messages = ref([]);
const hasMore = ref(props.initialHasMore);
const nextCursor = ref(props.initialNextCursor);
const loadingOlder = ref(false);
const draft = ref('');
const peerTyping = ref(false);
const error = ref(null);
const listEl = ref(null);
const fileEl = ref(null);

let channel = null;
let typingTimer = null;
let lastWhisperAt = 0;

function merge(incoming) {
    for (const message of incoming) {
        const existing = messages.value.find(
            (m) => (message.id && m.id === message.id)
                || (message.client_uuid && m.client_uuid === message.client_uuid),
        );
        if (existing) {
            Object.assign(existing, message, { pending: false, failed: false });
        } else {
            messages.value.push({ ...message });
        }
    }
    messages.value.sort((a, b) => {
        if (a.id && b.id) return a.id - b.id;
        return new Date(a.created_at) - new Date(b.created_at);
    });
}

const isMine = (m) => m.sender_id === props.currentUserId;
const isSystem = (m) => m.sender_role === 'system' || m.type === 'system';

function timeLabel(iso) {
    if (!iso) return '';
    return new Intl.DateTimeFormat(locale.value, { hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
}

async function scrollToBottom() {
    await nextTick();
    if (listEl.value) listEl.value.scrollTop = listEl.value.scrollHeight;
}

function nearBottom() {
    const el = listEl.value;
    return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 160;
}

async function markReceipts(kind) {
    try {
        await apiFetch(`/consultations/${props.consultationUuid}/messages/${kind}`, { method: 'POST', body: {} });
    } catch {
        // Receipts are best-effort; history refetch reconciles.
    }
}

function markSeen() {
    markReceipts('delivered');
    if (document.visibilityState === 'visible') markReceipts('read');
}

async function refetchLatest() {
    try {
        const data = await apiFetch(`/consultations/${props.consultationUuid}/messages?limit=50`);
        const wasNearBottom = nearBottom();
        merge([...(data?.messages ?? [])].reverse());
        if (wasNearBottom) scrollToBottom();
        markSeen();
    } catch {
        // Polling caller retries on its next tick.
    }
}

async function loadOlder() {
    if (!hasMore.value || loadingOlder.value) return;
    loadingOlder.value = true;
    const el = listEl.value;
    const previousHeight = el?.scrollHeight ?? 0;
    try {
        const data = await apiFetch(
            `/consultations/${props.consultationUuid}/messages?before_id=${nextCursor.value}&limit=50`,
        );
        merge([...(data?.messages ?? [])].reverse());
        hasMore.value = Boolean(data?.has_more);
        nextCursor.value = data?.next_cursor ?? null;
        await nextTick();
        if (el) el.scrollTop = el.scrollHeight - previousHeight;
    } catch (e) {
        error.value = e.message;
    } finally {
        loadingOlder.value = false;
    }
}

async function deliver(optimistic) {
    optimistic.pending = true;
    optimistic.failed = false;
    try {
        const data = await apiFetch(`/consultations/${props.consultationUuid}/messages`, {
            method: 'POST',
            body: { body: optimistic.body, client_uuid: optimistic.client_uuid },
        });
        if (data?.message) merge([data.message]);
    } catch (e) {
        optimistic.pending = false;
        optimistic.failed = true;
        error.value = e.message;
    }
}

function send() {
    const body = draft.value.trim();
    if (!body || !props.canChat) return;
    draft.value = '';
    error.value = null;
    const optimistic = {
        id: null,
        uuid: null,
        sender_id: props.currentUserId,
        sender_role: null,
        type: 'text',
        body,
        client_uuid: crypto.randomUUID(),
        delivered_at: null,
        read_at: null,
        created_at: new Date().toISOString(),
        attachments: [],
        pending: true,
        failed: false,
    };
    messages.value.push(optimistic);
    scrollToBottom();
    deliver(optimistic);
}

async function onFileChosen(event) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file || !props.canChat) return;
    error.value = null;
    const clientUuid = crypto.randomUUID();
    const optimistic = {
        id: null,
        uuid: null,
        sender_id: props.currentUserId,
        sender_role: null,
        type: file.type.startsWith('image/') ? 'image' : 'document',
        body: draft.value.trim() || null,
        client_uuid: clientUuid,
        delivered_at: null,
        read_at: null,
        created_at: new Date().toISOString(),
        attachments: [{ id: null, original_name: file.name, mime: file.type, size: file.size, download_url: null }],
        pending: true,
        failed: false,
    };
    messages.value.push(optimistic);
    scrollToBottom();
    const form = new FormData();
    form.append('attachment', file);
    form.append('client_uuid', clientUuid);
    if (optimistic.body) form.append('body', optimistic.body);
    draft.value = '';
    try {
        const data = await apiFetch(`/consultations/${props.consultationUuid}/attachments`, {
            method: 'POST',
            body: form,
        });
        if (data?.message) merge([data.message]);
    } catch (e) {
        optimistic.pending = false;
        optimistic.failed = true;
        error.value = e.message;
    }
}

function onDraftInput() {
    if (!channel || !props.canChat) return;
    const now = Date.now();
    if (now - lastWhisperAt < 2000) return;
    lastWhisperAt = now;
    channel.whisper('typing', { user_id: props.currentUserId });
}

const onMessageSent = (payload) => {
    if (!payload?.message) return;
    const wasNearBottom = nearBottom();
    merge([payload.message]);
    if (payload.message.sender_id !== props.currentUserId) {
        peerTyping.value = false;
        markSeen();
    }
    if (wasNearBottom || payload.message.sender_id === props.currentUserId) scrollToBottom();
};

const onReceipt = (payload) => {
    if (!payload || payload.user_id === props.currentUserId) return;
    for (const m of messages.value) {
        if (!isMine(m) || !m.id) continue;
        if (payload.up_to_message_id && m.id > payload.up_to_message_id) continue;
        if (payload.kind === 'read') {
            m.read_at = m.read_at || payload.at;
            m.delivered_at = m.delivered_at || payload.at;
        } else if (payload.kind === 'delivered') {
            m.delivered_at = m.delivered_at || payload.at;
        }
    }
};

const onTyping = (payload) => {
    if (payload?.user_id === props.currentUserId) return;
    peerTyping.value = true;
    clearTimeout(typingTimer);
    typingTimer = setTimeout(() => { peerTyping.value = false; }, 3500);
};

const onVisibility = () => {
    if (document.visibilityState === 'visible') markSeen();
};

watch(() => props.canChat, (can) => {
    if (can) markSeen();
});

onMounted(() => {
    merge([...props.initialMessages].reverse());
    scrollToBottom();
    markSeen();
    document.addEventListener('visibilitychange', onVisibility);
    if (window.Echo) {
        channel = window.Echo.private(props.broadcastChannel);
        channel.listen('.consultation.message-sent', onMessageSent);
        channel.listen('.consultation.message-receipt', onReceipt);
        channel.listenForWhisper('typing', onTyping);
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', onVisibility);
    clearTimeout(typingTimer);
    if (channel) {
        channel.stopListening('.consultation.message-sent', onMessageSent);
        channel.stopListening('.consultation.message-receipt', onReceipt);
        channel.stopListeningForWhisper?.('typing', onTyping);
        channel = null;
    }
});

defineExpose({ refetchLatest });

const composerDisabled = computed(() => !props.canChat);
</script>

<template>
    <section class="flex min-h-0 flex-1 flex-col" :aria-label="t('app.consultation.chat_title')">
        <div ref="listEl" class="min-h-64 flex-1 space-y-3 overflow-y-auto px-4 py-4 sm:px-5" role="log" aria-live="polite">
            <div v-if="hasMore" class="text-center">
                <button
                    type="button"
                    class="min-h-11 rounded-control px-3 py-2 text-sm font-semibold text-royal-800 hover:bg-ivory-100 disabled:opacity-60"
                    :disabled="loadingOlder"
                    @click="loadOlder"
                >
                    {{ t('app.consultation.load_older') }}
                </button>
            </div>

            <p v-if="!messages.length" class="py-8 text-center text-sm text-navy-500">
                {{ canChat ? t('app.consultation.no_messages') : t('app.consultation.chat_unavailable') }}
            </p>

            <template v-for="m in messages" :key="m.client_uuid || m.uuid || m.id">
                <p v-if="isSystem(m)" class="text-center text-xs font-medium text-navy-500">{{ m.body }}</p>
                <div v-else :class="['flex', isMine(m) ? 'justify-end' : 'justify-start']">
                    <div
                        :class="[
                            'max-w-[85%] rounded-card px-3.5 py-2.5 text-sm shadow-card sm:max-w-[75%]',
                            isMine(m) ? 'bg-royal-800 text-white' : 'bg-ivory-50 text-navy-900 ring-1 ring-ivory-200',
                        ]"
                    >
                        <div v-for="a in m.attachments" :key="a.id || a.original_name" class="mb-2">
                            <a
                                v-if="a.mime?.startsWith('image/') && a.download_url"
                                :href="a.download_url"
                                target="_blank"
                                rel="noopener"
                                :aria-label="t('app.consultation.download_attachment', { name: a.original_name })"
                            >
                                <img :src="a.download_url" :alt="a.original_name" class="max-h-64 w-auto rounded-control object-cover" loading="lazy" />
                            </a>
                            <a
                                v-else-if="a.download_url"
                                :href="a.download_url"
                                :class="['inline-flex min-h-11 items-center gap-2 rounded-control px-2 py-1 font-semibold underline', isMine(m) ? 'text-gold-300' : 'text-royal-800']"
                                :aria-label="t('app.consultation.download_attachment', { name: a.original_name })"
                            >
                                <FileText class="h-4 w-4 shrink-0" aria-hidden="true" />
                                <span class="break-all">{{ a.original_name }}</span>
                                <Download class="h-4 w-4 shrink-0" aria-hidden="true" />
                            </a>
                            <span v-else class="inline-flex items-center gap-2 font-semibold">
                                <FileText class="h-4 w-4" aria-hidden="true" />{{ a.original_name }}
                            </span>
                        </div>
                        <p v-if="m.body" class="whitespace-pre-line break-words">{{ m.body }}</p>
                        <p :class="['mt-1 flex items-center justify-end gap-1 text-[11px]', isMine(m) ? 'text-navy-200' : 'text-navy-500']">
                            <span>{{ timeLabel(m.created_at) }}</span>
                            <template v-if="isMine(m)">
                                <button
                                    v-if="m.failed"
                                    type="button"
                                    class="font-semibold text-danger-50 underline"
                                    @click="deliver(m)"
                                >
                                    {{ t('app.consultation.send_failed') }}
                                </button>
                                <span v-else-if="m.pending">{{ t('app.consultation.sending') }}</span>
                                <span v-else-if="m.read_at" class="inline-flex items-center gap-0.5" :title="t('app.consultation.read')">
                                    <CheckCheck class="h-3.5 w-3.5 text-gold-300" aria-hidden="true" />
                                    <span class="sr-only">{{ t('app.consultation.read') }}</span>
                                </span>
                                <span v-else-if="m.delivered_at" class="inline-flex items-center gap-0.5" :title="t('app.consultation.delivered')">
                                    <CheckCheck class="h-3.5 w-3.5" aria-hidden="true" />
                                    <span class="sr-only">{{ t('app.consultation.delivered') }}</span>
                                </span>
                                <Check v-else class="h-3.5 w-3.5" aria-hidden="true" />
                            </template>
                        </p>
                    </div>
                </div>
            </template>

            <p v-if="peerTyping" class="text-sm italic text-navy-500" role="status">
                {{ t('app.consultation.typing', { name: peerName }) }}
            </p>
        </div>

        <p v-if="error" class="mx-4 mb-2 rounded-control bg-danger-50 px-3 py-2 text-sm text-danger-700" role="alert">{{ error }}</p>

        <form class="flex items-end gap-2 border-t border-navy-100 px-4 py-3 sm:px-5" @submit.prevent="send">
            <input
                ref="fileEl"
                type="file"
                class="sr-only"
                accept="image/jpeg,image/png,image/webp,image/gif,application/pdf,text/plain,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                :aria-label="t('app.consultation.attach')"
                @change="onFileChosen"
            />
            <button
                type="button"
                class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control text-navy-700 ring-1 ring-navy-200 hover:ring-gold-500 disabled:opacity-50"
                :disabled="composerDisabled"
                :aria-label="t('app.consultation.attach')"
                @click="fileEl?.click()"
            >
                <Paperclip class="h-5 w-5" aria-hidden="true" />
            </button>
            <label class="sr-only" for="chat-draft">{{ t('app.consultation.chat_title') }}</label>
            <textarea
                id="chat-draft"
                v-model="draft"
                rows="1"
                maxlength="4000"
                :disabled="composerDisabled"
                :placeholder="canChat ? t('app.consultation.chat_placeholder') : t('app.consultation.chat_unavailable')"
                class="max-h-32 min-h-11 flex-1 resize-y rounded-control border border-navy-200 bg-white px-3.5 py-2.5 text-navy-900 placeholder:text-navy-300 focus:border-gold-500 focus:outline-none focus:ring-2 focus:ring-gold-500/40 disabled:bg-ivory-100"
                @input="onDraftInput"
                @keydown.enter.exact.prevent="send"
            />
            <button
                type="submit"
                class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-control bg-gold-500 px-4 py-2.5 text-sm font-semibold text-navy-950 shadow-gold hover:bg-gold-400 disabled:opacity-50"
                :disabled="composerDisabled || !draft.trim()"
            >
                <Send class="h-4 w-4" aria-hidden="true" />
                <span class="hidden sm:inline">{{ t('app.consultation.send') }}</span>
            </button>
        </form>
    </section>
</template>
