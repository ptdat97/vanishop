# Testing Strategy

> Trạng thái: **Partially Implemented**. Đã có: testsuite `Modules` (`modules/*/Tests`), `Plugins` (plugin hệ thống, `custom/plugin-base/*/Tests`), `Architecture` (`tests/Architecture`); Pest áp dụng `TestCase` + `RefreshDatabase` cho mọi thư mục `Tests/Feature`; unit test của module không boot framework; CI chạy SQLite và MySQL 8.4. Contract test `PaymentGateway`: `Modules\Payment\Testing\PaymentGatewayContract` (áp cho `cod`, `manual_bank_transfer` và cổng mẫu); `ShippingCarrier`: `Modules\Fulfillment\Testing\ShippingCarrierContract` (áp cho `manual` và hãng mẫu). E2E mức API: `modules/Fulfillment/Tests/Feature/FulfillmentFlowTest.php`. Concurrency test: `tests/Concurrency` (reservation, giỏ, PlaceOrder: không vượt tồn, không vượt lượt voucher, một giỏ một đơn; IPN trùng; group `concurrency`, bị loại khỏi lần chạy mặc định, tự skip nếu không phải MySQL; CI chạy bước riêng trên MySQL 8.4). Test trình duyệt (0.4.44): `tests/Browser` — Pest Browser + Playwright (Chromium), group `browser`, bị loại khỏi lần chạy mặc định; CI cài Chromium và chạy bước riêng. Contract test suite: mỗi extension point có `TAG` có `Modules\<Ctx>\Testing\<Tên>Contract` và ít nhất một implementation chạy nó (arch test `ModuleBoundaryTest`, 0.5.2). E2E storefront trên trình duyệt: `OrderJourneyTest`, `CheckoutMobileTest`, `StorefrontCartTest`.
>
> Chạy test trên MySQL local: `DB_CONNECTION=mysql DB_DATABASE=vanishop_testing vendor/bin/pest`.
>
> Trình duyệt thật (form, toast, dialog của Admin): `npm run build && npx playwright install chromium && vendor/bin/pest --group=browser`. `tests/Pest.php` bật lại Vite cho thư mục `Browser` (TestCase tắt Vite cho test HTTP). Lưu ý: `visit()` chỉ mở trang ở thao tác đầu tiên — kiểm một điều trên trang trước khi đổi dữ liệu phía server. Lỗi thì ảnh chụp ở `tests/Browser/Screenshots`.
>
> Test trình duyệt không được dựa vào máy dev. CI không có Redis và không có `vanishop.test`, nên trước khi push chạy như CI: `APP_URL=http://localhost:8000 REDIS_PORT=1 vendor/bin/pest --compact --group=browser`. Trang có thể chưa chạy xong JS khi `click` đã qua: cần JS thì chờ `assertScript('document.readyState', 'complete')`; đo màu, vị trí thì chờ hiệu ứng dừng.

> Concurrency (nhiều tiến trình, MySQL thật): `DB_CONNECTION=mysql DB_DATABASE=vanishop_testing vendor/bin/pest --group=concurrency`. Chạy nhiều phần song song thì mỗi phần cần `DB_DATABASE` và `VANI_PLUGINS_CACHE` (trong `storage/framework/testing/`) riêng. Test dùng `DatabaseTruncation` (không dùng transaction bọc test vì các tiến trình con phải thấy dữ liệu).
>
> **Chạy `php artisan migrate*` tay trên DB tạm thì phải đặt thêm `VANI_PLUGINS_CACHE=storage/framework/testing/plugins-tam.php`.** DB trống làm Core xoá file cache plugin; không đặt biến này thì mất file của web đang chạy trên máy và mọi trang plugin trả 404. Đã lỡ thì dựng lại bằng `php artisan vani:plugin:cache`. Test qua `pest` đã tách sẵn trong `phpunit.xml`.
>
> Nếu `pest` thoát mà không in gì (Laravel PAO của Boost nuốt output khi có fatal error), chạy lại với `PAO_DISABLE=1` để thấy lỗi.

## 1. Tầng test

