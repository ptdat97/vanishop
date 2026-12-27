# ADR-048 — Version API cho plugin tách khỏi version Core; đánh dấu API cho plugin và mức ổn định

- Trạng thái: **Accepted** · Code: **Implemented** (Core 0.5.1, Extension API 1.0.0, 2026-11-17) · Người quyết định: Owner (2026-11-17, câu 1–3 của kế hoạch củng cố kiến trúc `architecture-consolidation.md` (đã gỡ khỏi docs 2026-11-18 — xem lịch sử git))
- Sửa đổi bởi: [ADR-055](ADR-055-laravel-first-simplification.md) §3 — giai đoạn `dev` không bắt tăng `extension_api`; quy tắc §5 chỉ áp ở `contract_stage = stable` (thay `extension_api_stage`).
- Liên quan: [extension-model §5](../04-extension/extension-model.md) (compatibility policy), [plugin-system §3, §6](../05-plugin/plugin-system.md), [architecture-rules R5](../01-principles/architecture-rules.md), [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md).

## Context

- Version Core (`vanishop.version`) tăng theo **mỗi** thay đổi: 0.4.59 → 0.4.69 trong hai ngày. Plugin chỉ có một cách khai tương thích là `requires.vanishop`, và mọi plugin trong repo khai `^0.4`. Ràng buộc này không bảo vệ được plugin: 0.4.x từng có thay đổi phá vỡ ở bản vá.
- `Contracts/` và `Events/` phục vụ hai nhóm người dùng: module khác của Core và plugin. `public-api.snapshot` có 291 class, trong khi plugin trong repo dùng khoảng 130. Một thay đổi chỉ module dùng vẫn bị tính là "đổi API plugin".
- Điểm mở rộng mới (EP v3 X1–X7) vào thẳng mức ổn định: muốn sửa sau khi có plugin thật dùng thì phải coi là phá vỡ.

## Decision

1. **`vanishop.extension_api`** (semver, bắt đầu `1.0.0`) là version của **API cho plugin**, tách khỏi version Core. Chỉ tăng khi bề mặt trong `tests/Architecture/plugin-api.snapshot` đổi.
2. **Manifest khai `requires.extension_api`** (vd. `^1.0`). `requires.vanishop` thành **tuỳ chọn**, chỉ dùng khi plugin cần một bản sửa lỗi cụ thể của Core. Không thoả `requires.extension_api` → `incompatible_extension_api`: không cài/bật được; plugin đang bật thì không được nạp sau deploy và chuyển `failed` (giống `incompatible_core`). Plugin trong repo **phải** khai theo major hiện tại và không khai `requires.vanishop` (test P7).
3. **Thuộc tính `#[Modules\Shared\Contracts\PluginApi]`** đánh dấu class/interface/enum thuộc API cho plugin. Plugin chỉ được dùng class đánh dấu (cùng `PluginServiceProvider`, class trong `PLUGIN_PUBLIC_SUPPORT`, `Shared\Domain`, `Testing`) — R5 kiểm bằng arch test. `Contracts`/`Events` không đánh dấu là **API giữa module**, đổi theo version Core.
4. **Mức ổn định**: `#[PluginApi]` = `stable`; `#[PluginApi(PluginApi::EXPERIMENTAL)]` = `experimental` (hook dùng khoá `stability` sẵn có). Điểm mở rộng mới vào ở `experimental`, lên `stable` sau một vòng phát hành có plugin thật dùng. EP v3 X1–X7 bắt đầu ở `experimental`.
5. **Xếp loại tự động** khi ghi snapshot mới (`VANI_UPDATE_API_SNAPSHOT=1`): có dòng của khối `stable` bị xoá/đổi → bắt tăng **major**; còn lại (thêm, đổi phần `experimental`, `experimental` → `stable`) → tăng **minor**. CHANGELOG-extension phải có ghi chú `Extension API x.y.z`.

Bề mặt trong `plugin-api.snapshot`: class `#[PluginApi]`, `PluginServiceProvider` (public + protected), class hỗ trợ `PLUGIN_PUBLIC_SUPPORT`, helper `vani_*`, hook `public` (tên, loại, tham số, mức ổn định).

## Sửa đổi 2026-11-18 (Owner): giai đoạn dev — API chưa chốt

Quy tắc thiết kế: [architecture-rules R38](../01-principles/architecture-rules.md).


- Dự án đang phát triển, chưa có plugin bên ngoài: **API cho plugin chưa chốt, ưu tiên Core**. Core được đổi cả phần `stable` (đổi constructor DTO, đổi/xoá method, đổi kiểu) khi cần cho Core; **plugin trong repo phải cập nhật theo** trong cùng commit.
- `vanishop.extension_api_stage` = `dev` (mặc định, `VANI_EXTENSION_API_STAGE`): `PluginApiSnapshotTest` hạ mức "major" xuống "minor" — vẫn phải tăng `extension_api` và ghi CHANGELOG-extension (nêu rõ thay đổi phá vỡ để plugin ngoài repo, nếu có, biết mà sửa). Không cần `@deprecated` trước.
- Khi chốt API (trước khi mở cho plugin bên thứ ba): đặt `stable`, quy tắc §5 áp lại đầy đủ.

## Sửa đổi 2026-11-20 (Owner): Core trước, plugin sau

Nhấn mạnh và nới quy tắc giai đoạn dev ở trên:

- **Khi phát triển, nâng cấp Core là ưu tiên số một. Không cần giữ tương thích ngược với plugin hiện có. Plugin cập nhật sau.**
- Bỏ yêu cầu "plugin trong repo phải cập nhật theo trong cùng commit". Commit Core chỉ cần giữ xanh bộ test Core (`modules/`, `tests/`); plugin trong `custom/plugin` cập nhật ở commit/đợt riêng sau đó, suite `Plugins` được phép đỏ ở plugin chờ cập nhật. *(Từ [ADR-063](ADR-063-optional-plugins-separate.md): plugin tuỳ chọn ở repo `vanishop-plugins`, chạy test bằng `custom/plugin/pest`.)*
- Ngoại lệ: plugin hệ thống mà bộ test Core phụ thuộc (`vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`) phải còn nạp/chạy được — ưu tiên thiết kế để chúng không vỡ, không được thì sửa tối thiểu cùng commit.
- Mỗi mục CHANGELOG-extension có thay đổi phá vỡ ghi thêm **"Plugin cần cập nhật"** (plugin nào, sửa gì); đợt cập nhật plugin xoá mục đó và tăng `version` của plugin.
- Vẫn giữ: tăng `vanishop.extension_api` (minor ở `dev`) + CHANGELOG-extension cho mọi thay đổi bề mặt; snapshot API cập nhật cùng commit Core.

## Consequences

- Core đổi API giữa module (vd. chuyển contract, thêm method service contract chỉ module dùng) không còn ép nâng plugin.
- Đánh dấu ban đầu (195 class) tính tự động: class plugin trong repo dùng ∪ interface có `TAG` ∪ kiểu kéo theo trong chữ ký/docblock. Muốn mở thêm class cho plugin → gắn `#[PluginApi]` (tăng minor).
- `public-api.snapshot` vẫn giữ toàn bộ `Contracts`/`Events` theo version Core — để thấy thay đổi API giữa module khi review.
- Chưa làm (K3): log `vani.deprecation` khi plugin dùng điểm `@deprecated`, contract test cho các tag còn thiếu.
