<script setup>
import { computed, nextTick, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    Bot, CircleAlert, Crown, History, LoaderCircle, MessageSquarePlus,
    Send, Sparkles, ThumbsDown, ThumbsUp, Trash2, UserRound, Wallet,
} from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import { inputClass } from '@/composables/forms';
import { apiFetch, formatMoney, xsrfToken } from '@/composables/consultations';

const props = defineProps({
    available: { type: Boolean, default: false },
    canUse: { type: Boolean, default: false },
    isGuest: { type: Boolean, default: true },
    topics: { type: Array, default: () => [] },
    languages: { type: Array, default: () => ['en', 'ne', 'hi'] },
    profiles: { type: Array, default: () => [] },
    conversations: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    usage: { type: Object, default: null },
    walletUrl: { type: String, default: '/wallet' },
    birthProfilesUrl: { type: String, default: '/birth-profiles' },
});

const { t, locale } = useI18n();

const topic = ref('general');
const language = ref(['en', 'ne', 'hi'].includes(locale.value) ? locale.value : 'en');
const profileId = ref(props.profiles.find((p) => p.is_primary)?.id ?? props.profiles[0]?.id ?? '');
const secondProfileId = ref('');
const conversations = ref([...props.conversations]);
const activeConversation = ref(null);
const messages = ref([]);
const draft = ref('');
const sending = ref(false);
const streamingText = ref('');
const error = ref('');
const usage = ref(props.usage);
const subscribingPlanId = ref(null);
const chatBox = ref(null);

const chatDisabled = computed(() => !props.available || !props.canUse || sending.value);
const suggested = computed(() => [1, 2, 3].map((n) => t(`app.ai.suggested.${topic.value}.q${n}`)));
const needsSecondProfile = computed(() => topic.value === 'marriage_compatibility');

function money(paisa) {
    return formatMoney(paisa, 'NPR', locale.value);
}

async function scrollToBottom() {
    await nextTick();
    if (chatBox.value) chatBox.value.scrollTop = chatBox.value.scrollHeight;
}

function newChat() {
    activeConversation.value = null;
    messages.value = [];
    error.value = '';
}

async function ensureConversation() {
    if (activeConversation.value) return activeConversation.value;
    const conversation = await apiFetch('/ai-astro/conversations', {
        method: 'POST',
        body: {
            topic: topic.value,
            language: language.value,
            birth_profile_id: profileId.value || null,
            second_birth_profile_id: needsSecondProfile.value ? (secondProfileId.value || null) : null,
        },
    });
    activeConversation.value = conversation;
    conversations.value = [conversation, ...conversations.value];
    return conversation;
}

async function openConversation(conversation) {
    error.value = '';
    try {
        const full = await apiFetch(`/ai-astro/conversations/${conversation.uuid}`);
        activeConversation.value = full;
        messages.value = full.messages || [];
        topic.value = full.topic;
        language.value = full.language;
        profileId.value = full.birth_profile_id ?? '';
        secondProfileId.value = full.second_birth_profile_id ?? '';
        await scrollToBottom();
    } catch (e) {
        error.value = e.message || t('app.ai.error_generic');
    }
}

async function deleteConversation(conversation) {
    try {
        await apiFetch(`/ai-astro/conversations/${conversation.uuid}`, { method: 'DELETE' });
        conversations.value = conversations.value.filter((c) => c.uuid !== conversation.uuid);
        if (activeConversation.value?.uuid === conversation.uuid) newChat();
    } catch (e) {
        error.value = e.message || t('app.ai.error_generic');
    }
}

