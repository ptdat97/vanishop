import assert from 'node:assert/strict';
import { test } from 'node:test';
// Chạy bằng `npm run test:admin` (tsc biên dịch Charts/options.ts, Insights/data.ts ra node_modules/.cache/vani-admin).
import { FALLBACK_PALETTE, ZOOM_FROM_POINTS, chartHeight, chartOption } from '../../../../node_modules/.cache/vani-admin/Components/Charts/options.js';
import { changePercent, hasChartData } from '../../../../node_modules/.cache/vani-admin/Components/Insights/data.js';

const format = (value, kind) => `${kind}:${value}`;
const series = (overrides = {}) => ({ kind: 'series', label: 'Doanh thu', labels: ['01/10', '02/10'], values: [100, 250], format: 'money_compact', style: 'area', overlays: [], ...overrides });

test('% thay đổi so với kỳ trước; kỳ trước 0 hoặc không có thì không so', () => {
    assert.equal(changePercent(120, 100), 20);
    assert.equal(changePercent(50, 200), -75);
    assert.equal(changePercent(1, 3), -66.7);
    assert.equal(changePercent(10, 0), null);
    assert.equal(changePercent(10, null), null);
});

test('biểu đồ trống khi mọi giá trị bằng 0 hoặc không có', () => {
    assert.equal(hasChartData(series({ values: [0, 0] })), false);
    assert.equal(hasChartData(series({ values: [0, 0], overlays: [{ label: 'Kỳ trước', values: [0, 5] }] })), true);
    assert.equal(hasChartData({ kind: 'heatmap', label: '', columns: ['a'], rows: ['T2'], values: [[null]], format: 'number' }), false);
    assert.equal(hasChartData({ kind: 'breakdown', label: '', labels: [], values: [], format: 'money' }), false);
});

test('chuỗi vùng: chuỗi phụ nét đứt + chú giải; trục rút gọn, chú giải số đủ; nhiều điểm thì cho zoom', () => {
    const option = chartOption(series({ overlays: [{ label: 'Kỳ trước', values: [80, 90] }] }), format, FALLBACK_PALETTE);
    assert.equal(option.series[0].type, 'line');
    assert.ok(option.series[0].areaStyle);
    assert.equal(option.series[1].lineStyle.type, 'dashed');
    assert.ok(option.legend);
    assert.equal(option.yAxis.axisLabel.formatter(1500), 'money_compact:1500');
    assert.equal(option.tooltip.valueFormatter(1500), 'money:1500');
    assert.equal(option.dataZoom, undefined);

    const labels = Array.from({ length: ZOOM_FROM_POINTS }, (_, i) => String(i));
    const long = chartOption(series({ style: 'bar', labels, values: labels.map(() => 1) }), format, FALLBACK_PALETTE);
    assert.equal(long.series[0].type, 'bar');
    assert.equal(long.legend, undefined);
    assert.deepEqual(long.dataZoom, [{ type: 'inside' }]);
});

test('biểu đồ vòng: chú giải kèm tỷ trọng', () => {
    const option = chartOption({ kind: 'breakdown', label: 'TT', labels: ['COD', 'CK'], values: [75, 25], format: 'money' }, format, FALLBACK_PALETTE);
    assert.equal(option.series[0].type, 'pie');
    assert.deepEqual(option.series[0].data, [{ name: 'COD', value: 75 }, { name: 'CK', value: 25 }]);
    assert.equal(option.legend.formatter('COD'), 'COD  percent:75');
});

test('lưới nhiệt: bỏ ô trống, thang màu theo giá trị lớn nhất, cao theo số hàng', () => {
    const data = { kind: 'heatmap', label: 'Thứ', columns: ['21/09', '28/09'], rows: ['T2', 'T3'], values: [[null, 10], [40, 0]], format: 'money_compact' };
    const option = chartOption(data, format, FALLBACK_PALETTE);
    assert.deepEqual(option.series[0].data, [[1, 0, 10], [0, 1, 40], [1, 1, 0]]);
    assert.equal(option.visualMap.max, 40);
    assert.equal(option.tooltip.formatter({ value: [0, 1, 40] }), 'T3 · 21/09: money:40');
    assert.equal(chartHeight(data), 120);
});
