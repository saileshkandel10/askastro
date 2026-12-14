<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

/**
 * North Indian (diamond) chart. Purely presentational: every sign, house and
 * planet comes from the server payload — nothing is calculated here.
 * chart: { ascendant_sign: 0-11, houses: [{ house, sign, planets: [{ key, abbr, retrograde }] }] }
 */
const props = defineProps({
    chart: { type: Object, default: null },
    title: { type: String, default: '' },
});

const { t } = useI18n();

// Fixed house geometry on a 400x400 canvas. House 1 is the top-centre
// diamond; houses then run counter-clockwise (2 = top-left, 4 = left, ...).
const GEOMETRY = {
    1: { points: '200,4 296,100 200,196 104,100', x: 200, y: 100 },
    2: { points: '4,4 196,4 100,100', x: 100, y: 40 },
    3: { points: '4,4 100,100 4,196', x: 40, y: 100 },
    4: { points: '4,200 100,104 196,200 100,296', x: 100, y: 200 },
    5: { points: '4,204 100,300 4,396', x: 40, y: 300 },
    6: { points: '4,396 100,300 196,396', x: 100, y: 360 },
    7: { points: '200,396 104,300 200,204 296,300', x: 200, y: 300 },
    8: { points: '204,396 300,300 396,396', x: 300, y: 360 },
    9: { points: '396,396 300,300 396,204', x: 360, y: 300 },
    10: { points: '396,200 300,296 204,200 300,104', x: 300, y: 200 },
    11: { points: '396,196 300,100 396,4', x: 360, y: 100 },
    12: { points: '396,4 300,100 204,4', x: 300, y: 40 },
};

function planetLabel(planet) {
    return `${planet.abbr || planet.key || ''}${planet.retrograde ? 'ᴿ' : ''}`;
}

// Chunk planet abbreviations into short lines so crowded houses stay legible.
function planetLines(planets) {
    const labels = (planets || []).map(planetLabel).filter(Boolean);
    const lines = [];
    for (let i = 0; i < labels.length; i += 3) {
        lines.push(labels.slice(i, i + 3).join(' '));
    }
    return lines;
}

const cells = computed(() => {
    const byHouse = new Map((props.chart?.houses || []).map((h) => [Number(h.house), h]));
    return Object.entries(GEOMETRY).map(([house, geo]) => {
        const data = byHouse.get(Number(house)) || {};
        const lines = planetLines(data.planets);
        return {
            house: Number(house),
            ...geo,
            signNumber: data.sign === null || data.sign === undefined ? '' : Number(data.sign) + 1,
            lines,
            // Vertically centre the sign number + planet lines in the cell.
            startY: geo.y - ((lines.length + 1) * 17) / 2 + 12,
            isAscendant: data.sign !== null && data.sign !== undefined
                && Number(data.sign) === Number(props.chart?.ascendant_sign),
        };
    });
});
</script>

<template>
    <figure class="w-full">
        <figcaption v-if="title" class="mb-3 text-center font-display text-lg font-semibold text-navy-900">
            {{ title }}
        </figcaption>
        <svg
            viewBox="0 0 400 400"
            class="mx-auto aspect-square w-full max-w-md"
            role="img"
            :aria-label="title || t('app.astrology.chart_north')"
        >
            <rect x="2" y="2" width="396" height="396" class="fill-ivory-50 stroke-navy-800" stroke-width="2" />
            <!-- Inner diamond + diagonals: the classic North Indian frame. -->
            <g class="stroke-navy-300" stroke-width="1.25" fill="none">
                <polygon points="200,4 396,200 200,396 4,200" />
                <line x1="4" y1="4" x2="396" y2="396" />
                <line x1="396" y1="4" x2="4" y2="396" />
            </g>
            <g v-for="cell in cells" :key="cell.house">
                <polygon
                    v-if="cell.isAscendant"
                    :points="cell.points"
                    class="fill-gold-100 stroke-gold-500"
                    stroke-width="2"
                />
                <text
                    :x="cell.x"
                    :y="cell.startY"
                    text-anchor="middle"
                    class="fill-gold-700 text-[13px] font-bold"
                >
                    {{ cell.signNumber }}
                </text>
                <text
                    v-for="(line, index) in cell.lines"
                    :key="index"
                    :x="cell.x"
                    :y="cell.startY + (index + 1) * 17"
                    text-anchor="middle"
                    class="fill-navy-900 text-[14px] font-semibold"
                >
                    {{ line }}
                </text>
            </g>
        </svg>
    </figure>
</template>