async function send(text) {
    const content = (text ?? draft.value).trim();
    if (!content || chatDisabled.value) return;
    if (needsSecondProfile.value && !activeConversation.value && (!profileId.value || !secondProfileId.value)) {
        error.value = t('app.ai.select_two_profiles');
        return;
    }
    error.value = '';
    sending.value = true;
    streamingText.value = '';
    draft.value = '';
    const optimistic = { id: `tmp-${Date.now()}`, role: 'user', content, status: 'pending' };
    messages.value = [...messages.value, optimistic];
    await scrollToBottom();

    try {
        const conversation = await ensureConversation();
        const response = await fetch(`/ai-astro/conversations/${conversation.uuid}/stream`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'text/event-stream',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ content, client_uuid: crypto.randomUUID() }),
        });

        if (!response.ok || !response.body) {
            let payload = null;
            try { payload = await response.json(); } catch { /* non-JSON */ }
            throw new Error(payload?.error?.message || t('app.ai.error_generic'));
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        let final = null;
        for (;;) {
            const { done, value } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });
            const lines = buffer.split('\n');
            buffer = lines.pop() ?? '';
            for (const line of lines) {
                if (!line.startsWith('data:')) continue;
                const payload = JSON.parse(line.slice(5).trim());
                if (payload.delta) {
                    streamingText.value += payload.delta;
                    await scrollToBottom();
                } else if (payload.done) {
                    final = payload;
                } else if (payload.error) {
                    throw new Error(payload.error.message || t('app.ai.error_generic'));
                }
            }
        }
        if (!final) throw new Error(t('app.ai.error_generic'));

        messages.value = [
            ...messages.value.filter((m) => m.id !== optimistic.id),
            final.user_message,
            final.assistant_message,
        ];
        usage.value = final.usage;
        const idx = conversations.value.findIndex((c) => c.uuid === conversation.uuid);
        if (idx >= 0 && !conversations.value[idx].title) {
            conversations.value[idx] = { ...conversations.value[idx], title: content.slice(0, 80) };
        }
    } catch (e) {
        messages.value = messages.value.filter((m) => m.id !== optimistic.id);
        draft.value = content;
        error.value = e.message || t('app.ai.error_generic');
        // Refresh server usage/pricing state after a blocked/failed send.
        try {
            const fresh = await apiFetch('/ai-astro/usage');
            usage.value = fresh.usage;
        } catch { /* keep previous state */ }
    } finally {
        sending.value = false;
        streamingText.value = '';
        await scrollToBottom();
    }
}

async function feedback(message, value) {
    try {
        const updated = await apiFetch(`/ai-astro/messages/${message.id}/feedback`, {
            method: 'POST',
            body: { feedback: value },
        });
        messages.value = messages.value.map((m) => (m.id === message.id ? updated : m));
    } catch (e) {
        error.value = e.message || t('app.ai.error_generic');
    }
}

