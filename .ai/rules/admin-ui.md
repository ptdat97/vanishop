---
paths:
  - 'modules/*/resources/js/**'
  - 'custom/plugin/*/Resources/js/**'
  - 'resources/js/admin/**'
---

# Admin UI (Inertia + Vue)

## Component chung
Dùng `@admin/Components/*` và helper `@admin/*` (`useAdminForm`, `confirmAction`, `toast`, `useListQuery`, `useMoney`) — danh sách ở `.ai/conventions/frontend.md`. Không phần tử form thô, không `window.confirm/alert`, không tự vẽ khung lỗi/flash chung, không import thư viện kéo-thả ngoài `Sortable.vue` (`AdminUiTest`).

Trang con của một mục menu (vd. Kho: Tồn kho, Phiếu nhập, Kiểm kê) khai báo tab ở server bằng `AdminNavigation::tab()` (plugin: `adminMenuTab()`); layout tự vẽ thanh tab và sáng mục sidebar. Không đặt nút chuyển sang trang con ở `PageHeader` — `PageHeader` chỉ chứa thao tác (Thêm, Xuất, Lưu…).

Mở trang từ `DataTable` bằng `row-url` trên cả dòng; `Link`/`a` trong ô chỉ cho đích khác hoặc dòng phức tạp; `row-click` chỉ cho thao tác tại chỗ.

## Chữ và định dạng
`t('<module>::admin.<trang>.<khoá>')`; khoá đủ `vi`/`en` trong `resources/lang/{vi,en}/admin.php`. Không ghi cứng ngôn ngữ, `₫`, bảng nhãn trạng thái (server dịch qua `<module>::labels`). Không ghi id/mã plugin trong giao diện Core. Chữ cố định trong template (nội dung thẻ, `title`/`label`/`placeholder`/`aria-label`…) bị `AdminUiTest` chặn, kể cả chữ không dấu; thuật ngữ giữ nguyên (SKU, Email…) thêm vào danh sách cho phép của test.

## Form
Form tạo/sửa dùng `useAdminForm`, truyền `lockVersion` khi có `lock_version`. Không `structuredClone` props Inertia.

## Kiểm
`npm run build`; logic TS thuần → `npm run test:admin`; hành vi JS feature test không với tới → `tests/Browser`.
