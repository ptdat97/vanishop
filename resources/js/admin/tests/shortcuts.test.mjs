import assert from 'node:assert/strict';
import { test } from 'node:test';
// Chạy bằng `npm run test:admin` (tsc biên dịch shortcuts.ts ra node_modules/.cache/vani-admin).
import { allowedInTarget, comboLabel, isEditableTarget, matchesCombo, parseCombo } from '../../../../node_modules/.cache/vani-admin/shortcuts.js';

const key = (k, extra = {}) => ({ key: k, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false, target: null, ...extra });

test('mod = ⌘ trên macOS, Ctrl ở hệ khác; thừa phím bổ trợ thì không khớp', () => {
    const k = parseCombo('mod+k');
    assert.equal(matchesCombo(key('k', { metaKey: true }), k, true), true);
    assert.equal(matchesCombo(key('k', { ctrlKey: true }), k, true), false);
    assert.equal(matchesCombo(key('K', { ctrlKey: true }), k, false), true);
    assert.equal(matchesCombo(key('k', { ctrlKey: true, altKey: true }), k, false), false);
    assert.equal(matchesCombo(key('k'), k, false), false);
    assert.equal(matchesCombo(key('n'), parseCombo('n'), false), true);
    assert.equal(matchesCombo(key('N', { shiftKey: true }), parseCombo('n'), false), false);
});

test('ký tự như ? khớp theo ký tự gõ ra, có Shift hay không', () => {
    assert.equal(matchesCombo(key('?', { shiftKey: true }), parseCombo('?'), false), true);
});

test('phím đơn không chạy khi đang gõ trong ô nhập; tổ hợp có mod vẫn chạy', () => {
    const input = { tagName: 'INPUT', type: 'text' };
    assert.equal(isEditableTarget(input), true);
    assert.equal(isEditableTarget({ tagName: 'INPUT', type: 'checkbox' }), false);
    assert.equal(isEditableTarget({ tagName: 'DIV', isContentEditable: true }), true);
    assert.equal(allowedInTarget(key('n', { target: input }), parseCombo('n')), false);
    assert.equal(allowedInTarget(key('s', { target: input, ctrlKey: true }), parseCombo('mod+s')), true);
});

test('nhãn theo hệ điều hành', () => {
    assert.equal(comboLabel('mod+k', true), '⌘K');
    assert.equal(comboLabel('mod+k', false), 'Ctrl+K');
    assert.equal(comboLabel('mod+enter', false), 'Ctrl+↵');
    assert.equal(comboLabel('?', false), '?');
});
