# ADR-039 — Bộ component Admin trên Reka UI (headless) + Tailwind

- Trạng thái: Accepted · Ngày: 2026-11-04 · Người quyết định: Owner
- Bổ sung: [ADR-017](ADR-017-admin-ui-inertia.md) (Inertia + Vue 3 + TypeScript + Tailwind 4). Liên quan: R25 (dependency phải được duyệt), R23 ([clean-room](../01-principles/clean-room-license.md)), [ADR-030](ADR-030-extension-surface-v2.md) (mở rộng màn hình Admin bằng dữ liệu).

## Context
Admin có 59 trang (module + plugin) nhưng chưa có bộ component dùng chung, chỉ có chuỗi class trong `@admin/styles` và `FormField`. Đếm ngày 2026-11-04: 37 trang tự viết `<table>`, 22 trang dùng `confirm()`/`prompt()` của trình duyệt, 19 trang ghi cứng nhãn trạng thái, 10 trang tự định dạng tiền bằng `vi-VN`/`₫` (arch test chặn ghi cứng thị trường mới quét `.php`), phân trang chỉ có trước/sau, không có dialog, combobox, chọn ngày; `aria-*` có ở 3 trang. Trang plugin cũng import `@admin/*` nên các component này đã là API của plugin trên thực tế.

## Problem
Chọn nền tảng component cho Admin: đủ widget phức tạp (dialog, select, combobox, phân trang, toast, chọn ngày), truy cập được bằng bàn phím, không phá hệ style Tailwind và không khoá trang plugin vào một thư viện.

## Decision
1. **Reka UI** (`reka-ui`, headless, MIT) làm nền cho widget có hành vi phức tạp; style bằng Tailwind theo token hiện có (indigo/slate). Dependency được duyệt (R25): `reka-ui`, `@internationalized/date` (cho `DateInput`).
2. **Chỉ `resources/js/admin/Components` được import `reka-ui`.** Trang của module và plugin dùng bộ component `@admin/Components` — đây là API UI công khai cho plugin ([CHANGELOG-extension](../04-extension/CHANGELOG-extension.md)). Kiểm tra: `tests/Architecture/AdminUiTest.php`.
3. Bộ component: `DataTable` (cột, slot `head-<key>`/`cell-<key>`/`expanded`/`footer`, cột + chọn dòng của extension, `rowKey`, `bare`), `Pagination` (số trang), `Select` (chuỗi/số/boolean, lựa chọn rỗng), `MultiSelect`, `Combobox`, `DateInput` (ngày hoặc ngày giờ, cùng định dạng `datetime-local`), `StatusBadge`, `MoneyText`, `ConfirmDialog` + `confirmAction()`/`promptFields()` (thay `confirm()`/`prompt()`), `Toaster` + `toast(message, tone)` của `@admin/toast` (mọi thông báo — thành công, lỗi chung trong `GENERAL_ERROR_KEYS` như `errors.business`, cảnh báo — gắn trong `AdminLayout`; từ 0.4.32 trang không tự vẽ khung lỗi chung/flash, arch test chặn), `FullscreenDialog` (popup toàn màn hình, 0.4.31), `Offcanvas` (bảng trượt từ phải cho biểu mẫu thao tác phụ: nhập file, thao tác hàng loạt, hoàn tiền). Helper: `@admin/money` (`useMoney`), `@admin/datetime` (`useDateTime`), `@admin/options`.
4. **Không ghi cứng thị trường ở client.** Nhãn trạng thái của module Core do server dịch: mỗi module có lang `labels.php` (`<module>::labels`), controller gửi prop `labels`. Tiền định dạng theo `app.money` (`MoneyFormatter::rules()`), ngày giờ theo `app.clock` (múi giờ + mẫu của `StoreClock`) — cùng kết quả với server. Plugin giữ nhãn riêng trong plugin.
5. Mở trang từ bảng: `rowUrl` trên cả dòng; liên kết trong ô chỉ cho đích khác (0.5.246). Lọc, sắp xếp, phân trang vẫn ở server (Inertia); `DataTable` không dùng thư viện bảng (TanStack Table) ở đợt này.

