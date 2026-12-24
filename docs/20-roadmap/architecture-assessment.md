# Đánh giá kiến trúc và mức sẵn sàng thương mại (2026-12-22)

> Trạng thái: **Partially Implemented** — đây là kết quả khảo sát tại commit `d6e26ef2`; đã khắc phục P0-1 (2026-12-22), các việc khác chưa làm. Kế hoạch: [modernization-roadmap](modernization-roadmap.md). Quyết định đi kèm: [ADR-060](../19-adr/ADR-060-launch-gates.md).
>
> Phạm vi: độ tin cậy, vận hành và hướng 2–3 năm. Phần tinh gọn thủ tục và abstraction nằm ở [architecture-simplification](architecture-simplification.md), không lặp lại ở đây.

Mức bằng chứng: **Verified** là đã đọc code hoặc chạy thử; **Inference** là suy luận từ code; **Unknown** là chưa có bằng chứng.

## 1. Kết luận

**Giữ kiến trúc, không viết lại, chưa mở bán.** Ranh giới Core/Plugin được test cưỡng chế. Các luồng tiền và tồn trong transaction chắc chắn. Phần còn thiếu nằm ở bốn chỗ:

1. Tác vụ hoàn tiền có thể mất nếu tiến trình chết ngay sau commit ([§5](#5-lỗ-hổng-hoàn-tiền-sau-commit)).
2. Chưa có khôi phục theo thời điểm trên hạ tầng thật.
3. Chưa đo tải trên staging.
4. Bản deploy chưa bị buộc phải có CI xanh.

## 2. Kiến trúc hiện tại

| Hạng mục | Hiện trạng | Đếm lại |
|---|---|---|
| Module Core | 17 | `config/modules.php` |
| Plugin | 38 | `ls -d custom/plugin/*/ \| wc -l` |
| Hook khai báo | 87 | `cat modules/*/hooks.php \| grep -cE "^\s*'vani\.[a-z_.]+'\s*=>"` |
| File test | 458 | `find modules custom tests -name '*Test.php' \| wc -l` |

Module phụ thuộc nhiều module khác nhất là Storefront (13), Returns (10), Checkout (9) và Integration (8). Storefront là lớp ghép giao diện, Checkout là lớp điều phối nên mức này hợp lý. Returns cần theo dõi thêm.

## 3. Bảng điểm

| Tiêu chí | Điểm | Lý do |
|---|---:|---|
| Architecture | 8,5 | Không tìm thấy Core phụ thuộc plugin; ranh giới có [arch test](../../tests/Architecture) |
| Testability | 8,5 | Có test đa tiến trình ở [tests/Concurrency](../../tests/Concurrency); chưa quét có hệ thống các điểm chết sau commit |
| Extensibility | 8 | Contract rõ, có snapshot; còn nhiều cơ chế song song |
| Maintainability | 7,5 | Larastan level 6 không baseline; vài file quá lớn |
| Performance | 7,5 | Có read model và ngân sách asset; danh sách toàn catalog khoảng 1,1 giây ở 1 triệu SKU ([db-refactor §7](db-refactor.md)) |
| Security | 7 | RBAC, guard riêng, chữ ký callback; thiếu CSP, secret scan, pentest |
| Reliability | 7 | Trong transaction rất chắc, sau commit còn lỗ hổng |
| Developer Experience | 7 | Quy ước rõ; một job CI tuần tự mất 49 phút |
| Scalability | 6,5 | Dư cho SME (Inference), chưa đo trên staging |
| Upgradeability | 6 | Có kiểm tra tương thích; chưa diễn tập nâng cấp và rollback với bộ plugin thật |

## 4. Nên giữ và cần sửa

**Nên giữ:**

- Một transaction cho đặt hàng ([`CheckoutService::place()`](../../modules/Checkout/Application/CheckoutService.php)) và cho huỷ đơn ([`OrderTransitionService`](../../modules/Ordering/Application/OrderTransitionService.php)).
- `InTransactionEvent` tách lỗi phải rollback khỏi lỗi của việc phụ.
- `IdempotencyStore`, `Money`, sổ tồn, sổ khuyến mãi, máy trạng thái thanh toán.
- Blade SSR cho khách, Inertia + Vue cho Admin, tìm kiếm SQL, Redis không bắt buộc.

**Cần sửa:**

| Vấn đề | Mức | Bằng chứng | Việc |
|---|---|---|---|
| Lệnh hoàn tiền muộn/trùng chỉ nằm trong `DB::afterCommit` | Nghiêm trọng | Verified, tái hiện nhánh tiền về muộn | [P0-1](modernization-roadmap.md#p0-1-ghi-bền-lệnh-hoàn-tiền) |
| Chưa có PITR trên hạ tầng thật | Nghiêm trọng | Code backup mỗi ngày một lần; hạ tầng Unknown | [P0-2](modernization-roadmap.md#p0-2-mysql-managed-và-diễn-tập-khôi-phục) |
| Chưa có kết quả tải trên staging | Cao | Mới đo trên máy dev | [P0-3](modernization-roadmap.md#p0-3-đo-tải-mức-mở-bán-mềm) |
| `main` có thể đỏ mà vẫn deploy | Cao | 14 lượt CI đỏ liên tiếp 2026-12-20 → 22 | [P0-4](modernization-roadmap.md#p0-4-chỉ-deploy-commit-có-ci-xanh) |
| Loyalty mất sự kiện huỷ đơn thì không trả điểm | Trung bình | Verified, tái hiện | [P1-1](modernization-roadmap.md#p1-1-đối-chiếu-và-bù-điểm-loyalty) |
| `StockVerifier` không thấy hàng còn giữ cho đơn đã đóng | Trung bình | Verified: chỉ so mức tồn với tổng giữ và sổ | [P1-2](modernization-roadmap.md#p1-2-phát-hiện-hàng-giữ-mồ-côi) |
| Tài liệu lệch code ở R21, R39 và tên bước Larastan trong CI | Thấp | Verified | [P0-6](modernization-roadmap.md#p0-6-tự-rà-bảo-mật), [P1-3](modernization-roadmap.md#p1-3-test-người-dùng-của-hook-và-sửa-tài-liệu-lệch) |

**Về hook.** 44/87 hook chưa có plugin dùng, trong đó 12 hook không có người dùng ở cả plugin lẫn theme. Mười trong 12 hook này được [ADR-055 §4](../19-adr/ADR-055-laravel-first-simplification.md) chủ động giữ. Hai hook còn lại là `vani.admin.order.payment_methods` (Core tự dùng) và slot `vani.storefront.plp.card.actions`. Vì vậy tài liệu này **không đề xuất gỡ hook**, chỉ đề xuất test để số hook không người dùng không tăng âm thầm.

## 5. Lỗ hổng hoàn tiền sau commit

> ✅ Đã sửa 2026-12-22 ([P0-1](modernization-roadmap.md#p0-1-ghi-bền-lệnh-hoàn-tiền)). Phần dưới mô tả hiện trạng lúc khảo sát.

**Tình huống:** khách trả tiền sau khi đơn đã hết hạn hoặc bị huỷ. [`PaymentSettlement::capture()`](../../modules/Payment/Application/PaymentSettlement.php) ghi khoản tiền là đã thu, còn lệnh hoàn được đặt trong callback chạy sau commit. Nếu tiến trình chết giữa hai bước, lệnh hoàn biến mất.

**Kết quả thử (2026-12-22):** đơn hết hạn, IPN đến muộn, một listener sau commit ném lỗi.

| Kiểm tra | Kết quả |
|---|---|
| IPN lần một / gửi lại | 500 / 200 (Duplicate), không tự lành |
| Đơn / thanh toán | `cancelled` / `paid` |
| Lệnh hoàn, dòng đối soát | 0, 0 |
| Sau khi chạy các lệnh quét và kiểm tra định kỳ | Vẫn 0 |

**Phạm vi:** `confirmManually()` cho xác nhận khoản chuyển khoản đã hết hạn và đi qua cùng `capture()`. Vì vậy cấu hình COD + chuyển khoản lúc mở bán cũng bị (Verified bằng test khi sửa). Khoản thu trùng bị cùng lỗi.

Huỷ **giữ tiền** (`voidAuthorization`) từng cũng nằm trong callback sau commit. Đã ghi bền ngày 2026-12-24 ([P1-8](modernization-roadmap.md#p1-8-chuẩn-bị-cổng-thanh-toán-online)); chưa plugin nào dùng cơ chế giữ tiền.

## 6. Mười hai kịch bản vận hành

| # | Kịch bản | Hiện trạng | Rủi ro | Việc |
|---|---|---|---|---|
| 1 | Hai khách mua món cuối | [8 khách, 3 món → 3 đơn](../../tests/Concurrency/CheckoutConcurrencyTest.php) | Thấp | — |
| 2 | Callback thanh toán trùng | [6 IPN cùng lúc → ghi một lần](../../tests/Concurrency/PaymentCallbackConcurrencyTest.php) | Thấp | Sandbox thật ở cổng C |
| 3 | Đã trả tiền nhưng cập nhật đơn lỗi | Lỗi trong transaction thì rollback; lỗi sau commit thì mất lệnh hoàn | **Nghiêm trọng** | P0-1 |
| 4 | Refresh hoặc gửi checkout nhiều lần | Thử: 500, gửi lại cùng khoá → 201, khoá khác → 409, chỉ một đơn | Thấp | — |
| 5 | Plugin lỗi khi xử lý event | Sau commit thì ghi log và bỏ qua; trong transaction thì rollback | Trung bình | P1-1, P1-7 |
| 6 | Giá đổi sau khi thêm giỏ | Tính lại trong transaction, lệch tổng thì từ chối | Thấp | — |
| 7 | Coupon dùng đồng thời | [2 lượt, 6 khách → 2 đơn](../../tests/Concurrency/CheckoutConcurrencyTest.php) | Thấp | — |
| 8 | Huỷ đơn đã thanh toán | Nhả tồn, trả voucher, ghi hoàn cùng transaction | Thấp | Khoản giữ tiền: lệnh huỷ ghi bền (P1-8) |
| 9 | Hoàn tiền, đổi trả | Có idempotency và quét lại mỗi 5 phút | Thấp | — |
| 10 | Admin sửa tồn khi đang bán | So với tồn nhân viên đã thấy, lệch thì từ chối | Thấp | — |
| 11 | Mất DB giữa transaction | Thiết kế rollback; **chưa xác minh** bằng ngắt DB thật | Trung bình | P0-2 |
| 12 | Tắt plugin còn dữ liệu | Chặn tắt cổng thanh toán còn khoản mở; có chính sách giữ dữ liệu | Thấp–Trung bình | P1-5 |

## 7. So với nền tảng khác

| Nền tảng | Điểm đáng học | Kết luận |
|---|---|---|
| Shopware 6 | [App chạy ngoài tiến trình](https://developer.shopware.com/docs/concepts/extensions/) bên cạnh plugin | Chỉ cần khi có plugin của bên thứ ba |
| Magento | [Lệnh dò và bù reservation lệch](https://experienceleague.adobe.com/en/docs/commerce-admin/inventory/cli) | **Áp dụng** (P1-2) |
| Medusa | [Hàm bù cho từng bước](https://docs.medusajs.com/v2/advanced-development/workflows/compensation-function) | Học tư duy bù, không thêm workflow engine |
| Saleor | [Webhook đồng bộ](https://docs.saleor.io/developer/extending/webhooks/synchronous-events/overview) làm request phụ thuộc tốc độ app | Không đưa vào checkout |
| Vendure | [Strategy có mặc định](https://docs.vendure.io/current/core/developer-guide/strategies-configurable-operations) | Contract gắn tag đã làm việc này |
| Sylius | [State machine cấu hình được](https://docs.sylius.com/the-book/architecture/state-machine) | Đã có state machine trong Domain |
| Bagisto | [Mỗi chức năng là một package](https://devdocs.bagisto.com/2.3/architecture/packages.html) | Ranh giới hiện tại chặt hơn nhờ arch test |
| Lunar | Pipeline cho giỏ và đơn | Đã có cơ chế tương đương |

So sánh dựa trên tài liệu công khai, không khảo sát mã nguồn các nền tảng này.

## 8. Kiến trúc đích 2–3 năm

Vẫn là modular monolith. Mọi thay đổi tiền và hàng được ghi trong transaction; lệnh gọi ra ngoài chạy sau và chạy lại được.

```mermaid
flowchart LR
  FE[Blade · Admin Inertia · REST v1] --> CORE[Core: Checkout, Ordering, Inventory, Payment, Pricing]
  CORE -->|cùng transaction| DB[(MySQL managed + PITR)]
  CORE -->|event sau commit| PL[Plugin nghiệp vụ]
  GW[Plugin cổng thanh toán, vận chuyển] -->|cài đặt contract| CORE
  SW[Lệnh quét bất biến] --> DB
  SW -->|lệch| Q[Hàng đợi xử lý của nhân viên]
```

| Khía cạnh | Đích đến |
|---|---|
| Core hay plugin | Thiếu nó thì đơn, tiền hoặc hàng sai → Core. Tắt đi vẫn bán được → plugin |
| Giao tiếp module | Contract để đọc và ra lệnh; `InTransactionEvent` cho bất biến; event sau commit cho việc phụ |
| Dữ liệu | Mỗi bảng một module ghi; plugin chỉ ghi `plg_*` |
| Hợp đồng plugin | Chỉ chốt `stable` phần đã có người dùng thật |
| Hạ tầng | Một node ứng dụng; thêm node khi số đo yêu cầu ([ADR-052](../19-adr/ADR-052-sme-load-targets.md)) |

**Không làm:** các hạng mục ngoài phạm vi ở [ADR-033](../19-adr/ADR-033-out-of-scope.md), và: CQRS/Event Sourcing toàn hệ thống, Repository bọc Eloquent, workflow engine cho checkout, GraphQL, Elasticsearch/Meilisearch, Kubernetes, SPA/Next.js thay storefront hiện tại, sandbox plugin. Chưa có tải, client hoặc bên thứ ba nào đòi hỏi các thứ này.

## 9. Cách khảo sát và giới hạn

- Chạy tại máy: bộ Architecture (130 đạt, 1 bỏ qua) và 988 test nghiệp vụ trên SQLite, đều đạt.
- Test tranh chấp, MySQL, Redis và trình duyệt không chạy lại tại máy; bằng chứng là CI đạt ở `d3312e9d`.
- Bốn phép thử mất tác vụ sau commit là test tạm, đã xoá. P0-1 và P1-1 phải viết lại thành test chính thức.
- Chưa có pentest, chưa ngắt DB thật, chưa thấy hạ tầng production.
