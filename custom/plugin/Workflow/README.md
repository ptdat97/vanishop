# vani.workflow

Tự động hoá theo sự kiện: luật **"Khi … · Nếu … · Thì …"** cho việc lặp lại, không cần dev ([đặc tả](../../../docs/05-plugin/specs/workflow.md)). Cần Core ≥ 0.5.200 (≥ 0.5.201 để nút "Sửa nội dung" mở sẵn loại tin; Extension API 1.94: bốn event `CustomerRegistered`, `OrderConfirmed`, `PaymentCaptured`, `ReturnRequested` mở cho plugin; `Promotion\Contracts\VoucherPromotions`).

## Quản trị

Admin → Marketing → **Tự động hoá** (quyền `workflow.view`, `workflow.manage`, preset Marketing). Mọi thao tác ghi qua `Gate::authorize` và ghi audit (`workflow.rule.*`, `workflow.runs.*`).

- **Danh sách luật**: tên, "Khi", số lần chạy 30 ngày, số lượt lỗi (bấm để lọc lượt chạy), số lượt đang chờ, bật/tắt. Luật trỏ tới dữ liệu đã xoá (nhóm, danh mục, thương hiệu, khuyến mãi) hiện cảnh báo; hai luật đang bật cùng chuyển nhóm cũng được cảnh báo. **Tạo từ mẫu**: 5 luật ở spec §1, trạng thái tắt; mẫu đã tạo thì không tạo lại.
- **Form luật** (một trang): Khi (10 sự kiện) → Nếu (điều kiện có kiểu, chỉ AND, menu lọc theo sự kiện) → Thì (tối đa 5 bước, kéo để đổi thứ tự), giới hạn số lần, bật/tắt, khoá lạc quan. Luật tắt lưu được khi chưa chọn khuyến mãi/nhóm; bật thì phải đủ.
- **Thử luật**: nhập số đơn (sự kiện về đơn) hoặc SĐT khách (sự kiện khách đăng ký) → từng điều kiện Đúng/Sai và các bước sẽ chạy. Sự kiện vận đơn / huỷ đơn chọn thêm trạng thái vận đơn mới / lý do huỷ giả lập (1.0.1). Không tạo lượt, không gửi tin, không ghi tag.
- **Lượt chạy**: lọc theo luật, trạng thái, khoảng ngày, số đơn, SĐT khách; bấm dòng xem từng bước (thời điểm, kết quả, lý do, lỗi đã lược SĐT/email); **Chạy lại** lượt lỗi (tiếp từ bước lỗi), **Huỷ** lượt đang chờ — có thao tác hàng loạt.
- **Mẫu tin**: mỗi bước "Gửi tin" là một loại tin của Core, mã `vani_workflow_<ULID của bước>` (mã loại tin của Core chỉ nhận `[a-z0-9_]`, nên không dùng dấu chấm như spec §7.4 ghi). Nút **Sửa nội dung** mở Admin → Thông báo → Mẫu tin với `?type=` (Core ≥ 0.5.201): mẫu đã có thì mở để sửa, chưa có thì form tạo mới điền sẵn mẫu mặc định; biến `customer_name`, `order_number`, `order_total`, `order_url`, `voucher_code`, `voucher_expires_at`. Chưa soạn thì gửi mẫu email mặc định.

## Sự kiện, điều kiện, hành động

- Sự kiện: đơn mới, đơn xác nhận, đã thanh toán (online, chuyển khoản, **cả COD đã thu** — chỉ muốn trả trước thì thêm điều kiện phương thức thanh toán), giao thành công, vận đơn đổi trạng thái, đơn hoàn tất, đơn huỷ, khách đăng ký, yêu cầu đổi/trả, đổi/trả xong. Event chỉ mang id; mọi dữ liệu đọc lại qua contract lúc chạy.
- Điều kiện: tổng đơn ≥/≤, phương thức thanh toán, nguồn đơn, danh mục/thương hiệu trong đơn, đơn đầu tiên (`orders_count` ≤ 1), lý do huỷ có chứa, trạng thái mới của vận đơn, nhóm/không nhóm, có/không tag, tổng chi tiêu ≥, số đơn ≥. Sự kiện về đơn (trừ huỷ, đổi/trả) luôn kèm điều kiện ngầm "đơn chưa huỷ, chưa trả hết".
- Ngưỡng tổng đơn nhập bằng tiền tệ của cửa hàng: đơn dùng tiền tệ khác không đạt cả ≥ lẫn ≤ ([ADR-061](../../../docs/19-adr/ADR-061-cross-border-markets.md)).
- Hành động (đúng lệnh nhân viên dùng, `source = system:vani.workflow`): gửi tin (`Notifier`, giao dịch/tiếp thị, khoá `vani.workflow:<lượt>:<bước>`), phát mã riêng (`Vouchers::generate`, 1 mã 1 lượt, hạn N ngày không quá ngày kết thúc khuyến mãi; khách đã có mã **của khuyến mãi đó** thì bỏ qua — tính theo khuyến mãi, không theo luật: hai luật cùng phát một khuyến mãi thì khách chỉ nhận một mã), gắn/gỡ tag (ô nhập gợi ý tag đang dùng qua `CustomerSegments::tags`, Core ≥ 0.5.202; gõ tag mới được), chuyển nhóm (`CustomerSegments`), ghi chú khách (`CustomerNotes`), ghi chú đơn (`OrderActions::addNote`), chờ 1 giờ – 90 ngày.
- Đơn không gắn khách: bước về khách bị bỏ qua (ghi lý do); "Gửi tin" gửi theo SĐT người nhận của đơn.

