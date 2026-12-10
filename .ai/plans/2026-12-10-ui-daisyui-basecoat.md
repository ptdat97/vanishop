# Thư viện UI cho theme `vani-base`: daisyUI 5 (CSS) + Basecoat (JS từng thành phần)

- Ngày: 2026-12-10
- Yêu cầu, theo thứ tự:
  - "lên plan tích hợp Preline UI cho vanishop/custom/theme/vani-base"
  - "hãy đánh giá các thư viện khác"
  - "chọn daisyUI + Basecoat, viết lại plan chi tiết"
- Trạng thái: Đang làm — Owner duyệt bước 0 (2026-12-10): cả 5 câu hỏi đồng ý.

## Mục tiêu

1. Theme có một bộ thành phần giao diện thống nhất (nút, ô nhập, badge, tab, accordion, menu xổ, modal…) thay cho chuỗi class Tailwind lặp ở nhiều view. Ví dụ: `rounded-md bg-primary px-4 font-medium text-white` lặp 15 chỗ.
2. Thêm hành vi truy cập được (a11y) còn thiếu:
   - menu chính cấp 2–3 hiện chỉ có CSS rê chuột / focus, chưa có `aria-expanded` và phím mũi tên;
   - tab, accordion có điều hướng bằng bàn phím.
3. Không đổi hành vi nghiệp vụ, không vượt ngân sách JS/CSS, trang vẫn dùng được khi không có JS. Plugin và theme con không phải sửa.

## Phân tích

### Hiện trạng (đo 2026-12-10, `npm run build`)

- JS storefront: 14,8 kB gz + preload helper 0,7 kB gz. CSS: 18,2 kB gz. Ngân sách `StorefrontMobileBudgetTest`: JS ≤ 64 KB, CSS ≤ 96 KB mỗi trang.
- `css/app.css`:
  - `@import 'tailwindcss'`;
  - `@source` quét view theme, `modules/Storefront/resources/views` và view plugin;
  - `@theme` map token theme → `--color-primary: var(--vani-color-primary, …)`, `--color-surface`, `--color-foreground`, `--color-subtle`, `--color-border`, `--color-danger`, `--radius-theme`…
- **Lớp class `vani-*` là hợp đồng thực tế với plugin.** View plugin đang dùng:
  - `vani-prose` (12 chỗ);
  - `vani-text-link` (5);
  - `vani-button-primary` (2);
  - `vani-bottom-nav-*` (wishlist).
- **Class trùng tên với daisyUI:** 44 class trong view theme/plugin trùng tên component daisyUI (`link`, `label`, `list`, `menu`, `badge`, `card`, `tab`…). daisyUI **bắt buộc dùng tiền tố**.
- **Thành phần tương tác hiện có** (bảng đầy đủ ở phần so sánh): `<dialog>` gốc cho drawer / modal / giỏ mini / tìm kiếm / menu di động; menu chính chỉ CSS; menu tài khoản JS thuần; tab dọc danh mục tự viết; `<details>` ở PDP và đổi trả; nút mở tóm tắt checkout tự viết; notification / toast; Swiper, PhotoSwipe nạp khi cần.

### daisyUI 5.8.3 (MIT, không dependency, chỉ CSS lúc build)

- **Khai báo trong `css/app.css`:**
  - `@plugin "daisyui" { prefix: "ui-"; include: <danh sách>; logs: false; }` — `include` lọc theo tên mục, gồm cả mục nền (`reset`, `rootcolor`, `rootscrolllock`, `rootscrollgutter`, `scrollbar`, `svg`, `properties`). Chỉ liệt kê component cần, **không** đưa `reset` (trùng preflight Tailwind) hay `rootcolor` / `scrollbar` (đổi nền / thanh cuộn của trang).
  - `@plugin "daisyui/theme" { name: "vani"; default: true; … }` — biến của daisyUI trỏ vào token theme.
- **Map token**, một nguồn là `--vani-*`:

| Biến daisyUI | Trỏ vào |
|---|---|
| `--color-base-100` | `--color-surface` |
| `--color-base-200` | `--color-subtle` |
| `--color-base-300` | `--color-border` |
| `--color-base-content` | `--color-foreground` |
| `--color-primary` / `-content` | `--vani-color-primary` / trắng |
| `--color-neutral` | primary |
| `--color-error` | `--color-danger` |
| `--radius-box` / `--radius-field` / `--radius-selector` | `--radius-theme` |

