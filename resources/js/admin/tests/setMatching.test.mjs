import assert from 'node:assert/strict';
import { test } from 'node:test';
// Chạy bằng `npm run test:admin` (tsc biên dịch helper thuần ra node_modules/.cache/vani-admin).
import { fillPicks, suggestVariant } from '../../../../node_modules/.cache/vani-admin/setMatching.js';

const SIZE = 1, COLOR = 2, WAIST = 3;
const [S, M, RED, BLUE] = [10, 11, 20, 21];
const variant = (id, options, active = true) => ({ id, sku: `SKU-${id}`, label: '', active, options });
const rows = [variant(1, { [SIZE]: S }), variant(2, { [SIZE]: M })];

test('khớp theo cỡ chung; bỏ SKU ngừng bán; món một SKU đi với mọi cỡ', () => {
    const top = [variant(31, { [SIZE]: S }), variant(32, { [SIZE]: M }, false), variant(33, { [SIZE]: M })];
    assert.deepEqual(fillPicks(rows, top, {}), { 1: 31, 2: 33 });
    assert.deepEqual(fillPicks(rows, [variant(41, {})], {}), { 1: 41, 2: 41 });
    assert.equal(suggestVariant(rows[1], [top[0]]), null);
});

test('món có thêm màu: không đoán, chọn một dòng rồi điền dòng còn lại cùng màu, giữ dòng đã chọn', () => {
    const top = [variant(51, { [SIZE]: S, [COLOR]: RED }), variant(52, { [SIZE]: S, [COLOR]: BLUE }), variant(53, { [SIZE]: M, [COLOR]: RED }), variant(54, { [SIZE]: M, [COLOR]: BLUE })];
    assert.deepEqual(fillPicks(rows, top, {}), { 1: null, 2: null });
    assert.deepEqual(fillPicks(rows, top, { 1: 52 }, top[1]), { 1: 52, 2: 54 });
    assert.deepEqual(fillPicks(rows, top, { 1: 52, 2: 53 }, top[1]), { 1: 52, 2: 53 });
});

test('không có tuỳ chọn chung (set cỡ M, quần cỡ 29): để trống, không chép cùng một cỡ cho mọi dòng', () => {
    const jeans = [variant(61, { [WAIST]: 28 }), variant(62, { [WAIST]: 29 })];
    assert.deepEqual(fillPicks(rows, jeans, { 1: 61 }, jeans[0]), { 1: 61, 2: null });
});