## Cách chạy

- Listener (sau commit) chỉ ghi lượt chạy với **khoá chống trùng** rồi đẩy job `ProcessRun` lên hàng đợi `low`. Khoá theo giới hạn số lần: `rule:12|order:345`, `rule:12|customer:67`, `rule:12|shipment:3|to:returned`, `rule:12|return:9`, "mỗi lần xảy ra" theo dấu vân tay event (event phát lại cùng dữ liệu không chạy lần hai).
- Lượt bị bỏ qua vì **lần xét đầu** không khớp điều kiện thì trả khoá (lần sau đủ điều kiện vẫn chạy — vd. luật VIP "mỗi khách một lần").
- Bước Chờ lưu `due_at`; lệnh `vani:workflow:run-due` mỗi phút nhận lượt đến hạn bằng `FOR UPDATE SKIP LOCKED`, kiểm lại toàn bộ điều kiện theo luật mới nhất rồi chạy tiếp. Bước chờ đã bị xoá → "Bỏ qua". Job bị mất (chưa có worker `low`) thì lịch nhận lượt sau 2 phút.
- Mất sự kiện (R40): `vani:workflow:catch-up` hằng giờ tạo lượt cho việc trong 24 giờ qua mà luật chưa nhận được; phạm vi và giới hạn ở [đặc tả §6](../../../docs/05-plugin/specs/workflow.md).
- **Mỗi bước + lưu tiến độ là một transaction** có khoá dòng lượt và kiểm quyền giữ lượt (`running` + `locked_at`, gia hạn mỗi bước). Worker chết giữa bước → rollback; lượt `running` quá 10 phút được lịch nhận lại và chạy bước đó đúng một lần (test giết worker: `custom/plugin/tests/Concurrency/WorkflowRunConcurrencyTest.php`). Các bước chỉ ghi DB; gửi tin thật do job của Notification chạy sau commit. Lớp thứ hai khi bước đã commit: `Notifier` chống trùng theo khoá + kênh, mã kiểm `issuedCustomerIds`, tag/nhóm ghi đè.
- **Phiên bản luật**: lượt chạy theo luật **mới nhất** lúc thực thi; nhật ký ghi `rule_updated` (vN→vM). Đổi sự kiện kích hoạt thì huỷ lượt đang mở.
- Lỗi: mỗi bước thử tối đa 3 lần (1 phút, 5 phút); lỗi cấu hình (khuyến mãi đã tắt, nhóm đã xoá) chuyển "Lỗi" ngay. Luật lỗi không ảnh hưởng đặt hàng, giao hàng, đổi trả.
- Tắt luật: huỷ lượt đang chờ. Tắt plugin: lượt giữ nguyên; bật lại thì lượt quá hạn hơn 24 giờ chuyển "Hết hạn".
- Ẩn danh khách: huỷ lượt đang chờ của khách. Gộp hồ sơ: chuyển lượt và khoá "mỗi khách một lần" sang hồ sơ được giữ.
- Lượt xong/bỏ qua/hết hạn/huỷ quá 90 ngày bị xoá bởi `model:prune` hằng ngày của Core (`WorkflowRun` là `MassPrunable`, khai `prunableModels()`); lượt lỗi giữ đến khi xử lý. Lượt mang khoá theo khách (`rule:12|customer:67`) được giữ, để luật "mỗi khách một lần" không chạy lại.

## Vận hành

Job chạy trên hàng đợi `low` (cuối danh sách ưu tiên): đã có trong `config/horizon.php`, `docker/supervisord.conf` và mẫu supervisor ở [production §6](../../../docs/18-operations/production.md) từ Core 0.5.201. Máy chủ cấu hình worker riêng thì thêm `low` vào cuối `--queue=`.

## Dữ liệu

`plg_workflow_rules` (luật, `actions[].id` là ULID ổn định), `plg_workflow_runs` (lượt chạy: chỉ id đơn/khách/vận đơn, `subject` nhỏ — lý do huỷ, trạng thái vận đơn — và `log` từng bước; trạng thái thêm `running` khi worker đang giữ lượt). Không thêm cột vào bảng Core.

## Giới hạn (1.0)

- Không rẽ nhánh, không OR (tạo hai luật), không đổi trạng thái/huỷ đơn, không webhook (spec §1).
- Luật theo lịch (sinh nhật, khách lâu không mua) để bản 1.1 (D6).
