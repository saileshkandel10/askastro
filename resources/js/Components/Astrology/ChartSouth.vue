<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

/**
 * South Indian (fixed-sign) chart. Signs always occupy the same cells;
 * planets and the ascendant marker come from the server payload.
 * chart: { ascendant_sign: 0-11, houses: [{ house, sign, planets: [{ key, abbr, retrograde }] }] }
 */
const props = defineProps({
    chart: { type: Object, default: null },
    title: { type: String, default: '' },
});

const { t } = useI18n();

const SIGN_SLUGS = [
    'aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo',
    'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces',
];

// Fixed sign positions as [row, column] in the 4x4 grid:
// Pisces Aries Taurus Gemini / Aquarius .. Cancer / Capricorn .. Leo /
// Sagittarius Scorpio Libra Virgo.
const POSITIONS = {
    11: [0, 0], 0: [0, 1], 1: [0, 2], 2: [0, 3],
    10: [1, 0], 3: [1, 3],
    9: [2, 0], 4: [2, 3],
    8: [3, 0], 7: [3, 1], 6: [3, 2], 5: [3, 3],
};

function planetLabel(planet) {
    return `${planet.abbr || planet.key || ''}${planet.retrograde ? 'ᴿ' : ''}`;
}

const cells = computed(() => {
    const bySign = new Map((props.chart?.houses || []).map((h) => [Number(h.sign), h]));
    return Object.entries(POSITIONS).map(([sign, [row, col]]) => {
        const data = bySign.get(Number(sign)) || {};
        return {
            sign: Number(sign),
            slug: SIGN_SLUGS[Number(sign)],
            row,
            col,
            house: data.house ?? null,
            planets: (data.planets || []).map(planetLabel).filter(Boolean),
            isAscendant: Number(sign) === Number(props.chart?.ascendant_sign),
        };
    });
});
</script>

<template>
    <figure class="w-full">
        <figcaption v-if="title" class="mb-3 text-center font-display text-lg font-semibold text-navy-900">
            {{ title }}
        </figcaption>
        <div
            class="mx-auto grid aspect-square w-full max-w-md grid-cols-4 grid-rows-4 overflow-hidden rounded-card bg-ivory-50 ring-2 ring-navy-800"
            role="img"
            :aria-label="title || t('app.astrology.chart_south')"
        >
            <div
                v-for="cell in cells"
                :key="cell.sign"
                :style="{ gridRowStart: cell.row + 1, gridColumnStart: cell.col + 1 }"
                :class="[
                    'relative flex min-h-0 flex-col p-1.5 ring-1 ring-navy-200 sm:p-2',
                    cell.isAscendant ? 'bg-gold-100' : '',
                ]"
            >
                <span
                    v-if="cell.isAscendant"
                    class="absolute right-0 top-0 bg-gold-500 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-navy-950"
                >
                    {{ t('app.astrology.ascendant_short') }}
                </span>
                <!-- Diagonal ascendant marker, as drawn on traditional charts. -->
                <svg
                    v-if="cell.isAscendant"
                    class="pointer-events-none absolute inset-0 h-full w-full text-gold-600"
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    aria-hidden="true"
                >
                    <line x1="0" y1="100" x2="42" y2="0" stroke="currentColor" stroke-width="1.5" />
                </svg>
                <span class="text-[10px] font-bold uppercase tracking-wide text-gold-700 sm:text-xs">
                    {{ t(`app.astrology.signs.${cell.slug}`) }}
                </span>
                <span class="mt-0.5 flex flex-wrap gap-x-1.5 text-xs font-semibold text-navy-900 sm:text-sm">
                    <span v-for="(planet, index) in cell.planets" :key="index">{{ planet }}</span>
                </span>
            </div>
            <div class="col-span-2 row-span-2 flex flex-col items-center justify-center bg-ivory-100 p-3 text-center ring-1 ring-navy-200" style="grid-row-start: 2; grid-column-start: 2">
                <span class="font-display text-base font-semibold text-royal-800 sm:text-xl">{{ title }}</span>
                <span class="mt-1 text-[10px] font-semibold uppercase tracking-wider text-navy-500 sm:text-xs">
                    {{ t('app.astrology.chart_south') }}
                </span>
            </div>
        </div>
    </figure>
</template>
