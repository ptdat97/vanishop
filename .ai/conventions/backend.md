# Quy ước backend — theo code thật

Đo trên repo 2026-12-03. Khi viết mới, **làm giống file cùng loại trong cùng module** trước, rồi mới tới bảng này. Đếm lại bằng các lệnh ở cuối.

## Khác với docs/01-principles/coding-conventions.md

[coding-conventions §2](../../docs/01-principles/coding-conventions.md) (trạng thái *Designed*) mô tả thiết kế ban đầu. Code đã đi khác — **theo code**, đừng "sửa" code cho khớp tài liệu đó:

| Tài liệu ghi | Code thật | Làm thế nào |
|---|---|---|
| `Application/Commands/<Verb><Noun>`, `Queries/`, một `handle()` | Không có thư mục nào như vậy. Use case ghi là `Application/*Service.php` (vd. `FulfillmentService`, `OrderTransitionService`) hoặc class use case đặt tên theo việc (`BulkShipmentStatus`, `OrderStatusChanger`); đọc cho Admin ở `Application/AdminQueries.php` | Thêm method vào service sẵn có của module; tách class riêng khi use case đủ lớn hoặc có nhiều nơi gọi |
| Mọi controller validate bằng FormRequest + `toData()` | Khoảng một nửa controller validate inline `$request->validate([...])`; FormRequest dùng nhiều ở Storefront, Customer, Catalog. `toData()` chỉ ở một phần FormRequest | Theo cách của controller đang sửa. **Bắt buộc** FormRequest dùng chung khi một hành động có cả Blade và Storefront API (AF1 — `StorefrontApiFirstTest`) |
| Props qua API Resource | Không có `JsonResource`. Admin: controller dựng mảng (thường từ `AdminQueries`); Storefront API: Presenter/DTO trong `Storefront\Application` | Không thêm API Resource |
| Quyền UI qua shared prop `can` | Controller truyền cờ riêng (`'canManage' => Gate::allows('fulfillment.manage')`) | Truyền cờ quyền theo trang; server vẫn `Gate::authorize` |

## Mẫu đang dùng

| Chủ đề | Mẫu | Ví dụ |
|---|---|---|
| Kiểu | `declare(strict_types=1);` trong mọi file class của module (`ModuleConventionsTest`), type hint + return type đầy đủ, PHPDoc array shape | toàn repo |
| Class | `final` mặc định — chỉ lớp cha được class khác kế thừa mới không `final` (`ModuleConventionsTest`); value object/DTO `final readonly class`; property promotion | `modules/*/Contracts/Data/*` |
| Phân quyền | `Gate::authorize('<module>.<quyền>')` ở đầu action, hoặc `authorize()` của FormRequest (vd. trait `AuthorizesCatalogManage`) để chặn trước validate (`ModuleConventionsTest`); quyền đăng ký trong `<M>ServiceProvider` bằng `PermissionRegistry::register(key, khoá dịch, [preset])` | `FulfillmentServiceProvider` |
| Lỗi nghiệp vụ | Exception kế thừa `Modules\Shared\Domain\BusinessRuleViolation`, đặt ở `Contracts/` nếu module khác cần bắt | `FulfillmentRejected` |
| Controller Admin | Action mỏng: authorize → validate → gọi Application → `back()->with('success', __('<m>::messages.<khoá>'))` hoặc `Inertia::render('<Module>::<Trang>', [...])` | `ShipmentController` |
| Transaction | `DB::transaction` trong Application (không trong controller); không gọi HTTP ra ngoài trong transaction — gọi sau `ExternalCalls::guard()` | `FulfillmentService` |
| Event | Event Core implement `ShouldDispatchAfterCommit` hoặc phát trong `DB::afterCommit` | `modules/*/Events` |
| Idempotency | Request tạo tài nguyên nhận `Idempotency-Key`; thao tác staff hàng loạt dùng khoá ổn định (`staff:<batch>:<việc>:<id>`) | `Storefront\Http\Controllers\Api\CheckoutController`, `BulkShipmentStatus` |
| Tiền | `Modules\Shared\Domain\Money` — không `float`; định dạng qua `MoneyFormatter` | [money](../../docs/02-architecture/money.md) |
| Thời gian | `CarbonImmutable`; giờ cửa hàng qua `Shared\Support\StoreClock`; không ghi cứng múi giờ/ngôn ngữ/tiền tệ (MicrokernelTest) | |
| Dịch | `__('<module>::<nhóm>.<khoá>')`, nhóm `admin` (Vue), `labels` (nhãn trạng thái), `messages` (flash/lỗi), `texts` (chuỗi server khác); luôn đủ `vi` và `en` | ADR-049, `TranslationKeysTest` |
| Lệnh Artisan | Tiền tố `vani:`; đặt ở `modules/<M>/Console` | `php artisan list vani` |
| Sinh file | `php artisan make:*` rồi chuyển vào module, sửa namespace | |

## Đếm lại

```bash
find modules -type d \( -name Commands -o -name Queries \) -path '*Application*' | wc -l
ls modules/*/Application/*Service.php | wc -l; ls modules/*/Application/AdminQueries.php | wc -l
grep -rl '$request->validate(' modules/*/Http/Controllers | wc -l
grep -rl 'extends FormRequest' modules | wc -l; grep -rl 'function toData' modules/*/Http | wc -l
grep -rl 'extends JsonResource' modules custom | wc -l
```
