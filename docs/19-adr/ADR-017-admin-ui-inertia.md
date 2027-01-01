# ADR-017 — Admin UI: Inertia + Vue 3 + TypeScript

- Trạng thái: Accepted · Ngày: 2026-09-28 · Người quyết định: Owner
- Bổ sung: [ADR-039](ADR-039-admin-ui-reka.md) (bộ component Admin trên Reka UI).

## Context
Admin có nhiều CRUD, bảng lọc phức tạp, form động từ settings schema của plugin, màn hình vận hành.

## Problem
Chọn công nghệ UI Admin.

## Decision
Inertia (bản cài đặt: **v3**) + Vue 3 + TypeScript + Tailwind 4. Routing/controller/Form Request/Policy vẫn là Laravel. Trang của module ở `modules/<M>/resources/js/Pages`, của plugin ở `custom/plugin/<P>/Resources/js/Pages`, resolver `'<Module>::<Trang>'`. Storefront không dùng Inertia. Dependency được phê duyệt: `inertiajs/inertia-laravel`, `@inertiajs/vue3`, `vue`, `@vitejs/plugin-vue`, `typescript`, `vue-tsc`.

Ghi chú triển khai (2026-09-28): TypeScript được ghim `^5.9` vì `vue-tsc` chưa hỗ trợ TypeScript 7. Trang lõi của Admin nằm ở `resources/js/admin/Pages`, layout ở `resources/js/admin/Layouts` (alias `@admin`).

Ghi chú giao diện (2027-01-01, thay phong cách Flat Fashion Luxury 2026-11-25): Admin theo phong cách **bảng điều khiển bán hàng**, tách khỏi phong cách thời trang của storefront: thanh bên sáng, nền xám mát, khung trắng bo góc 10px có bóng nhẹ, màu nhấn xanh dương, trạng thái màu rõ, tiêu đề dùng font thương hiệu Anivele (`font-display`), nội dung dùng Inter, không viết hoa giãn chữ. Token ở `resources/css/admin.css` quyết định màu của class Tailwind thường: `slate` → trung tính mát, `indigo` → xanh dương (màu nhấn), `emerald`/`amber`/`red` → trạng thái. Nút và ô nhập lấy từ `@admin/styles`. Trang của module và plugin viết class `slate`/`indigo` như cũ và tự đổi theo; trạng thái đang chọn của tab dùng `border-indigo-600 text-indigo-700`, của nút lọc dùng `bg-indigo-600 text-white`. Chữ trên nền trắng và nền trang từ `slate-500`, `indigo-600`, `emerald-600`, `amber-600`, `red-600` trở lên đạt tương phản AA. Logo Admin nằm trên nền trắng.

## Alternatives
Livewire, Filament, Inertia + React.

## Consequences
- (+) Trải nghiệm SPA; phân quyền vẫn ở server.
- (−) Cần năng lực Vue/TS; hai cách render (Inertia/Blade).

## Trade-offs
Thêm stack JS cho Admin để đổi lấy trải nghiệm vận hành tốt.