async function subscribe(plan) {
    subscribingPlanId.value = plan.id;
    error.value = '';
    try {
        const result = await apiFetch('/ai-astro/subscribe', {
            method: 'POST',
            body: { plan_id: plan.id, client_uuid: crypto.randomUUID() },
        });
        usage.value = result.usage;
    } catch (e) {
        error.value = e.message || t('app.ai.error_generic');
    } finally {
        subscribingPlanId.value = null;
    }
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.ai.title')" />

        <!-- Premium hero -->
        <section class="astro-hero text-white">
            <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
                <p class="flex items-center gap-2 text-sm font-semibold uppercase tracking-widest text-gold-300">
                    <Sparkles class="h-4 w-4" aria-hidden="true" />{{ t('app.ai.title') }}
                </p>
                <h1 class="mt-3 max-w-3xl font-display text-4xl font-semibold sm:text-5xl">{{ t('app.ai.hero_title') }}</h1>
                <p class="mt-4 max-w-2xl text-navy-100">{{ t('app.ai.hero_body') }}</p>
                <p class="mt-4 max-w-2xl text-xs text-navy-200">{{ t('app.ai.disclaimer') }}</p>
            </div>
        </section>

        <div class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6">
            <!-- Honest unavailable / guest / permission states -->
            <div v-if="!available" class="mb-6 flex items-start gap-3 rounded-card bg-warning-50 p-4 ring-1 ring-warning-600/20" role="alert">
                <CircleAlert class="mt-0.5 h-5 w-5 shrink-0 text-warning-700" aria-hidden="true" />
                <div>
                    <h2 class="font-semibold text-warning-700">{{ t('app.ai.unavailable_title') }}</h2>
                    <p class="mt-1 text-sm text-navy-800">{{ t('app.ai.unavailable_body') }}</p>
                </div>
            </div>
            <div v-else-if="isGuest" class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-card bg-royal-800 p-4 text-white">
                <p class="font-medium">{{ t('app.ai.login_to_chat') }}</p>
                <AppButton href="/login" variant="primary">{{ t('app.nav.login') }}</AppButton>
            </div>
            <div v-else-if="!canUse" class="mb-6 rounded-card bg-warning-50 p-4 ring-1 ring-warning-600/20" role="alert">
                <p class="text-sm text-navy-800">{{ t('app.ai.no_permission') }}</p>
            </div>

            <div class="grid gap-6 lg:grid-cols-[280px_1fr]">
                <!-- History -->
                <aside class="order-2 lg:order-1">
                    <AppCard>
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 font-display text-lg font-semibold text-navy-900">
                                <History class="h-5 w-5 text-gold-600" aria-hidden="true" />{{ t('app.ai.history') }}
                            </h2>
                            <AppButton size="sm" variant="outline" :disabled="!canUse" @click="newChat">
                                <MessageSquarePlus class="h-4 w-4" aria-hidden="true" />{{ t('app.ai.new_chat') }}
                            </AppButton>
                        </div>
                        <p v-if="!conversations.length" class="mt-3 text-sm text-navy-500">{{ t('app.ai.no_history') }}</p>
                        <ul v-else class="mt-3 space-y-1">
                            <li v-for="conversation in conversations" :key="conversation.uuid" class="group flex items-center gap-1">
                                <button
                                    type="button"
                                    class="min-w-0 flex-1 truncate rounded-control px-3 py-2 text-left text-sm hover:bg-ivory-200"
                                    :class="activeConversation?.uuid === conversation.uuid ? 'bg-ivory-200 font-semibold text-navy-900' : 'text-navy-700'"
                                    @click="openConversation(conversation)"
                                >
                                    {{ conversation.title || t(`app.ai.topics.${conversation.topic}`) }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-control p-2 text-navy-400 hover:bg-danger-50 hover:text-danger-700"
                                    :aria-label="t('app.ai.delete_chat')"
                                    @click="deleteConversation(conversation)"
                                >
                                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </li>
                        </ul>
                    </AppCard>

                    <!-- Usage / pricing state (server-provided) -->
                    <AppCard v-if="usage" class="mt-6">
                        <h2 class="flex items-center gap-2 font-display text-lg font-semibold text-navy-900">
                            <Wallet class="h-5 w-5 text-gold-600" aria-hidden="true" />{{ t('app.ai.usage_title') }}
                        </h2>
                        <dl class="mt-3 space-y-2 text-sm text-navy-800">
                            <div class="flex justify-between gap-2">
                                <dt>{{ t('app.ai.free_remaining_label') }}</dt>
                                <dd class="font-semibold">{{ usage.free_remaining_today }} / {{ usage.free_daily_allowance }}</dd>
                            </div>
                            <div v-if="usage.subscription" class="flex justify-between gap-2">
                                <dt>{{ usage.subscription.plan?.name }}</dt>
                                <dd class="font-semibold">{{ t('app.ai.subscribed_until', { date: new Date(usage.subscription.ends_at).toLocaleDateString(locale) }) }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt>{{ t('app.ai.price_per_message_label') }}</dt>
                                <dd class="font-semibold">{{ money(usage.price_per_message_paisa) }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt>{{ t('app.ai.wallet_balance_label') }}</dt>
                                <dd class="font-semibold">{{ money(usage.wallet_available_paisa + usage.wallet_promo_paisa) }}</dd>
                            </div>
                        </dl>
                        <AppButton :href="walletUrl" variant="secondary" size="sm" class="mt-4" block>
                            <Wallet class="h-4 w-4" aria-hidden="true" />{{ t('app.ai.recharge') }}
                        </AppButton>
                    </AppCard>
                </aside>

                <!-- Chat -->
                <section class="order-1 lg:order-2">
                    <AppCard>
                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <FormField id="ai-profile" :label="t('app.ai.select_profile')">
                                <select id="ai-profile" v-model="profileId" :class="inputClass" :disabled="!!activeConversation">
                                    <option value="">{{ t('app.ai.no_profile') }}</option>
                                    <option v-for="profile in profiles" :key="profile.id" :value="profile.id">{{ profile.name }}</option>
                                </select>
                            </FormField>
                            <FormField v-if="needsSecondProfile" id="ai-second-profile" :label="t('app.ai.select_second_profile')">
                                <select id="ai-second-profile" v-model="secondProfileId" :class="inputClass" :disabled="!!activeConversation">
                                    <option value="">{{ t('app.ai.no_profile') }}</option>
                                    <option v-for="profile in profiles" :key="profile.id" :value="profile.id">{{ profile.name }}</option>
                                </select>
                            </FormField>
                            <FormField id="ai-topic" :label="t('app.ai.topic')">
                                <select id="ai-topic" v-model="topic" :class="inputClass" :disabled="!!activeConversation">
                                    <option v-for="item in topics" :key="item" :value="item">{{ t(`app.ai.topics.${item}`) }}</option>
                                </select>
                            </FormField>
                            <FormField id="ai-language" :label="t('app.ai.language')">
                                <select id="ai-language" v-model="language" :class="inputClass" :disabled="!!activeConversation">
                                    <option v-for="item in languages" :key="item" :value="item">{{ t(`app.ai.language_${item}`) }}</option>
                                </select>
                            </FormField>
                        </div>
                        <p v-if="canUse && !profiles.length" class="mt-3 text-sm text-navy-600">
                            {{ t('app.ai.no_profiles_hint') }}
                            <Link :href="birthProfilesUrl" class="font-semibold text-royal-800 underline">{{ t('app.ai.create_profile') }}</Link>
                        </p>

                        <div v-if="!messages.length && !streamingText" class="mt-5 flex flex-wrap gap-2">
                            <button
                                v-for="(question, index) in suggested"
                                :key="index"
                                type="button"
                                class="rounded-full border border-navy-200 bg-white px-3.5 py-2 text-sm text-navy-800 hover:border-gold-500 disabled:opacity-50"
                                :disabled="chatDisabled"
                                @click="send(question)"
                            >
                                {{ question }}
                            </button>
                        </div>

                        <div ref="chatBox" class="mt-5 max-h-[32rem] space-y-4 overflow-y-auto pr-1" aria-live="polite">
                            <div v-for="message in messages" :key="message.id" class="flex gap-3" :class="message.role === 'user' ? 'flex-row-reverse' : ''">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full" :class="message.role === 'user' ? 'bg-royal-800 text-white' : 'bg-gold-500 text-navy-950'">
                                    <UserRound v-if="message.role === 'user'" class="h-5 w-5" aria-hidden="true" />
                                    <Bot v-else class="h-5 w-5" aria-hidden="true" />
                                </span>
                                <div class="max-w-[85%] rounded-card px-4 py-3" :class="message.role === 'user' ? 'bg-royal-800 text-white' : 'bg-ivory-200 text-navy-900'">
                                    <p class="whitespace-pre-wrap text-sm leading-relaxed">{{ message.content }}</p>
                                    <div v-if="message.role === 'assistant'" class="mt-2 flex items-center gap-2">
                                        <AppBadge v-if="message.charge_source" tone="neutral">{{ t(`app.ai.charge_${message.charge_source}`) }}</AppBadge>
                                        <button type="button" class="rounded-control p-1.5 hover:bg-white/60" :class="message.feedback === 'up' ? 'text-success-700' : 'text-navy-500'" :aria-label="t('app.ai.helpful')" @click="feedback(message, 'up')">
                                            <ThumbsUp class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                        <button type="button" class="rounded-control p-1.5 hover:bg-white/60" :class="message.feedback === 'down' ? 'text-danger-700' : 'text-navy-500'" :aria-label="t('app.ai.not_helpful')" @click="feedback(message, 'down')">
                                            <ThumbsDown class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div v-if="sending" class="flex gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gold-500 text-navy-950">
                                    <Bot class="h-5 w-5" aria-hidden="true" />
                                </span>
                                <div class="max-w-[85%] rounded-card bg-ivory-200 px-4 py-3 text-navy-900">
                                    <p v-if="streamingText" class="whitespace-pre-wrap text-sm leading-relaxed">{{ streamingText }}</p>
                                    <p v-else class="flex items-center gap-2 text-sm text-navy-600">
                                        <LoaderCircle class="h-4 w-4 animate-spin" aria-hidden="true" />{{ t('app.ai.thinking') }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <p v-if="error" class="mt-4 rounded-control bg-danger-50 px-4 py-3 text-sm text-danger-700 ring-1 ring-danger-600/20" role="alert">{{ error }}</p>

                        <form class="mt-5 flex items-end gap-2" @submit.prevent="send()">
                            <label class="sr-only" for="ai-message">{{ t('app.ai.placeholder') }}</label>
                            <textarea
                                id="ai-message"
                                v-model="draft"
                                rows="2"
                                :maxlength="usage?.max_message_chars || 2000"
                                :placeholder="t('app.ai.placeholder')"
                                :class="inputClass"
                                :disabled="chatDisabled"
                                @keydown.enter.exact.prevent="send()"
                            />
                            <AppButton type="submit" :disabled="chatDisabled || !draft.trim()" :loading="sending">
                                <Send class="h-4 w-4" aria-hidden="true" />{{ t('app.ai.send') }}
                            </AppButton>
                        </form>
                        <p class="mt-3 text-xs text-navy-500">{{ t('app.ai.disclaimer') }}</p>
                    </AppCard>

                    <!-- Plans -->
                    <section v-if="plans.length" class="mt-6">
                        <h2 class="flex items-center gap-2 font-display text-2xl font-semibold text-navy-900">
                            <Crown class="h-6 w-6 text-gold-600" aria-hidden="true" />{{ t('app.ai.plans_title') }}
                        </h2>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <AppCard v-for="plan in plans" :key="plan.id" :class="plan.premium ? 'ring-2 ring-gold-500' : ''">
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="font-display text-xl font-semibold text-navy-900">{{ plan.name }}</h3>
                                    <AppBadge v-if="plan.premium" tone="gold">{{ t('app.ai.premium') }}</AppBadge>
                                </div>
                                <p v-if="plan.description" class="mt-1 text-sm text-navy-600">{{ plan.description }}</p>
                                <p class="mt-3 text-2xl font-bold text-navy-900">{{ money(plan.price_paisa) }}</p>
                                <ul class="mt-2 space-y-1 text-sm text-navy-700">
                                    <li>{{ t('app.ai.plan_days', { days: plan.duration_days }) }}</li>
                                    <li v-if="plan.daily_allowance">{{ t('app.ai.plan_daily_allowance', { count: plan.daily_allowance }) }}</li>
                                    <li v-if="plan.total_allowance">{{ t('app.ai.plan_total_allowance', { count: plan.total_allowance }) }}</li>
                                </ul>
                                <AppButton
                                    class="mt-4"
                                    block
                                    :disabled="!canUse || !available"
                                    :loading="subscribingPlanId === plan.id"
                                    @click="subscribe(plan)"
                                >
                                    {{ t('app.ai.subscribe') }}
                                </AppButton>
                            </AppCard>
                        </div>
                    </section>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
