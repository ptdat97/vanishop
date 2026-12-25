import assert from 'node:assert/strict';
import { test } from 'node:test';
import { PAUSE_AFTER_MS, REFRESH_EVERY_MS, refreshDue } from '../../../../node_modules/.cache/vani-admin/autoRefresh.js';

const clock = (change) => ({ visible: true, now: 10_000_000, lastActivity: 10_000_000, lastRefresh: 10_000_000 - REFRESH_EVERY_MS, ...change });

test('tải lại mỗi nhịp khi trang đang hiện và còn người dùng', () => {
    assert.equal(refreshDue(clock({})), true);
    assert.equal(refreshDue(clock({ lastRefresh: 10_000_000 - REFRESH_EVERY_MS + 1 })), false);
    assert.equal(refreshDue(clock({ visible: false })), false);
});

test('không ai chạm vào trang quá lâu thì ngừng, để phiên Admin tự hết hạn', () => {
    assert.equal(refreshDue(clock({ lastActivity: 10_000_000 - PAUSE_AFTER_MS + 1 })), true);
    assert.equal(refreshDue(clock({ lastActivity: 10_000_000 - PAUSE_AFTER_MS })), false);
});
