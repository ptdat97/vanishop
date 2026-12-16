/**
 * Định dạng/đọc ô nhập tiền (`MoneyInput.vue`) — thuần, không phụ thuộc Vue để test được (`npm run test:admin`).
 * Giá trị là số nguyên minor unit (VND: đồng, exponent 0); chữ hiển thị nhóm nghìn theo quy tắc tiền của cửa hàng.
 */
export interface MoneyInputRules {
    exponent: number;
    thousandsSeparator: string;
    decimalSeparator: string;
}

const group = (digits: string, separator: string): string => digits.replace(/\B(?=(\d{3})+(?!\d))/g, separator);

/** Số minor unit → chữ trong ô (`1500000` → `1.500.000`; exponent 2: `1250` → `12,50`); `null` → rỗng. */
export function formatMoneyInput(amount: number | null, rules: MoneyInputRules): string {
    if (amount === null || !Number.isFinite(amount)) {
        return '';
    }
    const divisor = 10 ** rules.exponent;
    const absolute = Math.abs(Math.trunc(amount));
    const integer = group(String(Math.trunc(absolute / divisor)), rules.thousandsSeparator);
    const fraction = rules.exponent > 0 ? rules.decimalSeparator + String(absolute % divisor).padStart(rules.exponent, '0') : '';

    return `${amount < 0 ? '-' : ''}${integer}${fraction}`;
}

/**
 * Chữ người dùng gõ/dán → số minor unit, `null` khi rỗng. Bỏ dấu nhóm, khoảng trắng, ký hiệu tiền (vd. `1.500.000 đ`, `1500000đ`);
 * exponent > 0: phần sau dấu thập phân của cửa hàng là phần lẻ (thừa chữ số thì cắt).
 */
export function parseMoneyInput(text: string, rules: MoneyInputRules): number | null {
    const [integerPart, fractionPart = ''] = rules.exponent > 0 ? text.split(rules.decimalSeparator) : [text];
    const integer = integerPart.replace(/\D/g, '');
    const fraction = fractionPart.replace(/\D/g, '').slice(0, rules.exponent);
    if (integer === '' && fraction === '') {
        return null;
    }

    return Number(integer || '0') * 10 ** rules.exponent + Number(fraction.padEnd(rules.exponent, '0') || '0');
}

/** Vị trí con trỏ sau khi định dạng lại: giữ nguyên số chữ số đứng trước con trỏ (gõ giữa số không nhảy về cuối). */
export function caretAfterFormat(formatted: string, digitsBeforeCaret: number): number {
    if (digitsBeforeCaret <= 0) {
        return 0;
    }
    let seen = 0;
    for (let index = 0; index < formatted.length; index++) {
        if (/\d/.test(formatted[index]) && ++seen === digitsBeforeCaret) {
            return index + 1;
        }
    }

    return formatted.length;
}
