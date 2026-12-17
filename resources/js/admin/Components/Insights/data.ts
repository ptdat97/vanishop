/**
 * Dữ liệu có kiểu do DashboardWidget/ReportProvider trả về (Modules\Extension\Contracts\Data) — chỉ kiểu, không import,
 * để bộ dựng option biểu đồ (`Charts/options.ts`) biên dịch và kiểm thử độc lập.
 */
export type ValueFormat = 'number' | 'money' | 'percent' | 'compact' | 'money_compact' | 'text';

export type MetricData = {
    kind: 'metric';
    label: string;
    value: number;
    format: ValueFormat;
    hint: string | null;
    /** Giá trị kỳ trước để tính % thay đổi; null = không so sánh. */
    previous: number | null;
    /** Giá trị theo thời gian cho sparkline; rỗng = không vẽ. */
    trend: number[];
};
export type SeriesData = {
    kind: 'series';
    label: string;
    labels: string[];
    values: number[];
    format: ValueFormat;
    style: 'bar' | 'line' | 'area';
    overlays: Array<{ label: string; values: number[] }>;
};
export type BreakdownData = {
    kind: 'breakdown';
    label: string;
    labels: string[];
    values: number[];
    format: ValueFormat;
};
export type HeatmapData = {
    kind: 'heatmap';
    label: string;
    columns: string[];
    rows: string[];
    values: Array<Array<number | null>>;
    format: ValueFormat;
};
export type TableData = {
    kind: 'table';
    label: string;
    columns: Array<{ key: string; label: string; format: ValueFormat }>;
    rows: Array<Record<string, string | number | boolean | null>>;
};
export type ChartData = SeriesData | BreakdownData | HeatmapData;
export type InsightData = MetricData | ChartData | TableData;

/** % thay đổi so với kỳ trước (một chữ số thập phân); null = không so được (không có kỳ trước hoặc kỳ trước bằng 0). */
export function changePercent(value: number, previous: number | null): number | null {
    if (previous === null || previous === 0) return null;

    return Math.round(((value - previous) / Math.abs(previous)) * 1000) / 10;
}

/** Biểu đồ có gì để vẽ: còn ít nhất một giá trị khác 0. */
export function hasChartData(data: ChartData): boolean {
    const values = data.kind === 'heatmap' ? data.values.flat() : data.kind === 'series' ? [...data.values, ...data.overlays.flatMap((overlay) => overlay.values)] : data.values;

    return values.some((value) => value !== null && value !== 0);
}