| Tầng | Phạm vi | DB | Vị trí |
|---|---|---|---|
| **Unit** | Domain, Value Object, Entity, Policy, Pricing, Promotion engine, Totals, State machine, Money | Không | `modules/<M>/Tests/Unit`, `<thư mục plugin>/<P>/Tests/Unit` |
| **Application** | Command/Query: Checkout, PlaceOrder, Payment, Inventory reserve | Có (SQLite in-memory hoặc MySQL) | `modules/<M>/Tests/Feature` |
| **Invariant / MySQL** | Bất biến thương mại trên DB thật (lock, CHECK, unique — chạy cả bộ test với `DB_CONNECTION=mysql` trên CI), Payment/Shipping qua fixture giả | SQLite + MySQL | `tests/Feature/Invariants`, `modules/<M>/Tests/Feature/Fixtures` |
| **Contract** | Plugin ↔ Core (contract test suite), Connector ↔ External (JSON Schema, fake server), API (OpenAPI) | Tuỳ | `modules/<M>/Testing/*Contract.php` (bộ dùng chung), test của plugin gọi `…Contract::define()` |
| **Architecture** | Ranh giới module, hướng phụ thuộc | Không | `tests/Architecture` |
| **Concurrency** | Giữ hàng, hàng đang về, giỏ, đặt đơn và voucher, sửa đơn, vòng đời đơn (huỷ, vận đơn, webhook hãng, COD, kiểm kê), IPN và huỷ đơn cùng lúc, đổi trả, danh mục, trừ điểm, outbox, lượt tự động hoá | MySQL | `tests/Concurrency`, `<Plugin>/Tests/Concurrency` |
| **Trình duyệt** | Admin Form Standard (lưu liên tiếp, xung đột, lỗi tại ô, cảnh báo rời trang), Toaster, Dialog (focus trap, trả focus, khoá cuộn); màn hình vận hành; storefront (chọn biến thể, giỏ, header, ngân sách JS/CSS) | SQLite in-memory | `tests/Browser`, `<Plugin>/Tests/Browser` (Pest Browser, group `browser`) |
| **End-to-End** | Trình duyệt: tìm → sản phẩm → giỏ → thanh toán COD → trang đơn → tra cứu. API: giỏ → COD → giao → hoàn tất. Chưa có: đi hết tới giao hàng trên trình duyệt | SQLite in-memory | `tests/Browser/OrderJourneyTest.php`, `modules/Fulfillment/Tests/Feature/FulfillmentFlowTest.php` |

Hai repo chạy test riêng ([ADR-063](../19-adr/ADR-063-optional-plugins-separate.md)):

- **Core:** `vendor/bin/pest` chỉ thấy `modules/*/Tests`, `tests/` và plugin hệ thống, kể cả khi máy có `custom/plugin`. Test ở đây không được đọc mã hay test của plugin tuỳ chọn (`ModuleBoundaryTest` chặn).
- **Plugin tuỳ chọn:** `custom/plugin/pest`, dùng cấu hình và `TestCase` của Core. Mỗi plugin tự mang test. `custom/plugin/tests` chỉ giữ test cần nhiều plugin cùng lúc: bật mọi plugin, đặt đơn COD qua Storefront API, mở các trang chính, nghiệm thu theme. Bộ này được phép đỏ khi plugin chờ cập nhật theo R38.
- **Test kiến trúc** là của Core nhưng áp cho cả hai: `custom/plugin/pest tests/Architecture` chạy chúng trên mã plugin tuỳ chọn. Điều test cần biết về một plugin do plugin khai ở `Tests/architecture.php` (`after_commit`, `api_read_pairs`, `web_only_pages`).

## 2. Test bắt buộc theo capability

| Capability | Test tối thiểu |
|---|---|
| Money | Bảo toàn tổng khi `allocate`, làm tròn, khác tiền tệ ném lỗi |
| Phân quyền | Nhân viên thiếu permission bị chặn ở mọi route Admin/API; (sau slice 12) không model nào ngoài Catalog lọc theo `brand_id` — arch test |
| Brand (catalog) | Trang brand, facet brand, rule khuyến mãi theo brand, snapshot brand trên dòng đơn, giỏ nhiều brand → một đơn |
| Inventory | Reserve/release/commit; hết hạn; concurrency không oversell |
| Checkout | PlaceOrder thành công/hết hàng/totals đổi/voucher hết/idempotent |
| Order | Mọi transition hợp lệ và không hợp lệ; snapshot không đổi khi catalog đổi |
| Payment | IPN trùng, sai chữ ký, đến muộn; hoàn tiền không vượt số đã thu |
| Integration | Outbox chỉ có khi commit; inbox chống trùng; stale update; ownership |
| API | Auth, scope, validation, pagination, idempotency, 403 ngoài phạm vi |
| Plugin loader | Dependency order, conflict, incompatible core, boot lỗi → `failed`, safe mode |

### Commerce correctness

Mỗi kịch bản phải giữ đúng đơn, tiền và hàng khi có tranh chấp. Test nhiều tiến trình ở `tests/Concurrency` (MySQL thật); mọi tiến trình chờ cùng một mốc giờ rồi mới chạy, nếu không chúng chạy lần lượt và test xanh dù mã sai.

