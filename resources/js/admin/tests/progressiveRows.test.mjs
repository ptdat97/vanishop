import assert from 'node:assert/strict';
import { test } from 'node:test';
import { ref } from 'vue';
import { useProgressiveRows } from '../../../../node_modules/.cache/vani-admin/progressiveRows.js';

test('vẽ từng phần, xem thêm tới hết, đặt lại về phần đầu', () => {
    const rows = ref(Array.from({ length: 25 }, (_, id) => id));
    const { rendered, hiddenCount, showMore, reset } = useProgressiveRows(() => rows.value, 10);
    assert.deepEqual([rendered.value.length, hiddenCount.value], [10, 15]);
    showMore();
    showMore();
    assert.deepEqual([rendered.value.length, hiddenCount.value], [25, 0]);
    reset();
    assert.equal(rendered.value.length, 10);
});

test('dòng phải thấy nằm ngoài phần đầu: vẽ tới dòng đó, hết điều kiện thì thu lại', () => {
    const failed = ref([]);
    const rows = Array.from({ length: 50 }, (_, id) => id);
    const { rendered, hiddenCount } = useProgressiveRows(() => rows, 10, (row) => failed.value.includes(row));
    assert.equal(rendered.value.length, 10);
    failed.value = [3, 34];
    assert.deepEqual([rendered.value.at(-1), hiddenCount.value], [34, 15]);
    failed.value = [];
    assert.equal(rendered.value.length, 10);
});
