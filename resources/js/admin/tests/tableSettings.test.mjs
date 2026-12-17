import assert from 'node:assert/strict';
import { test } from 'node:test';
// Chạy bằng `npm run test:admin` (tsc biên dịch tableSettings.ts ra node_modules/.cache/vani-admin).
import { canHide, columnsKey, densityKey, readDensity, readHidden, writeDensity, writeHidden } from '../../../../node_modules/.cache/vani-admin/tableSettings.js';

function memory() {
    const data = new Map();
    return { data, getItem: (key) => data.get(key) ?? null, setItem: (key, value) => data.set(key, String(value)), removeItem: (key) => data.delete(key) };
}

const columns = [{ key: 'number' }, { key: 'customer' }, { key: 'channel', hidden: true }, { key: 'total', hideable: false }, { key: 'actions' }];

test('cột đầu, cột thao tác và cột khai hideable: false không ẩn được', () => {
    assert.deepEqual(columns.map(canHide), [false, true, true, false, false]);
});

test('khoá theo nhân viên và bảng; chưa lưu thì theo mặc định của cột', () => {
    const storage = memory();
    assert.equal(columnsKey(7, 'Ordering::Orders/Index'), 'vani.admin.table.7.columns.Ordering::Orders/Index');
    assert.notEqual(columnsKey(7, 't'), columnsKey(8, 't'));
    assert.deepEqual(readHidden(storage, 'k', columns), ['channel']);
});

test('lưu lựa chọn; bỏ khoá không còn ẩn được; trùng mặc định thì xoá khoá', () => {
    const storage = memory();
    writeHidden(storage, 'k', ['customer'], columns);
    assert.deepEqual(readHidden(storage, 'k', columns), ['customer']);

    storage.setItem('k', JSON.stringify(['customer', 'number', 'gone', 3]));
    assert.deepEqual(readHidden(storage, 'k', columns), ['customer']);

    writeHidden(storage, 'k', ['channel'], columns);
    assert.equal(storage.data.has('k'), false);

    storage.setItem('k', '{hỏng');
    assert.deepEqual(readHidden(storage, 'k', columns), ['channel']);
});

test('mật độ dòng: mặc định thoáng; lưu gọn; không có localStorage vẫn chạy', () => {
    const storage = memory();
    assert.equal(densityKey(null), 'vani.admin.table.0.density');
    assert.equal(readDensity(storage, 'd'), 'comfortable');
    writeDensity(storage, 'd', 'compact');
    assert.equal(readDensity(storage, 'd'), 'compact');
    writeDensity(storage, 'd', 'comfortable');
    assert.equal(storage.data.has('d'), false);
    assert.equal(readDensity(null, 'd'), 'comfortable');
    assert.deepEqual(readHidden(null, 'k', columns), ['channel']);
});
