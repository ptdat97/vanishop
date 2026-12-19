/**
 * Gợi ý SKU của món đi cùng từng SKU của set (thẻ "Set gồm các món", ADR-059) — thuần, test bằng `npm run test:admin`.
 * `options`: id loại tuỳ chọn → id giá trị; giá trị dùng chung toàn cửa hàng nên cỡ M của set khớp đúng cỡ M của áo.
 */
export interface SetVariant {
    id: number;
    sku: string;
    label: string;
    active: boolean;
    options: Record<string, number>;
}

/**
 * SKU đang bán duy nhất của món không trái với tuỳ chọn của SKU set. Còn nhiều SKU (vd. áo có thêm màu) thì dựa vào SKU nhân
 * viên đã chọn ở dòng khác (`example`); vẫn chưa rõ thì trả null — để nhân viên tự chọn, không đoán.
 */
export function suggestVariant(set: SetVariant, variants: SetVariant[], example?: SetVariant): number | null {
    const shared = (variant: SetVariant): string[] => Object.keys(variant.options).filter((type) => type in set.options);
    const matches = variants.filter((variant) => variant.active && shared(variant).every((type) => variant.options[type] === set.options[type]));
    if (matches.length <= 1 || example === undefined) return matches.length === 1 ? matches[0].id : null;

    // Không có tuỳ chọn chung (set cỡ M, quần cỡ 29): chép lựa chọn của dòng khác sẽ ra cùng một cỡ cho mọi dòng.
    if (shared(example).length === 0) return null;
    const free = Object.keys(example.options).filter((type) => !(type in set.options));
    const alike = matches.filter((variant) => free.every((type) => variant.options[type] === example.options[type]));

    return alike.length === 1 ? alike[0].id : null;
}

/** Điền các dòng còn trống của một món; dòng đã chọn giữ nguyên. */
export function fillPicks(rows: SetVariant[], variants: SetVariant[], picks: Record<string, number | null>, example?: SetVariant): Record<string, number | null> {
    return Object.fromEntries(rows.map((row) => [row.id, picks[row.id] ?? suggestVariant(row, variants, example)]));
}
