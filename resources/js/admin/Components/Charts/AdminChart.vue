<script setup lang="ts">
/**
 * Biểu đồ của Admin trên ECharts (ADR-058): chỉ thư mục `Components/Charts` được import `echarts`/`vue-echarts`
 * (AdminUiTest). Trang dùng qua `InsightView` (dữ liệu có kiểu); component này nạp lười qua `Charts/index.ts`, nên
 * ECharts không nằm trong JS mọi trang Admin phải tải.
 */
import { useFormatValue } from '@admin/Components/Insights/types';
import type { ChartData } from '@admin/Components/Insights/data';
import { BarChart, HeatmapChart, LineChart, PieChart } from 'echarts/charts';
import { DataZoomInsideComponent, GridComponent, LegendComponent, TooltipComponent, VisualMapComponent } from 'echarts/components';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { computed } from 'vue';
import VChart from 'vue-echarts';
import { type ChartPalette, FALLBACK_PALETTE, chartHeight, chartOption } from './options';

use([BarChart, LineChart, PieChart, HeatmapChart, GridComponent, TooltipComponent, LegendComponent, VisualMapComponent, DataZoomInsideComponent, CanvasRenderer]);

const props = defineProps<{ data: ChartData; height?: number }>();
const formatValue = useFormatValue();

function palette(): ChartPalette {
    if (typeof document === 'undefined') return FALLBACK_PALETTE;
    const style = getComputedStyle(document.documentElement);
    const token = (name: string, fallback: string): string => style.getPropertyValue(name).trim() || fallback;
    const fallback = FALLBACK_PALETTE;

    return {
        primary: token('--color-indigo-500', fallback.primary),
        primarySoft: token('--color-indigo-100', fallback.primarySoft),
        muted: token('--color-slate-400', fallback.muted),
        grid: token('--color-slate-200', fallback.grid),
        text: token('--color-slate-600', fallback.text),
        font: token('--font-sans', fallback.font),
        slices: [
            token('--color-indigo-500', fallback.slices[0]),
            token('--color-emerald-600', fallback.slices[1]),
            token('--color-amber-600', fallback.slices[2]),
            token('--color-slate-600', fallback.slices[3]),
            token('--color-indigo-300', fallback.slices[4]),
            token('--color-red-600', fallback.slices[5]),
            token('--color-emerald-200', fallback.slices[6]),
        ],
    };
}

const colors = palette();
const option = computed(() => chartOption(props.data, (value, format) => formatValue(value, format), colors));
</script>

<template>
    <div :style="{ height: `${height ?? chartHeight(data)}px` }" role="img" :aria-label="data.label">
        <VChart :option="option" autoresize />
    </div>
</template>