| Kịch bản | Kết quả bắt buộc | Test |
|---|---|---|
| Hai khách mua SKU cuối cùng | Một đơn, khách kia được báo hết hàng | `CheckoutConcurrencyTest`, `ReservationConcurrencyTest` |
| Nhiều request cùng sửa giỏ | Không mất thay đổi nào; khách đăng nhập chỉ có một giỏ mở | `CartConcurrencyTest` |
| Bấm đặt hàng nhiều lần | Cùng key: một đơn. Khác key: một đơn, không đặt phần khách chưa chọn | `CheckoutConcurrencyTest` |
| Hết giờ chờ nhưng đơn đã tạo | Gửi lại cùng key nhận đúng đơn đó | `StorefrontCheckoutApiTest` |
| IPN gửi lặp | Ghi nhận một lần | `PaymentCallbackConcurrencyTest` |
| Tiền về khi đơn hết hạn hoặc bị huỷ | Đơn được xác nhận, hoặc huỷ và hoàn đủ một lần | `PaymentCallbackConcurrencyTest`, `CancelPaymentRaceConcurrencyTest`, `PaymentFlowTest`, `RefundDurabilityTest` |
| Hoàn tiền đồng thời | Tổng hoàn không vượt số đã thu; bấm lặp chỉ hoàn một lần | `PaymentCallbackConcurrencyTest` |
| Mã giảm giá xung đột hoặc tranh nhau lượt cuối | Áp đúng luật dùng chung; không vượt lượt của mã, của khuyến mãi, của mỗi khách | `PromotionEngineTest`, `VoucherCombinationTest`, `CheckoutConcurrencyTest` |
| Giá đổi giữa lúc thêm giỏ và đặt hàng | Đơn chỉ tạo với đúng tổng và đúng giỏ khách đã thấy | `StorefrontCheckoutApiTest`, `CheckoutConcurrencyTest` |

## 3. Unit test (ví dụ)

```php
it('không cho reserve vượt available', function () {
    $level = StockLevel::restore(onHand: 5, reserved: 3, safetyStock: 1);

    expect(fn () => $level->reserve(2))->toThrow(InsufficientStock::class);
    expect($level->reserve(1)->reserved())->toBe(4);
});
```

## 4. Concurrency test (ví dụ)

```php
it('không oversell khi nhiều tiến trình cùng mua', function () {
    $variant = Variant::factory()->withStock(onHand: 5)->create();

    $results = parallel(50, fn () => app(PlaceOrder::class)->handle(PlaceOrderCommand::fake($variant, qty: 1)));

    expect($results->successful())->toHaveCount(5)
        ->and(StockLevelRecord::for($variant)->reserved)->toBe(5);
})->group('concurrency', 'mysql');
```

(`parallel()` là helper test dùng `pcntl_fork` hoặc Symfony Process, mỗi tiến trình mở kết nối DB riêng.)

## 5. Architecture test

