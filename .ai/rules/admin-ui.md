---
paths:
  - 'modules/*/resources/js/**'
  - 'custom/plugin-base/*/Resources/js/**'
  - 'custom/plugin/*/Resources/js/**'
  - 'resources/js/admin/**'
---

# Admin UI (Inertia + Vue)

## Component chung
Dùng `@admin/Components/*` và helper `@admin/*` (`useAdminForm`, `confirmAction`, `toast`, `useListQuery`, `useMoney`) — danh sách ở `.ai/conventions/frontend.md`. Không phần tử form thô, không `window.confirm/alert`, không tự vẽ khung lỗi/flash chung, không import thư viện kéo-thả ngoài `Sortable.vue` (`AdminUiTest`).

Trang con của một mục menu (vd. Kho: Tồn kho, Phiếu nhập, Kiểm kê) khai báo tab ở server bằng `AdminNavigation::tab()` (plugin: `adminMenuTab()`); layout tự vẽ thanh tab ở trang danh sách và sáng mục sidebar. Không đặt nút chuyển sang trang con ở `PageHeader` — `PageHeader` chỉ chứa thao tác (Thêm, Xuất, In, Huỷ phiếu…).

Trang chi tiết/tạo/sửa (không có thanh tab): quay lại danh sách bằng `PageHeader :back-url` (mũi tên cạnh tiêu đề; URL danh sách giữ bộ lọc nếu có) — không nút "Danh sách/Quay lại", không dòng chữ nhỏ trên tiêu đề; badge trạng thái ở slot `#badges`, không lặp trạng thái ở `subtitle`. Form tạo/sửa lưu bằng `FormSaveBar` (thanh dính đáy: Xoá bên trái, nhắc chưa lưu + Lưu bên phải; form có `id`, thanh đặt cuối trang với `form="<id>"`); thao tác trạng thái (Huỷ phiếu, Dừng chiến dịch, Khoá tài khoản…) ở `PageHeader`.

Mở trang từ `DataTable` bằng `row-url` trên cả dòng; `Link`/`a` trong ô chỉ cho đích khác hoặc dòng phức tạp; `row-click` chỉ cho thao tác tại chỗ.

Danh sách bản ghi tăng theo thời gian (mã, chiến dịch, phiếu, lượt chạy…) phân trang ở server, không `->get()` hết hay `limit(100)`: controller dùng `ListPage::perPage($request)` và trả `'pagination' => ListPage::props($page)` (danh sách tự đếm: `ListPage::counted()`), dòng là mảng phẳng (không `data`/`current_page` của paginator); trang vẽ `<Pagination :page="pagination">` (một bộ 30/50/100, có tổng). Có ô tìm theo mã/tên khi nhân viên cần tra một bản ghi. Thanh lọc là `ListFilterBar` (ô tìm đầu tiên, chip bộ lọc đang áp theo props server, `@remove` bỏ một bộ lọc; không tự đặt nút "Xoá bộ lọc" hay chữ "Đang lọc"; bộ lọc nhân viên tự lưu có sẵn trong đó, trang còn ô chưa lưu thì truyền `can-leave`). Lọc/tìm qua `useListQuery` và truyền `:list="list"` cho `DataTable`: lọc không ra dòng thì bảng tự báo "không có kết quả khớp bộ lọc" kèm nút Xoá bộ lọc — `empty-text` chỉ còn câu "chưa có dữ liệu". Tab trạng thái kèm số đếm dùng `StatusTabs` (số đếm và tab cần xử lý do server trả, không tự suy ở Vue); tab giữ khi xoá lọc → `useListQuery(url, { keep: ['status'] })`.

## Chữ và định dạng
`t('<module>::admin.<trang>.<khoá>')`; khoá đủ `vi`/`en` trong `resources/lang/{vi,en}/admin.php`. Không ghi cứng ngôn ngữ, `₫`, bảng nhãn trạng thái (server dịch qua `<module>::labels`). Không ghi id/mã plugin trong giao diện Core. Chữ cố định trong template (nội dung thẻ, `title`/`label`/`placeholder`/`aria-label`…) bị `AdminUiTest` chặn, kể cả chữ không dấu; thuật ngữ giữ nguyên (SKU, Email…) thêm vào danh sách cho phép của test.

## Form
Form tạo/sửa dùng `useAdminForm`, truyền `lockVersion` khi có `lock_version`. Không `structuredClone` props Inertia.

Ô nhập đặt trong `FormField` (tự gắn nhãn với ô, nối gợi ý/lỗi). Ô server bắt buộc (`required`) và có thể để trống → `FormField required` (dấu * đỏ); không ghi "(bắt buộc)" hay "*" trong nhãn; ô server tự điền khi để trống (mã, đường dẫn) không đánh dấu. Số tiền nhập bằng `MoneyInput` (v-model số nguyên minor unit), không `input type="number"`; giá bán cho khách nhập bằng `PriceInput` (v-model là giá đã gồm thuế); nhãn không kèm ký hiệu tiền.

## Kiểm
`npm run build`; logic TS thuần → `npm run test:admin`; hành vi JS feature test không với tới → `tests/Browser`.
