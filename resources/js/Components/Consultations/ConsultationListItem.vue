<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { CalendarClock, MessageCircle, Phone, Star, Video } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppBadge from '@/Components/ui/AppBadge.vue';
import ConsultationStateBadge from './ConsultationStateBadge.vue';
import { formatDuration, formatMoney } from '@/composables/consultations';
import { formatDateTime } from '@/composables/forms';

/**
 * One consultation row (presenter listItem shape) for customer/astrologer
 * history. `counterparty` selects which side's name/avatar to show.
 */
const props = defineProps({
    consultation: { type: Object, required: true },
    counterparty: { type: String, default: 'astrologer' }, // astrologer|customer
    href: { type: String, required: true },
});
const { t, locale } = useI18n();

const typeIcon = computed(() => ({ chat: MessageCircle, audio: Phone, video: Video }[props.consultation.type] || MessageCircle));
const name = computed(() =>
    props.counterparty === 'astrologer'
        ? props.consultation.astrologer?.name
        : props.consultation.customer?.name,
);
const avatarUrl = computed(() =>
    props.counterparty === 'astrologer'
        ? props.consultation.astrologer?.avatar_url
        : props.consultation.customer?.avatar_url,
);
const totalPaisa = computed(() =>
    props.counterparty === 'astrologer'
        ? props.consultation.net_paisa
        : props.consultation.gross_paisa,
);
</script>

<template>
    <li class="flex flex-wrap items-center gap-4 px-5 py-4">
        <img
            v-if="avatarUrl"
            :src="avatarUrl"
            :alt="name || ''"
            class="h-12 w-12 shrink-0 rounded-full object-cover ring-1 ring-navy-100"
        />
        <span v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-royal-100 font-display text-lg font-semibold text-royal-800" aria-hidden="true">
            {{ (name || '?').slice(0, 1) }}
        </span>

        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-2 font-semibold text-navy-900">
                {{ name }}
                <ConsultationStateBadge :state="consultation.state" />
                <AppBadge v-if="consultation.mode !== 'instant'" tone="gold">
                    {{ t(`app.consultation.modes.${consultation.mode}`, consultation.mode) }}
                </AppBadge>
            </p>
            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-navy-600">
                <span class="inline-flex items-center gap-1">
                    <component :is="typeIcon" class="h-4 w-4 text-gold-600" aria-hidden="true" />
                    {{ t(`app.consultation.types.${consultation.type}`, consultation.type) }}
                </span>
                <span v-if="consultation.scheduled_at" class="inline-flex items-center gap-1">
                    <CalendarClock class="h-4 w-4 text-gold-600" aria-hidden="true" />
                    {{ t('app.consultation.scheduled_for', { datetime: formatDateTime(consultation.scheduled_at, locale) }) }}
                </span>
                <span v-else>{{ formatDateTime(consultation.created_at, locale) }}</span>
                <span v-if="consultation.billed_seconds">{{ formatDuration(consultation.billed_seconds) }}</span>
                <span v-if="counterparty === 'astrologer' && consultation.review" class="inline-flex items-center gap-1">
                    <Star class="h-4 w-4 fill-gold-500 text-gold-500" aria-hidden="true" />{{ consultation.review.rating }}/5
                </span>
            </p>
        </div>

        <div class="flex items-center gap-4">
            <p v-if="totalPaisa" class="text-right font-bold text-navy-900">
                {{ formatMoney(totalPaisa, consultation.currency, locale) }}
            </p>
            <Link
                :href="href"
                class="inline-flex min-h-11 items-center rounded-control border border-navy-200 bg-white px-4 py-2 text-sm font-semibold text-navy-900 hover:border-gold-500 hover:text-royal-800"
            >
                {{ t('app.consultation.open_workspace') }}
            </Link>
        </div>
    </li>
</template>
