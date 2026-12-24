import type { MoneyRules, SharedProps } from '@admin/types';
import { usePage } from '@inertiajs/vue3';
import { computed, inject, provide, type ComputedRef, type InjectionKey } from 'vue';

const PAGE_MONEY: InjectionKey<() => MoneyRules> = Symbol('vani.money');

/** Trang làm việc ở tiền tệ khác tiền tệ cửa hàng (vd. bảng giá USD): mọi `MoneyInput`, `MoneyText` bên trong dùng quy tắc này. */
export function provideMoney(rules: () => MoneyRules): void {
    provide(PAGE_MONEY, rules);
}

/** Quy tắc tiền đang có hiệu lực: của trang ({@link provideMoney}) hoặc của cửa hàng (shared props `app.money`). */
export function useMoneyRules(): ComputedRef<MoneyRules> {
    const page = usePage<SharedProps>();
    const rules = inject(PAGE_MONEY, () => page.props.app.money);

    return computed(() => rules());
}

/** Định dạng số tiền minor unit theo quy tắc của cửa hàng — cùng thuật toán với `MoneyFormatter::format()` ở server. */
export function formatMoney(amount: number, rules: MoneyRules): string {
    const divisor = 10 ** rules.exponent;
    const absolute = Math.abs(amount);
    const integer = String(Math.trunc(absolute / divisor)).replace(/\B(?=(\d{3})+(?!\d))/g, rules.thousandsSeparator);
    const fraction = rules.exponent > 0 ? rules.decimalSeparator + String(absolute % divisor).padStart(rules.exponent, '0') : '';

    return `${amount < 0 ? '-' : ''}${integer}${fraction} ${rules.symbol}`;
}

/** Hàm định dạng tiền theo quy tắc đang có hiệu lực. */
export function useMoney(): (amount: number) => string {
    const rules = useMoneyRules();

    return (amount: number): string => formatMoney(amount, rules.value);
}
