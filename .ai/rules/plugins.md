---
paths:
  - 'custom/plugin-base/**'
  - 'custom/plugin/**'
---

# Plugins

## Chỉ dùng API công khai
Chỉ tham chiếu class Core có `#[PluginApi]`, `Modules\Extension\PluginServiceProvider`, `Modules\*\Testing`, `Modules\Shared\Domain`. Không `bind`/`singleton`/`extend` abstract của `Modules\`, không kế thừa class Core khác, không chèn middleware vào route Core (R35). Không query bảng Core — bảng riêng `plg_<plugin>_*`.

## Thiếu điểm mở rộng thì dừng
Không vòng qua, không chép logic Core, không làm phiên bản kém hơn âm thầm. Đề xuất sửa Core theo mẫu `docs/05-plugin/plugin-system.md` §10a và chờ duyệt.

## Version và phụ thuộc
Version plugin chỉ tăng khi phát hành (`contract_stage = stable`, `PluginVersionTest`, ADR-055); giai đoạn dev không tăng. Dùng Contracts/Events của plugin khác phải khai `requires.plugins`. `requires.extension_api` theo major hiện tại (`config('vanishop.extension_api')`).

## Chữ và storefront
Khoá dịch `__('vani-<plugin>::<nhóm>.<khoá>')` (id plugin đổi `.` thành `-`), đăng ký bằng `$this->translations(...)` trong `boot()`; nhãn đăng ký lúc boot truyền khoá. Tính năng storefront có Storefront API trước (R37) và khai `storefront.feature` trong manifest, client không thấy plugin id (ADR-065); view plugin chỉ in dữ liệu; URL storefront: trong view dùng `vani_route()`, trong class PHP dùng `LocalizedUrls::route()`. Số và ngày: trong view `vani_number()`, `vani_date()`; trong class `MoneyFormatter::number()`, `StoreClock::format()` — không `number_format(…, ',', '.')`, không `format('d/m/Y')`.

## Test
Có feature test; implement contract Core thì gọi `…Contract::define()` từ `Modules\<Ctx>\Testing`. Plugin hệ thống: `php artisan test --compact custom/plugin-base/<P>/Tests` và `--testsuite=Architecture`. Plugin tuỳ chọn: `custom/plugin/pest --compact <P>/Tests` và `custom/plugin/pest --compact tests/Architecture`.