- **Bỏ hiệu ứng mặc định của daisyUI:** đặt `--depth: 0`, `--noise: 0`.
- **Lưu ý `--color-primary`:** `@theme` của Tailwind cũng định nghĩa biến này. Theme `vani` của daisyUI phải đặt **cùng giá trị** (`var(--vani-color-primary)`), không đặt màu riêng.
- **CSS chỉ sinh cho class `ui-*` thực sự xuất hiện** trong các file `@source` quét. `@source` đang quét cả view plugin: plugin dùng `ui-*` thì CSS vẫn sinh, nên phải chặn bằng quy ước và test (bước 9).
- **Component gốc:**
  - `ui-modal` dùng `<dialog>`;
  - `ui-collapse` dùng `<details>`;
  - `ui-dropdown` dùng popover / `<details>` / focus;
  - `ui-tabs` có biến thể radio (không JS).
- **`@apply` được class daisyUI** (`@apply ui-btn ui-btn-primary`). Lớp `vani-*` dựng lại trên daisyUI mà vẫn giữ tên.

### Basecoat 1.4.5 (MIT, không dependency): chỉ lấy JS, không lấy CSS

- **Cách dùng:** `basecoat-css/basecoat` là lõi (1,6 kB gz) với `window.basecoat.register`, tự khởi tạo bằng `MutationObserver`, nên tự gắn vào HTML dựng lại bằng `innerHTML`. Các component gọi `register` khi import. File là IIFE, import để lấy side effect. Thứ tự import: lõi trước, component sau.
- **Component cần, kèm kích thước gz và markup chúng đòi:**
  - `navigation-menu` 2,0 kB: `.navigation-menu > ul > li > button` + `[data-popover]` cạnh nút. Mục cấp 1 có con phải là **`<button>`** (không phải link), có `aria-expanded`, phím mũi tên, Escape, rê chuột.
  - `dropdown-menu` 2,4 kB: `.dropdown-menu`, nút + `[data-popover]` + `[role=menu]`.
  - `tabs` 0,8 kB: `.tabs` + `role=tablist/tab/tabpanel`.
  - `accordion` 0,5 kB: `.accordion > details`, đóng mục khác khi mở một mục.
  - `popover` 0,8 kB.
- **Không dùng Basecoat CSS.** Class hook của nó (`navigation-menu`, `dropdown-menu`, `tabs`, `accordion`) chỉ là móc cho JS. Giao diện vẫn từ daisyUI / `vani-*`.
- **Dự kiến JS thêm:** lõi + navigation-menu + tabs + accordion ≈ 5 kB gz. Có thêm dropdown-menu thì ≈ 7,5 kB gz. Một phần bù lại bằng việc bỏ code tự viết (`mountAccountMenu`, toggle checkout).

### Nguyên tắc thiết kế

1. **Lớp `vani-*` là API ổn định.**
   - Plugin và theme con chỉ dùng `vani-*`.
   - `ui-*` (daisyUI) và class móc Basecoat chỉ nằm trong view theme `vani-base` và CSS theme.
   - Class `vani-*` hiện có giữ nguyên tên, chỉ đổi phần ruột (`@apply ui-…`).
2. **Phần tử gốc trước:** giữ `<dialog>`, `<details>`; Basecoat chỉ thêm hành vi.
3. **Không JS vẫn dùng được:** menu cấp 2–3 vẫn mở bằng `focus-within`; tab có đường dự phòng (radio của daisyUI hoặc hiện hết); accordion là `<details>`.
4. **Không làm:** thay `<dialog>` của drawer / modal / giỏ mini bằng `ui-drawer` / `ui-modal` dạng checkbox; thay Swiper / PhotoSwipe; dùng `ui-toast` / `ui-alert` thay partial notification / toast (mới làm xong); dùng Basecoat `drawer`, `toast`, `select`, `date-picker`, `chart`, `command`.

### Hợp đồng bị đụng

- Không đụng `#[PluginApi]`, Contracts, Events, Storefront API, hooks hay slot.
- **Markup partial theme đổi:** menu, account-menu, checkout-summary-toggle, listing-filters, PDP… Theme con override các partial này cần biết, nên ghi CHANGELOG-extension (mục theme) ở bước nào đổi markup.
- `vani-*` giữ tên.

### Rủi ro và cách giữ

