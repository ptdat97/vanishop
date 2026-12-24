import assert from 'node:assert/strict';
import { test } from 'node:test';
// Chạy bằng `npm run test:admin` (tsc biên dịch listFilters.ts ra node_modules/.cache/vani-admin).
import { extensionChips, filterChips, hasFilters, restoreListUrl, savedQuery } from '../../../../node_modules/.cache/vani-admin/listFilters.js';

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

test('chip bộ lọc: bỏ giá trị rỗng, đổi mã sang nhãn', () => {
    assert.deepEqual(
        filterChips([
            { key: 'q', label: 'Tìm', value: 'đầm' },
            { key: 'status', label: 'Trạng thái', value: 'paid', options: { paid: 'Đã thanh toán' } },
            { key: 'group', label: 'Nhóm', value: 2, options: [{ value: 2, label: 'VIP' }] },
            { key: 'tag', label: 'Tag', value: '' },
            { key: 'brand', label: 'Thương hiệu', value: null },
        ]),
        [
            { key: 'q', label: 'Tìm', value: 'đầm' },
            { key: 'status', label: 'Trạng thái', value: 'Đã thanh toán' },
            { key: 'group', label: 'Nhóm', value: 'VIP' },
        ],
    );
    assert.deepEqual(extensionChips([{ key: 'vani-x:seg', label: 'Phân khúc', options: { vip: 'VIP' } }], { 'vani-x:seg': 'vip' }), [{ key: 'ext.vani-x:seg', label: 'Phân khúc', value: 'VIP' }]);
});

test('quay lại danh sách: lấy bộ lọc đã xem của đúng danh sách đó', () => {
    assert.equal(restoreListUrl('/admin/shipments', '/admin/shipments?status=failed&page=2'), '/admin/shipments?status=failed&page=2');
    assert.equal(restoreListUrl('/admin/shipments', '/admin/returns?status=requested'), '/admin/shipments');
    assert.equal(restoreListUrl('/admin/orders?stage=to_ship', '/admin/orders?q=1'), '/admin/orders?stage=to_ship');
    assert.equal(restoreListUrl('/admin/shipments', null), '/admin/shipments');
    assert.equal(restoreListUrl('http://shop.test/admin/shipments', '/admin/shipments?q=GHN'), 'http://shop.test/admin/shipments?q=GHN');
});

test('query để lưu bộ lọc: bỏ số trang, giá trị rỗng, trạng thái nhất thời; giữ tab và sắp xếp; không phụ thuộc thứ tự', () => {
    assert.equal(savedQuery('?status=paid&page=3&per_page=50&q=&import_run=abc&sort=total&direction=desc'), 'direction=desc&sort=total&status=paid');
    assert.equal(savedQuery('ext[vani-x]=vip&q=đầm'), savedQuery('?q=%C4%91%E1%BA%A7m&ext%5Bvani-x%5D=vip'));
    assert.equal(savedQuery('page=2'), '');
});
