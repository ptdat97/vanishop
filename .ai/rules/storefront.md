---
paths:
  - 'custom/theme/**'
  - 'modules/Storefront/**'
  - 'custom/plugin-base/*/Resources/views/**'
  - 'custom/plugin/*/Resources/views/**'
---

# Storefront

## API-first
Tính năng storefront có endpoint `/api/storefront/v1` trước hoặc cùng lúc với trang Blade; Blade và API dùng chung FormRequest và service (R37, ADR-044 — `StorefrontApiFirstTest`).

## View
Dùng nội bộ, không ưu tiên theme con: sửa thẳng view/partial của `vani-base`, không giữ bản cũ hay ghi chú tương thích cho theme con ([storefront §2](../../docs/14-storefront/storefront.md#2-một-giao-diện-tuỳ-biến-không-fork)).
View theme không truy vấn DB; view plugin chỉ in dữ liệu (không gọi lớp Core, không `@php`, không đọc request/session). Controller storefront không dùng `Persistence`/`Domain` của module khác (`StorefrontTest`). Slot đã khai báo là public API — theme `vani-base` phải render.

## JS
Gọi mạng qua `window.vani.request(...)`; không `fetch` trực tiếp, không thêm axios. URL trong view bằng `vani_route()`, SĐT bằng `vani_phone()`; class PHP dùng `LocalizedUrls::route()`.

## Cache trang
GET công khai dùng cache trang theo tag (ADR-051): dữ liệu đổi phải xoá đúng tag; không đưa dữ liệu theo người dùng vào trang được cache.