| Rủi ro | Cách giữ |
|---|---|
| Class trùng tên với daisyUI | Tiền tố `ui-`; `include` chỉ liệt kê component dùng; test CSS build không chứa selector daisyUI không tiền tố (bước 1) |
| daisyUI đổi nền / thanh cuộn / khoá cuộn trang | Không đưa `rootcolor`, `scrollbar`, `reset` vào `include`. `rootscrolllock` chỉ cần khi dùng `ui-modal` / `ui-drawer` (không dùng) |
| Biến `--color-*` trùng giữa `@theme` và theme daisyUI | Theme `vani` trỏ cùng token; test so màu nút chính trước / sau |
| `navigation-menu` đòi mục cấp 1 có con là `<button>` → mất link tới trang danh mục cha | Trong panel thêm link "Xem tất cả {tên}" (khoá dịch). Không JS: nút vẫn mở bằng `focus-within`; link cha nằm trong panel |
| Script Basecoat (IIFE) vào bundle Vite | Import side effect trong `js/app.js`, đo bundle. Nếu cần chỉ ở một trang thì nạp động như `loadVendor` |
| Giao diện đổi ngoài ý muốn | Mỗi bước chụp ảnh trước / sau ở 375 / 1280 px; test trình duyệt hiện có giữ kỳ vọng |
| Ngân sách | Đo JS/CSS gz từng trang mỗi bước; trần đề xuất: JS +8 kB gz, CSS +6 kB gz cả kế hoạch |

## Các bước

Quy trình mỗi bước:

1. Viết test trình duyệt hoặc feature đặc tả hành vi hiện tại, chạy xanh trên code cũ.
2. Đổi sang daisyUI / Basecoat.
3. Đo JS/CSS gz (trang chủ, danh mục, PDP, giỏ, checkout, tài khoản), chụp ảnh 375 / 1280 px trước và sau.
4. Chạy test đầy đủ.
5. Commit riêng.

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 0 | **Owner duyệt** (2026-12-10: đồng ý cả 5): thêm `daisyui@5.8.3` và `basecoat-css@1.4.5` (devDependencies, ghim bản chính xác); tiền tố `ui-`; trần ngân sách; thứ tự bước | `package.json` | — | ✅ |
| 1 | **Hạ tầng CSS**: cài daisyUI; `@plugin "daisyui"` (prefix `ui-`, `include` tạm rỗng hoặc chỉ `button`), `@plugin "daisyui/theme"` tên `vani` map token như bảng trên, `--depth: 0`, `--noise: 0`. Đo CSS khi chưa dùng class nào: chỉ được tăng biến theme | `package.json`, `css/app.css` | Feature: CSS build không có selector daisyUI thiếu tiền tố (`.btn`, `.menu`, `.link`…), không đổi `html` / `body` (nền, thanh cuộn). Browser: màu nền / chữ / nút chính trang chủ giữ nguyên | ⬜ |
| 2 | **Nút và link**: `vani-button-primary` → `@apply ui-btn ui-btn-primary` + chỉnh chi tiết theo phong cách hiện tại. Thêm `vani-button-secondary`, `vani-button-ghost` nếu có ≥ 2 chỗ dùng; thay 15 chuỗi `rounded-md bg-primary px-4 …` lặp trong view theme. `vani-text-link` giữ (có thể `@apply ui-link`) | `css/app.css`, view theme có nút | Browser hiện có (giỏ, checkout, voucher); ảnh trước / sau; `StorefrontMobileBudgetTest` | ⬜ |
| 3 | **Ô nhập**: `vani-checkout-input` và ô nhập ở giỏ / tài khoản / voucher → `ui-input`, `ui-select`, `ui-textarea`, `ui-fieldset`. Giữ `id`, `name`, `aria-*`, `autocomplete`; giữ cỡ chữ 16px trên iOS | `css/app.css`, partial checkout / tài khoản / voucher | `CheckoutMobileTest`, test đăng nhập / đăng ký, test lỗi form (`aria-invalid`) | ⬜ |
| 4 | **Badge / chip**: số món giỏ, `vani-bottom-nav-badge`, chip mã giảm giá, nhãn hết hàng → `ui-badge` qua `@apply` trong `vani-*` | `css/app.css`, partial liên quan | Browser hiện có (số món, chip voucher) | ⬜ |
| 5 | **Menu chính cấp 2–3** → Basecoat `navigation-menu` + panel `[data-popover]` dùng `ui-menu` (`@apply`). Mục cấp 1 có con thành `<button>`; panel có "Xem tất cả {tên}". Không JS: giữ `group-focus-within`. Nạp `basecoat-css/basecoat` + `basecoat-css/navigation-menu` trong `js/app.js` | `partials/menu`, `partials/menu-list`, `partials/header/desktop`, `js/app.js`, `lang/*/layout.php` | Browser mới: rê chuột mở / rời đóng; Tab / Enter mở, mũi tên đi giữa mục, Escape đóng và trả focus, `aria-expanded` đúng; không JS vẫn mở bằng focus. `MenuTest` (feature) giữ dữ liệu menu | ⬜ |
| 6 | **Tóm tắt đơn ở checkout (điện thoại)** → `ui-collapse` trên `<details>` (không JS vẫn mở / đóng), bỏ code `data-open` trong `checkout.js` nếu tương đương | `partials/checkout-summary-toggle`, `js/checkout.js` | `CheckoutMobileTest`: thu gọn mặc định, mở / đóng, tổng tiền trên nút; ảnh trước / sau | ⬜ |
| 7 | **Nhóm bộ lọc danh sách** → `<details>` + `ui-collapse` (accordion nhiều mục mở cùng lúc). Giữ nhóm đang mở sau khi `listing.js` dựng lại HTML (lưu tên nhóm, mở lại sau `vani:content-updated`) | `partials/listing-filters`, `js/listing.js` | Browser: mở nhóm → lọc → HTML dựng lại → nhóm vẫn mở, focus trả về nút lọc; số query trang danh mục không đổi | ⬜ |
| 8 | **Menu tài khoản (điện thoại)** → Basecoat `dropdown-menu` (`[role=menu]`, phím mũi tên) và bỏ `mountAccountMenu`. **Chỉ làm nếu** JS tổng không tăng so với bản tự viết, hoặc Owner chấp nhận +2,4 kB gz đổi lấy điều hướng bằng phím | `partials/account-menu`, `js/header.js` | `AccountMenuTest` giữ kỳ vọng (mở / đóng / Escape / bấm ra ngoài / máy tính luôn hiện) + phím mũi tên | ⬜ |
| 9 | **Khoá quy ước bằng test**: view plugin (`custom/plugin/*/Resources/views`) không chứa class `ui-*` hay class móc Basecoat; plugin chỉ dùng `vani-*` | `tests/Architecture/…` (test mới) | Architecture | ⬜ |
| 10 | (Tuỳ chọn, sau khi đo) Tab dọc danh mục chia đôi → Basecoat `tabs` nếu bớt được `mobile-category-nav.js` mà vẫn giữ dữ liệu JSON / API và template | `partials/mobile-category-nav/*`, `js/mobile-category-nav.js` | `MobileCategoryNavTest` | ⬜ |
| 11 | **Tài liệu + giấy phép**: `docs/14-storefront/storefront.md` mục "Thư viện UI"; `CHANGELOG-extension` (partial đổi markup); README theme ghi nguồn daisyUI / Basecoat (MIT) | docs, `custom/theme/vani-base/README.md` | — | ⬜ |