## Alternatives
- **Element Plus**: đủ component, nhân viên quen từ VaniCommerce; nhưng có hệ style riêng không nằm trong `@layer` (đè utility Tailwind 4), bundle thêm khoảng +195 KB gzip (đo 12 component, nạp theo nhu cầu), kéo theo `lodash`, `dayjs`, `async-validator`. Loại.
- **PrimeVue 5** (theme hoặc unstyled + Tailwind): nhiều component nhất (DataTable, CascadeSelect, TreeTable) nhưng nặng nhất (+214 KB gzip cùng bộ đo) và vừa lên major. Giữ làm phương án dự phòng nếu cần bảng phức tạp phía client.
- **Nuxt UI 4**: xây trên Reka + Tailwind nhưng kéo plugin Vite, tự import và nhiều peer dependency. Loại.
- **Tự viết toàn bộ không thư viện**: tốn công cho focus trap, điều khiển bàn phím, vị trí popover. Loại.
- **Element UI**: chỉ chạy Vue 2, đã ngừng phát triển. Loại.

### Hoàn thành (Core 0.3.56)
Mọi trang Admin của module và plugin đã dùng bộ component. `tests/Architecture/AdminUiTest.php` khoá: chỉ `@admin/Components` import `reka-ui`; không `vi-VN`/`₫`/`Intl.*`/`toLocale*()` ngoài helper; không `<select>`, `<table>`, `type="date|datetime-local"`, `confirm()`/`prompt()`/`alert()` trong trang và component của module/plugin; module Core không có bảng nhãn viết cứng.

### Bổ sung 2026-11-11 — Drag & Drop Engine (`Sortable`)
- Dependency được duyệt (R25, Owner chọn): **`vuedraggable` 4.1** (MIT, kéo theo `sortablejs` 1.14, MIT) — kéo-thả bằng chuột/cảm ứng, cuộn khi kéo sát mép, kéo giữa các danh sách lồng nhau.
- `@admin/Components/Sortable.vue` + `SortHandle.vue` là cơ chế sắp xếp duy nhất của Admin: danh sách dọc, lưới, cây nhiều cấp (`children-key`, `max-depth`). Thư viện không có phần nào thì component bổ sung: sắp xếp bằng bàn phím trên tay nắm (↑ ↓, lưới ← →, cây → thụt vào / ← thụt ra) kèm thông báo `aria-live`, và chặn thả vượt số cấp tối đa — phép toán thuần ở `resources/js/admin/dnd/tree.ts` (`npm run test:dnd`).
- Như `reka-ui`: **chỉ `Sortable.vue` được import `vuedraggable`/`sortablejs`**; trang module/plugin không tự viết `draggable=`, `@dragstart` hay nút Lên/Xuống. Kiểm tra: `tests/Architecture/AdminUiTest.php`.
- Đã chuyển: page builder trang chủ, menu (cây), bộ lọc danh sách, video sản phẩm, `MediaField` nhiều ảnh, sản phẩm trong bài viết (`vani.cms`), ảnh lookbook (`vani.lookbook`), khối bảng size (`vani.size-chart`).

### Bổ sung 2026-12-17 — Biểu đồ và ngân sách JS ([ADR-058](ADR-058-admin-charts-bundle-budget.md))
- Dependency được duyệt: `echarts` + `vue-echarts`. Chỉ `@admin/Components/Charts` import; `AdminChart` nạp lười, trang dùng `InsightView` (dữ liệu `Metric`/`Series`/`Breakdown`/`Heatmap`/`Table`). Bộ chọn kỳ dùng chung: `Insights/PeriodPicker`.
- Ngân sách gzip: JS mọi trang Admin ≤ 200 KB, mỗi chunk nạp theo trang ≤ 350 KB (`tests/Architecture/AdminBundleBudgetTest.php`).

