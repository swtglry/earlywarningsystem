<script setup>
import { computed } from 'vue';

// Grafik garis SVG sederhana (tanpa library). points: [{ label, value }]
const props = defineProps({
    points: { type: Array, default: () => [] },
    unit: { type: String, default: '' },
    color: { type: String, default: '#4f46e5' },
    yMax: { type: Number, default: null },
    height: { type: Number, default: 180 },
    width: { type: Number, default: 640 },
});

const PAD = { l: 42, r: 22, t: 12, b: 26 };

const maxY = computed(() => {
    const m = props.yMax ?? Math.max(1, ...props.points.map((p) => p.value));
    return m <= 0 ? 1 : m;
});

const xy = computed(() =>
    props.points.map((p, i) => {
        const n = Math.max(1, props.points.length - 1);
        const x = PAD.l + (props.points.length === 1 ? (props.width - PAD.l - PAD.r) / 2 : (i / n) * (props.width - PAD.l - PAD.r));
        const y = PAD.t + (1 - p.value / maxY.value) * (props.height - PAD.t - PAD.b);
        return { x, y, ...p };
    }),
);

const path = computed(() => xy.value.map((p, i) => `${i ? 'L' : 'M'}${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));
const ticks = computed(() => [0, 0.5, 1].map((f) => ({ v: Math.round(maxY.value * f * 10) / 10, y: PAD.t + (1 - f) * (props.height - PAD.t - PAD.b) })));
const labelEvery = computed(() => Math.max(1, Math.ceil(props.points.length / 6)));
</script>

<template>
    <svg :viewBox="`0 0 ${width} ${height}`" class="w-full" role="img">
        <g v-for="t in ticks" :key="t.v">
            <line :x1="PAD.l" :x2="props.width - PAD.r" :y1="t.y" :y2="t.y" stroke="#e5e7eb" />
            <text :x="PAD.l - 6" :y="t.y + 4" text-anchor="end" font-size="12" fill="#6b7280">{{ t.v }}{{ unit }}</text>
        </g>
        <path v-if="xy.length > 1" :d="path" fill="none" :stroke="color" stroke-width="2" />
        <g v-for="(p, i) in xy" :key="i">
            <circle :cx="p.x" :cy="p.y" r="3" :fill="color"><title>{{ p.label }}: {{ p.value }}{{ unit }}</title></circle>
            <text
                v-if="i % labelEvery === 0"
                :x="p.x"
                :y="height - 8"
                text-anchor="middle"
                font-size="12"
                fill="#6b7280"
            >
                {{ p.label }}
            </text>
        </g>
    </svg>
</template>