Thứ tự đề xuất: 1 → 2 → 5 → 6 → 7 → 3 → 4 → 9 → 11, sau đó 8 và 10 tuỳ số đo. Bước 1 và 2 làm nền. Bước 5–7 là chỗ được nhiều nhất về a11y.

## Kiểm thử

- Mỗi bước: `vendor/bin/pest --group=browser <file liên quan>` và test mới của bước.
- Trước khi commit:
  - `npm run build`
  - `vendor/bin/pest --group=browser` (hiện 120 test)
  - `php artisan test --parallel --compact` (hiện 2753 test)
  - `php artisan test --compact --testsuite=Architecture`
- Số đo ghi vào Kết quả, theo từng bước:

| Bước | JS gz (trước → sau) | CSS gz (trước → sau) | Ghi chú |
|---|---|---|---|
| Gốc | 15,5 kB | 18,2 kB | 2026-12-10 |

## Docs cần cập nhật

- `docs/14-storefront/storefront.md`:
  - thư viện UI;
  - quy ước `vani-*` (API cho plugin / theme con) và `ui-*` (nội bộ theme);
  - Basecoat khởi tạo tự động, khi nào thêm component.
- `docs/04-extension/CHANGELOG-extension.md`: partial nào đổi markup (theme con).
- `custom/theme/vani-base/README.md`: ghi nguồn thư viện.

## Câu hỏi cần Owner quyết (bước 0)

1. Đồng ý thêm `daisyui@5.8.3` + `basecoat-css@1.4.5` (ghim bản, devDependencies)?
2. Tiền tố class daisyUI: `ui-` (đề xuất)?
3. Trần ngân sách cả kế hoạch: JS +8 kB gz, CSS +6 kB gz?
4. Menu chính: mục cấp 1 có con thành nút mở panel, link danh mục cha chuyển vào panel ("Xem tất cả …") — đồng ý?
5. Bước 8 (menu tài khoản sang Basecoat, +2,4 kB gz): làm hay bỏ?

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


## Kết quả

(điền khi xong)
