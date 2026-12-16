import assert from 'node:assert/strict';
import { test } from 'node:test';
// Chạy bằng `npm run test:admin` (tsc biên dịch listFilters.ts ra node_modules/.cache/vani-admin).
import { hasFilters } from '../../../../node_modules/.cache/vani-admin/listFilters.js';

test('phân trang, số dòng, sắp xếp không phải bộ lọc', () => {
    assert.equal(hasFilters(''), false);
    assert.equal(hasFilters('?page=3&per_page=50&sort=total&direction=desc'), false);
});

test('ô tìm, bộ lọc, bộ lọc plugin là bộ lọc; giá trị rỗng thì không', () => {
    assert.equal(hasFilters('?q=dam'), true);
    assert.equal(hasFilters('?status=paid&page=2'), true);
    assert.equal(hasFilters('?ext%5Bvani-x%5D%5Bseg%5D=vip'), true);
    assert.equal(hasFilters('?q='), false);
});

test('khoá giữ nguyên (tab trạng thái) không tính là bộ lọc', () => {
    assert.equal(hasFilters('?stage=to_confirm', ['stage']), false);
    assert.equal(hasFilters('?stage=to_confirm&q=0901', ['stage']), true);
});
