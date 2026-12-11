# Thành phần UI cho theme `vani-base`: lớp `vani-*` (Tailwind) + Basecoat (JS từng thành phần)

- Ngày: 2026-12-10, sửa 2026-12-11
- Yêu cầu, theo thứ tự:
  - "lên plan tích hợp Preline UI cho vanishop/custom/theme/vani-base"
  - "hãy đánh giá các thư viện khác"
  - "chọn daisyUI + Basecoat, viết lại plan chi tiết"
  - "đồng ý cả 5, commit rồi bắt đầu bước 1"
  - (sau bước 1) "Bỏ daisyUI, giữ Basecoat"
- Trạng thái: Xong (2026-12-11). Bước 1–9, 11 xong; bước 10 (tuỳ chọn) không làm.

## Quyết định

**2026-12-10** — Owner duyệt bản daisyUI + Basecoat, đồng ý cả 5 câu hỏi:
1. Thêm 2 package.
2. Tiền tố `ui-`.
3. Trần JS +8 / CSS +6 kB gz.
4. Mục menu cấp 1 có con thành nút, link danh mục cha vào panel ("Xem tất cả …").
5. Làm menu tài khoản bằng Basecoat.

**2026-12-11** — Bước 6: Owner chọn `<details>` cho menu tài khoản thay Basecoat `dropdown-menu` (quyết định 5 đổi; lý do ở bảng bước 6).

**2026-12-11** — Bỏ daisyUI. Bước 1 đo thực tế:
- daisyUI sinh **toàn bộ** CSS của component có trong `include`, kể cả khi view chưa dùng class (ước lượng ở plan cũ sai). Riêng `button` đã thêm 10 KB CSS chưa nén (+1,3 kB gz).
- `StorefrontMobileBudgetTest` giới hạn CSS **96 KB chưa nén** mỗi trang. Hiện đã dùng 94,4 KB, nên 11 test ngân sách fail ở mức 104 KB.
- Đủ bộ component dự kiến ước khoảng +75 KB chưa nén / +18 kB gz.

Owner chọn: **bỏ daisyUI, giữ Basecoat**. Giao diện dựng bằng lớp `vani-*` qua `@apply` Tailwind: chỉ sinh CSS cho class dùng thật. Các quyết định 2, 4, 5 vẫn áp dụng; quyết định 2 (tiền tố `ui-`) không còn cần.

## Mục tiêu

1. **Thành phần thống nhất:** lớp `vani-*` thay cho chuỗi class Tailwind lặp ở nhiều view. Ví dụ: `rounded-md bg-primary px-4 font-medium text-white` lặp 15 chỗ.
2. **Hành vi truy cập được còn thiếu**, lấy JS Basecoat:
   - menu chính cấp 2–3: `aria-expanded`, phím mũi tên, Escape, rê chuột;
   - tab, accordion điều hướng bằng bàn phím;
   - menu tài khoản.
3. **Không đổi** hành vi nghiệp vụ hay giao diện hiện có (test `ThemeComponentStyleTest`). Không vượt ngân sách (JS ≤ 64 KB, CSS ≤ 96 KB chưa nén mỗi trang; CSS hiện 94,4 KB nên **mỗi bước phải giữ CSS không tăng**, gộp class lặp phải bù phần thêm). Trang vẫn dùng được khi không có JS. Plugin và theme con không phải sửa.

## Phân tích

### Hiện trạng (đo 2026-12-11, `npm run build`)

- **JS storefront:** 45,1 KB chưa nén / 14,8 kB gz, cộng preload helper 0,7 kB gz.
- **CSS:** 96 650 byte = 94,4 KB chưa nén / 18,2 kB gz.
- **Ngân sách** (`StorefrontMobileBudgetTest`, tính **chưa nén**): JS 64 KB, CSS 96 KB.
- **Lớp `vani-*` là hợp đồng thực tế với plugin.** View plugin đang dùng:
  - `vani-prose` (12 chỗ);
  - `vani-text-link` (5);
  - `vani-button-primary` (2);
  - `vani-bottom-nav-*` (wishlist).

### Basecoat 1.4.5 (MIT, không dependency): chỉ lấy JS, không lấy CSS