Nằm ở `tests/Architecture`. Bảng luật → test: [boundaries §3](../../.ai/architecture/boundaries.md#3-luật--test-thi-hành). Thêm test mới thì thêm một dòng vào bảng đó.

## 6. Contract test cho plugin

**Implemented** (P1-6, 2026-10-14). Mỗi contract mà plugin implement có một bộ test trong `Modules\<Ctx>\Testing` (plugin được phép dùng — không thuộc tầng nội bộ). Plugin gọi `define()` trong file test Pest của mình, truyền factory và dữ liệu/kịch bản mẫu; implementation mặc định của Core chạy cùng bộ test trong `tests/Feature/CoreExtensionContractsTest.php`.

```php
// custom/plugin/<Plugin>/Tests/Feature/ContractsTest.php
NotificationChannelContract::define('shop.sample-sms', fn () => app(SampleSmsChannel::class), fn () => new OutgoingMessage(...),
    unreachable: new Recipient(email: 'lan@example.com'),
    succeed: fn () => Http::fake([... 200 ...]), failTemporarily: fn () => Http::fake([... 503 ...]));
```

| Bộ test | Bất biến chính |
|---|---|
| `Payment\Testing\PaymentGatewayContract` | initiate idempotent; callback đúng chữ ký được nhận, sai bị từ chối; refund idempotent theo key |
| `Fulfillment\Testing\ShippingCarrierContract` | đặt vận đơn idempotent; webhook đúng/sai chữ ký |
| `Fulfillment\Testing\SourcingStrategyContract` | phân bổ đủ số lượng từng dòng; chỉ dùng location/số lượng đang giữ |
| `Promotion\Testing\PromotionRuleContract` | cấu hình hợp lệ/sai; rule chỉ **thu hẹp** tập dòng |
| `Promotion\Testing\PromotionActionContract` | giảm giá cùng tiền tệ, không âm, không vượt số còn lại |
| `Checkout\Testing\TaxCalculatorContract` | thuế suất 0–100%, tiền thuế 0 ≤ thuế ≤ thành tiền dòng |
| `Checkout\Testing\TotalsCalculatorContract` | plugin dùng priority 300–399; không đổi dòng/đơn giá/tiền tệ |
| `Checkout\Testing\CheckoutValidatorContract` | yêu cầu hợp lệ không bị chặn; vi phạm trả `CheckoutIssue` có mã |
| `Checkout\Testing\ShippingRateProviderContract` | mã không trùng; phí không âm, cùng tiền tệ |
| `Returns\Testing\ReturnPolicyContract` | hàng chưa giao không bao giờ đủ điều kiện; từ chối có lý do |
| `Inventory\Testing\InventoryStrategyContract` | chỉ **giảm** ATS, không âm |
| `Pricing\Testing\PricingStrategyContract` | giá dương; giá gốc > giá bán; % giảm 1–99 |
| `Notification\Testing\NotificationChannelContract` | canReach đúng; lỗi tạm thời → retryable; tin rỗng → permanent; không ném exception |
| `Shared\Testing\OtpSenderContract` | lỗi nhà cung cấp chỉ ném `OtpDeliveryFailed` (để Core chuyển kênh) |
| `Integration\Testing\ConnectorContract` | phân loại ok/retryable/permanent; `Idempotency-Key = messageId` |
| `Integration\Testing\InboundHandlerContract` | xử lý lại cùng message không làm lại việc |

Mọi bộ test đều kiểm tra mã ổn định và tính xác định (cùng đầu vào → cùng kết quả). Lần chạy đầu với Core đã phát hiện 2 lỗi thật: `MailChannel` gửi email rỗng, `EmailOtpSender` ném lỗi SMTP thay vì `OtpDeliveryFailed` (Core không chuyển được sang kênh OTP khác).

## 7. End-to-End

Flow tối thiểu (chạy mỗi PR vào `main`, trên MySQL):

1. Browse PLP → PDP → chọn size → thêm giỏ.
2. Checkout với COD → đơn `pending` → xác nhận → `confirmed`.
3. Tạo shipment `manual` → `shipped` → `delivered` → reservation committed.
4. (Khi có plugin cổng online) Checkout → IPN giả → `paid`.

## 8. CI

Các job chạy song song, độc lập ([ci.yml](../../.github/workflows/ci.yml)): `secret scan`, `quality`, `sqlite` (2 phần), `mysql` (3 phần), `redis` (2 phần), `concurrency + migration`, `horizon`, `browser` (2 phần). Bộ chính chia bằng `pest --shard=i/n`; bộ trình duyệt chia theo thời gian: `StorefrontAcceptanceTest` một phần, các file còn lại một phần. CI chạy sau khi commit đã lên `main`, nên commit đỏ bị chặn ở bước deploy ([production §5](../18-operations/production.md#5-quy-trình-mỗi-lần-deploy)).

| Job | Kiểm gì |
|---|---|
| `secret scan` | gitleaks trên toàn bộ lịch sử ([security](../15-security/security.md)) |
| `quality` | [clean-room](../01-principles/clean-room-license.md), giấy phép, Pint, Larastan level 6, type coverage 100%, `composer audit`, `npm audit`, vue-tsc, `test:dnd`, `test:admin`, build |
| `sqlite`, `mysql`, `redis` | Bộ chính (module, plugin, Architecture, Feature) trên SQLite, MySQL 8.4, và với cache + session ở Redis |
| `concurrency + migration` | Group `concurrency`, group `mysql`, rollback rồi migrate lại, `vani:docs:schema --check`, vòng đời plugin trên MySQL 8.4 |
| `horizon` | Group `horizon`: tiến trình `php artisan horizon` thật với Redis và MySQL — job ở cả sáu queue, job lỗi, dừng êm khi deploy |
| `browser` | Group `browser` trên Chromium |

Bộ chính bỏ qua các group `browser`, `concurrency`, `mysql`, `horizon`, `performance` (nhóm cuối chỉ chạy tay); type coverage và quét khoá cũng là lệnh riêng. Chạy bộ chính đạt chưa có nghĩa CI đạt. Lệnh từng bước: [commands](../../.ai/context/commands.md).

Mục tiêu coverage: ≥ 80% cho `Domain/` và `Application/` của Inventory, Checkout, Ordering, Payment, Promotion, Fulfillment.
