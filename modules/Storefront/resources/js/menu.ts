import type { InjectionKey } from 'vue';

export interface LinkValue {
    type: string;
    value: string;
    label: Record<string, string>;
}

export interface MenuBanner {
    id: string;
    image_media_id: number | null;
    link: LinkValue | null;
    label: Record<string, string>;
}

export interface MenuItem {
    id: string;
    link: LinkValue | null;
    label: Record<string, string>;
    badge: 'new' | 'sale' | null;
    /** Chữ thay cho "Mới"/"Sale", vd. "-50%"; chỉ lưu khi có `badge`. */
    badge_label?: Record<string, string>;
    image_media_id: number | null;
    image_mobile_media_id?: number | null;
    enabled: boolean;
    visible_from: string | null;
    visible_to: string | null;
    /** Chỉ có ở mục cấp 1 của vị trí hỗ trợ mega-menu; không có = kiểu thường. */
    display?: 'dropdown' | 'mega';
    /** Mega-menu, hoặc mục cấp 1 của vị trí khai `banners` trong theme.json. */
    banners?: MenuBanner[];
    children: MenuItem[];
}

export interface LinkTypeOption {
    type: string;
    label: string;
    searchable: boolean;
    options: Array<{ value: string; label: string }>;
}

/** Dữ liệu dùng chung cho cây menu trong trình sửa (loại link, nhãn đối tượng đã chọn, ảnh xem trước). */
export interface MenuEditorContext {
    linkTypes: LinkTypeOption[];
    searchUrl: string;
    /** Số banner tối đa của một mega-menu. */
    maxBanners: number;
    /** id mục (banner: `<id mục>.<id banner>`) → nhãn hiện tại của đối tượng link trỏ tới. */
    linkLabels: Record<string, { label: string; exists: boolean }>;
    /** id ảnh → URL xem trước. */
    images: Record<number, string>;
}

export const menuEditorKey: InjectionKey<MenuEditorContext> = Symbol('menu-editor');

const newId = (): string => Math.random().toString(36).slice(2, 14);

export function newMenuBanner(): MenuBanner {
    return { id: newId(), image_media_id: null, link: null, label: {} };
}

export function newMenuItem(): MenuItem {
    return {
        id: newId(),
        link: null,
        label: {},
        badge: null,
        image_media_id: null,
        image_mobile_media_id: null,
        enabled: true,
        visible_from: null,
        visible_to: null,
        children: [],
    };
}
