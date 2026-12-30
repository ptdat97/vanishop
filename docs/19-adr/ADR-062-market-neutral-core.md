# ADR-062 — Core trung lập thị trường, luật từng nước là plugin

- Trạng thái: **Accepted** (2026-12-26) · Người quyết định: Owner
- Sửa đổi: [vision §2, §3, §4](../00-overview/vision.md). Bổ sung: [ADR-029](ADR-029-commerce-microkernel.md) (Core không chứa đặc thù thị trường), [ADR-061](ADR-061-cross-border-markets.md).
- Giữ nguyên: [ADR-028](ADR-028-single-store-brand-as-catalog.md) (một cửa hàng), [ADR-033](ADR-033-out-of-scope.md) (phạm vi loại trừ), [ADR-046](ADR-046-staffed-operations-vietnam.md) (ba chốt có người).

## Context

Cửa hàng bán ở Việt Nam và hướng tới bán ở nhiều nước. ADR-029 đã đưa thuế, số điện thoại, địa giới, COD ra plugin. Khi hoàn thiện pháp lý Việt Nam cuối 2026-12, một số yêu cầu của luật Việt Nam lại được viết vào Core và theme: thông tin chủ quản website, link Bộ Công Thương, trần giảm giá 50%, giờ gửi tin quảng cáo, bắt buộc đồng ý điều khoản khi mở tài khoản, chụp phiên bản chính sách.

## Problem

Mỗi nước có luật riêng và thay đổi theo thời gian. Để luật của một nước trong Core thì cửa hàng ở nước khác phải chịu quy định không áp dụng cho mình, và mỗi lần luật đổi phải sửa Core.

## Decision

1. **Core không chứa luật của nước nào.** Tên văn bản luật, cơ quan nhà nước, mức và giờ do luật đặt ra nằm ở plugin tuân thủ của nước đó, id `vani.compliance-<mã nước>`. Việt Nam là bộ đầu tiên: `vani.compliance-vn`.
2. **Core giữ cơ chế mà nước nào cũng cần:** lịch sử đồng ý, huỷ nhận tin, xuất và xoá dữ liệu cá nhân, trần giảm giá và khung giờ gửi tin (mặc định không giới hạn), xuất xứ và dữ liệu hải quan, thị trường, tiền tệ.
3. **Hai điểm mở rộng mới:**

   | Điểm mở rộng | Plugin cung cấp | Không có plugin |
   |---|---|---|
   | `Shared\Contracts\SettingDefaults` | Giá trị mặc định cho cài đặt `core`, chỉ có hiệu lực khi nước của cửa hàng trùng `countryCode()`. Admin đã đặt thì giá trị của Admin thắng | Mặc định trung lập của Core |
   | `Customer\Contracts\RegistrationConsent` | Tài liệu khách phải đồng ý khi mở tài khoản và mã phiên bản; Core hiện ô tích, từ chối khi thiếu và ghi vào lịch sử đồng ý | Không hỏi |

4. **Chính sách của cửa hàng thuộc `vani.cms`**, vì plugin này giữ nội dung trang và nước nào cũng dùng được: đánh dấu trang khách phải đồng ý, chụp phiên bản, mở lại đúng bản khách đã đồng ý.
5. **Thêm một nước** là thêm plugin và cấu hình, không sửa Core. Thiếu điểm mở rộng thì theo [plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core).
6. Theme `vani-base` cũng trung lập: phần do luật yêu cầu hiện qua slot của plugin.
7. `tests/Architecture/MarketNeutralTest.php` chặn tên luật và cơ quan nhà nước xuất hiện lại trong `modules/` và theme.
8. **Địa chỉ dùng một khuôn cho mọi nước:** `country_code`, `region_code`, `region`, `city_code`, `city`, `postal_code`, `street_line`. `region` là tỉnh, bang, vùng; `city` là thành phố, hoặc cấp dưới của vùng trong danh mục (Việt Nam: phường/xã). Plugin địa giới của từng nước (`AddressDirectory`) đặt tên hai cấp, danh sách và việc có dùng mã bưu chính; nước không có danh mục thì nhập tay. Bộ ô theo nước giao, không theo nước của cửa hàng. Dữ liệu cũ đổi bằng migration, không giữ tên trường cũ.

## Alternatives

| Phương án | Vì sao không chọn |
|---|---|
| Giữ trong Core, bật tắt bằng cấu hình | Core phải biết luật từng nước; mỗi nước thêm nhánh và ô cài đặt |
| Mỗi quy định một plugin | Nhân viên phải bật nhiều plugin để đủ yêu cầu của một nước |
| Đưa phiên bản chính sách vào plugin tuân thủ | Phải đọc nội dung trang của `vani.cms` qua Core; nước nào cần đồng ý điều khoản cũng phải viết lại |

## Consequences

- Core bỏ `PolicyVersions`, `LinkContent`, `LinkResolver::contents()`, màn Admin → Giao diện → Chính sách và bảng `customer_policy_versions`.
- Tắt `vani.compliance-vn` thì cửa hàng ở Việt Nam mất thông tin chủ quản ở chân trang, trần giảm 50% và giờ gửi tin 7–22 giờ. `vani.cms` là plugin hệ thống, tự cài; `vani.compliance-vn` cài bằng `VANI_INSTALL_PLUGINS` ([ADR-064](ADR-064-market-plugins-optional.md)); `vani:plugin:doctor` báo phần còn thiếu.
- Storefront API đổi trường địa chỉ và đường dẫn danh mục (`/address/{country}/regions`); storefront ngoài phải cập nhật cùng lúc. Địa chỉ Việt Nam khi tắt `vani.provinces-vn` nhập tay với nhãn chung "Thành phố", "Tỉnh/Bang/Vùng".
- Cửa hàng phải đánh dấu trang chính sách trong `vani.cms` thì form mở tài khoản mới hỏi đồng ý.