### Bổ sung 2026-12-17 — Cài đặt bảng của `DataTable`
- Nút "Cài đặt bảng" cuối dòng tiêu đề (`TableSettingsMenu`, Reka `DropdownMenu`): ẩn/hiện cột (cột đầu và cột `actions` luôn hiện; cột khai `hidden` ẩn mặc định, `hideable: false` luôn hiện; cột plugin cũng chọn được) và mật độ dòng Thoáng/Gọn (dùng chung mọi bảng). Lưu theo nhân viên trên trình duyệt (`@admin/tableSettings`, localStorage). Tự bật cho bảng danh sách có `list` (khoá = tên trang Inertia); bảng khác truyền `tableId`, `:table-id="false"` để tắt.
- Cột đầu (và ô chọn dòng) cố định khi cuộn ngang.
- Điện thoại (< 640px, 2026-12-23, L104): `DataTable` vẽ mỗi dòng thành một thẻ, không cuộn ngang — cột đầu là tiêu đề thẻ (cột đầu không nhãn là ảnh, đứng cạnh tiêu đề), các cột có nhãn xếp hai cột, cột không nhãn thành hàng nút cuối thẻ, ô trống tự ẩn; tiêu đề bảng còn ô chọn tất cả, nút sắp xếp và cài đặt bảng. Thuần CSS (`.vani-table` trong `resources/css/admin.css`), trang không khai báo gì; cột ô chọn tự vẽ của trang đặt khoá `select` và bọc ô trong `<label>`. Trước đó cột thao tác cố định bên phải che số đơn, số tiền và ô nhập tồn.
- Độ rộng ô nhập (2026-12-23): `controlClass`/`inputClass` rộng 100% ở lớp `components` (`.vani-control`), nên `w-*` trang đặt cạnh nó thắng; trên điện thoại luôn 100%. `Select` không nhận `class` — bọc trong khung có độ rộng. Ô nhập trong bảng phải khai độ rộng, không thì trình duyệt ép hẹp khi bảng chật.
- Chạm: ô chọn dòng 48×44px, nút thao tác trong bảng cao 40px, ô nhập 16px trên màn hình nhỏ/cảm ứng (dưới 16px iPhone tự phóng to trang); nút nhỏ trong thẻ dùng `compactButton` (`@admin/styles`).
- Vẫn không dùng TanStack Table: lọc, sắp xếp, phân trang ở server nên thư viện bảng phía client không thêm được gì; đủ bằng `DataTable` + Reka (không dependency mới).

### Bổ sung 2026-12-18 — Bảng lệnh Ctrl/⌘ + K, phím tắt, tải sau
- Bảng lệnh (`CommandPalette`, Reka `Dialog`): mở bằng Ctrl/⌘ + K hoặc nút "Tìm nhanh" trên thanh đầu. Gõ thì hiện ngay trang khớp trong menu; từ 2 ký tự gọi `GET /admin/search` (`admin.search`, chờ 200 ms sau phím cuối): trang Admin (mục menu + tab trang con, tìm không dấu) và nhóm kết quả của `AdminSearchProvider` theo quyền — Core khai đơn hàng (số đơn, SĐT), sản phẩm (tên, mã), khách (tên, SĐT, email); liên hệ bị che khi thiếu `customers.pii`. ↑/↓ chọn, Enter mở, Ctrl/⌘ + Enter mở tab mới. Đổi từ khoá thì bỏ kết quả cũ ngay để Enter không mở nhầm.
- Phím tắt (`@admin/useShortcut`, hàm thuần trong `@admin/shortcuts.ts`): `mod` là ⌘ trên Mac, Ctrl nơi khác; phím đơn không chạy khi đang gõ trong ô nhập; phím của trang không chạy khi có hộp thoại mở. Chung: Ctrl/⌘ + K, `?` (danh sách phím tắt — `ShortcutHelp`), Ctrl/⌘ + S (Lưu của `FormSaveBar`, mọi form tạo/sửa). Trang đơn: Ctrl/⌘ + Enter chạy bước tiếp theo (luôn hỏi lại), N tới ô ghi chú nội bộ, P in đơn.
- Tổng quan tải ô báo cáo sau khung trang (`Inertia::defer`, prop `widgets`), hiện khung xám nhấp nháy trong lúc chờ.

### Bổ sung 2026-12-18 — Trang chi tiết: lịch sử đơn, số liệu khách và sản phẩm
- Lịch sử đơn dùng `ActivityTimeline`: mới nhất trước, nhóm theo ngày (giờ cửa hàng, server gửi `day`/`time`), nút lọc Trạng thái / Thanh toán / Giao hàng / Ghi chú / Khác (chỉ hiện loại có mục). Ô ghi chú nội bộ đứng đầu lịch sử.
- Thẻ số liệu trên trang chi tiết dùng `InsightCards` (cùng `InsightView` với Tổng quan), prop tải sau `insights`. Trang khách: tổng chi tiêu, số đơn, giá trị TB mỗi đơn, chi tiêu theo tháng 12 tháng (biểu đồ cột). Trang sửa sản phẩm: đã bán và doanh thu 30 ngày so với 30 ngày trước, sparkline theo ngày — do Ordering góp qua `AdminScreen::moduleInsights` vì Catalog đứng trước Ordering; chỉ nhân viên có `orders.view`.