- **Cách dùng:**
  - `basecoat-css/basecoat` là lõi (1,6 kB gz) với `window.basecoat.register`, tự khởi tạo bằng `MutationObserver`, nên tự gắn vào HTML dựng lại bằng `innerHTML`.
  - Component là file IIFE, import để lấy side effect; lõi import trước.
  - Đường dẫn export: `basecoat-css/<tên>`.
- **Component cần, kèm kích thước gz và markup chúng đòi:**
  - `navigation-menu` 2,0 kB: `.navigation-menu > ul > li > button` + `[data-popover]` cạnh nút. Mục cấp 1 có con phải là `<button>`.
  - `dropdown-menu` 2,4 kB: `.dropdown-menu`, nút + `[data-popover]` + `[role=menu]`.
  - `tabs` 0,8 kB: `.tabs`, `role=tablist/tab/tabpanel`.
  - `accordion` 0,5 kB: `.accordion > details`, đóng mục khác khi mở một mục; có `data-multiple`.
  - `popover` 0,8 kB.
- **Không dùng Basecoat CSS.** Class móc (`navigation-menu`, `dropdown-menu`, `tabs`, `accordion`) chỉ để JS tìm. Giao diện vẫn là `vani-*` + Tailwind. Kiểm tra lại CSS build không có rule nào cho các class móc này.

### Nguyên tắc

1. **Lớp `vani-*` là API ổn định cho plugin và theme con:** giữ tên, chỉ đổi phần ruột. Class móc Basecoat chỉ nằm trong view theme.
2. **Phần tử gốc trước:** giữ `<dialog>`, `<details>`; Basecoat chỉ thêm hành vi.
3. **Không JS vẫn dùng được:** menu cấp 2–3 vẫn mở bằng `focus-within`; accordion là `<details>`; tab có đường dự phòng.
4. **Không làm:**
   - thay `<dialog>`, Swiper, PhotoSwipe, notification / toast;
   - Basecoat `drawer`, `toast`, `select`, `date-picker`, `chart`, `command`.

### Hợp đồng bị đụng

- Không đụng `#[PluginApi]`, Contracts, Events, Storefront API, hooks hay slot.
- **Markup partial theme đổi:** menu, account-menu, checkout-summary-toggle, listing-filters. Ghi CHANGELOG-extension (mục theme) ở bước đổi markup, cho theme con override.

### Rủi ro và cách giữ

| Rủi ro | Cách giữ |
|---|---|
| CSS sát ngân sách (94,4 / 96 KB) | Mỗi bước đo CSS chưa nén; gộp class lặp thành `vani-*` để bù; không thêm rule cho class móc Basecoat |
| Giao diện đổi ngoài ý muốn | `ThemeComponentStyleTest` (nền / chữ / thanh cuộn / nút / ô nhập), ảnh 375 / 1280 px trước / sau |
| `navigation-menu` đòi mục cấp 1 có con là `<button>` | Link "Xem tất cả {tên}" trong panel (đã duyệt); không JS vẫn mở bằng `focus-within` |
| Script Basecoat (IIFE) trong bundle Vite | Import side effect trong `js/app.js`, đo; nếu chỉ một trang dùng thì nạp động như `loadVendor` |
| JS sát trần +8 kB gz | Đo từng bước; bù bằng việc bỏ code tự viết (`mountAccountMenu`, toggle checkout) |

## Các bước

Quy trình mỗi bước:

