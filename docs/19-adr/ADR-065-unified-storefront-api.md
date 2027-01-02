# ADR-065 — Một Storefront API thống nhất: client thấy tính năng, không thấy plugin

- Trạng thái: **Accepted** · Ngày: 2027-01-02 · Người quyết định: Owner
- Code: đợt 1 (một tài liệu API), đợt 2 (kiểm chứng ở `vanishop`), đợt 3 (tên tính năng), đợt 4 (nhãn và thông báo chung), đợt 5 (gọn Next) **Implemented**. Tiến độ: [kế hoạch](../../.ai/plans/2027-01-02-unified-storefront-api.md).
- Sửa đổi: [ADR-030](ADR-030-extension-surface-v2.md) §4.B (đường dẫn `/x/<plugin>`, khoá `extensions.<plugin id>`), [ADR-044](ADR-044-storefront-api-first.md) (plugin tự mô tả OpenAPI riêng), [ADR-054](ADR-054-headless-contract-client.md) (vai trò kiểm chứng của `vanishop-nextjs`). Bổ sung: [ADR-063](ADR-063-optional-plugins-separate.md).

## Context

Core có 78 route Storefront API, plugin có 32 route dưới `/x/<plugin>`. Mô tả nằm ở 20 file OpenAPI trong hai repo, client phải tự gom. `vanishop-nextjs` có 53 file nhắc tới plugin.

`vanishop-nextjs` đã tìm ra 61 gap hợp đồng. Khoảng ba phần tư là mô tả lệch với response, hoặc Blade có dữ liệu mà API không có. Các lỗi này có thể bắt được ngay trong `vanishop`, nhưng thực tế chỉ lộ ra khi đồng bộ sang Next.

## Problem

- Client phải biết có plugin nào, và phải sửa khi cửa hàng thay plugin bằng plugin khác cùng chức năng.
- Mỗi đợt sửa `vanishop` lại phải kiểm chứng ở cả hai thư mục.

## Decision

1. **Một tài liệu API.** `php artisan vani:api:spec <file>` ghép OpenAPI của Core và mảnh `openapi.json` của từng plugin thành một file OpenAPI 3.1 tự chứa. Trùng đường dẫn, trùng tên schema, dữ liệu plugin không có chỗ nhận hoặc `$ref` hỏng thì lệnh báo lỗi.
   - Core đánh dấu chỗ nhận dữ liệu plugin bằng `x-vani-slot` trong schema, không ghi tên plugin nào.
   - Snapshot ở repo Core khoá phần Core và plugin hệ thống. Repo `vanishop-plugins` commit bản đầy đủ ở `api/storefront-v1.json`, vì repo này đã ghim Core bằng `CORE_REF`. Phụ thuộc vẫn một chiều.
   - Client chỉ đọc file đó.
2. **Client thấy tính năng, không thấy plugin.** Mỗi plugin có mặt trên storefront khai một tên tính năng trung tính: `/reviews/…` thay `/x/vani-product-reviews/…`, `extensions.reviews` thay `extensions["vani.product-reviews"]`. Áp dụng cho cả `store`, `account_pages`, `extra` ở checkout và webhook làm mới cache. Core giữ bảng tính năng → plugin lúc chạy, không ghi sẵn tên nào. Hai plugin đã cài không được trùng tên (route của plugin đang tắt vẫn được đăng ký), và không được trùng đoạn đường dẫn của Core.
3. **Đổi thẳng trong `v1`**, không giữ đường dẫn cũ. Chuyển từng plugin một; plugin chưa khai tên vẫn ở `/x/<plugin>`.
4. **Khuôn hiển thị chung** `badges[]` và `notices[]` cho dữ liệu chỉ để hiện, để plugin thêm nhãn mà client không phải sửa. Plugin khai qua `StorefrontDisplay`; thông báo theo SKU mang `variant_ids`.
5. **Kiểm chứng hợp đồng nằm ở `vanishop`:** snapshot cho bản đã ghép, nguồn API cho slot của plugin, nguồn của tham số id, test luồng chỉ dùng HTTP, test gọi mọi thao tác GET trên cửa hàng demo đủ plugin, bảng endpoint sinh từ OpenAPI. Chữ trong tài liệu cho client cũng không nhắc tới plugin.
6. **`vanishop-nextjs` là một client bình thường.** Nó đồng bộ một file, sinh kiểu, chạy typecheck. Chỉ kiểm cả hai repo khi có thay đổi phá vỡ hoặc khi làm giao diện cho tính năng mới. Nguyên tắc của ADR-054 giữ nguyên: thiếu gì thì sửa Core, client không vòng qua.

## Alternatives

- **Core định nghĩa sẵn schema từng tính năng**, plugin chỉ cài đặt: mỗi tính năng mới phải sửa Core. Chỉ xét lại khi có hai plugin cùng một tính năng.
- **Lớp đổi tên trong Next:** chỉ dời việc biết plugin sang file khác.
- **GraphQL:** thêm dependency và hợp đồng thứ hai, không giải quyết việc Blade có mà API không có.
- **Mở `v2`:** chưa có client ngoài nào chạy thật, nên phải nuôi hai bản mà không ai cần.
- **Client tự gom mảnh như trước:** mỗi client viết lại phần ghép và phải đọc được hai repo.

## Consequences

- Đổi API của Core hoặc plugin thì phải ghi lại `custom/plugin/api/storefront-v1.json`. Test kiến trúc của repo plugin đỏ khi file cũ, và liệt kê dòng phá vỡ, dòng thêm mới.
- Đợt 1 không đổi đường dẫn hay response nào.
- Từ đợt 3, đường dẫn cũ của plugin trả 404 và webhook gửi `resources` thay `tags`. Core, plugin và client phải lên cùng lúc.

## Trade-offs

- File đã ghép là file sinh ra được commit, khoảng 860 KB. Đổi lại, diff của nó cho thấy chính xác client nhận thay đổi gì.
- File mô tả mọi plugin trong repo, kể cả plugin cửa hàng đang tắt. Client vẫn phải xử lý `404` và trường vắng mặt.
- Tính năng có tương tác riêng, như viết đánh giá hay chọn combo, vẫn cần client viết giao diện.