### Bổ sung 2026-12-18 — Rà soát trên điện thoại
- Ô của lưới trong trang (`main .grid > *`) co được nhỏ hơn nội dung (`min-width: 0`, `resources/css/admin.css`): bảng rộng cuộn ngang trong khung, không kéo cả trang rộng hơn màn hình. Nhãn dài kiểu câu không đặt trong `StatusBadge` (không xuống dòng); nếu buộc phải dùng thì cho xuống dòng tại chỗ.
- Dưới `md`: thanh đầu một dòng ("Mở menu", "Tìm nhanh"); ngôn ngữ, xem cửa hàng, hồ sơ và đăng xuất ở cuối menu trượt. Bảng lệnh không hiện gợi ý phím trên màn hình nhỏ/cảm ứng.
- `DataTable` trên điện thoại cố định nút "Cài đặt bảng" ở mép phải; cột thao tác đứng ngay trước nó.
- Phím tắt có Ctrl/⌘ không chạy khi có hộp thoại mở nhưng vẫn chặn việc mặc định của trình duyệt (Ctrl/⌘ + S không mở "Lưu trang").
- Danh sách đơn: thanh thao tác hàng loạt chỉ hiện khi đã chọn, dính đáy như `FormSaveBar`. Trang đơn trên điện thoại: thẻ Trạng thái đơn và Khách hàng lên đầu (hai cột thành `display: contents`, đánh dấu `data-grid-contents` để quy tắc co ô lưới áp cho thẻ con).
- Test: `tests/Browser/AdminMobileLayoutTest.php` (390px).

### Component và style dùng chung

| Thành phần | Cách dùng |
|---|---|
| `AdminButton` | Mặc định là nút phụ với `type="button"`. Chọn `variant="primary"` cho thao tác chính, `variant="danger"` cho thao tác nguy hiểm. Với điều hướng Inertia, đặt một `Link` bên trong `AdminButton as-child` để giữ thẻ liên kết. |
| `AdminPanel` | Khung nền có viền cho Dashboard, Thư viện ảnh và phần mở rộng. Dùng prop `as` khi cần giữ thẻ `section`, `aside` hoặc `form`. Trang tự đặt lưới và khoảng đệm. |
| `ProgressBar` | Thanh tiến độ tải lên dùng chung trong `FileInput` và `MediaManager`. Truyền `value` từ 0 đến 100 và `label` cho công nghệ hỗ trợ. |
| `DataTable` | Bảng danh sách: cột, slot `cell-<key>`, sắp xếp qua server, `rowUrl`, chọn dòng; cài đặt bảng (ẩn cột, mật độ) cho danh sách có `list` hoặc `tableId`. |
| `PageHeader`, `Pagination` | Dùng cho tiêu đề trang và điều hướng trang kết quả. Trang chi tiết/tạo/sửa truyền `back-url` (mũi tên quay lại danh sách) và đặt badge trạng thái ở slot `badges`. Thư viện ảnh dùng `Pagination compact` trong thanh thao tác. |
| `FormSaveBar` | Thanh lưu dính đáy của mọi form tạo/sửa: Xoá bên trái, nhắc thay đổi chưa lưu và nút Lưu bên phải. |
| `FormField`, `MoneyInput` | `FormField` tự gắn nhãn với ô nhập, đánh dấu ô bắt buộc (`required`, dấu *) và ô lỗi. `MoneyInput` nhập số tiền: nhóm nghìn khi gõ, ký hiệu tiền theo cấu hình cửa hàng, giá trị là số nguyên minor unit. |

`@admin/styles` chứa class dùng chung cho nút, khung nội dung, ô nhập và danh sách lựa chọn. `Select`, `Combobox`, `MultiSelect` và `DateInput` dùng cùng style cho vỏ ô nhập và popup. Token màu và bo góc lấy từ `resources/css/admin.css`.

## Consequences
- (+) Một hệ style; widget truy cập được bằng bàn phím; trang plugin độc lập với thư viện bên dưới.
- (+) Bỏ dần `confirm()`/`prompt()`, nhãn trạng thái và định dạng tiền ghi cứng ở từng trang.
- (−) Tự dựng và duy trì phần giao diện của component; Reka không có bảng dữ liệu, upload, cascader (dùng `MediaManager` sẵn có, hai `Combobox` nối nhau).
- (−) JS tăng: tổng toàn bộ build 194,7 → 289,5 KB gzip khi hoàn thành (đo 2026-11-04); `DateInput` (26,6 KB gzip) chỉ tải ở trang có ô ngày.
- (−) `FlashMessage` đã gỡ (0.4.32): thông báo thành công và lỗi chung đều hiện bằng `Toaster`.

## Trade-offs
Chi phí tự dựng phần giao diện của component để giữ một hệ style, bundle nhỏ và ranh giới API UI cho plugin.
