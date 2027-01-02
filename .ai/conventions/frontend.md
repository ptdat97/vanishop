# Quy ước giao diện

Hai giao diện, hai bộ luật. Skill Boost dùng kèm: `inertia-vue-development`, `tailwindcss-development`.

## Admin — Inertia v3 + Vue 3 + TypeScript

- Trang ở `modules/<M>/resources/js/Pages/<Khu>/<Trang>.vue` (plugin: `custom/{plugin,plugin-base}/<P>/Resources/js/Pages/`), `<script setup lang="ts">`, một phần tử gốc. Server: `Inertia::render('<Module>::<Khu>/<Trang>', [...])`.
- **Dùng bộ chung `@admin`** (`resources/js/admin/`) — `AdminUiTest` chặn phần tử thô và hộp thoại trình duyệt:

| Cần | Dùng |
|---|---|
| Bảng, phân trang, lọc/sắp xếp theo URL | `Components/DataTable.vue` (`:list` → trạng thái "không khớp bộ lọc" + Xoá bộ lọc), `Pagination.vue` (`:page` = props `ListPage::props()` ở server), `list.ts` (`useListQuery` → `filtered`/`clear`, `nextSort`; nhớ URL danh sách để `PageHeader :back-url` quay về đúng bộ lọc), `ListFilterBar.vue` (thanh lọc: ô tìm + bộ lọc trong slot, chip bộ lọc đang áp từ `filterChips`/`extensionChips` của `listFilters.ts`, nút Xoá bộ lọc), `StatusTabs.vue` (tab trạng thái/hàng đợi kèm số đếm do server tính, đặt trên thanh lọc; `needsAction` tô nổi số việc chờ) |
| Tiêu đề trang, nút, panel | `PageHeader.vue` (`back-url` mũi tên quay lại, slot `#badges`), `AdminButton.vue`, `AdminPanel.vue`, `styles.ts` (`primaryButton`, `inputClass`, `compactButton` cho nút nhỏ trong dòng/thẻ…) |
| Biểu tượng (đóng, mũi tên, lịch, cảnh báo, thư mục…) | `Icon.vue` (`name` theo tên Lucide, cỡ theo `class`; thiếu hình thì thêm vào danh sách trong file), không gõ ký tự × › ▾ ✓ hay emoji làm biểu tượng; nút chỉ có biểu tượng phải có `aria-label`. Mũi tên trong câu ("cũ → mới") và phím tắt thì giữ. Thêm nhóm menu hoặc mục cấp 1 mới thì khai biểu tượng ở `ICONS` trong `AdminLayout.vue` |
| Lưu/Xoá form tạo/sửa | `FormSaveBar.vue` — thanh dính đáy (`processing`, `dirty`, `form`, `deletable`, `delete-hint`, slot `#start`) |
| Tab trang con của mục menu | `ModuleTabs.vue` — layout tự vẽ từ `navigationTabs` ở trang danh sách (khai báo `AdminNavigation::tab()` ở server); trang không tự dựng tab |
| Ô nhập | `FormField.vue` (`required` → dấu *; tự gắn nhãn), `MoneyInput.vue` (số tiền, nhóm nghìn + ký hiệu), `PriceInput.vue` (giá bán, nhập đã/chưa gồm thuế theo cài đặt), `Select.vue`, `Combobox.vue`, `MultiSelect.vue`, `DateInput.vue`, `FileInput.vue`, `SkuPicker.vue` |
| Form tạo/sửa | `forms.ts` → `useAdminForm` (chống gửi lặp, `lockVersion`, cảnh báo rời trang) |
| Xác nhận / hỏi lý do | `confirm.ts` → `confirmAction`, `promptFields` (không `window.confirm`) |
| Thông báo | `toast.ts` → `toast()`; flash từ server tự thành toast — trang không tự vẽ khung lỗi chung. Thao tác hàng loạt có mục bị bỏ qua → `BulkResultDialog` tự mở (server: `BulkResult`); báo ngay trong hộp thoại xem trước → `SkippedItems.vue` |
| Chép vào bộ nhớ tạm | `clipboard.ts` → `copyText()` (chạy cả khi trang mở qua HTTP) |
| Nhập file theo dòng (tồn, giá, mã vận đơn) | `Components/ImportPreview.vue`: trang xem trước rồi mới ghi; server giữ dữ liệu theo token dùng một lần (`DurableCache`), bỏ qua dòng đã đổi sau khi xem trước và báo bằng `BulkResult` |
| Tiền, ngày | `MoneyText.vue`, `money.ts` (`useMoney`; dòng có tiền tệ riêng thì truyền `currency`, trang của một đơn thì `provideCurrency`), `datetime.ts` — không ghi cứng `₫`/`vi-VN` |
| Trạng thái | `StatusBadge.vue`; nhãn do server dịch qua `<module>::labels` (không bảng nhãn trong Vue) |
| Kéo-thả | `Sortable.vue` (chỉ component này được import thư viện kéo-thả) |
| Gọi JSON ngoài Inertia | `http.ts` (`getJson`, `postJson`, `uploadJson`) |
| Chỗ plugin chèn vào trang | `Components/Extensions/*` (`ExtensionActions`, `ExtensionFilters`, `ExtensionTools`) |

