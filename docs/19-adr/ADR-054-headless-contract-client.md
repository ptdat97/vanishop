# ADR-054 — `vanishop-nextjs`: storefront Next.js làm client kiểm chứng Storefront API

- Trạng thái: **Accepted** · Ngày: 2026-12-04 · Người đề xuất: AI agent · Người quyết định: Owner (duyệt D1, 2026-12-04)
- Sửa đổi bởi: [ADR-065](ADR-065-unified-storefront-api.md) — Next đọc một tài liệu API và gọi theo tên tính năng, không còn `/x/<plugin>` (§1). Việc kiểm chứng hợp đồng đã chuyển về `vanishop` (§2); `vanishop-nextjs` là một client bình thường. §3–§5 còn hiệu lực.
- Sửa đổi: [ADR-044](ADR-044-storefront-api-first.md) §8 ("không làm app/headless mẫu"). Giữ nguyên: [ADR-009](ADR-009-storefront-architecture.md), [ADR-025](ADR-025-native-storefront-ssr-slots.md), [ADR-028](ADR-028-single-store-brand-as-catalog.md), [ADR-044](ADR-044-storefront-api-first.md) §1–§7.

## Context

ADR-044 chọn Storefront API v1 làm hợp đồng cho mọi tính năng storefront. Hợp đồng được kiểm bằng OpenAPI, snapshot và `StorefrontApiContractTest`, tức là kiểm **từ phía server**. Tuy nhiên chưa có client nào ngoài process dùng API để dựng **toàn bộ** storefront. Blade gọi use-case trong cùng process, còn JS của theme chỉ dùng một phần API. Vì vậy những chỗ thiếu chỉ lộ ra khi có một client thật, ví dụ:

- dữ liệu chỉ đến được Blade qua hook-slot dạng HTML;
- URL trả về chỉ trỏ tới route Laravel (cổng thanh toán);
- trường có trong schema nhưng không đủ để dựng giao diện.

ADR-044 §8 đã loại việc làm app/headless mẫu để giữ phạm vi. Phần Alternatives cũng đã loại việc **thay** storefront Blade bằng Next.js.

## Problem

Muốn lời hứa "có trên Blade thì có trên API" (R37) đúng trên thực tế chứ không chỉ trên giấy, cần một client độc lập dùng API như một kênh thật. Đồng thời không được làm Core phụ thuộc vào client đó, cũng không được đưa hạ tầng Node vào luồng mặc định của SME (R36).

## Decision

1. **Repo riêng `vanishop-nextjs`** (cùng thư mục `/Users/dat/Ecommerce`) chứa một storefront Next.js. Repo này chỉ dùng `/api/storefront/v1` và API của plugin (`/x/<plugin>/…`) qua HTTP. Nó không đọc DB, không gọi route Blade hay `/_vani/*`, và không nằm trong mã hay CI bắt buộc của VaniShop.
2. **Vai trò: client kiểm chứng hợp đồng.** Đây không phải storefront mặc định và không thay theme Blade. Storefront mặc định của cửa hàng vẫn là Blade `vani-base` (ADR-025, ADR-044 §1). Việc dùng `vanishop-nextjs` để bán hàng thật là một quyết định riêng của Owner sau này.
3. **Phản hồi thiếu sót:** chỗ API thiếu hoặc lệch được ghi vào `vanishop-nextjs/docs/api-gaps.md`. Next.js **không vòng qua**: không tự tính giá, tồn kho hay khuyến mãi, không gọi route web. Mỗi gap thành đề xuất sửa Core. Owner duyệt rồi mới làm theo [contract-changes](../../.ai/workflows/contract-changes.md): tăng version, cập nhật CHANGELOG, OpenAPI, schema và snapshot.
4. **Core không đổi vì client:** endpoint mới chỉ được thêm khi đó là tính năng storefront chung mà mọi kênh cần (đúng R37), không thêm endpoint riêng cho Next.js. Ngoại lệ dành cho web trong R37 (sitemap, robots, JSON-LD, mã theo dõi, trang trả về của cổng thanh toán) được xem lại từng mục khi client headless cần dữ liệu tương ứng.
5. **Mã nguồn mở bên thứ ba:** `vanishop-nextjs` được dựng trên template Next.js nguồn mở có giấy phép cho phép (MIT/BSD/Apache). Giữ file giấy phép và ghi chú nguồn gốc. Luật clean-room (không xem mã BeikeShop/VaniCommerce) vẫn áp dụng.

## Alternatives

- **Giữ ADR-044 §8, chỉ dựa vào test hợp đồng phía server:** tốn ít công nhất, nhưng không phát hiện được chỗ "schema đúng mà không dựng được giao diện". Loại.
- **Viết storefront headless trong repo `vanishop`:** kéo Node và Next.js vào CI và hạ tầng của Core, trái R36 và ADR-018. Loại.
- **Chỉ viết bộ test API (không có UI):** phát hiện lỗi hợp đồng nhưng bỏ sót thiếu dữ liệu để hiển thị và luồng người dùng thật. Bộ test này được giữ lại như một lớp bên trong `vanishop-nextjs`, không đứng riêng.

## Consequences

- (+) R37 được kiểm bằng một kênh thật; tìm ra gap trước khi có app, Zalo Mini App hay đối tác headless.
- (+) Có sẵn nền cho kênh headless khi doanh nghiệp lớn lên, không phải viết lại luật.
- (−) Phải bảo trì thêm một repo; spec phải được đồng bộ sang (`api:sync`).
- (−) Gap mở ra việc sửa Core. Owner phải xếp thứ tự xử lý cùng roadmap hiện có.

## Trade-offs

Thêm một repo và việc rà gap, để đổi lấy bằng chứng thực tế rằng Storefront API đủ cho mọi kênh, mà không thay đổi storefront mặc định hay hạ tầng của Core.
