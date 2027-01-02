import assert from 'node:assert/strict';
import { test } from 'node:test';
// Chạy bằng `npm run test:admin` (tsc biên dịch moneyInput.ts ra node_modules/.cache/vani-admin).
import { addTax, caretAfterFormat, currencyRules, formatMoneyInput, parseDecimalInput, parseMoneyInput, removeTax } from '../../../../node_modules/.cache/vani-admin/moneyInput.js';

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

test('tỷ giá: giữ phần lẻ, bỏ dấu nhóm nghìn của cửa hàng', () => {
    assert.equal(parseDecimalInput('25.400', vnd), '25400');
    assert.equal(parseDecimalInput('18,9', vnd), '18.9');
    assert.equal(parseDecimalInput('1,234.5', usd), '1234.5');
    assert.equal(parseDecimalInput('', vnd), null);
    assert.equal(parseDecimalInput('abc', vnd), null);
});

test('quy tắc theo mã tiền tệ: mặc định 2 chữ số lẻ và in mã', () => {
    const store = { ...vnd, currency: 'VND', symbol: '₫' };
    const differences = { exponents: { VND: 0, JPY: 0 }, symbols: { VND: '₫', JPY: '¥' } };
    assert.equal(currencyRules('VND', store, differences), store);
    assert.deepEqual(currencyRules('JPY', store, differences), { ...store, currency: 'JPY', symbol: '¥' });
    assert.deepEqual(currencyRules('CHF', store, differences), { ...store, currency: 'CHF', exponent: 2, symbol: 'CHF' });
});

test('giá chưa thuế ↔ đã gồm thuế: gõ rồi hiện lại đúng số đã gõ', () => {
    assert.equal(addTax(300000, 1000), 330000);
    assert.equal(removeTax(330000, 1000), 300000);
    assert.equal(addTax(199000, 800), 214920);
    assert.equal(addTax(300000, 0), 300000);
    for (const rate of [500, 800, 1000, 10000]) {
        for (let net = 0; net < 5000; net++) {
            assert.equal(removeTax(addTax(net, rate), rate), net);
        }
    }
});