- Mở trang từ `DataTable`: dòng có một trang đích chính → `:row-url="(row) => …"` (cả dòng bấm được), không thêm `Link` trùng đích trong ô. `Link`/`a` trong ô chỉ cho trang khác trang đích chính, hoặc khi dòng không có trang đích rõ ràng (nhiều thao tác, sửa tại chỗ). `row-click` chỉ cho thao tác không đổi trang (`AdminUiTest`).
- Chữ: `t('<module>::admin.<trang>.<khoá>')` từ `@admin/i18n`; khoá nằm trong `resources/lang/{vi,en}/admin.php` của module.
- Không `structuredClone` props Inertia (Proxy → `DataCloneError`).
- Popup: `Dialog.vue` / `FullscreenDialog.vue`; bảng trượt từ phải `Offcanvas.vue` (Dialog `size="offcanvas"`, cùng tầng 50) cho biểu mẫu thao tác phụ của trang: nhập file, thao tác hàng loạt, hoàn tiền, ảnh một SKU… — không chèn form bật/tắt lên đầu/cuối danh sách; nút chính đặt ở `#footer` (`<button type="submit" form="…">`). Dialog giữa màn hình (`large`) chỉ cho nội dung cần bề ngang: thư viện ảnh, chọn SKU, bảng xem trước. Lớp nổi tự viết theo tầng z-index ở `styles.ts` (50 popup, 60 hộp xác nhận và toast, 70 `popupClass`). Không dựa vào thứ tự DOM: mọi lớp teleport vào `body`, và Dialog của trang mount lại (điều hướng Inertia) nằm sau hộp xác nhận của layout.
- Thanh thao tác hàng loạt: đặt nút (kể cả `ExtensionActions` của plugin) trong slot `#bulk` của `DataTable` — bảng tự vẽ thanh dính đáy chỉ khi đã chọn, kèm số đã chọn và "Bỏ chọn"; không đặt hàng nút mờ trước bảng. Ví dụ, kèm xác nhận có hậu quả: `modules/Fulfillment/resources/js/Pages/Shipments/Index.vue`.
- Kiểm: `npm run build`, `npm run test:admin`; hành vi JS mà feature test không với tới → browser test ở `tests/Browser`.

## Storefront — theme Blade `custom/theme/vani-base`

- Storefront **API-first** (R37/ADR-044): endpoint `/api/storefront/v1` có trước hoặc cùng lúc với trang Blade, dùng chung FormRequest và service ([storefront](../../docs/14-storefront/storefront.md), [api](../../docs/06-api/api.md)).
- View không truy vấn DB; view của plugin chỉ in dữ liệu (không gọi lớp Core, không `@php`, không đọc request/session) — `StorefrontTest`.
- Gọi mạng từ JS qua `window.vani.request(...)` (CSRF, locale, hết phiên 419); không `fetch` trực tiếp, không axios.
- URL storefront trong view (theme, plugin) bằng `vani_route()`; slot đã khai báo là public API — theme phải render.
- Chữ: `__('<ns>::<nhóm>.<khoá>')`; theme có `lang/` riêng.
