import assert from 'node:assert/strict';
import { test } from 'node:test';
// Chạy bằng `npm run test:admin` (tsc biên dịch moneyInput.ts ra node_modules/.cache/vani-admin).
import { caretAfterFormat, formatMoneyInput, parseMoneyInput } from '../../../../node_modules/.cache/vani-admin/moneyInput.js';

const vnd = { exponent: 0, thousandsSeparator: '.', decimalSeparator: ',' };
const usd = { exponent: 2, thousandsSeparator: ',', decimalSeparator: '.' };

test('VND: nhóm nghìn khi hiển thị, rỗng là null', () => {
    assert.equal(formatMoneyInput(1500000, vnd), '1.500.000');
    assert.equal(formatMoneyInput(0, vnd), '0');
    assert.equal(formatMoneyInput(null, vnd), '');
});

test('VND: đọc chữ gõ/dán kèm dấu nhóm, khoảng trắng, ký hiệu tiền', () => {
    assert.equal(parseMoneyInput('1.500.000', vnd), 1500000);
    assert.equal(parseMoneyInput('1.500.000 ₫', vnd), 1500000);
    assert.equal(parseMoneyInput('250000đ', vnd), 250000);
    assert.equal(parseMoneyInput('', vnd), null);
    assert.equal(parseMoneyInput('abc', vnd), null);
});

test('tiền có phần lẻ: minor unit theo exponent', () => {
    assert.equal(formatMoneyInput(123456, usd), '1,234.56');
    assert.equal(parseMoneyInput('1,234.56', usd), 123456);
    assert.equal(parseMoneyInput('12.5', usd), 1250);
    assert.equal(parseMoneyInput('12.567', usd), 1256);
});

test('con trỏ giữ sau cùng số chữ số khi chèn dấu nhóm', () => {
    assert.equal(caretAfterFormat('1.500.000', 4), 5);
    assert.equal(caretAfterFormat('1.500.000', 7), 9);
    assert.equal(caretAfterFormat('1.500.000', 0), 0);
});
