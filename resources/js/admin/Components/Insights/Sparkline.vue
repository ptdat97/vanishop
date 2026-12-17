<script setup lang="ts">
/**
 * Đường xu hướng nhỏ dưới ô KPI (SVG thuần, không cần thư viện biểu đồ). Màu theo `currentColor`.
 */
import { computed } from 'vue';

const props = defineProps<{ values: number[] }>();

const WIDTH = 100;
const HEIGHT = 24;

const points = computed(() => {
    const min = Math.min(...props.values);
    const range = Math.max(...props.values) - min || 1;
    const step = WIDTH / Math.max(1, props.values.length - 1);

    return props.values.map((value, index) => [index * step, HEIGHT - 2 - ((value - min) / range) * (HEIGHT - 4)] as const);
});
const line = computed(() => points.value.map(([x, y]) => `${x.toFixed(2)},${y.toFixed(2)}`).join(' '));
const area = computed(() => `M0,${HEIGHT} L${line.value.replaceAll(' ', ' L')} L${WIDTH},${HEIGHT} Z`);
</script>

<template>
    <svg :viewBox="`0 0 ${WIDTH} ${HEIGHT}`" preserveAspectRatio="none" aria-hidden="true" focusable="false">
        <path :d="area" fill="currentColor" opacity="0.1" />
        <polyline :points="line" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
    </svg>
</template>
