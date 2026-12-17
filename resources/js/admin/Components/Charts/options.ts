import type { EChartsCoreOption } from 'echarts/core';
import type { BreakdownData, ChartData, HeatmapData, SeriesData, ValueFormat } from '../Insights/data';

/** Định dạng số theo cửa hàng (`useFormatValue()`), truyền vào để file này không phụ thuộc trang. */
export type Formatter = (value: number, format: ValueFormat) => string;

/** Màu lấy từ token của `resources/css/admin.css` (đọc lúc chạy). */
export type ChartPalette = {
    primary: string;
    primarySoft: string;
    muted: string;
    grid: string;
    text: string;
    font: string;
    slices: string[];
};

/** Chuỗi chạy test (node) không có CSS: màu mặc định gần với token. */
export const FALLBACK_PALETTE: ChartPalette = {
    primary: '#9c7a3a',
    primarySoft: '#f1e8d4',
    muted: '#a29e94',
    grid: '#e7e5df',
    text: '#57534b',
    font: 'sans-serif',
    slices: ['#9c7a3a', '#3d6a43', '#9a6a14', '#57534b', '#d0b47c', '#9f2a24', '#c6d6bc'],
};

/** Số lượng nhãn trục trở lên thì cho phép kéo/zoom ngang bằng chuột hoặc chạm. */
export const ZOOM_FROM_POINTS = 60;

/** Trục và nhãn: số rút gọn; chú giải (tooltip): số đầy đủ. */
function axisFormat(format: ValueFormat): ValueFormat {
    if (format === 'money' || format === 'money_compact') return 'money_compact';

    return format === 'percent' ? 'percent' : 'compact';
}

function exactFormat(format: ValueFormat): ValueFormat {
    if (format === 'money_compact') return 'money';

    return format === 'compact' ? 'number' : format;
}

function baseText(palette: ChartPalette): Record<string, unknown> {
    return { fontFamily: palette.font, color: palette.text };
}

export function seriesOption(data: SeriesData, format: Formatter, palette: ChartPalette): EChartsCoreOption {
    const line = data.style !== 'bar';
    const many = data.labels.length > 31;
    const series: Array<Record<string, unknown>> = [
        {
            name: data.label,
            type: line ? 'line' : 'bar',
            data: data.values,
            color: palette.primary,
            barMaxWidth: 28,
            smooth: line,
            showSymbol: line && !many,
            symbolSize: 6,
            areaStyle: data.style === 'area' ? { color: palette.primary, opacity: 0.12 } : undefined,
            emphasis: { focus: 'series' },
            z: 2,
        },
        ...data.overlays.map((overlay) => ({
            name: overlay.label,
            type: 'line',
            data: overlay.values,
            color: palette.muted,
            smooth: true,
            showSymbol: false,
            lineStyle: { type: 'dashed', width: 1.5 },
            z: 1,
        })),
    ];

    return {
        textStyle: baseText(palette),
        animationDuration: 300,
        grid: { left: 8, right: 8, top: data.overlays.length ? 32 : 12, bottom: 8, containLabel: true },
        legend: data.overlays.length ? { top: 0, right: 0, icon: 'roundRect', itemWidth: 12, itemHeight: 4, textStyle: { color: palette.text } } : undefined,
        tooltip: { trigger: 'axis', valueFormatter: (value: unknown) => format(Number(value), exactFormat(data.format)) },
        xAxis: {
            type: 'category',
            data: data.labels,
            boundaryGap: !line,
            axisTick: { show: false },
            axisLine: { lineStyle: { color: palette.grid } },
            axisLabel: { color: palette.muted, hideOverlap: true },
        },
        yAxis: {
            type: 'value',
            splitNumber: 4,
            splitLine: { lineStyle: { color: palette.grid, type: 'dashed' } },
            axisLabel: { color: palette.muted, formatter: (value: number) => format(value, axisFormat(data.format)) },
        },
        dataZoom: data.labels.length >= ZOOM_FROM_POINTS ? [{ type: 'inside' }] : undefined,
        series,
    };
}

export function breakdownOption(data: BreakdownData, format: Formatter, palette: ChartPalette): EChartsCoreOption {
    const total = data.values.reduce((sum, value) => sum + value, 0);
    const share = (value: number): string => format(total === 0 ? 0 : Math.round((value / total) * 1000) / 10, 'percent');
    const byLabel = new Map(data.labels.map((label, index) => [label, data.values[index]]));

    return {
        textStyle: baseText(palette),
        animationDuration: 300,
        color: palette.slices,
        tooltip: {
            trigger: 'item',
            formatter: (params: { name: string; value: number }) => `${params.name}: ${format(params.value, exactFormat(data.format))} (${share(params.value)})`,
        },
        legend: {
            orient: 'vertical',
            right: 0,
            top: 'middle',
            icon: 'circle',
            itemWidth: 8,
            itemHeight: 8,
            textStyle: { color: palette.text },
            formatter: (name: string) => `${name}  ${share(byLabel.get(name) ?? 0)}`,
        },
        series: [
            {
                name: data.label,
                type: 'pie',
                radius: ['55%', '80%'],
                center: ['30%', '50%'],
                avoidLabelOverlap: true,
                label: { show: false },
                itemStyle: { borderColor: '#fff', borderWidth: 2 },
                data: data.labels.map((label, index) => ({ name: label, value: data.values[index] })),
            },
        ],
    };
}

export function heatmapOption(data: HeatmapData, format: Formatter, palette: ChartPalette): EChartsCoreOption {
    const cells: Array<[number, number, number]> = [];
    data.values.forEach((row, y) => row.forEach((value, x) => value !== null && cells.push([x, y, value])));
    const max = Math.max(1, ...cells.map((cell) => cell[2]));
    const roomy = data.columns.length <= 12;

    return {
        textStyle: baseText(palette),
        animationDuration: 300,
        grid: { left: 8, right: 8, top: 8, bottom: 8, containLabel: true },
        tooltip: {
            formatter: (params: { value: [number, number, number] }) =>
                `${data.rows[params.value[1]]} · ${data.columns[params.value[0]]}: ${format(params.value[2], exactFormat(data.format))}`,
        },
        xAxis: { type: 'category', data: data.columns, splitArea: { show: false }, axisTick: { show: false }, axisLine: { show: false }, axisLabel: { color: palette.muted, hideOverlap: true } },
        yAxis: { type: 'category', data: data.rows, inverse: true, axisTick: { show: false }, axisLine: { show: false }, axisLabel: { color: palette.muted } },
        visualMap: { show: false, min: 0, max, inRange: { color: [palette.primarySoft, palette.primary] } },
        series: [
            {
                name: data.label,
                type: 'heatmap',
                data: cells,
                label: { show: roomy, color: palette.text, formatter: (params: { value: [number, number, number] }) => format(params.value[2], axisFormat(data.format)) },
                itemStyle: { borderColor: '#fff', borderWidth: 2 },
                emphasis: { itemStyle: { borderColor: palette.text, borderWidth: 1 } },
            },
        ],
    };
}

export function chartOption(data: ChartData, format: Formatter, palette: ChartPalette): EChartsCoreOption {
    if (data.kind === 'breakdown') return breakdownOption(data, format, palette);
    if (data.kind === 'heatmap') return heatmapOption(data, format, palette);

    return seriesOption(data, format, palette);
}

/** Chiều cao mặc định (px) theo loại: lưới nhiệt cao theo số hàng. */
export function chartHeight(data: ChartData): number {
    return data.kind === 'heatmap' ? Math.max(120, data.rows.length * 30 + 32) : data.kind === 'breakdown' ? 200 : 240;
}