1. Viết test đặc tả hành vi hiện tại, chạy xanh trên code cũ.
2. Đổi.
3. Đo JS/CSS (chưa nén và gz) của trang chủ, danh mục, PDP, giỏ, checkout, tài khoản; chụp ảnh 375 / 1280 px trước và sau.
4. Chạy test đầy đủ.
5. Commit riêng.

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 0 | Owner duyệt (2026-12-10; sửa 2026-12-11: bỏ daisyUI) | — | — | ✅ |
| 1 | Hạ tầng + test đặc tả giao diện nền. Đã thử daisyUI, đo, gỡ (xem Quyết định); giữ test đặc tả | `tests/Browser/ThemeComponentStyleTest.php` | Xanh trên code cũ | ✅ |
| 2 | **Nút**: thêm `vani-button` (nút đặc gọn, 17 chỗ: form tài khoản, tra cứu / đổi trả đơn, áp mã) và `vani-button-outline` (nút viền bộ lọc, 2 chỗ); ba lớp nút dùng chung khối khai báo (bo góc, chữ đậm, nền) để bù dung lượng. Không cần `secondary` / `ghost` (không có chuỗi lặp ≥ 2). Badge `bg-primary px-1.5` để bước 8. `vani-text-link` giữ | `css/app.css`, 17 view theme | `ThemeComponentStyleTest` thêm 3 case (đăng nhập, tra cứu, nút bộ lọc) xanh trên code cũ và mới; browser 124/124 | ✅ |
| 3 | **Menu chính cấp 2–3** → cài `basecoat-css@1.4.5` (ghim bản), `basecoat` + `navigation-menu`. Mục cấp 1 có con thành `<button>`, panel `[data-popover]` có "Xem tất cả {tên}". Không JS: giữ `group-focus-within` | `package.json`, `partials/menu`, `partials/menu-list`, `partials/header/desktop`, `js/app.js`, `lang/*/layout.php` | Browser mới: rê chuột mở / rời đóng; Tab / Enter mở, mũi tên, Escape đóng và trả focus, `aria-expanded`; không JS mở bằng focus. `MenuTest` giữ dữ liệu menu | ✅ |
| 4 | **Tóm tắt đơn ở checkout (điện thoại)** → `<details>` (không JS vẫn mở / đóng), bỏ code `data-open` trong `checkout.js` | `partials/checkout-summary-toggle`, `js/checkout.js` | `CheckoutMobileTest`: thu gọn mặc định, mở / đóng, tổng tiền trên nút | ✅ |
| 5 | **Nhóm bộ lọc danh sách** → `<details>` (Basecoat `accordion` với `data-multiple` nếu cần phím). Giữ nhóm đang mở sau khi `listing.js` dựng lại HTML | `partials/listing-filters`, `js/listing.js` | Browser: mở nhóm → lọc → nhóm vẫn mở, focus đúng | ✅ |
| 6 | **Menu tài khoản (điện thoại)** → `<details>` (Owner chọn 2026-12-11 thay Basecoat `dropdown-menu`: widget `role=menu`, `aria-hidden` khi đóng ẩn danh sách máy tính khỏi trình đọc màn hình, link plugin phải có `role=menuitem`). `mountAccountMenu` chỉ còn bấm ra ngoài / Escape | `partials/account-menu`, `js/header.js` | `AccountMenuTest` giữ kỳ vọng | ✅ |
| 7 | **Ô nhập**: `vani-input` (input / select / textarea cùng kiểu, 33 chỗ: form tài khoản, tra cứu đơn, đổi trả, ô thêm của checkout). Không cần `vani-select` / `vani-textarea` (cùng kiểu). Ô checkout giữ `vani-checkout-input`. Bù CSS: gỡ rule chết `.vani-toast-progress` (+ keyframes) và `body:has([data-vani-cms-announcement]…)` (cả hai thuộc tính không còn nơi render) | `css/app.css`, 12 view theme | `ThemeComponentStyleTest` thêm 2 case ô nhập (xanh trên code cũ); browser 132/132 | ✅ |
| 8 | **Badge**: `vani-badge` cho badge đếm — số món giỏ (header), số yêu thích (`vani.wishlist` 1.6.1), số lượng dòng ở tóm tắt checkout. Phần chung (`rounded-full text-center text-white`) gộp selector với `vani-bottom-nav-badge`. Không gộp: chip mã giảm giá (viền đứt, mono — khác hẳn), badge số bộ lọc ở danh sách (cao 16px, không min-width — gộp sẽ đổi giao diện) | `css/app.css`, `header/cart`, `checkout-summary`, wishlist `header` | `ThemeComponentStyleTest` thêm badge header + checkout (xanh trên code cũ) | ✅ |
| 9 | **Khoá quy ước bằng test**: view storefront / JS public của plugin không dùng lớp móc Basecoat hay `data-popover` / `window.basecoat`; mọi lớp `vani-*` plugin dùng làm class (14 lớp hiện nay) phải có trong `app.css` của theme | `tests/Architecture/ThemeUiConventionsTest.php`, `.ai/architecture/boundaries.md` | Architecture 125; thử chèn `dropdown-menu` và lớp `vani-*` không tồn tại vào view plugin → cả hai test đỏ | ✅ |
| 10 | (Tuỳ chọn) Tab dọc danh mục chia đôi → Basecoat `tabs` nếu bớt được `mobile-category-nav.js`. **Không làm** (2026-12-11): `tabs` chỉ thay được xử lý phím ↑ ↓ Home End (~15 dòng); nó ẩn / hiện panel theo `getElementById` nên cần mọi panel có sẵn, trong khi JS dựng panel khi chọn, có mục cấp 1 bấm là mở link (`navigate`) và cuộn tab vào giữa — vẫn giữ gần hết code, thêm 0,8 kB gz | — | — | ➖ |
| 11 | **Tài liệu + giấy phép**: `storefront.md` §5c "Thành phần UI" (bảng lớp `vani-*`, mẫu `<details>`, Basecoat chỉ JS + nguồn MIT + cách thêm / nâng bản). Theme không có README: ghi nguồn Basecoat ở §5c như Swiper / PhotoSwipe (§3a). CHANGELOG-extension đã ghi từng bước (0.5.209–0.5.213) | `docs/14-storefront/storefront.md` | — | ✅ |

