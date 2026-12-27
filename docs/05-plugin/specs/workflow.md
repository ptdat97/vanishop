# Đặc tả: Tự động hoá theo sự kiện (`vani.workflow`)

> Trạng thái: **Implemented** — plugin 1.0 ([README](../../../custom/plugin/Workflow/README.md)), 2026-12-10. Trước đó: **Designed** (Approved). Lập ngày 2026-12-10. Owner duyệt 2026-12-10: hai thay đổi Core C1, C2 (§8) và quyết định D1–D6 theo đề xuất (§9). Theo D5, plugin làm sau go-live SME; Core C1, C2 làm khi bắt đầu plugin. **C1, C2 đã làm ở Core 0.5.200** (Extension API 1.94.0).
>
> Nguồn:
>
> - Kiểm kê tính năng của plugin Workflow trong VaniCommerce. Plugin này của Owner ([ADR-036](../../19-adr/ADR-036-service-result-hooks.md)): chỉ lấy danh sách tính năng, phần gọi lõi cũ viết lại trên contract của VaniShop.
> - Khái niệm "sự kiện → điều kiện → hành động" học từ [reference-comparison §6.4 O1](../../02-architecture/reference-comparison.md#64-học-và-áp-dụng).
>
> Giải quyết [reference-parity L73](../../20-roadmap/reference-parity-refactor.md) (phát mã riêng tự động) và mục M3 `Workflow` của [vanicommerce-plugin-migration](../vanicommerce-plugin-migration.md).

## 1. Mục tiêu và phạm vi

Chủ shop hoặc nhân viên Marketing tự đặt các luật **"Khi … · Nếu … · Thì …"** cho việc lặp lại, không cần dev. Ví dụ:

| # | Khi | Nếu | Thì |
|---|---|---|---|
| 1 | Khách đăng ký tài khoản | — | Phát mã chào mừng 50.000đ, hạn 30 ngày; gửi email chào mừng (L73) |
| 2 | Đơn giao thành công | Là đơn đầu tiên của khách | Gắn tag "Đã mua"; **chờ 7 ngày**; gửi email cảm ơn kèm mã mua lại |
| 3 | Vận đơn hoàn về | — | Gắn tag "Bom hàng" cho khách; ghi chú khách "Hoàn đơn …" |
| 4 | Đơn hoàn tất | Tổng chi tiêu của khách ≥ 5.000.000đ | Chuyển khách vào nhóm "VIP" |
| 5 | Đơn được xác nhận | Thanh toán COD, tổng đơn ≥ 2.000.000đ | Ghi chú đơn "Đơn giá trị cao: kiểm hàng kỹ khi đóng gói" |

**Mục tiêu thiết kế: SME dùng được ngay.**
- Form một tầng, không có màn hình kéo thả.
- Chỉ hiện điều kiện và hành động hợp với sự kiện đã chọn.
- Có sẵn các luật mẫu ở trạng thái tắt.
- Thử được luật trên một đơn hoặc khách có thật trước khi bật.

**Ngoài phạm vi bản đầu (1.0):**

| Hạng mục | Lý do |
|---|---|
| Rẽ nhánh, vòng lặp, sơ đồ kéo thả | Khó dùng với nhân viên SME. Nhánh khác thì tạo luật khác |
| Đổi trạng thái đơn, huỷ đơn | Tự xác nhận COD đã có ở `vani.cod` ([ADR-046](../../19-adr/ADR-046-staffed-operations-vietnam.md)). Huỷ tự động dễ gây mất đơn. Xem lại khi có nhu cầu thật (D2) |
| Webhook, gọi dịch vụ ngoài | Không làm kết nối ngoài ([ADR-033](../../19-adr/ADR-033-out-of-scope.md) mục 8). Hệ thống ngoài đọc event qua Integration API |
| Gửi chiến dịch hàng loạt theo phân khúc | Thuộc `vani.marketing-automation`, dựng sau trên plugin này |
| Nhắc giỏ bỏ quên | Đã có `vani.abandoned-cart`; không làm trùng |
| Sự kiện về sản phẩm, đăng nhập, trừ/hoàn kho | Không có ca dùng SME. Trừ/hoàn kho là việc bất biến của Core, không phải chỗ để tự động hoá |
| Luật theo lịch (sinh nhật, khách lâu không mua) | Cần sự kiện theo thời gian; để bản sau (D6) |

## 2. Kiểm kê plugin cũ

| Tính năng cũ | Giữ / đổi |
|---|---|
| 11 loại sự kiện: đơn đổi trạng thái, trừ/hoàn kho, đặt hàng, khách đăng ký/đăng nhập/được tạo/đổi trạng thái, sản phẩm tạo/sửa/xoá | **Đổi**: dùng 10 sự kiện nghiệp vụ của Core (§3). Bỏ các sự kiện về đăng nhập, sản phẩm và kho |
| Điều kiện: nhập đường dẫn trường dữ liệu tự do, 11 toán tử, AND hoặc OR cho cả luật | **Đổi**: danh sách điều kiện có kiểu, chọn từ menu, chỉ AND (D1). Dữ liệu đọc lại từ contract lúc chạy, không lấy từ dữ liệu thô của sự kiện |
| Gửi email | Giữ, qua `Notifier` của Core (kênh, consent, idempotency, nhật ký gửi) |
| Gắn tag cho mọi thực thể (bảng tag riêng của plugin) | **Đổi**: chỉ tag khách, ghi vào tag của Core (`CustomerSegments::tag`). Tag hiện ở Admin khách hàng và dùng được cho phát mã theo tag |
| Đổi trạng thái đơn | **Bỏ** ở 1.0 (§1, D2) |
| Webhook; gọi hook nội bộ tuỳ ý | **Bỏ** (§1). Plugin khác thêm hành động qua contract công bố ở bản sau (§10) |
| Chờ N phút giữa các hành động (job trễ trên hàng đợi) | Giữ, tính bằng giờ/ngày. Lưu hạn chờ trong DB, không dựa vào job trễ. **Kiểm lại điều kiện** khi đến hạn |
| Nhật ký mọi sự kiện kèm dữ liệu thô | **Bỏ**: chứa dữ liệu cá nhân, phình bảng. Chỉ ghi lượt chạy của luật đã khớp, chỉ lưu id |
| Lượt chạy: trạng thái, lỗi; dashboard | Giữ lượt chạy + chạy lại lượt lỗi. Dashboard thu gọn thành số đếm trên danh sách luật |
| Chặn vòng lặp theo độ sâu (tối đa 5); thử lại 3 lần | Ở 1.0 không hành động nào sinh ra sự kiện trong §3, nên không thể có vòng lặp. Vẫn giữ giới hạn độ sâu cho hành động do plugin khác thêm sau này (§10). Thử lại có giới hạn (§6) |

## 3. Sự kiện ("Khi")

Plugin chỉ nghe event của Core có `#[PluginApi]`. Event chỉ mang id. Mọi dữ liệu dùng cho điều kiện và hành động được **đọc lại qua contract** lúc chạy.

| Khi | Event Core | Đối tượng | Plugin nghe được |
|---|---|---|---|
| Đơn mới được đặt | `Ordering\Events\OrderPlaced` | đơn, khách | ✅ |
| Đơn được xác nhận | `Ordering\Events\OrderConfirmed` | đơn, khách | ❌ → C1 |
| Đơn đã thanh toán (online, chuyển khoản, COD đã thu) | `Payment\Events\PaymentCaptured` | đơn, khách | ❌ → C1 |
| Đơn giao thành công | `Ordering\Events\OrderDelivered` | đơn, khách | ✅ |
| Vận đơn đổi trạng thái (vd. hoàn về) | `Fulfillment\Events\ShipmentStatusChanged` | đơn, khách, vận đơn | ✅ |
| Đơn hoàn tất | `Ordering\Events\OrderCompleted` | đơn, khách | ✅ |
| Đơn bị huỷ | `Ordering\Events\OrderCancelled` | đơn, khách | ✅ |
| Khách đăng ký tài khoản | `Customer\Events\CustomerRegistered` | khách | ❌ → C1 |
| Khách gửi yêu cầu đổi/trả | `Returns\Events\ReturnRequested` | đơn, khách | ❌ → C1 |
| Đổi/trả đã xử lý xong | `Returns\Events\ReturnResolved` | đơn, khách | ✅ |

- "Đơn đã thanh toán" chạy cả khi ghi nhận **đã thu COD** (`PaymentSettlement::collectCod` cũng phát `PaymentCaptured`). Chỉ muốn đơn trả trước thì thêm điều kiện phương thức thanh toán.
- Đơn không gắn khách (`customerId` null) chỉ chạy được hành động về đơn. Hành động về khách thì bỏ qua và ghi lý do vào lượt chạy.
- Event của Core đều phát **sau commit** (`ShouldDispatchAfterCommit`). Listener của plugin chỉ đưa việc vào hàng đợi, không chạy luật trong request của khách.

## 4. Điều kiện ("Nếu")

Mỗi điều kiện khai báo nó cần đối tượng nào (đơn / khách / vận đơn). Form chỉ hiện điều kiện mà sự kiện đã chọn cung cấp. Các điều kiện trong một luật nối bằng **AND** (D1).

| Nhóm | Điều kiện | Đọc qua |
|---|---|---|
| Đơn | Tổng đơn ≥ / ≤ số tiền (`Money`) | `OrderReader::find` (`totalAmount`) |
| Đơn | Phương thức thanh toán là … | `OrderData::$paymentMethod` |
| Đơn | Nguồn đơn là … (web, admin, app, zalo) | `OrderData::$source` |
| Đơn | Có sản phẩm thuộc danh mục / thương hiệu … | `OrderReader::lines` (`variantId`) → `VariantDirectory::find` (`brandId`) / `productIdsOf` → `CategoryDirectory::idsForProducts`; form chọn bằng `CatalogLookup` |
| Đơn | Là đơn đầu tiên của khách (đơn đổi hàng không bao giờ là đơn đầu tiên) | `OrderReader::customerStats` (`orders_count`), `OrderData::$parentOrderId` |
| Đơn | Lý do huỷ là … (chỉ sự kiện "Đơn bị huỷ") | `OrderCancelled::$reason` |
| Vận đơn | Trạng thái mới là … (chỉ sự kiện vận đơn) | `ShipmentStatusChanged::$to` |
| Khách | Thuộc nhóm … / không thuộc nhóm … | `CustomerSegments::segmentOf` |
| Khách | Có tag … / không có tag … | `CustomerSegments::segmentOf` |
| Khách | Tổng chi tiêu ≥ số tiền | `OrderReader::customerStats` (`total_spent`) |
| Khách | Số đơn ≥ N (không đếm đơn đổi hàng) | `OrderReader::customerStats` (`orders_count`) |

- Luật không có điều kiện thì chạy với mọi sự kiện cùng loại.
- Điều kiện tham chiếu dữ liệu đã bị xoá (nhóm, tag, danh mục) thì tính là **không khớp**, và Admin báo luật cần sửa.

## 5. Hành động ("Thì")

Tối đa 5 bước mỗi luật, chạy theo thứ tự. Mọi hành động gọi **đúng lệnh mà nhân viên dùng**, với `source = vani.workflow`. Hành động không có đường ghi riêng ([ADR-046](../../19-adr/ADR-046-staffed-operations-vietnam.md) quy tắc 4; [plugin-system §10a](../plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core)).

| Hành động | Gọi | Ghi chú |
|---|---|---|
| Gửi tin cho khách | `Notifier::notify` | Chọn loại tin: **giao dịch** hoặc **tiếp thị**. Tin tiếp thị chỉ gửi khi khách đã đồng ý; Core tự thêm link huỷ nhận tin. Khoá idempotency `vani.workflow:<lượt chạy>:<bước>`. Nội dung sửa ở mẫu thông báo (§7.2) |
| Phát mã giảm giá riêng | `Vouchers::generate` (1 mã, 1 lượt, `customerId`, hạn) | Chọn một khuyến mãi cần mã (C2), tiền tố mã, số ngày hiệu lực. Mã gửi kèm được qua biến `{{ voucher_code }}` của bước "Gửi tin" phía sau. Mỗi khách nhận tối đa một mã **của mỗi khuyến mãi** (kiểm bằng `Vouchers::issuedCustomerIds` — Core ghi nhận mã phát theo khuyến mãi, không theo luật): hai luật cùng phát một khuyến mãi thì khách chỉ nhận mã ở luật chạy trước, luật sau ghi "bỏ qua". Cần hai mã thì dùng hai khuyến mãi |
| Gắn / gỡ tag khách | `CustomerSegments::tag` / `untag` | Tên tag chọn từ gợi ý (`CustomerSegments::tags`, Core 0.5.202 — tag đang dùng, nhiều khách trước) hoặc nhập mới |
| Chuyển nhóm khách | `CustomerSegments::assignGroup` | Ghi đè nhóm hiện tại (mỗi khách tối đa một nhóm). Admin cảnh báo khi hai luật cùng chuyển nhóm |
| Ghi chú khách | `CustomerNotes::add` | Contract `experimental`. Biến: số đơn, lý do |
| Ghi chú đơn | `OrderActions::addNote` | Contract `experimental` |
| Chờ | — | 1 giờ đến 90 ngày (D3). Hết hạn chờ thì **kiểm lại toàn bộ điều kiện** với dữ liệu lúc đó. Không còn khớp (đơn đã bị trả, khách đã bị gỡ tag…) thì dừng với trạng thái "Bỏ qua" |

**Giới hạn số lần chạy** (cấu hình theo luật, mặc định "mỗi đối tượng một lần"):
- **Mỗi đơn một lần.** Event phát lại hoặc giao lại không chạy lần hai.
- **Mỗi khách một lần.** Dùng cho mã chào mừng, nâng nhóm.
- **Mỗi lần xảy ra.** Ví dụ ghi chú mỗi lần hoàn đơn.

## 6. Cách chạy

```mermaid
flowchart LR
    E[Event Core<br/>sau commit] --> L[Listener của plugin:<br/>lấy luật đang bật cho sự kiện]
    L --> R[(plg_workflow_runs<br/>khoá chống trùng)]
    R --> J[Job nền: đọc lại dữ liệu,<br/>xét điều kiện]
    J -->|không khớp| S[Bỏ qua]
    J -->|khớp| A[Chạy từng bước]
    A -->|gặp bước Chờ| W[Lưu hạn chờ]
    W -->|lịch mỗi phút lấy lượt đến hạn| J
    A --> D[Xong / Lỗi]
```

- **Chống trùng**: mỗi lượt chạy có khoá duy nhất theo giới hạn số lần (§5). Ví dụ `rule:12|order:345` hoặc `rule:12|customer:67`. Event phát lại hoặc listener chạy lại không tạo lượt mới.
- **Mất sự kiện** (R40): `vani:workflow:catch-up` hằng giờ so việc trong 24 giờ qua (khách đăng ký; đơn đặt, xác nhận, giao, hoàn tất, huỷ; đã thanh toán; vận đơn đổi trạng thái; yêu cầu đổi/trả mới và đổi trả xong) với lượt đã có, thiếu thì tạo lượt và chạy như thường, gồm cả phát mã và gửi tin. Chỉ bù việc xảy ra sau lần bật hoặc sửa luật gần nhất, nên bật luật không phát mã cho khách cũ. Lượt đã bỏ qua vì không khớp điều kiện không được tạo lại. Không bù được: luật "mỗi lần xảy ra".
- **Chờ bền vững**: hạn chờ lưu ở cột `due_at`. Lệnh theo lịch mỗi phút lấy các lượt đến hạn bằng `FOR UPDATE SKIP LOCKED`, như worker outbox. Không dùng job trễ trên hàng đợi, nên không phụ thuộc thời gian giữ job của Redis hay `database` queue.
- **Thử lại**: mỗi bước thử tối đa 3 lần, giãn cách tăng dần. Hết số lần thì lượt chạy chuyển "Lỗi" và giữ lại vị trí bước. Admin bấm "Chạy lại" để chạy tiếp **từ bước lỗi**. Chạy lại không gửi hay phát trùng nhờ hai lớp:
  - **Bước + lưu tiến độ trong một transaction.** Worker chết sau khi bước đã ghi mà chưa lưu vị trí bước tiếp theo thì cả hai rollback; lượt `running` quá 10 phút được nhận lại và chạy bước đó **một lần**. Đầu transaction khoá dòng lượt và kiểm quyền giữ lượt (`running` + `locked_at` của worker); mỗi lần lưu tiến độ gia hạn `locked_at`, mất quyền thì worker dừng. Nhờ vậy ghi chú khách/đơn (chỉ thêm, không tự idempotent) cũng không trùng. Kiểm bằng test giết worker thật trên MySQL (`custom/plugin/tests/Concurrency/WorkflowRunConcurrencyTest.php`).
  - **Idempotent ở service đích**, cho trường hợp bước đã commit: tag và nhóm ghi đè được; `Notifier` chống trùng theo khoá `vani.workflow:<lượt>:<bước>` + kênh (bảng `notification_logs`); mã giảm giá kiểm `Vouchers::issuedCustomerIds`.
  - Không bước nào gọi hệ thống ngoài trong transaction: gửi tin thật do `SendNotificationJob` của Core chạy **sau commit** (rollback thì job bị bỏ) và tự thử lại theo nhật ký gửi của Notification.
- **Không ảnh hưởng luồng bán**: luật chạy trên hàng đợi nền ưu tiên thấp. Luật lỗi không chặn đặt hàng, giao hàng hay đổi trả.
- **Phiên bản luật — chạy theo bản mới nhất**: lượt chạy ghi `rule_version` lúc tạo. Sửa luật khi lượt đang chờ (hoặc chờ thử lại) thì lượt đó chạy tiếp theo luật **mới nhất** lúc thực thi: điều kiện, nội dung, bước. Nhật ký lượt ghi `rule_updated` (vN→vM) và `rule_version` cập nhật theo bản đã chạy. Nếu bước đang chờ đã bị xoá, lượt dừng với trạng thái "Bỏ qua". **Đổi sự kiện kích hoạt** thì huỷ lượt đang mở (lượt gắn với đối tượng của sự kiện cũ). Lựa chọn này cho phép sửa lỗi nội dung tin trước khi gửi; form luật nhắc điều này khi luật có lượt đang chờ.
- **Tắt luật**: lượt đang chờ bị huỷ. **Tắt plugin**: lượt đang chờ giữ nguyên. Khi bật lại, lượt quá hạn hơn 24 giờ chuyển "Hết hạn", không gửi tin muộn.
- **Ẩn danh khách** (`CustomerAnonymized`): huỷ lượt đang chờ của khách đó. **Gộp hồ sơ** (`CustomerMerged`): chuyển lượt chạy và khoá "mỗi khách một lần" sang hồ sơ được giữ.
- **Dọn dữ liệu**: lượt chạy xong hoặc bỏ qua giữ 90 ngày rồi xoá theo lịch. Lượt lỗi giữ đến khi xử lý. Lượt mang khoá theo khách không bị xoá, để luật "mỗi khách một lần" không chạy lại.

## 7. Admin

Menu **Marketing → Tự động hoá**. Quyền `workflow.view`, `workflow.manage` (có trong vai trò mẫu Marketing). Mọi thao tác ghi đều qua `Gate::authorize` và ghi audit.

### 7.1 Danh sách luật

- Cột: tên, "Khi", số lần chạy 30 ngày, số lượt lỗi (bấm vào để lọc lượt chạy), số lượt đang chờ, bật/tắt.
- Luật có điều kiện hoặc hành động trỏ tới dữ liệu đã xoá thì hiện biểu tượng cảnh báo.
- Nút **Tạo từ mẫu**: 5 luật ở §1, tạo ra ở trạng thái tắt (D4). Mẫu đã tạo thì bỏ qua; thao tác chạy trong khoá cache nên hai lần bấm cùng lúc không tạo trùng (chờ quá 10 giây → báo thử lại).

### 7.2 Form luật

Một trang, ba khối theo thứ tự đọc:

1. **Khi**: chọn một sự kiện (§3).
2. **Nếu**: thêm điều kiện từ menu đã lọc theo sự kiện. Mỗi điều kiện có ô nhập đúng kiểu: số tiền, chọn nhóm/tag/danh mục/thương hiệu, chọn phương thức thanh toán…
3. **Thì**: thêm bước, kéo để đổi thứ tự. Bước "Gửi tin" có nút **Sửa nội dung**, mở mẫu của loại tin tương ứng trong màn Thông báo của Core (§7.4). Bước "Phát mã" chọn khuyến mãi cần mã từ danh sách (C2).

Thêm vào đó:
- Giới hạn số lần chạy (§5).
- **Thử luật**: chọn một đơn hoặc khách có thật. Màn hình hiện từng điều kiện Đúng/Sai và các bước sẽ chạy, **không thực hiện hành động**.
- Khoá lạc quan (`lock_version`) theo quy ước form Admin.

### 7.3 Lượt chạy

- Lọc theo luật, trạng thái (đang chờ / xong / bỏ qua / lỗi / hết hạn / huỷ), khoảng ngày, mã đơn, SĐT khách.
- Chi tiết lượt chạy: từng bước, thời điểm, kết quả hoặc lỗi (đã lược thông tin nhạy cảm), liên kết sang đơn/khách.
- Thao tác: **Chạy lại** (lượt lỗi), **Huỷ** (lượt đang chờ). Có thao tác hàng loạt.

### 7.4 Mẫu tin

- Mỗi bước "Gửi tin" là một loại tin được khai báo qua `NotificationCatalog::define`. Mã loại `vani_workflow_<ulid của bước>` (ổn định, không đổi khi sắp xếp lại bước). Khi làm: màn Mẫu tin của Core chỉ nhận mã `[a-z0-9_]` (như `cart_abandoned`), nên dùng gạch dưới thay dấu chấm.
- Biến mẫu: tên khách, số đơn, tổng đơn, link đơn, `voucher_code`, `voucher_expires_at`.
- Nội dung soạn ở màn mẫu thông báo của Core. Plugin không có trình soạn riêng.
- Khi làm code cần **kiểm chứng**: `define` gọi lúc boot từ danh sách luật đã cache có đủ cho màn mẫu và hàng đợi gửi tin không. Nếu thiếu thì là chỗ thiếu điểm mở rộng: dừng lại và đề xuất theo §10a, không vòng qua. **Đã kiểm (2026-12-10): đủ** — màn Mẫu tin đọc `NotificationCatalog::types()` mỗi request; `Notifier` render nội dung lúc xếp hàng nên job gửi tin không cần danh mục (test `WorkflowPluginTest`). Nút "Sửa nội dung" mở màn Mẫu tin với `?type=` (Core 0.5.201) để chọn sẵn loại tin.

## 8. Sửa Core (Owner duyệt 2026-12-10 — làm khi bắt đầu plugin, commit riêng, trước plugin)

| # | Chỗ thiếu | Đề xuất sửa Core (tổng quát) | Nếu không sửa thì sao |
|---|---|---|---|
| C1 | Bốn event `CustomerRegistered`, `OrderConfirmed`, `PaymentCaptured`, `ReturnRequested` chưa có `#[PluginApi]`, nên plugin không được nghe | Thêm `#[PluginApi]` cho bốn event. Không đổi thuộc tính (chỉ mang id + dữ liệu đang có). Plugin khác dùng lại được, vd. `vani.loyalty` cộng điểm khi đã thanh toán | Mất ví dụ 1 (mã chào mừng, L73), ví dụ 5, và các luật "đã thanh toán", "yêu cầu đổi trả". Không có cách đúng nào khác: suy ra "đã đăng ký" từ sự kiện khác là sai |
| C2 | Plugin không có cách liệt kê khuyến mãi **cần mã** để nhân viên chọn khi cấu hình phát mã. `ManagedPromotions::ids` chỉ trả khuyến mãi do chính plugin đó quản lý | Contract chỉ đọc trong `Promotion\Contracts`: danh sách khuyến mãi cần mã (id, tên, trạng thái, thời gian, chủ sở hữu nếu do plugin quản lý), lọc theo đang hiệu lực. Dùng lại được cho mọi plugin cần cho chọn khuyến mãi (CMS gắn mã vào bài viết, `vani.loyalty` đổi điểm lấy mã) | Phải bắt nhân viên nhập id khuyến mãi bằng tay ([§10a](../plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core) coi đây là trải nghiệm kém), hoặc đọc bảng của Core (cấm, R5) |

Extension API tăng số giữa (chỉ thêm). Cập nhật snapshot `tests/Architecture`, [CHANGELOG-extension](../../04-extension/CHANGELOG-extension.md) và [extension-point-catalog](../../04-extension/extension-point-catalog.md).

## 9. Quyết định của Owner (2026-12-10 — duyệt cả D1–D6 theo đề xuất)

| # | Câu hỏi | Đã chốt |
|---|---|---|
| D1 | Điều kiện chỉ AND, hay cho chọn AND/OR như plugin cũ? | Chỉ AND. Cần OR thì tạo hai luật. Dễ đọc hơn cho nhân viên, và "Thử luật" giải thích được từng dòng |
| D2 | Có hành động đổi trạng thái đơn (xác nhận/huỷ) không? | Không ở 1.0. Tự xác nhận COD đã có ở `vani.cod`; huỷ tự động rủi ro mất đơn. Mở lại khi có ca thật, và khi đó chỉ gọi `OrderActions` |
| D3 | Thời gian chờ tối đa | 90 ngày (đủ cho "mời mua lại sau 2 tháng"); tối thiểu 1 giờ |
| D4 | Mẫu luật dựng sẵn | 5 mẫu ở §1, tạo ở trạng thái tắt |
| D5 | Thời điểm làm | Sau go-live SME, cùng nhóm với `vani.product-reviews` và `vani.back-in-stock`. C1, C2 làm khi bắt đầu plugin |
| D6 | Luật theo lịch (sinh nhật, khách lâu không mua) | Bản 1.1, sau khi 1.0 chạy thật. Cần điều kiện ngày sinh và lệnh quét hằng ngày trong plugin; không cần sửa Core |

## 10. Mở rộng về sau (không làm ở 1.0)

- Plugin công bố contract `Plugin\Workflow\Contracts` để plugin khác thêm sự kiện (vd. `vani.loyalty` "khách lên hạng"), điều kiện và hành động, theo mẫu `vani.bundles` ([plugin-system §9b](../plugin-system.md)). Plugin cung cấp sẽ khai báo `requires.plugins` tới `vani.workflow`. Hiện chưa có phụ thuộc tuỳ chọn giữa plugin, nên chỉ công bố khi có plugin thật cần.
- `vani.marketing-automation` dựng trên plugin này: gửi theo phân khúc, chuỗi nhiều bước, báo cáo chuyển đổi.
- Điều kiện dùng chung trong Core (reference-comparison O2): chỉ đề xuất khi có nơi thứ hai cần cùng điều kiện.

## 11. Dữ liệu (plugin sở hữu)

```text
plg_workflow_rules(id, name, trigger, conditions json, actions json,
                   run_limit [per_subject|per_customer|per_event], active,
                   lock_version, created_at, updated_at)
plg_workflow_runs(id, rule_id, rule_version, trigger, order_id NULL, customer_id NULL,
                  shipment_id NULL, dedupe_key UNIQUE,
                  status [pending|waiting|done|skipped|failed|expired|cancelled],
                  step, due_at NULL, attempts, last_error NULL, created_at, updated_at)
                  INDEX (status, due_at), INDEX (rule_id, status), INDEX (customer_id)
```

- Mỗi bước trong `actions` có mã ổn định (ULID) để làm loại tin (§7.4) và để chạy lại đúng bước.
- Không lưu dữ liệu cá nhân hay dữ liệu thô của sự kiện, chỉ lưu id. `last_error` đã lược SĐT/email.
- Không thêm cột vào bảng Core ([ADR-027](../../19-adr/ADR-027-plugin-data-no-core-columns.md)).

## 12. Tiêu chí chấp nhận (khi làm)

1. Luật "Khách đăng ký → phát mã" chạy đúng một lần mỗi khách. Event phát lại hai lần hay gộp hồ sơ khách không tạo mã thứ hai.
2. Luật có bước Chờ 7 ngày bị bỏ qua nếu trong thời gian chờ đơn đã bị trả hết (điều kiện được kiểm lại).
3. Tin tiếp thị không gửi cho khách chưa đồng ý; tin giao dịch vẫn gửi.
4. Bước lỗi được thử lại tối đa 3 lần. "Chạy lại" tiếp tục từ bước lỗi, không gửi lại tin đã gửi.
5. Luật lỗi không làm lỗi việc đặt hàng, xác nhận đơn hay cập nhật vận đơn. Test: hành động ném exception, luồng Core vẫn commit.
6. "Thử luật" không ghi gì: không lượt chạy, không tin, không tag.
7. Tắt luật huỷ lượt đang chờ. Bật lại plugin sau 2 ngày thì lượt quá hạn chuyển "Hết hạn".
8. Hai worker lịch chạy song song không xử lý cùng một lượt hai lần (concurrency test với `SKIP LOCKED`).
9. Contract test cho C1 và C2. Snapshot `#[PluginApi]` cập nhật. `ScopeTest`, `MicrokernelTest` xanh.
