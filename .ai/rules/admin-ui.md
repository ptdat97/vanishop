---
paths:
  - 'modules/*/resources/js/**'
  - 'custom/plugin/*/Resources/js/**'
  - 'resources/js/admin/**'
---

# Admin UI (Inertia + Vue)

## Component chung
Dùng `@admin/Components/*` và helper `@admin/*` (`useAdminForm`, `confirmAction`, `toast`, `useListQuery`, `useMoney`) — danh sách ở `.ai/conventions/frontend.md`. Không phần tử form thô, không `window.confirm/alert`, không tự vẽ khung lỗi/flash chung, không import thư viện kéo-thả ngoài `Sortable.vue` (`AdminUiTest`).

Trang con của một mục menu (vd. Kho: Tồn kho, Phiếu nhập, Kiểm kê) khai báo tab ở server bằng `AdminNavigation::tab()` (plugin: `adminMenuTab()`); layout tự vẽ thanh tab ở trang danh sách và sáng mục sidebar. Không đặt nút chuyển sang trang con ở `PageHeader` — `PageHeader` chỉ chứa thao tác (Thêm, Xuất, In, Huỷ phiếu…).

Trang chi tiết/tạo/sửa (không có thanh tab): quay lại danh sách bằng `PageHeader :back-url` (mũi tên cạnh tiêu đề; URL danh sách giữ bộ lọc nếu có) — không nút "Danh sách/Quay lại", không dòng chữ nhỏ trên tiêu đề; badge trạng thái ở slot `#badges`, không lặp trạng thái ở `subtitle`. Form tạo/sửa lưu bằng `FormSaveBar` (thanh dính đáy: Xoá bên trái, nhắc chưa lưu + Lưu bên phải; form có `id`, thanh đặt cuối trang với `form="<id>"`); thao tác trạng thái (Huỷ phiếu, Dừng chiến dịch, Khoá tài khoản…) ở `PageHeader`.

Mở trang từ `DataTable` bằng `row-url` trên cả dòng; `Link`/`a` trong ô chỉ cho đích khác hoặc dòng phức tạp; `row-click` chỉ cho thao tác tại chỗ.

## Chữ và định dạng
`t('<module>::admin.<trang>.<khoá>')`; khoá đủ `vi`/`en` trong `resources/lang/{vi,en}/admin.php`. Không ghi cứng ngôn ngữ, `₫`, bảng nhãn trạng thái (server dịch qua `<module>::labels`). Không ghi id/mã plugin trong giao diện Core. Chữ cố định trong template (nội dung thẻ, `title`/`label`/`placeholder`/`aria-label`…) bị `AdminUiTest` chặn, kể cả chữ không dấu; thuật ngữ giữ nguyên (SKU, Email…) thêm vào danh sách cho phép của test.

## Form
Form tạo/sửa dùng `useAdminForm`, truyền `lockVersion` khi có `lock_version`. Không `structuredClone` props Inertia.

Ô nhập đặt trong `FormField` (tự gắn nhãn với ô, nối gợi ý/lỗi). Ô server bắt buộc (`required`) và có thể để trống → `FormField required` (dấu * đỏ); không ghi "(bắt buộc)" hay "*" trong nhãn; ô server tự điền khi để trống (mã, đường dẫn) không đánh dấu. Số tiền nhập bằng `MoneyInput` (v-model số nguyên minor unit), không `input type="number"`; nhãn không kèm ký hiệu tiền.

## Kiểm
`npm run build`; logic TS thuần → `npm run test:admin`; hành vi JS feature test không với tới → `tests/Browser`.