Thứ tự: 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9 → 11, cuối cùng là 10 nếu cần.

## Kiểm thử

- Mỗi bước: `vendor/bin/pest --group=browser <file liên quan>` và test mới của bước.
- Trước khi commit:
  - `npm run build`
  - `vendor/bin/pest --group=browser` (hiện 133 test)
  - `php artisan test --parallel --compact` (hiện 2753 test)
  - `php artisan test --compact --testsuite=Architecture`

| Bước | JS (chưa nén / gz) | CSS (chưa nén / gz) | Ghi chú |
|---|---|---|---|
| Gốc | 45,1 KB / 14,8 kB (+ 0,7 kB helper) | 94,4 KB / 18,2 kB | 2026-12-11 |
| 1 (thử daisyUI `include: button`) | không đổi | 104,2 KB / 19,5 kB | Vượt ngân sách 96 KB → gỡ |
| 1 (sau khi gỡ) | không đổi | 94,4 KB / 18,2 kB | Chỉ thêm test |
| 2 | không đổi | 94,8 KB (97 037 byte, +387) / 18,2 kB (+0) | Utility cũ vẫn dùng nơi khác nên không mất; còn 1,2 KB tới trần 96 KB |
| 3 | 53,3 KB (54 569 byte, +9,5 KB) / 17,5 kB (+2,7) | 94,9 KB (97 153 byte, +116) / 18,3 kB | Basecoat lõi + `navigation-menu`; CSS chỉ thêm `aria-hidden:hidden` / `aria-[hidden=false]:block`, không rule cho lớp móc. `MainMenuTest` 3 test; Core 0.5.209 |
| 4 | 53,1 KB (54 364 byte, −205) / 17,5 kB | 95,1 KB (97 408 byte, +255) / 18,4 kB | `<details>` + `::details-content`; bỏ toggle tự viết trong `checkout.js`. Còn 896 byte tới trần CSS — bước 5–8 phải bù. Core 0.5.210 |
| 5 | 53,3 KB (54 580 byte, +216) / 17,6 kB | 95,2 KB (97 496 byte, +88) / 18,4 kB | `<details open>` gốc, không nạp accordion Basecoat (không thêm gì khi `data-multiple`). Lớp `vani-summary` dùng chung với tóm tắt checkout. Còn 808 byte tới trần CSS. Core 0.5.211 |
| 6 | 53,2 KB (54 462 byte, −118) / 17,6 kB | 95,4 KB (97 685 byte, +189) / 18,4 kB | `<details>` + `::details-content` ở ≥ md. Còn 619 byte tới trần CSS. Core 0.5.212 |
| 7 | không đổi | 95,2 KB (97 487 byte, −198) / 18,3 kB | `vani-input` +212, gỡ CSS chết −410. Còn 817 byte tới trần |
| 8 | không đổi | 95,4 KB (97 677 byte, +190) / 18,3 kB | Còn 627 byte tới trần. Core 0.5.213 |

## Docs cần cập nhật

- `docs/14-storefront/storefront.md` §5c (bước 11), các mục menu, checkout, bộ lọc, menu tài khoản (từng bước) — ✅
- `docs/04-extension/CHANGELOG-extension.md`: 0.5.209 (menu chính), 0.5.210 (tóm tắt checkout), 0.5.211 (bộ lọc), 0.5.212 (menu tài khoản), 0.5.213 (badge) — ✅
- `.ai/architecture/boundaries.md`: dòng Theme UI (bước 9) — ✅

## Phụ lục: so sánh thư viện (2026-12-10)


Tiêu chí (ràng buộc của theme):

1. JS thêm mỗi trang, so với ngân sách 64 KB (hiện dùng 15,5 kB gz).
2. Tương thích với `<dialog>` / `<details>` gốc.
3. Khởi tạo lại sau `innerHTML` (`vani:content-updated`).
4. Trang vẫn dùng được khi không có JS.
5. Đổi được giao diện bằng token `--vani-*`.
6. Giấy phép.
7. Dependency kéo theo.
8. Hợp với trình dựng trang (storefront builder) và theme con.

Kích thước đo bằng `gzip -9` trên file dist của gói npm.

| Thư viện (bản) | Loại | JS gz | Phần tử gốc | Sau `innerHTML` | Giấy phép | Dependency | Nhận xét |
|---|---|---|---|---|---|---|---|
| **Preline** 5.1.0 | Class Tailwind + JS plugin | 1,7–14,6 kB mỗi plugin; đầy đủ 98,5 kB | Overlay dùng `div`, không phải `<dialog>` | `HSStaticMethods.autoInit()` | MIT + Fair Use | 9 gói nặng (apexcharts, datatables…) | Nhiều component; mỗi plugin lặp code dùng chung |
| **Flowbite** 5.0.0 | Class Tailwind + JS | Đầy đủ 31,2 kB; có ESM từng component | Modal/drawer dùng `div` | `initFlowbite()` gọi lại thì gắn listener trùng (issue #524), phải tự khởi tạo theo phần tử | MIT | `@popperjs/core` | Phổ biến, nhưng xung đột với `<dialog>` và khởi tạo lại kém |
| **daisyUI** 5.8.3 | Chỉ CSS (plugin Tailwind v4) | **0** | Dùng `<dialog>`, `<details>`, popover gốc | Không cần (không có JS) | MIT | Không | CSS chỉ sinh cho class được dùng; chọn component bằng `include`; có `prefix` tránh trùng tên; màu/bo góc là biến CSS → map sang `--vani-*` |
| **Basecoat** 1.4.5 | CSS kiểu shadcn + JS thuần từng component | 0,5–4,3 kB mỗi component (accordion 0,5; tabs 0,8; dropdown 2,4); đầy đủ 20,8 kB | Dùng `<dialog>`, popover | Mỗi component tự khởi tạo (theo `MutationObserver`) | MIT | Không | Nhẹ, hợp hướng hiện tại; dự án còn trẻ (1.x), giao diện kiểu shadcn phải chỉnh nhiều cho hợp phong cách "flat luxury" |
| **Alpine.js** 3.17.6 (+ `@alpinejs/focus`) | Framework phản ứng nhỏ, markup copy từ Pines/Penguin UI | 19,9 kB (+ 9,0 kB focus) | Tuỳ markup | Tự nhận DOM mới (`MutationObserver`) | MIT | `@vue/reactivity` | Thêm một cách viết JS thứ hai song song với JS thuần hiện có; bản thường cần CSP `unsafe-eval` (có bản CSP riêng, hạn chế cú pháp) |
| **Tailwind Plus Elements** 1.0.22 | Custom elements (dropdown, dialog, tabs…) | 24,5 kB | Dùng `<dialog>`, popover | Custom element tự gắn | **Thương mại** (mua Tailwind Plus); cấm sản phẩm cho người dùng cuối tự dựng sản phẩm từ component | Không | **Loại**: rủi ro giấy phép với trình dựng trang của VaniShop |
| **Web Awesome** 3.16 (Shoelace cũ) | Web components (Lit, shadow DOM) | Nặng (Lit + component) | Có | Tự gắn | MIT (bản free) | 15 gói | **Loại**: class Tailwind không vào được shadow DOM, không JS là không có gì |
| **@floating-ui/dom** 1.8.0 | Chỉ tính vị trí (menu xổ, tooltip) | 4,0 kB | — | — | MIT | `@floating-ui/core` | Công cụ nền; Admin đã dùng bản Vue |
| **Nền tảng web** (không thư viện) | `<dialog>`, `<details name>` (accordion mở một mục), Popover API, Invoker Commands `commandfor`, CSS anchor positioning | **0** | Chính nó | Không cần | — | Không | Popover, `<details name>`: Baseline 2024. `commandfor`: Baseline từ 2025-12 (Safari 26.2). Anchor positioning: Chrome 125, Safari 26, Firefox 147 (2026-01), chưa đồng đều → máy iOS cũ cần đường dự phòng |

Kết luận:

- **Loại:**
  - Tailwind Plus Elements: giấy phép thương mại, cấm trình dựng trang.
  - Web Awesome: shadow DOM, nặng.
  - Flowbite: không dùng `<dialog>`, khởi tạo lại gắn listener trùng.
  - Preline bản đầy đủ: 98,5 kB, vượt ngân sách.
- **Hợp nhất với theme hiện tại** là cách **"nền tảng web trước + bộ CSS không JS"**:
  - **daisyUI 5** cho giao diện component (nút, badge, tabs, accordion, menu xổ, modal trên `<dialog>`): 0 JS, MIT, không dependency, map token `--vani-*`, dùng prefix để không đụng class `vani-*`.
  - Hành vi còn thiếu (phím mũi tên trong menu xổ, đóng khi bấm ra ngoài) viết JS thuần nhỏ, như `mountAccountMenu`, hoặc lấy JS từng component của **Basecoat** (0,5–2,4 kB).
- **Preline chọn lọc (phương án B bên dưới)** vẫn làm được, nhưng tốn dung lượng hơn: dropdown 12,6 kB gz so với 2,4 kB của Basecoat. Giấy phép cũng ràng buộc hơn (Fair Use).
- **Alpine** chỉ đáng dùng nếu muốn đổi cả cách viết JS của theme. Đây không phải mục tiêu của việc này.



Ghi chú 2026-12-11: số liệu daisyUI ở bảng trên (CSS "0 JS, chỉ sinh cho class được dùng") sai cho component — daisyUI sinh toàn bộ CSS component có trong `include`; xem Quyết định.

## Kết quả

2026-12-11, commit trên `main` (mỗi bước một commit):

| Bước | Commit | Nội dung |
|---|---|---|
| 1 | d07478fe | Test đặc tả giao diện nền; thử và gỡ daisyUI |
| 2 | 9a0dcb6d | `vani-button`, `vani-button-outline` |
| 3 | 727a8f27 | Menu chính: Basecoat `navigation-menu` (Core 0.5.209) |
| 4 | 3fef87fe | Tóm tắt checkout: `<details>` (0.5.210) |
| 5 | 92f36673 | Nhóm bộ lọc: `<details open>`, `vani-summary` (0.5.211) |
| 6 | 0d4b8b77 | Menu tài khoản: `<details>` (0.5.212) |
| 7 | 9581a20e | `vani-input`, gỡ CSS chết |
| 8 | 115af9dd | `vani-badge` (0.5.213, wishlist 1.6.1) |
| 9 | 1df61bf7 | `ThemeUiConventionsTest` |
| 11 | b5ed179c | `storefront.md` §5c |

Tổng (gốc → cuối, chưa nén / gz): JS 45,1 KB / 14,8 kB → 53,2 KB / 17,6 kB (+2,8 kB gz, trần plan +8); CSS 96 650 → 97 677 byte / 18,2 → 18,3 kB (trần 98 304 byte, còn 627 byte). Basecoat dùng đúng một component (`navigation-menu`); bốn chỗ còn lại dùng phần tử gốc (`<details>`) nên bớt JS tự viết thay vì thêm. Test: browser 121 → 133, Architecture 123 → 125; bộ đầy đủ 2753 (2750 qua, 3 bỏ qua).

Còn để ý: CSS sát trần 96 KB chưa nén — thêm giao diện sau này cần gỡ CSS cũ hoặc xem lại ngân sách (đo gz chỉ 18,3 kB).
