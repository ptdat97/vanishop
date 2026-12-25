# Đặc tả đối chiếu hệ tham chiếu v3 → kế hoạch refactor `modules/`

> Trạng thái: **Backlog đối chiếu, cập nhật 2026-12-01** (đầu ra nghiên cứu 2026-11-03; **Owner đã trả lời §7 cùng ngày**). Nhiều hạng mục đã được triển khai sau đó; trạng thái ở bảng §6/§6b và [status](../00-overview/status.md) là căn cứ hiện hành, không dùng nhận định cũ trong phần mô tả như trạng thái code.
>
> Liên quan: [reference-comparison](../02-architecture/reference-comparison.md) (kết luận học gì, giữ gì — tài liệu này **chi tiết hoá** nó theo từng module), [commerce-kernel](../02-architecture/commerce-kernel.md) (cái gì vào Core, cái gì là plugin), [ADR-033](../19-adr/ADR-033-out-of-scope.md) (phạm vi), [ADR-036](../19-adr/ADR-036-service-result-hooks.md) (hook tại kết quả service).

## 0. Đọc trước: clean-room

Tài liệu này được viết theo [clean-room §3](../01-principles/clean-room-license.md) ở **vai trò nghiên cứu**: người viết đã đọc mã nguồn hệ tham chiếu (bản v3 mới hơn bản đã nghiên cứu ngày 2026-10-02) và chỉ ghi lại **khái niệm, hành vi, quy tắc nghiệp vụ** bằng lời của VaniShop.

- Tài liệu **không** chứa tên hàm, tên class, tên bảng/cột, tên hook, tên route hay chuỗi hiển thị của hệ tham chiếu. Mọi tên trong tài liệu là tên **đề xuất của VaniShop**.
- Người code **chỉ đọc tài liệu này** và các tài liệu nó dẫn tới. Không mở mã nguồn hệ tham chiếu, không đưa nó vào context của AI agent khi sinh code (clean-room §3.4). Phiên làm việc đã đọc mã nguồn tham chiếu **không** dùng để viết code VaniShop.
- ⚠️ **Việc cần làm ngay**: thư mục mã nguồn hệ tham chiếu v3 cùng file nén của nó đang nằm cạnh repo VaniShop trên máy dev (thư mục cha của `vanishop/`). Theo clean-room §7, sau khi Owner duyệt tài liệu này, chuyển chúng ra lưu trữ offline (chỉ phục vụ audit), không để trong thư mục làm việc của agent.

## 1. Tóm tắt

**Kiểm kê hệ tham chiếu v3** (đếm file PHP theo thư mục lõi): khu quản trị web ~150, API quản trị ~30, storefront web ~90, API storefront ~20, model 58, repository 31, service dùng chung 16, **AI ~170** (mới so với bản đã nghiên cứu), bộ cài ~25, lệnh console 16, mail + notification 28, thư viện tiện ích 8, định nghĩa trường 24, hook 5, plugin loader 3. Cộng với một file **hàm toàn cục ~60 hàm**.

**Nhận định**

1. **Lõi thương mại**: VaniShop đã vượt (tồn kho reservation, 4 chiều trạng thái đơn, tiền số nguyên, idempotency, outbox). Không refactor lõi theo hệ tham chiếu; chỉ bổ sung vài quy tắc nghiệp vụ nhỏ (§3).
2. **Khoảng trống thật nằm ở bề mặt**: điều hướng/link có kiểu + trình sửa menu, khối trang chủ, cấu hình vận hành storefront (bảo trì, ẩn giá, khách vãng lai), tài khoản khách (yêu thích, xoá tài khoản, đã xem), quản trị nhân viên/vai trò, cấu hình bộ lọc, Admin API.
3. **Hàm toàn cục**: VaniShop chỉ có helper hook. Hệ tham chiếu dùng helper toàn cục làm "API ngắn" cho theme và plugin (đọc cấu hình, sinh URL, định dạng tiền, ảnh thu nhỏ, người dùng hiện tại). Để chuyển plugin dễ ([ADR-034](../19-adr/ADR-034-vanicommerce-plugin-migration.md)), **một bộ helper mỏng tên `vani_*`** bọc contract sẵn có — Owner đã duyệt: [ADR-037](../19-adr/ADR-037-vani-helpers.md) (§4).
4. **AI & agent**: hệ tham chiếu v3 thêm trợ lý AI trong Admin (nhiều agent, công cụ thao tác dữ liệu, bộ nhớ hội thoại, xác nhận trước khi ghi, hạn mức, chống prompt injection, nhật ký) và một máy chủ MCP + giao thức khám phá catalog cho agent bên ngoài. **Owner đóng băng (2026-11-03)** — §3.18 chỉ giữ lại phần ghi nhận.

## 2. Bản đồ: hệ tham chiếu → module VaniShop

| Khu vực hệ tham chiếu (khái niệm) | Module / nơi đích ở VaniShop | Ghi chú |
|---|---|---|
| Cấu hình hệ thống nạp một lần vào bộ nhớ, đọc qua helper | `Tenancy` (`Settings`) | Đã có; thiếu nhóm khoá vận hành storefront (§3.2) |
| Đa ngôn ngữ, đa tiền tệ, tỷ giá | `Shared` (`StoreLocale`, `Money`) | Owner 2026-11-05: **hiện chỉ tiếng Việt + VND**, giữ cơ chế để mở sau. Ngôn ngữ: bật ở Admin → Cài đặt → Cửa hàng (mới cài: `vi`; bật `en` là có URL `/en`, hreflang, tab bản dịch — test luôn chạy `vi,en`). Tiền: một tiền tệ `VANI_CURRENCY`, cột `currency` + `Money`/`Currency` đã có ở giá, giỏ, đơn, thanh toán (§5) |
| Quốc gia, châu lục, vùng, tỉnh | `vani.provinces-vn` + `Checkout` (`AddressDirectory`) | Chỉ địa giới VN |
| Nhân viên, vai trò, quyền, token API quản trị | `Identity` | Thiếu Admin quản lý nhân viên/vai trò (§3.3) |
| Hook (filter/action/blade), plugin loader, trường cấu hình plugin | `Extension` | Đã có và chặt hơn; thiếu helper ngắn (§4) |
| Sản phẩm, SKU, thuộc tính, danh mục, thương hiệu, liên kết sản phẩm, lượt xem | `Catalog` | Thiếu ghi nhận lượt xem/"đã xem" (§3.5) |
| Giá theo nhóm khách (hệ số giảm toàn đơn) | `Pricing` (giá thành viên) | Khác chủ đích: giá theo dòng, không giảm toàn đơn (§3.6) |
| Giỏ hàng, chọn dòng để thanh toán, mua ngay, giỏ mini | `Cart` | **Implemented** (Core 0.3.64, §3.8) |
| Checkout, tổng tiền theo pipeline, thuế theo vùng, khối lượng | `Checkout` | Đã có pipeline; thuế VN là plugin |
| Máy trạng thái đơn, lịch sử, vận đơn, thanh toán, tự huỷ/tự hoàn tất | `Ordering`, `Fulfillment`, `Payment` | Đã có, tách 4 chiều |
| Đổi trả + lý do | `Returns` | Đã có; thiếu danh mục lý do do Admin quản lý (§3.13) |
| Khách hàng, nhóm, địa chỉ, yêu thích, quên mật khẩu, mã xác minh | `Customer` | Thiếu yêu thích (plugin), xoá tài khoản tự phục vụ (§3.15) |
| Mail theo sự kiện + nhật ký mail, push app | `Notification` | Đã có; push app là kênh plugin |
| Trang + chuyên mục bài viết, sản phẩm gắn bài viết | plugin `vani.cms` | Thiếu chuyên mục, gắn sản phẩm (§3.17) |
| Trang chủ kéo-thả, header, footer, menu, trang chủ app | `Storefront` (page builder) + Extension | Thiếu link có kiểu, menu editor, header/footer (§3.16) |
| Bộ lọc nhiều chiều cấu hình được | `Catalog` (`ProductFilters`) + Storefront | Thiếu cấu hình facet trong Admin (§3.5) |
| Sitemap | `Storefront` (`SitemapProvider`) | Đã có |
| Báo cáo, dashboard | `Extension` (`ReportProvider`, `DashboardWidget`) + `vani.reports` | Đã có |
| Quản lý file | Thư viện media Core | Đã có |
| Dịch máy nội dung | `TranslationProvider` (Later) | §3.4 |
| API storefront | `/api/storefront/v1` | Đã có phần lớn |
| API quản trị | `/api/admin/v1` (Designed) | §3.19 |
| AI trợ lý, MCP, khám phá catalog cho agent | — | ❄️ Đóng băng (§3.18) |
| Bộ cài web, kho plugin trực tuyến, kiểm tra license theo domain, chuyển dữ liệu từ nền tảng khác | — | Không áp dụng (§5) |

## 3. Đặc tả theo module

Mỗi mục: **Tham chiếu** (hành vi đã quan sát, viết bằng lời) · **VaniShop hiện có** · **Đặc tả cần làm** · **Vị trí** (Core/plugin, theo [commerce-kernel](../02-architecture/commerce-kernel.md)) · **Ưu tiên** (P0 trước go-live, P1 sau go-live, P2 khi có nhu cầu).

### 3.1 Shared

**Tham chiếu**: định dạng tiền theo tiền tệ hiện hành (có hoặc không ký hiệu), quy đổi tiền tệ theo tỷ giá, định dạng ngày giờ một mẫu cố định, rút gọn số lớn (nghìn/triệu/tỷ) cho thống kê, cắt chuỗi theo ký tự đa byte, đơn vị khối lượng và quy đổi giữa chúng, "registry" giá trị theo request (ghi đè locale/tiền tệ/người dùng trong một request), lấy IP client, phát hiện thiết bị di động, phát hiện HTTPS sau proxy.

**VaniShop hiện có**: `Money` + `MoneyFormatter`, `StoreClock`, `StoreLocale`, `CurrentContext`/`ContextScope` (actor + locale theo request), correlation id.

**Đặc tả cần làm**
1. ✅ (R3, 2026-11-05, Core 0.3.73 — định dạng `compact`/`money_compact` của `Formats`, `MoneyFormatter::compact()`, đơn vị theo `vanishop.locale.compact_units`; `vani.reports` 1.1.0 dùng cho doanh thu 30 ngày, biểu đồ 14 ngày) **Định dạng số rút gọn** cho dashboard: `1 250` → `1,3 N`, `2 400 000` → `2,4 Tr`, `1 200 000 000` → `1,2 Tỷ`; dấu thập phân theo locale; dùng trong `DashboardWidget`. Thuộc `Shared\Formats` (đã có `Formats` trong Extension — kiểm tra trước, mở rộng thay vì tạo mới).
2. ✅ (R3, 2026-11-05, Core 0.3.73 — Catalog đã lưu `variants.weight_gram` nguyên; chưa có plugin hãng gửi khối lượng) **Khối lượng**: một kiểu giá trị `Weight` (gram, số nguyên) + quy đổi từ kg/g/lb/oz khi nhập liệu. Lưu gram nguyên để tránh số thực trong tính phí ship. Kiểm tra cách Catalog/`vani.ghn` đang lưu khối lượng trước khi đổi.
3. ✅ (R1-1, 2026-11-03) **IP client**: không đọc header của CDN/proxy trực tiếp (giả mạo được). Chỉ dùng IP Laravel trả về sau khi cấu hình proxy tin cậy; ghi rõ trong [security](../15-security/security.md).
4. ✅ (R1-1, 2026-11-03) **Host an toàn**: URL tuyệt đối (email, sitemap, callback cổng thanh toán) chỉ sinh từ `APP_URL`, không từ header `Host` của request. Thêm test cho link trong email khi request có `Host` lạ.
5. **Không làm**: registry toàn cục theo request — VaniShop dùng `ContextScope` (có phạm vi, tự khôi phục), không có kho giá trị toàn cục ghi đè được.

**Vị trí**: Core `Shared`. **Ưu tiên**: P1 (1, 2), P0 (3, 4 — bảo mật).

### 3.2 Tenancy — cấu hình cửa hàng

**Tham chiếu**: toàn bộ cấu hình nằm trong một bảng nhóm/khoá/giá trị, nạp một lần mỗi request vào config; có một điểm lọc khi đọc cấu hình hệ thống (plugin ghi đè giá trị đọc ra). Các nhóm khoá quan sát được: thông tin cửa hàng (tên, địa chỉ, quốc gia/tỉnh mặc định, meta SEO), giao diện đang dùng, số sản phẩm mỗi trang, ảnh placeholder, kích thước ảnh gốc sản phẩm, URL CDN, từ khoá tìm kiếm nổi bật, **chế độ bảo trì**, **chỉ hiện giá khi đã đăng nhập**, **cho phép khách vãng lai đặt hàng**, **duyệt khách đăng ký**, captcha khi đăng ký, nhóm khách mặc định, số phút tính lại một lượt xem sản phẩm, **tự huỷ đơn chưa thanh toán sau N phút**, **tự hoàn tất đơn đã giao sau N ngày**, danh sách hãng vận chuyển, bắt buộc SĐT trong địa chỉ, cấu hình mail (driver, SMTP, gửi qua queue), địa chỉ nhận mail cảnh báo, đường dẫn Admin, cấu hình header/footer/menu/trang chủ (JSON), cấu hình bộ lọc, cấu hình AI.

**VaniShop hiện có**: `Settings` (`get`/`set`/`forget`/`explicit`, secret mã hoá, `SettingDefinition` sinh form Admin), `config/vanishop.php` cho múi giờ/ngôn ngữ/tiền/rate limit; hết hạn thanh toán và hoàn tất sau hạn đổi trả đã có trong Payment/Fulfillment.

**Đặc tả cần làm** — thêm nhóm định nghĩa cấu hình **`storefront.*`** (khai báo bằng `SettingDefinition`, có rule validate, hiển thị trong Admin → Cài đặt):

| Khoá đề xuất | Kiểu | Mặc định | Hành vi |
|---|---|---|---|
| `storefront.maintenance` | bool | false | Bật: mọi trang storefront trả 503 + trang bảo trì của theme, header `Retry-After`; nhân viên đã đăng nhập Admin vẫn xem được; `/health`, IPN thanh toán, webhook vận chuyển, Integration API **không** bị chặn |
| `storefront.maintenance_message` | text | rỗng | Nội dung trang bảo trì |
| `storefront.price_visibility` | enum `public`/`members` | `public` | `members`: khách chưa đăng nhập thấy "Đăng nhập để xem giá", không thêm được vào giỏ; Storefront API trả giá `null` + cờ; JSON-LD bỏ `offers` |
| `storefront.guest_checkout` | bool | true | Tắt: checkout yêu cầu đăng nhập; API trả lỗi nghiệp vụ có mã |
| `storefront.per_page` | int 12–60 | 24 | Số sản phẩm mỗi trang danh mục/tìm kiếm |
| `storefront.popular_searches` | danh sách chuỗi | rỗng | Gợi ý dưới ô tìm kiếm khi chưa gõ |
| `storefront.placeholder_image` | media id | ảnh của theme | Ảnh thay thế khi sản phẩm thiếu ảnh |

Ghi chú cho `storefront.price_visibility` (Owner cần, 2026-11-03):
- Trang cache CDN không được chứa giá khi bật `members`: giá trên thẻ sản phẩm/PDP được điền sau qua `GET /api/storefront/v1/me/prices` (phiên cùng nguồn, ADR-044) chỉ khi có phiên khách đã đăng nhập; HTML cache luôn là bản "Đăng nhập để xem giá".
- Giỏ, checkout, Storefront API (`/products`, `/products/{slug}`, giỏ) kiểm tra cùng một chính sách (`PriceVisibility` trong Storefront, một chỗ quyết định) — không chỉ ẩn ở view.
- Sitemap, feed và JSON-LD không chứa giá khi bật `members`.
- Đổi cấu hình phải xoá cache CDN của trang storefront (ghi trong [operations](../18-operations/operations.md)).

Không có cấu hình duyệt tài khoản: Owner quyết định tài khoản mới **không cần duyệt** (2026-11-03).

Quy tắc: plugin **không** ghi đè giá trị đọc ra (khác tham chiếu); muốn đổi hành vi thì dùng hook service ([ADR-036](../19-adr/ADR-036-service-result-hooks.md)) tại nơi dùng giá trị.

**Vị trí**: định nghĩa khoá thuộc module dùng nó (Storefront, Customer), lưu qua `Settings` của Tenancy. **Ưu tiên**: P0 (bảo trì, khách vãng lai, ẩn giá), P1 (còn lại).

**Trạng thái**: ✅ `storefront.maintenance`, `storefront.maintenance_message` (Storefront) và `storefront.guest_checkout` (khoá định nghĩa ở Checkout — nơi chặn đặt hàng) — R1-2, 2026-11-03, Core 0.3.49, [storefront §5](../14-storefront/storefront.md). Nhân viên xem trước bằng cookie có chữ ký phát từ Admin (cookie phiên Admin giới hạn path nên storefront không đọc được). ✅ `storefront.price_visibility` — R1-3, 2026-11-03, Core 0.3.50 (`PriceVisibility` trong Storefront; giỏ/checkout qua middleware `vani.prices-visible`; khách đăng nhập nhận giá trên trang cache qua `/_vani/gia?p[]=`). ✅ P1 — R2, 2026-11-04, Core 0.3.70: `storefront.per_page` (int 12–60, mặc định 24 — web + Storefront API khi không truyền `per_page`), `storefront.popular_searches` (text, mỗi dòng một từ khoá, tối đa 10 — `datalist` ở ô tìm kiếm + nhãn ở trang tìm kiếm khi chưa gõ), `storefront.placeholder_image` (int = ID ảnh, định nghĩa ở Catalog — thẻ sản phẩm thiếu ảnh, `MediaUrls::image`, `vani_image`). Ảnh thay thế nhập bằng ID vì `SettingDefinition` chưa có kiểu chọn ảnh.

### 3.3 Identity — nhân viên, vai trò

**Tham chiếu**: CRUD nhân viên + vai trò + gán quyền trong Admin; "root" là danh sách id nhân viên không bị giới hạn quyền; lệnh console tạo root đầu tiên và đổi mật khẩu root; nhân viên tự sửa hồ sơ, đổi ngôn ngữ giao diện Admin theo từng người; quên mật khẩu Admin qua email; token API cho nhân viên (Admin API); quyền chi tiết cho từng nhóm màn hình.

**VaniShop hiện có**: guard `staff`, vai trò + permission registry, scope owner/location, `Authorizer`, audit, `vani:staff:create-owner`, chính sách mật khẩu.

**Đặc tả cần làm**
1. **Admin → Nhân viên**: danh sách (tìm theo tên/email, lọc vai trò, trạng thái), tạo (gửi link đặt mật khẩu một lần, hết hạn 24h — không đặt mật khẩu hộ), khoá/mở khoá, gán vai trò theo scope. Không xoá cứng nhân viên đã có audit (chỉ khoá). Không tự khoá hoặc tự hạ quyền chính mình; không khoá Owner cuối cùng.
2. **Admin → Vai trò**: tạo/sửa/xoá vai trò, chọn quyền theo nhóm (lấy từ permission registry, gồm quyền do plugin khai báo). Chặn xoá vai trò đang được gán.
3. **Hồ sơ của tôi**: đổi tên, mật khẩu (nhập mật khẩu cũ), ngôn ngữ Admin riêng (vi/en, lưu theo nhân viên, `StoreLocale` của Admin đọc giá trị này).
4. **Quên mật khẩu Admin**: link một lần qua email, rate limit theo email + IP, không tiết lộ email có tồn tại hay không; audit.
5. **Lệnh console**: `vani:staff:reset-password {email}` (in link đặt lại, không in mật khẩu).
6. Token Admin API: thiết kế cùng §3.19.

Mọi thao tác ghi audit qua `AuditLogger`. **Vị trí**: Core `Identity`. **Ưu tiên**: P0 (1, 2, 4), P1 (3, 5).

**Trạng thái**: ✅ 1, 2, 4 — R1-4, 2026-11-03, Core 0.3.51 ([security §2](../15-security/security.md)). Bổ sung so với đặc tả: không cấp quyền mình không có (chống leo thang quyền); mở khoá nhân viên chưa từng đăng nhập → quay về `invited` + gửi lời mời mới. ✅ 3, 5 — R3, 2026-11-05, Core 0.3.72: Admin → Hồ sơ của tôi (`/admin/ho-so`, bấm tên ở góc trên) — tên, ngôn ngữ Admin riêng `staff_users.locale` (thông báo/lỗi/nhãn từ server; chữ trong giao diện Vue vẫn tiếng Việt), đổi mật khẩu cần mật khẩu hiện tại; `vani:staff:reset-password {email}` in link đặt lại (hoặc lời mời mới nếu chưa kích hoạt), từ chối nhân viên bị khoá, ghi audit. Còn: 6 (§3.19).

### 3.4 Extension — hook, plugin, cấu hình plugin

**Tham chiếu**
- Ba loại điểm mở rộng: lọc giá trị (filter), hành động (action), và **chèn/bọc HTML trong view** (một khối có thể được nối thêm, thay thế, hoặc bọc nội dung gốc; có ưu tiên; có cơ chế "giả lập" kết quả khi debug).
- Plugin = thư mục tự chứa: manifest (mã, tên đa ngôn ngữ, loại, phiên bản, tác giả), lớp khởi động đăng ký hook, khai báo trường cấu hình (kiểu, nhãn đa ngôn ngữ, bắt buộc, rule validate, giá trị chọn), route storefront/Admin, view, ngôn ngữ, migration, thư mục tài nguyên tĩnh phục vụ qua một route chung.
- Loại plugin: thanh toán, vận chuyển, tổng tiền, dịch máy, giao diện, khác. Plugin bật theo thứ tự ưu tiên; plugin loại "tổng tiền" thêm dòng vào tổng đơn.
- Plugin tải ảnh thu nhỏ từ thư mục riêng của nó.
- Kiểm tra cập nhật phiên bản plugin từ máy chủ của nhà phát hành.

**VaniShop hiện có**: `Hook` (filter/action/collect/slot, registry, strict mode, đo thời gian), manifest `vanishop.json`, dependency resolver, lifecycle, `adminFormSection`/`adminColumn`/…, `storefrontRoutes`/`storefrontPages`, slot storefront, hook service `vani.service.*` và helper canonical `vani_*`.

**Đặc tả cần làm**
1. ✅ (R2, 2026-11-04, Core 0.3.69) **Helper ngắn cho plugin và theme** — §4, [ADR-037](../19-adr/ADR-037-vani-helpers.md).
2. ✅ (R2, 2026-11-04, Core 0.3.69 — publish cả trong `vani:plugin:cache` khi deploy) **Tài nguyên tĩnh của plugin**: plugin khai báo thư mục `public` trong manifest; khi bật plugin, Core **publish** sang `public/plugins/<id>/` với tên file có hash (cache dài hạn), không phục vụ qua route PHP. Helper `vani_asset()` trả URL. Gỡ plugin xoá thư mục publish.
3. **Ảnh của plugin**: plugin muốn ảnh thu nhỏ thì đăng ký ảnh vào Thư viện media Core (đã có khử trùng lặp), không tự resize.
4. **Không làm**: bọc/thay HTML của view (giữ quyết định [ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md): slot chỉ nối thêm, thay khối bằng override view trong theme); kiểm tra cập nhật từ máy chủ ngoài ([ADR-026](../19-adr/ADR-026-plugin-deploy-via-code.md)).
5. ⏳ (thiết kế: [ADR-041](../19-adr/ADR-041-translation-provider.md) — **Proposed** 2026-11-05, **hoãn**: hiện chỉ tiếng Việt, xem lại khi bật ngôn ngữ thứ hai) **`TranslationProvider`** (Later → P2): plugin dịch máy đăng ký nhà cung cấp; form bản dịch Admin hiện nút "Dịch từ tiếng Việt" cho từng trường khi có ít nhất một provider bật. Kết quả chỉ điền vào form, nhân viên lưu bằng tay.

**Vị trí**: Core `Extension`. **Ưu tiên**: P1 (1, 2), P2 (3, 5).

### 3.5 Catalog

**Tham chiếu**: sản phẩm có biến thể sinh từ các chiều (màu, size…), mỗi biến thể một SKU (mã, giá, giá gốc, giá vốn, tồn, ảnh); sản phẩm có video, khối lượng + đơn vị, cờ cần giao hàng, lớp thuế, vị trí sắp xếp, bật/tắt, xoá mềm; thuộc tính theo nhóm; sản phẩm liên quan; đếm lượt xem có chống đếm trùng trong N phút; tìm kiếm + gợi ý (sản phẩm, danh mục, thương hiệu); "sản phẩm nổi bật"; **bộ lọc nhiều chiều** do Admin cấu hình (khoảng giá + chọn thuộc tính nào làm bộ lọc); danh sách thương hiệu theo chữ cái đầu; dữ liệu mẫu sinh tự động cho dev.

**VaniShop hiện có**: Style/Style Color/variant, danh mục cây, thương hiệu, thuộc tính spec/internal, màu + size theo hệ size, media, bộ sưu tập, liên kết + video sản phẩm, `SearchProvider` (database; plugin Meilisearch đã gỡ 2026-11-12), `ProductFilters` (facet màu, thuộc tính, thương hiệu), dữ liệu demo `DemoSeeder` (database/seeders — thay plugin `vani.demo-catalog`, 2026-11-05).

**Đặc tả cần làm**
1. ✅ (R2, 2026-11-04, Core 0.3.71 — thương hiệu, nhóm màu (danh sách/ô màu), từng thuộc tính spec lọc được; **giá và size chưa** vì `SearchProvider` chưa lọc được, cần mở rộng `ProductSearchQuery` + provider) **Cấu hình facet** (Admin → Catalog → Bộ lọc): bật/tắt từng facet (giá, màu, size, thương hiệu, từng thuộc tính `spec`), thứ tự hiển thị, kiểu hiển thị (danh sách tick, ô màu, thanh trượt giá). Lưu trong `Settings` (`catalog.facets`). `ProductFilters` và trang danh mục đọc cấu hình này; facet không có giá trị nào trong tập kết quả thì ẩn.
2. ✅ (R4, 2026-11-05, Core 0.3.79 — beacon `POST /_vani/xem` miễn CSRF, bảng `style_view_stats`, `ProductViewStatistics`, cột Admin "Lượt xem 30 ngày"; plugin độc lập `vani.recently-viewed` sở hữu beacon PDP, lịch sử và các mục "Đã xem" ở PDP/giỏ) **Lượt xem & "đã xem gần đây"**: event `ProductViewed` (product id, customer id nếu có, phiên ẩn danh) phát từ PDP **qua beacon JS sau khi trang tải** (trang PDP cache CDN được, không ghi DB lúc render). Đếm lượt xem gom theo giờ (bảng tổng hợp, không ghi mỗi lượt một dòng); chống đếm trùng cùng phiên trong 30 phút. "Đã xem gần đây" lưu phía trình duyệt (tối đa 30 product id), render qua `GET /products?ids=` (đã có). Không lưu lịch sử xem phía server cho khách (giảm dữ liệu cá nhân).
3. ✅ (R4, 2026-11-05, Core 0.3.77 — `Storefront\Application\BrandIndex`, view nhận `$brandGroups`) **Thương hiệu theo chữ cái**: trang `/thuong-hieu` nhóm theo chữ cái đầu (bỏ dấu tiếng Việt khi nhóm: "Đ" vào nhóm riêng "Đ").
4. ✅ (R2, 2026-11-04, Core 0.3.71 — trước đó chưa có endpoint gợi ý nào: thêm `GET /search/suggestions` + dropdown ở ô tìm kiếm của `vani-base`) **Gợi ý tìm kiếm** trả cả danh mục và thương hiệu khớp tên (tối đa 3 mỗi loại) bên cạnh sản phẩm — kiểm tra `SearchProvider` hiện trả gì trước.
5. **Đã có, không làm lại**: biến thể, khối lượng (xem §3.1-2), xoá mềm (VaniShop dùng `archived`), dữ liệu mẫu.

**Vị trí**: Core `Catalog` + `Storefront`. **Ưu tiên**: P1 (1, 4), P2 (2, 3).

### 3.6 Pricing

**Tham chiếu**: nhóm khách có **hệ số giảm theo phần trăm trên tạm tính toàn đơn**, thêm thành một dòng giảm trong tổng đơn; có điểm lọc để plugin đổi hệ số.

**VaniShop hiện có**: bảng giá `member` theo nhóm khách (0.3.35) — giá theo dòng, priority, khung giờ.

**Trạng thái**: ✅ đã có từ `vani.promotion-rules` (rule `in_customer_groups`, có test) — kiểm tra 2026-11-05, không cần làm thêm.

**Đặc tả**: **giữ khác biệt chủ đích**. Giảm theo nhóm khách là giá theo dòng (hiển thị đúng trên thẻ sản phẩm, PDP, giỏ), không phải dòng giảm cuối đơn. Nếu Owner cần "giảm X% toàn đơn cho nhóm VIP" thì làm bằng khuyến mãi tự động có rule "thuộc nhóm khách" (plugin `vani.promotion-rules` thêm rule `in_customer_groups`), để đi qua giá sàn, ngân sách, truy vết `order_adjustments`.

**Vị trí**: plugin `vani.promotion-rules`. **Ưu tiên**: P2.

### 3.7 Inventory

**Tham chiếu**: tồn nằm trên SKU, trừ khi đơn chuyển sang đã thanh toán, cộng lại khi hoàn; kiểm tra tồn lúc thêm giỏ và lúc đặt.

**VaniShop**: đã vượt (reservation đa kho, ATS, ledger). **Không có việc refactor.**

### 3.8 Cart

**Tham chiếu**: mỗi dòng giỏ có cờ "đã chọn"; checkout chỉ lấy dòng đã chọn, dòng không chọn ở lại giỏ sau khi đặt; **mua ngay** = thêm dòng rồi chỉ chọn riêng dòng đó; chọn/bỏ chọn nhiều dòng một lần; giỏ mini (số lượng + vài dòng gần nhất) cho header; giới hạn số lượng mỗi dòng.

**VaniShop hiện có**: `Carts` (thêm cộng dồn, sửa, xoá, gộp), cờ dòng `unavailable/insufficient_stock/price_changed`, sự kiện trình duyệt `vani:cart-updated`.

**Đặc tả cần làm**
1. **Chọn dòng để thanh toán**: thêm thuộc tính `selected` (mặc định true) trên dòng giỏ; thao tác `select(lineIds)`, `deselect(lineIds)`, `selectOnly(lineIds)`. `Checkout::quote`/`placeOrder` chỉ dùng dòng đã chọn; sau khi đặt thành công, chỉ dòng đã chọn chuyển sang đơn, giỏ giữ dòng còn lại (giỏ **không** chuyển `converted` nếu còn dòng). Khuyến mãi tính trên dòng đã chọn. Dòng `unavailable` không chọn được.
2. **Mua ngay**: `POST /gio-hang` với cờ `buy_now` → thêm dòng, `selectOnly` dòng đó, chuyển thẳng tới checkout. Không xoá dòng khác.
3. **Giỏ mini**: endpoint đọc nhẹ (tổng số lượng + 3 dòng gần nhất + tạm tính), không tính khuyến mãi; dùng cho header qua `/_vani/phien` (đã có cơ chế phiên tách khỏi trang cache).
4. Concurrency: thao tác chọn dùng cùng khoá giỏ hiện có.

**Vị trí**: Core `Cart` + `Checkout` + `Storefront`. **Ưu tiên**: P1. **Test**: feature (đặt đơn giữ dòng chưa chọn), invariant (đơn chỉ có dòng đã chọn), API schema.

**Trạng thái**: **Implemented** (Core 0.3.64) — `cart_lines.selected`, `Carts::buyNow/select/deselect/selectOnly/markOrdered`, `PUT /carts/{id}/selection`, `POST /gio-hang/chon`, nút "Mua ngay", giỏ mini qua `/_vani/phien`. Sau khi đặt, dòng còn lại của giỏ được chọn lại (backlog L5, Owner 2026-11-18). Test: `CartSelectionTest`, `tests/Feature/Invariants/CartSelectionInvariantsTest.php`.

### 3.9 Promotion

**Tham chiếu**: không có engine khuyến mãi trong lõi (do plugin). **Không có việc refactor**; xem §3.6 cho rule nhóm khách.

### 3.10 Checkout

**Tham chiếu**: checkout là một trang trạng thái: chọn/nhập địa chỉ giao và địa chỉ thanh toán (khách vãng lai nhập trực tiếp), chọn phương thức giao (phí tính theo khối lượng giỏ), chọn phương thức thanh toán, mỗi lần đổi thì tính lại và trả dữ liệu mới; tổng đơn là chuỗi các bộ tính (tạm tính, phí giao, thuế, giảm theo nhóm khách, dòng do plugin thêm) theo thứ tự; thuế theo **lớp thuế × địa chỉ** (giao/thanh toán/cửa hàng) với nhiều mức thuế và loại phần trăm/cố định; nếu không có sản phẩm cần giao thì ẩn bước giao hàng; trang thành công.

**VaniShop hiện có**: `Checkout::quote`/`placeOrder` stateless ([ADR-023](../19-adr/ADR-023-stateless-checkout.md)), `TotalsCalculator` theo priority, `TaxCalculator` (VAT VN là plugin), `ShippingRateProvider`, `AddressDirectory`.

**Đặc tả cần làm**
1. **Sản phẩm không cần giao**: **không làm** — Owner chỉ bán hàng vật lý (2026-11-03). Mọi đơn đều có giao hàng; không thêm cờ "không cần giao".
2. ✅ (R3, 2026-11-05, Core 0.3.73 — `TotalsLine::$weightGram`, `TotalsContext::weight()`/`missingWeight()`; `vani.shipping-flat-rate` 1.2.0 có phụ phí mỗi kg vượt mức tuỳ chọn) **Khối lượng giỏ** truyền vào `ShippingRateProvider` (gram, tổng theo dòng đã chọn) — kiểm tra context hiện có trước.
3. **Thuế theo vùng**: **không làm** trong Core (một cửa hàng VN; VAT là plugin `vani.tax-vn-vat`).

**Vị trí**: Core `Checkout`. **Ưu tiên**: P1 (2).

### 3.11 Ordering

**Tham chiếu**: một máy trạng thái (tạo → chờ thanh toán → đã thanh toán → đã giao → hoàn tất; huỷ; đang hoàn tiền), mỗi chuyển trạng thái kèm danh sách việc (ghi lịch sử, cộng số đã bán, trừ/hoàn tồn, tạo vận đơn, gửi thông báo, push app); plugin sửa được bảng chuyển; khách tự huỷ đơn chưa thanh toán, tự xác nhận "đã nhận hàng"; trả lại link thanh toán cho đơn chưa thanh toán; tự huỷ/tự hoàn tất theo lịch; số đã bán trên sản phẩm.

**VaniShop hiện có**: 4 chiều trạng thái, `OrderTransitions` (bảng chuyển không mở rộng), huỷ, huỷ một phần, `CustomerOrders`, hết hạn thanh toán, hoàn tất sau hạn đổi trả, `OrderStatistics::topStyles`.

**Đặc tả cần làm**
1. ✅ (R4, 2026-11-05, Core 0.3.78 — lưu ở `orders.meta` `received_confirmed_at`/`returns_waived`, sự kiện `received_confirmed`; cấu hình `core`/`ordering.complete_on_customer_confirm`, `vanishop.fulfillment.confirm_receipt_after_days` = 5) **Khách xác nhận đã nhận hàng**: trên trang đơn (native + API), khi vận đơn ở trạng thái đã giao hoặc đang giao quá N ngày, khách bấm "Đã nhận hàng" → ghi `order_events` nguồn `customer`, cho phép đơn hoàn tất sớm hơn hạn tự động **chỉ khi** hết hạn đổi trả hoặc khách xác nhận không đổi trả (tuỳ cấu hình `ordering.complete_on_customer_confirm`, mặc định false). Không đổi bảng chuyển.
2. ✅ (R3, 2026-11-05, Core 0.3.75 — trước đó `initiate` chỉ dùng được cho khoản đang chờ và trang đơn chỉ hiện thanh toán khi còn phiên lúc đặt; nay `Payments::retry`/`latestForOrder`, khoản lỗi/đổi cổng → lượt mới cùng hạn) **Thanh toán lại**: đơn online chưa thanh toán còn hạn → nút "Thanh toán" tạo lại `PaymentInitiation` từ cổng đã chọn (hoặc cho đổi cổng nếu cổng cũ không khả dụng). Kiểm tra Payment đã hỗ trợ khởi tạo lại chưa.
3. **Không làm**: plugin sửa bảng chuyển (lý do ở [reference-comparison §3](../02-architecture/reference-comparison.md)).

**Vị trí**: Core `Ordering` + `Payment` + `Storefront`. **Ưu tiên**: P1 (2), P2 (1).

### 3.12 Fulfillment

**Tham chiếu**: vận đơn là một bản ghi (hãng, mã vận đơn) gắn đơn lúc chuyển "đã giao"; danh sách hãng là cấu hình text.

**VaniShop**: đã vượt (`ShippingCarrier`, webhook, trạng thái chuẩn hoá). **Không có việc refactor.**

### 3.13 Returns

**Tham chiếu**: yêu cầu đổi trả theo từng dòng đơn (số lượng, loại: trả/đổi/sửa, lý do chọn từ danh mục, mô tả, ảnh), lịch sử trạng thái, khách đánh dấu "đã gửi hàng về"; Admin quản lý danh mục lý do đa ngôn ngữ; thông báo cho khách và Admin ở mỗi bước.

**VaniShop hiện có**: Returns đầy đủ vòng đời, đổi hàng, khách gửi/huỷ yêu cầu, `ReturnPolicy`.

**Đặc tả cần làm**
1. ✅ (R3, 2026-11-05, Core 0.3.74 — trước là danh sách mã trong config; nay bảng `return_reasons`, Admin → Đổi trả → Lý do đổi trả; cờ "lỗi do cửa hàng" mới lưu, chưa có quy tắc phí ship trả hàng dùng nó) **Danh mục lý do đổi trả** do Admin quản lý (tên vi/en, thứ tự, bật/tắt, cờ "lỗi do cửa hàng" → dùng cho quy tắc phí ship trả hàng và báo cáo). Lý do đã dùng không xoá được, chỉ tắt. Kiểm tra hiện lý do đang là enum hay text.
2. ✅ (R3, 2026-11-05, Core 0.3.74 — web + `POST /orders/{id}/returns/{returnId}/shipped`) **Khách báo "đã gửi hàng về"** kèm mã vận đơn trả (tuỳ chọn) → chuyển yêu cầu sang trạng thái đang gửi về (đã có trạng thái).
3. ✅ (R4, 2026-11-05, Core 0.3.81 — **khác đặc tả**: lưu ở disk riêng tư `vanishop.returns.attachments_disk` thay vì Thư viện ảnh, vì Thư viện ảnh công khai; xem qua link có chữ ký 30 phút) **Ảnh đính kèm** yêu cầu (tối đa 5, qua Thư viện media, chỉ khách sở hữu đơn và nhân viên xem được) — P2.

**Vị trí**: Core `Returns`. **Ưu tiên**: P1 (1, 2), P2 (3).

### 3.14 Payment

**Tham chiếu**: phương thức thanh toán = plugin loại thanh toán; bản ghi thanh toán theo đơn (mã giao dịch, số tiền, phản hồi thô); trang thanh toán do plugin render.

**VaniShop**: đã vượt. **Không có việc refactor** ngoài §3.11-2.

### 3.15 Customer

**Tham chiếu**: đăng ký (email + mật khẩu, captcha tuỳ chọn, chờ duyệt tuỳ chọn), đăng nhập, quên mật khẩu bằng mã xác minh gửi email, sửa hồ sơ, đổi mật khẩu, địa chỉ, **danh sách yêu thích**, **xoá tài khoản** tự phục vụ, nhóm khách mặc định, đăng nhập qua token cho app.

**VaniShop hiện có**: định danh SĐT + OTP, profile, địa chỉ, consent, token Bearer, merge, ẩn danh hoá, `AuthProvider`, nhóm khách + tag, `/tai-khoan/*` native.

**Đặc tả cần làm**
1. ✅ (R1-5, 2026-11-04, Core 0.3.57) **Xoá tài khoản tự phục vụ**: `/tai-khoan/xoa` — xác nhận bằng OTP (từ 0.5.12: bằng mật khẩu); nếu còn đơn chưa hoàn tất/đổi trả đang mở thì từ chối (lỗi có mã, liệt kê đơn); nếu được → gọi luồng ẩn danh hoá sẵn có (`CustomerAnonymized`), thu hồi mọi token, đăng xuất. Ghi consent event. API tương ứng `DELETE /me`.
2. **Duyệt tài khoản**: **không làm** — Owner quyết định tài khoản mới không cần duyệt (2026-11-03).
3. ✅ (R3, 2026-11-05, plugin 1.0.0, Core 0.3.76 — [đặc tả](../05-plugin/specs/wishlist.md); Core thêm `accountRoutes()`, `csrf_token` trong dữ liệu phiên + event `vani:session`) **Yêu thích** → plugin `vani.wishlist` (đã có trong [plugin-catalog](../05-plugin/plugin-catalog.md)): thêm/bỏ từ thẻ sản phẩm và PDP (slot), trang `/tai-khoan/yeu-thich`, khách vãng lai lưu ở trình duyệt và gộp vào tài khoản khi đăng nhập; thông báo tuỳ chọn khi giảm giá/có hàng lại (consent marketing). Dữ liệu `plg_wishlist_*`.
4. **Captcha đăng ký/OTP**: không làm captcha hình; giữ rate limit theo SĐT/IP hiện có. Nếu bị spam OTP, thêm `ChallengeProvider` (Turnstile…) — P2, cần ADR.

**Vị trí**: Core `Customer` (1), plugin (3). **Ưu tiên**: P0 (1 — yêu cầu Nghị định 13/2023 về quyền xoá dữ liệu), P1 (3), P2 (4).

### 3.16 Storefront — điều hướng, link có kiểu, khối giao diện

**Tham chiếu**
- **Link có kiểu**: một link lưu dạng (loại, giá trị, nhãn đa ngôn ngữ tuỳ chọn); loại gồm danh mục, sản phẩm, thương hiệu, trang nội dung, chuyên mục bài viết, đơn hàng, đổi trả, trang tĩnh (route có tên), URL tuỳ ý. Khi render, link được phân giải thành URL + nhãn (nhãn mặc định lấy tên của đối tượng theo ngôn ngữ hiện hành); kết quả phân giải được cache.
- **Header/footer/menu**: Admin chỉnh menu nhiều cấp (mục có link có kiểu, nhãn, huy hiệu, cột nhóm, ảnh), footer (cột link, thông tin liên hệ, mạng xã hội, ảnh phương thức thanh toán, dòng bản quyền), header (thanh thông báo trên cùng).
- **Trang chủ kéo-thả** với các loại khối: trình chiếu ảnh, trình chiếu ảnh + chữ, banner ảnh + chữ, lưới banner nhiều bố cục (1–4 ảnh), tường thương hiệu, sản phẩm chọn tay, sản phẩm theo danh mục, sản phẩm mới nhất, sản phẩm theo tab, biểu tượng + chữ, nội dung giàu định dạng, danh sách bài viết; plugin thêm loại khối. Ảnh khối có `srcset` + `sizes` tính theo độ rộng container và số cột.
- Trang chủ riêng cho app di động.
- Đổi ngôn ngữ/tiền tệ qua route, URL có tiền tố ngôn ngữ (trừ ngôn ngữ mặc định).
- Breadcrumb.

**VaniShop hiện có**: theme `vani-base`, 19 slot, page builder trang chủ (`StorefrontBlock`, Admin → Storefront → khối trang chủ), `SitemapProvider`, `vani.cms` có link header/footer.

**Đặc tả cần làm**
1. ✅ (R1-6, 2026-11-04, Core 0.3.58) **`LinkTarget` + `LinkResolver`** (contract trong `Storefront\Contracts`): kiểu giá trị `{type, value, label?: {vi, en}}`; loại Core: `category`, `collection`, `brand`, `product` (style), `route` (danh sách route storefront công khai cho phép), `url` (chỉ `http(s)`, `mailto:`, `tel:`; chặn `javascript:`). Extension point **`LinkType`** để plugin thêm loại (`vani.cms` thêm `page`, `article`). `LinkResolver::resolve(LinkTarget, locale)` trả `{url, label, exists}`; đối tượng đã xoá/ẩn → `exists=false`, nơi render bỏ qua link. Phân giải **batch** cho cả menu (một truy vấn mỗi loại), không cache cross-request dữ liệu động (đổi slug phải thấy ngay) — chỉ memo trong request.
2. ✅ (R1-6, 2026-11-04, Core 0.3.58; sắp xếp bằng nút thay kéo-thả — [ADR-040](../19-adr/ADR-040-typed-links-menus.md)) **Menu editor** (thay "menu editor + `MenuItemType`" đang ở *Còn thiếu* của Content): Admin → Storefront → Menu: các vị trí menu do theme khai báo (`header`, `footer_1..4`, `mobile`), cây tối đa 3 cấp, kéo-thả, mỗi mục có `LinkTarget`, nhãn ghi đè, huy hiệu (Mới/Sale), ảnh (mega menu cấp 1), bật/tắt, khung giờ hiển thị. Lưu phiên bản (nháp → xuất bản, khôi phục bản trước). Storefront đọc menu đã xuất bản.
3. ✅ (R2, 2026-11-04, Core 0.3.65 — [storefront §4b](../14-storefront/storefront.md); ảnh phương thức thanh toán là nhãn chữ, chưa có kiểu trường ảnh) **Header/footer**: cấu hình theo **schema do theme khai báo** (theme `vani-base` khai báo thanh thông báo, thông tin liên hệ, mạng xã hội, ảnh phương thức thanh toán, dòng bản quyền); Admin sinh form từ schema (dùng lại `FieldDefinition`). Không cứng các trường trong Core.
4. ✅ (R4, 2026-11-05, `vani.storefront-extras` 1.0.0 — trình chiếu, lưới banner, sản phẩm theo tab, biểu tượng + chữ, Markdown; tường thương hiệu = khối Core `brand_grid`) **Bổ sung loại khối trang chủ** (trong theme hoặc plugin `vani.storefront-extras`, **không** vào Core): trình chiếu, lưới banner (bố cục 1/2/3/4 ô), tường thương hiệu, sản phẩm theo tab (mỗi tab: danh mục/bộ sưu tập/chọn tay), biểu tượng + chữ (cam kết giao hàng, đổi trả), nội dung giàu định dạng (Markdown an toàn như `vani.cms`). Đối chiếu danh sách khối đã có trong [store-content](../05-plugin/specs/store-content.md) và [storefront-extras](../05-plugin/specs/storefront-extras.md) trước, chỉ thêm khối còn thiếu.
5. ✅ (R2, 2026-11-04, Core 0.3.67 — [storefront §4d](../14-storefront/storefront.md); khối banner nhận ảnh theo URL nên chưa có `srcset` tới khi `FieldDefinition` có kiểu chọn ảnh) **Ảnh responsive cho khối**: helper/component theme sinh `srcset` từ các bề rộng Core hỗ trợ (`ImageFormat`) và `sizes` từ (kiểu container, số cột desktop, số cột mobile). Không đọc kích thước file ảnh lúc render.
6. ✅ (R2, 2026-11-04, Core 0.3.66 — [storefront §4c](../14-storefront/storefront.md)) **Breadcrumb**: component theme nhận danh sách `{label, LinkTarget|url}`; xuất cả JSON-LD `BreadcrumbList` (PDP, danh mục, thương hiệu).
7. ✅ (R1-7, 2026-11-04, Core 0.3.59–0.3.62: định tuyến, slug theo ngôn ngữ, SEO, locale đơn/khách) **URL riêng cho bản tiếng Anh** (Owner cần, 2026-11-03) — thiết kế chi tiết: [ADR-038](../19-adr/ADR-038-localized-storefront-urls.md) (Accepted 2026-11-03). Các điểm ADR chốt:
   - Tiếng Việt giữ nguyên URL hiện tại, không tiền tố (`/san-pham/{slug}`); tiếng Anh có tiền tố `/en` và **đường dẫn tiếng Anh** (`/en/products/{slug}`, `/en/category/{slug}`…) — bảng ánh xạ đường dẫn theo locale khai báo một chỗ, kể cả cho `storefrontPages` của plugin.
   - Slug theo ngôn ngữ: bản dịch `en` của style/danh mục/thương hiệu/trang có slug riêng (unique theo locale); thiếu slug `en` thì dùng slug `vi` dưới tiền tố `/en`.
   - Locale lấy **từ URL** cho trang công khai (không từ session/cookie) để trang cache CDN được theo URL; `X-Vani-Locale` giữ cho Storefront API.
   - Mỗi trang có `<link rel="alternate" hreflang="vi|en|x-default">` và canonical theo locale; sitemap có `xhtml:link` alternate; chuyển ngôn ngữ dẫn tới **URL tương ứng** của cùng đối tượng, không về trang chủ.
   - Trang chưa có bản dịch `en`: quyết định `noindex` hay hiển thị nội dung `vi` (đề xuất: hiển thị `vi` + `noindex`).
   - Giỏ, checkout, tài khoản dùng chung phiên giữa hai ngôn ngữ; email/thông báo theo locale của đơn.
   - Ảnh hưởng `LinkResolver` (§3.16-1): phân giải theo locale hiện hành.
8. **Trang chủ app**: không làm riêng; app gọi cùng endpoint khối trang chủ của Storefront API với tham số `surface=app` (khối khai báo surface hỗ trợ).

**Vị trí**: Core `Storefront` (1, 2, 3, 5, 6, 7), theme/plugin (4). **Ưu tiên**: P0 (1, 2 — header cần menu trước go-live; 7 — đổi cấu trúc URL sau khi đã được index sẽ mất thứ hạng, nên chốt trước go-live), P1 (3, 5, 6), P2 (4 phần còn thiếu, 8).

### 3.17 Content (plugin `vani.cms`)

**Tham chiếu**: trang nội dung đa ngôn ngữ; **chuyên mục bài viết** (cây một cấp, đa ngôn ngữ, SEO); bài viết thuộc chuyên mục, **gắn danh sách sản phẩm liên quan** (hiện cuối bài); lượt xem bài; khối "danh sách bài viết" trên trang chủ.

**VaniShop hiện có**: `vani.cms` trang + tin tức, hẹn giờ, xem trước, SEO, sitemap, khối trang chủ.

**Đặc tả cần làm** (bản `vani.cms` 1.3)
1. ✅ (R4, 2026-11-05, `vani.cms` 1.4.0) Chuyên mục tin tức (một cấp, slug, SEO, thứ tự); URL `/tin-tuc/<chuyen-muc>` (giữ `/tin-tuc/<bai-viet>` hiện có, chuyên mục và bài viết không trùng slug — kiểm tra khi lưu).
2. ✅ (R4, 2026-11-05, `vani.cms` 1.4.0) Gắn sản phẩm vào bài viết (tối đa 12 style, thứ tự), render bằng `ProductCards` ở cuối bài; style bị ẩn/lưu trữ thì bỏ qua.
3. ✅ `LinkType` `page`, `article` cho menu (§3.16-1) — `vani.cms` 1.3.0; `article_category` — 1.4.0.

**Ưu tiên**: P1 (3), P2 (1, 2).

### 3.18 AI & agent — ❄️ đóng băng

> **Owner đóng băng (2026-11-03)**: không làm, không thiết kế thêm, không thêm extension point (`AgentTool` giữ ở *Later* trong [ADR-030](../19-adr/ADR-030-extension-surface-v2.md)), không thêm scope token hay cột chuẩn bị cho hạng mục này. Phần dưới chỉ ghi nhận kết quả nghiên cứu để dùng khi Owner mở lại bằng ADR mới.

**Tham chiếu v3**
- **Trợ lý AI trong Admin**: hội thoại theo phiên (lưu lịch sử, xem phiên của mình/của mọi người theo quyền), nhiều agent chuyên trách (sản phẩm, đơn, khách hàng, CSKH, điều phối) do một bộ phân loại ý định chọn; **công cụ** đọc/ghi dữ liệu (tra cứu, thống kê, tạo/sửa/xoá sản phẩm, đổi trạng thái đơn, xử lý hoàn tiền…); thao tác ghi **phải được nhân viên xác nhận** trước khi chạy; workflow nhiều bước có bước chờ duyệt; nhà cung cấp LLM cấu hình được (API tương thích OpenAI, model cục bộ), thử kết nối; hạn mức sử dụng; phát hiện prompt injection; che dữ liệu cá nhân trước khi gửi LLM; nhật ký có cấu trúc + tracing; bộ nhớ hội thoại có giới hạn token.
- **MCP**: máy chủ MCP (stdio và HTTP) công bố công cụ cho agent bên ngoài, xác thực bằng API key do Admin cấp.
- **Khám phá catalog cho agent**: tài liệu khám phá ở đường dẫn `/.well-known/…`, cấp token OAuth client-credentials, endpoint tìm kiếm/chi tiết/tra cứu sản phẩm theo schema JSON công bố.

**VaniShop**: `AgentTool` ở *Later* trong [ADR-030](../19-adr/ADR-030-extension-surface-v2.md).

**Hướng đã phác (khi mở lại)** — tách hai plugin, Core chỉ thêm extension point:
1. **Core: `AgentTool`** (contract trong `Extension`): mỗi tool khai báo tên, mô tả, schema input (JSON Schema), **permission bắt buộc**, cờ `writes` (ghi dữ liệu), và `handle(input, Actor)`. Core cung cấp `AgentToolRunner`: kiểm quyền qua `Authorizer` như Admin, tool `writes=true` **luôn** cần bước xác nhận của nhân viên (token xác nhận một lần, hết hạn 10 phút), mọi lần chạy ghi audit. Tool gọi Application/Contracts, **không** truy vấn bảng trực tiếp (R30). Module Core công bố tool đọc cơ bản (tra đơn theo số/SĐT, tồn theo SKU, doanh số theo ngày từ `OrderStatistics`).
2. **Plugin `vani.ai-assistant`**: khung chat trong Admin (Inertia), cấu hình nhà cung cấp (secret qua `Settings` mã hoá), lưu phiên trong `plg_ai_*`, hạn mức theo nhân viên/ngày, che SĐT/email/địa chỉ trước khi gửi LLM (thay bằng mã tham chiếu, khôi phục khi hiển thị), chỉ gọi tool qua `AgentToolRunner`. Bắt đầu với tool **chỉ đọc**; tool ghi chỉ tạo **bản nháp** (khuyến mãi nháp, mô tả sản phẩm nháp).
3. **MCP**: plugin `vani.ai-assistant` công bố cùng bộ `AgentTool` qua MCP (HTTP), xác thực bằng token nhân viên có scope `agent` (dùng hạ tầng token của §3.19), không có API key riêng ngoài hệ thống token.
4. **Plugin `vani.agent-catalog`** (P2): endpoint chỉ đọc cho agent mua sắm bên ngoài, dữ liệu lấy từ `ProductViews` (đã có giá + ATS), rate limit riêng, không lộ giá vốn/tồn chi tiết (chỉ `available`). Chờ chuẩn giao thức ổn định trước khi làm.

**Ưu tiên**: không xếp — đóng băng.

### 3.19 Admin API

**Tham chiếu**: API quản trị gần như trùng mọi màn hình Admin (CRUD sản phẩm, danh mục, đơn, khách, cấu hình, giao diện…), xác thực bằng token nhân viên.

> **Tạm đóng băng** (Owner, 2026-11-05): Admin API và các mục liên quan — token nhân viên (§3.3-6, §3.19-1), Admin API đợt đầu (§3.19-2/3) — không làm cho tới khi Owner mở lại.

**VaniShop**: `/api/admin/v1` Designed; registry màn hình (`adminFormSection`…) đã thiết kế dùng chung cho Admin API ([ADR-030](../19-adr/ADR-030-extension-surface-v2.md)).

**Đặc tả cần làm**
1. Token nhân viên: tạo trong "Hồ sơ của tôi" (§3.3), tên, scope (đọc/ghi theo nhóm quyền), hạn dùng bắt buộc (tối đa 1 năm), chỉ hiện token một lần, lưu hash, thu hồi; mọi request qua `Authorizer` như Admin web + audit.
2. Phạm vi đợt đầu: đọc đơn/khách/sản phẩm/tồn, đổi trạng thái đơn (qua `OrderTransitions`), cập nhật giá/tồn hàng loạt (dùng `PriceImporter`/`StockImporter`). Không mở CRUD giao diện qua API.
3. `Idempotency-Key` bắt buộc cho mọi request ghi; định dạng lỗi `BusinessRuleViolation` như Storefront API; schema trong `docs/api/schemas`.

**Vị trí**: Core (mỗi module tự công bố route API của mình). **Ưu tiên**: P1 (1 — cần cho app/công cụ vận hành), P2 (2, 3).

### 3.20 Vận hành & console

| Việc trong tham chiếu | VaniShop | Quyết định |
|---|---|---|
| Bộ cài qua web, file đánh dấu đã cài | `vani:install` qua CLI | Giữ CLI ([reference-comparison §4](../02-architecture/reference-comparison.md)) |
| Tạo/đổi mật khẩu quản trị gốc | `vani:staff:create-owner` | Thêm `vani:staff:reset-password` (§3.3) |
| Cập nhật tỷ giá | — | Không làm (chỉ VND) |
| Sinh sitemap ra file | `/sitemap.xml` động + `SitemapProvider` | ✅ (2026-11-05, Core 0.3.80) trước cắt cứng 45 000 URL; nay quá 45 000 → sitemap index + `/sitemap/{n}.xml` (trần 20 file) |
| Tự huỷ đơn chưa thanh toán, tự hoàn tất đơn | Payment hết hạn, Fulfillment hoàn tất sau hạn đổi trả | Đã có |
| Sinh từ điển dữ liệu Markdown | — | ✅ (2026-11-05, Core 0.3.80) `vani:docs:schema` sinh [`schema.generated.md`](../07-database/schema.generated.md) (bảng Core, bỏ `plg_*`); CI MySQL chạy `migrate:fresh` + `--check` |
| Sửa giá trị sequence (PostgreSQL) | — | Không cần (MySQL) |
| Chuyển dữ liệu từ nền tảng khác | `CatalogImporter`/`PriceImporter`/`StockImporter` | Giữ importer CSV; chuyển dữ liệu từ VaniCommerce viết script riêng một lần ngoài repo (theo [ADR-034](../19-adr/ADR-034-vanicommerce-plugin-migration.md)) |
| Phiên hết hạn phát sự kiện | — | Không cần |

## 4. Hàm toàn cục → API của VaniShop

### 4.1 Hệ tham chiếu dùng hàm toàn cục cho gì

Khoảng 60 hàm, chia nhóm (mô tả hành vi, không chép tên):

| Nhóm | Hành vi trong tham chiếu | Tương đương VaniShop hiện có | Đề xuất |
|---|---|---|---|
| **Cấu hình** | Đọc cấu hình theo khoá chấm (có điểm lọc khi đọc); đọc cấu hình plugin; nạp toàn bộ cấu hình vào config mỗi request | `Settings::get` | Helper `vani_setting()`; **không** có điểm lọc khi đọc |
| **URL** | Sinh URL Admin theo tiền tố cấu hình được; sinh URL storefront có tiền tố ngôn ngữ; phân giải link có kiểu ra URL/nhãn; URL tài nguyên tĩnh plugin; xoá tham số query khỏi URL; ghép lại URL theo ngôn ngữ | `route()` + đường dẫn Admin | `vani_admin_url()`, `vani_link()` (§3.16-1), `vani_asset()` (§3.4-2) |
| **Ngữ cảnh request** | Có đang ở Admin không (so tiền tố URI); có đang ở bộ cài không; tên route hiện tại / so khớp route; nhân viên hiện tại; khách hiện tại (phiên hoặc token); id phiên (ưu tiên header phiên khách); có phải app mini không | `CurrentContext`, guard `staff`/`customer`, `CartKey` | `vani_staff()`, `vani_customer()`; xác định bề mặt qua middleware gán vào context, **không** so tiền tố URI |
| **Ngôn ngữ** | Danh sách ngôn ngữ bật; ngôn ngữ hiện hành (Admin theo nhân viên, storefront theo registry → session → mặc định); gói ngôn ngữ có trên đĩa; ngôn ngữ hiện hành dạng bản ghi | `StoreLocale` | `vani_locale()` |
| **Tiền** | Định dạng tiền theo tiền tệ hiện hành; tỷ giá hiện hành; danh sách tiền tệ; mã/id tiền tệ hiện hành | `MoneyFormatter` | `vani_money(int)`; bỏ phần tiền tệ |
| **Ảnh** | Ảnh thu nhỏ theo (rộng, cao), bỏ qua URL ngoài và gif/webp; ảnh gốc; `srcset`; `sizes` theo container/cột; `sizes` cho ảnh nền phủ; ảnh của plugin; chiều cao theo tỷ lệ ảnh gốc cấu hình | `ImageFormat`, `MediaDirectory`, `/cache/media/...` | `vani_image()`; component theme cho `srcset`/`sizes` (§3.16-5) |
| **Định dạng** | Ngày giờ một mẫu; số rút gọn K/M/B/T; cắt chuỗi | `StoreClock`, `Formats` | §3.1-1; dùng `Str::limit` của Laravel |
| **Phản hồi JSON** | Hai hàm trả JSON thành công/thất bại với trạng thái + thông điệp + dữ liệu | Định dạng lỗi API + `BusinessRuleViolation` | **Không** thêm: giữ một định dạng API duy nhất |
| **Hook** | Gọi filter/action (log khi debug); đăng ký filter/action/khối HTML | Helper canonical `vani_*` | Đã có (ADR-036) |
| **Plugin** | Đường dẫn thư mục plugin; lấy đối tượng plugin theo mã; có plugin dịch máy nào bật không | `Extensions` | `vani_plugin()` chỉ đọc manifest + trạng thái bật |
| **Môi trường** | Đã cài chưa; HTTPS (đọc nhiều header); di động (user agent); IP client (header CDN); host an toàn (whitelist); so domain hiện tại với `APP_URL`; tách domain gốc; driver DB | Cấu hình Laravel | **Không** thêm helper; xem §3.1-3/4 |
| **License/nhà phát hành** | Kiểm tra mã license theo domain; URL API/website nhà phát hành | — | **Không áp dụng** |
| **Tệp** | Tạo thư mục đệ quy dưới public; nén thư mục thành zip; di chuyển thư mục; đường dẫn thư mục ảnh | `Storage` | **Không** thêm |
| **Debug** | In SQL đã ghép tham số; có debugbar không | Pail, Telescope không dùng | **Không** thêm |
| **Mảng** | Mảng kết hợp?; mảng hai chiều? | `Arr::isAssoc`, `Arr::isList` | **Không** thêm |

### 4.2 Bộ helper `vani_*` — Owner đã duyệt

Quyết định, chữ ký, quy tắc viết và phạm vi dùng: [ADR-037](../19-adr/ADR-037-vani-helpers.md) (nguồn duy nhất, không chép lại ở đây). Khác với bản đề xuất đầu:

- Bỏ helper riêng cho cấu hình plugin: `Settings::get` đã nhận namespace, plugin dùng plugin id làm namespace → `vani_setting($namespace, $key)`.
- `vani_image` và `vani_plugin` cần hai contract mới (`Catalog\Contracts\MediaUrls`, `Extension\Contracts\PluginDirectory`), vì bộ tạo URL ảnh hiện nằm ở tầng Application của Catalog và chưa có contract chỉ đọc cho thông tin plugin (R5/R7).
- `vani_link` có sau `LinkResolver` (§3.16-1); `vani_asset` có sau tài nguyên tĩnh plugin (§3.4-2).

## 5. Không áp dụng (và lý do)

| Khái niệm của hệ tham chiếu | Lý do |
|---|---|
| Đa tiền tệ + tỷ giá tự cập nhật | Bán trong nước, tiền VND số nguyên ([money](../02-architecture/money.md)); mở lại cần ADR |
| Thuế theo lớp thuế × vùng địa lý, nhiều mức | Một pháp nhân VN; VAT là plugin |
| Quốc gia/châu lục/vùng tuỳ biến | Chỉ địa giới VN (`vani.provinces-vn`) |
| Kho plugin trực tuyến, mua/tải plugin từ Admin, kiểm tra license theo domain | [ADR-026](../19-adr/ADR-026-plugin-deploy-via-code.md); mã độc quyền của Owner |
| Bộ cài qua web | CLI + CI |
| Plugin sửa bảng chuyển trạng thái đơn | Đã từng gây rò kho; bảng chuyển cố định |
| Thay/bọc HTML của view bằng hook | [ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md) |
| Cấu hình đọc ra lọc được bởi plugin | Khó truy vết; dùng hook service tại nơi dùng |
| Giảm toàn đơn theo nhóm khách | Giá thành viên theo dòng; nếu cần thì rule khuyến mãi (§3.6) |
| Mini app nước ngoài, push qua dịch vụ nước ngoài | Zalo Mini App qua Storefront API; push là `NotificationChannel` plugin khi cần |
| Registry giá trị toàn cục theo request | `ContextScope` |
| Header id phiên khách cố định | Token giỏ bí mật ([ADR-022](../19-adr/ADR-022-guest-cart-token.md)) |

## 6. Kế hoạch refactor theo đợt

Mỗi hạng mục đi theo [Definition of Done chung](roadmap.md) (feature test, invariant test nếu đụng tiền/tồn/đơn, snapshot public API, `status.md`, `CHANGELOG-extension`). Một hạng mục = một PR, kèm checklist clean-room.

| Đợt | Hạng mục (mục tài liệu) | Module | Xong khi |
|---|---|---|---|
| **R0 — Chuẩn bị** | ✅ Owner trả lời §7 (2026-11-03); ✅ [ADR-037](../19-adr/ADR-037-vani-helpers.md) Accepted; ✅ viết [ADR-038](../19-adr/ADR-038-localized-storefront-urls.md) URL theo ngôn ngữ (§3.16-7) — ✅ Accepted; chuyển mã nguồn tham chiếu ra lưu trữ offline (§0) — Owner tự làm | docs | ✅ ADR; thư mục tham chiếu không còn trên máy dev |
| **R1 — Trước go-live (P0)** | ✅ IP client + host an toàn (§3.1-3/4) — R1-1, 2026-11-03; ✅ bảo trì + khách vãng lai (§3.2) — R1-2, 2026-11-03 (Core 0.3.49); ✅ **ẩn giá với khách chưa đăng nhập** (§3.2) — R1-3, 2026-11-03 (Core 0.3.50); ✅ nhân viên/vai trò + quên mật khẩu Admin (§3.3-1/2/4) — R1-4, 2026-11-03 (Core 0.3.51); ✅ xoá tài khoản (§3.15-1) — R1-5, 2026-11-04 (Core 0.3.57); ✅ `LinkTarget`/`LinkResolver`/`LinkType` + menu editor (§3.16-1/2) — R1-6, 2026-11-04 (Core 0.3.58); ✅ **URL tiếng Anh `/en` + hreflang** theo ADR-038 (§3.16-7) — R1-7, 2026-11-04 (Core 0.3.59–0.3.62) | Shared, Storefront, Identity, Customer, Catalog | Feature test từng mục; header theme đọc menu đã xuất bản; E2E: bật bảo trì vẫn nhận IPN; bật ẩn giá thì HTML cache, API, JSON-LD, sitemap không có giá; mọi trang công khai có hreflang + canonical đúng locale |
| **R2 — Bề mặt storefront (P1)** | ✅ (2026-11-04, Core 0.3.64–0.3.71) Cấu hình `storefront.*` còn lại (§3.2); helper `vani_*` + contract `MediaUrls`, `PluginDirectory` (ADR-037); tài nguyên tĩnh plugin (§3.4-2); facet cấu hình được + gợi ý danh mục/thương hiệu (§3.5-1/4); chọn dòng giỏ + mua ngay + giỏ mini (§3.8); header/footer theo schema theme, ảnh responsive, breadcrumb (§3.16-3/5/6); `LinkType` của `vani.cms` (§3.17-3) | Tenancy, Extension, Catalog, Cart, Checkout, Storefront, plugin | Snapshot public API cập nhật; invariant "đơn chỉ chứa dòng đã chọn"; arch test "modules/ không gọi helper" |
| **R3 — Vận hành (P1)** | ✅ (2026-11-05, Core 0.3.72–0.3.76; token nhân viên §3.19-1 **đóng băng**) Hồ sơ nhân viên + ngôn ngữ Admin riêng + reset-password CLI (§3.3-3/5); token nhân viên (§3.19-1); thanh toán lại (§3.11-2); lý do đổi trả + khách báo đã gửi (§3.13-1/2); khối lượng giỏ cho phí ship (§3.10-2); `Weight` + số rút gọn (§3.1-1/2); plugin `vani.wishlist` (§3.15-3) | Identity, Ordering, Payment, Returns, Checkout, Shared, plugin | Như DoD; `vani.wishlist` qua bước 5 của quy trình chuyển plugin |
| **R4 — Khi có nhu cầu (P2)** | Lượt xem + đã xem (§3.5-2); thương hiệu theo chữ cái (§3.5-3); rule nhóm khách (§3.6); khách xác nhận đã nhận (§3.11-1); ảnh yêu cầu đổi trả (§3.13-3); khối trang chủ còn thiếu (§3.16-4); chuyên mục + sản phẩm trong bài viết (§3.17-1/2); `TranslationProvider` (§3.4-5); Admin API đợt đầu (§3.19-2/3 — **đóng băng** 2026-11-05); từ điển dữ liệu (§3.20) | nhiều | Mỗi mục có ADR riêng nếu mở extension point mới |
| ❄️ **Đóng băng / bỏ** | AI & agent (§3.18) — đóng băng; sản phẩm không cần giao (§3.10-1), duyệt tài khoản (§3.15-2) — không làm | — | Chỉ mở lại bằng ADR mới do Owner quyết định |

Thứ tự trong một đợt theo nguyên tắc của roadmap: **Correctness → Consistency → Extensibility → Integration → Observability → Feature**.

> ❄️ **Đóng băng (Owner, 2026-11-05):** tính năng cần kết nối dịch vụ bên ngoài (vận chuyển, đăng nhập mạng xã hội, OTP, dịch máy, Admin API §3.19) tạm dừng — chỉ sửa lỗi plugin kết nối đã có. Ưu tiên: **Storefront**.

## 6b. Giới hạn còn lại — để xử lý sau (Owner, 2026-11-05)

Tổng hợp giới hạn đã biết của các lát R1–R3. Không làm trong đợt hiện tại; mở lại theo nhu cầu. Chỉ giữ mục **còn mở hoặc làm dở**; mục đã xong (L2, L3, L5, L6, L7, L8, L9, L10, L13, L15, L16, L20, L22, L28, L29, L30, L31, L32, L34, L35, L36, L38, L39, L44, L45, L46) đã gỡ khỏi bảng 2026-11-20 — chi tiết ở [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md) và git history.

Đã xử lý L14 cho trình duyệt cùng nguồn ngày 2026-11-22. Beacon dùng mã ngẫu nhiên lưu 24 giờ, lọc trùng 30 phút và nhận khách có phiên đăng nhập cả khi PDP dùng cache CDN. Khi lưu trữ trình duyệt bị chặn, beacon vẫn dùng phiên hoặc IP và User-Agent.

Đã đóng L12 ngày 2026-11-22. Khách vãng lai xem và bỏ sản phẩm yêu thích từ danh sách cục bộ. Thông báo giảm giá dùng giá theo nhóm khách kể cả khi storefront ẩn giá.

Đã đóng L18 ngày 2026-11-22. CDN giới hạn thời gian cache và phục vụ bản cũ theo lịch CMS. `vani-base` hiện dòng thông báo theme khi thanh CMS ẩn.

Đã đóng L21 ngày 2026-11-22. Tồn an toàn mặc định áp dụng cho ô kho mới. Form Warehouse cho chọn nguồn quản lý tồn và mức ưu tiên từng dùng, có ô nhập riêng khi cần.

Đã đóng L17 với Builder Engine 2.0. Trình chiếu, lưới banner, tab sản phẩm và mục cam kết dùng repeater. Builder vẫn mở được các bố cục lưu trước khi có repeater.

Đã đóng L19 với `vani.cms` 1.6.0. Nhân viên có quyền sửa danh mục và quản lý CMS thêm, sửa hoặc tắt banner ngay trong form danh mục. Trang Banner danh mục của CMS dùng chung bản ghi.

Đã đóng L23. Banner CMS và ảnh bìa bài viết có kích thước theo tên. Thư viện ảnh cho chọn điểm lấy nét theo từng ảnh. Các bản cắt sản phẩm dùng điểm này và có URL riêng cho từng vị trí.

Đã đóng L1 với bản dịch của `vani.cms` ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 4): trang, bài viết, chuyên mục có bản dịch và đường dẫn theo ngôn ngữ.

| # | Giới hạn | Nơi | Hướng xử lý |
|---|---|---|---|
| L4 | Có CDN (`VANI_PAGE_CACHE=cdn`): bản ở edge thấy thay đổi sau tối đa `s-maxage`; Core đã phát `PageCacheTagsInvalidated` và gửi header tag (`Cache-Tag`) nhưng chưa có plugin xoá CDN | Storefront | Plugin xoá CDN theo nhà cung cấp, nghe `PageCacheTagsInvalidated` ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md)); làm khi mở lại kết nối ngoài |
| L11 🟡 | Checkout và file gửi hãng dùng khối lượng mặc định của cửa hàng cho SKU để trống hoặc nhập 0 g. Danh sách sản phẩm lọc được các sản phẩm có SKU thiếu khối lượng. Form sản phẩm đơn và ma trận biến thể hiển thị số gram mặc định ngay tại ô nhập. | Catalog, Checkout, Fulfillment | Gửi `weight` khi đặt vận đơn qua plugin sau khi chốt hãng và mở lại kết nối ngoài. |
| L24 🟡 | Page builder kiểm loại và sự tồn tại của tệp; Core đọc kích thước khung MP4/WebM. Poster tự động: trình duyệt chụp khung hình khi tải video lên Thư viện (0.5.98); video Thư viện dùng được trong gallery sản phẩm, PDP hiện video có poster | Catalog, `vani.storefront-extras`, theme | Còn chuyển mã video (cần ffmpeg — Owner chưa duyệt phụ thuộc) và poster cho video tải qua API/nhập file |
| L25 🟡 | Lọc, đếm và hiển thị hàng đợi Admin dùng cột sinh `orders.stage` với chỉ mục `(stage, placed_at, id)`. Hàng đợi sự cố và phiếu giao có mã vạch đã có. | Ordering, Fulfillment | Còn mẫu xuất theo từng hãng khi có đặc tả. Đơn tiếp tục nhận qua Pancake theo quyết định Owner. |
| L26 ✅ | SME có đếm hết/sắp hết hàng trên mọi biến thể và sửa tồn trực tiếp khi phù hợp. Danh sách sản phẩm cho đổi giá niêm yết hoặc xem trước và áp giá theo bảng khuyến mãi hay nhóm khách. Danh sách đổi/trả cho nhận hàng loạt theo tình trạng chung hoặc tình trạng từng dòng. Chỉ dòng bán được nhập lại kho. | Inventory, Returns, Pricing, Catalog | — |
| L27 🟡 | Storefront đã khai báo nhóm middleware cho Shared và Extension. Nguồn đơn có hằng số dùng chung. CMS tự đóng góp dữ liệu và liên kết demo khi bật. | Checkout, Customer, Shared | Còn mô hình địa chỉ theo quốc gia và chuẩn hoá văn bản theo ngôn ngữ. |
| L33 ✅ | Các màn danh sách chính dùng component và sắp xếp chung. Form dùng `useAdminForm` với khoá lạc quan giữ phiên bản lúc mở. Rời trang khi còn thay đổi chưa lưu — link, router, nút Back của trình duyệt, đóng/tải lại tab — đều hỏi lại. Lỗi nghiệp vụ không gắn với ô nhập dùng khoá `business` và hiện thành toast (0.5.79). | Admin, Ordering, Notification, Returns, Promotion, Catalog, Inventory, Storefront | — |
| L40 ✅ (xong 0.5.96, 2026-11-26) | Đổi hoặc thêm email gửi link xác minh; link xác minh và đặt lại mật khẩu gắn với email hiện hành, dùng một lần. Xoá tài khoản xác nhận bằng mật khẩu **hoặc** mã một lần: email riêng cho việc xoá tài khoản, hoặc SMS/ZNS của plugin khi chưa có email (kênh ngoài đang đóng băng — chưa có plugin thì báo `customer.otp_unavailable`) | Customer, Storefront | — |
| L41 🟡 | Có thẻ kho theo SKU và kho, hàng đợi sự cố giao hàng và phí hãng của kiện COD đã khớp. Reports có báo cáo tuổi COD đã giao chờ đối soát theo hãng, gợi ý nhập lại và hàng bán chậm (0.5.97). | Inventory, Fulfillment, Ordering, plugin | Sửa đơn trước giao: đổi size/màu cùng mẫu đến khi hàng rời kho (2026-12-18, [order §2.3](../09-order/order.md)); thêm hàng/đổi mẫu khác/sửa phí giao — L117. Còn giá vốn bình quân, nhãn/giao việc hàng loạt và báo cáo khách/tồn kho. Đơn mua nhiều bước (nhận một phần) và danh bạ nhà cung cấp: **Owner hoãn 2026-11-27 — chưa cần**, phiếu nhập nhanh (ô nhà cung cấp tự do) đủ dùng. Đề xuất ghi ở [plugin spec `vani.purchasing`](../05-plugin/specs/purchasing.md). |
| L42 ✅ (2026-12-18) | Nhập lại bảng kê có thể khớp dòng lệch còn mở và thu COD theo mã kiện. Dòng khớp ghi phí hãng thực tế theo vận đơn; có thể bổ sung phí còn trống cho kiện đã khớp. Admin xem phí theo kiện trong trang đơn. Nay: chọn cột ở trang xem trước, nhớ theo bộ tiêu đề file (mẫu của hãng); kiện hoàn thu hộ 0đ chỉ ghi phí, không vào hàng lệch; phí khác số đã ghi ghi đè khi nhân viên chọn, sửa tay "Sửa phí hãng" trên trang đơn, có nhật ký ([fulfillment §3.2](../09-order/fulfillment.md)) | Fulfillment, Payment | Phí của dòng không có vận đơn chỉ nằm trong ghi chú dòng lệch (không có kiện để gắn) |
| L43 ✅ (xong 0.5.95, 2026-11-26) | Core chụp giá vốn vào dòng đơn lúc đặt; báo cáo tách doanh thu thiếu giá vốn. Báo cáo **Lợi nhuận sau trả hàng và phí giao** theo ngày đặt: hàng trả, tiền hoàn, phí hãng tính về kỳ bán của đơn gốc; tỷ lệ trả theo kỳ bán | `vani.reports`, `vani.cost-price`, Ordering, Returns, Fulfillment | Dữ liệu COD cũ thiếu mốc kết quả vẫn không tính vào tỷ lệ COD |
| L37 🟡 | Đơn đặt trước giao từng phần và thu COD theo giá trị từng kiện. Dashboard và trang đơn báo SKU quá ngày dự kiến theo múi giờ cửa hàng; CSKH xử lý thủ công. | Inventory, Fulfillment, `vani.preorder` | Còn quy tắc cọc một phần qua `Payments` khi Owner mở luồng này. |
| L47 🟡 | Kịch bản k6 yêu cầu origin chỉ định và tách lượt duyệt khỏi lượt ghi. Khi bật checkout, đo số đơn thực, tỷ lệ thành công và lượt checkout bị rớt. | Vận hành | Chạy đủ tải 500 đơn/phút trên staging và đối soát tồn trước go-live; số đo tạm trên Docker: [P1-6](modernization-roadmap.md#p1-6-đo-tải-mức-chính-thức) ([operations §9](../18-operations/operations.md)). |
| L48 ❄️ (từ nhật ký slice Notification, 2026-10-13) | Plugin Zalo ZNS chưa chạy thử với OA Zalo thật, chưa đối chiếu mã lỗi nhà cung cấp. Plugin SMS brandname (eSMS) đã gỡ ở 0.5.74, chờ chốt nhà cung cấp | `vani.zalo-zns` | Chạy thử khi mở lại kết nối ngoài (đang đóng băng) |
| L49 ✅ | Admin có danh mục lý do theo trạng thái đích ở trang đơn và thao tác hàng loạt. Đổi ngoài trình tự vẫn bắt buộc ghi chú. Khách chọn lý do huỷ ở trang tài khoản hoặc Storefront API. Lịch sử lưu mã lý do; Reports đếm theo mã và ngày huỷ. | Ordering, Storefront, Reports | — |
| L50 ✅ | Builder Engine 2.0 truyền ngữ cảnh công khai theo slot. Storefront API v1 đọc các vùng Builder của trang danh sách sản phẩm, chi tiết sản phẩm, danh sách thương hiệu và giỏ hàng. Lưới theo ngữ cảnh dùng slug công khai của danh mục, bộ sưu tập hoặc thương hiệu. | Storefront `BuilderEngine`, `BuilderZone` | — |
| L51 🟡 (rà soát kiến trúc 2026-11-25; P0–P2 xong ở 0.5.82–0.5.84; số đo code cập nhật 2026-12-01) | Còn lại từ báo cáo: controller/Vue lớn (`ProductController` 673 dòng, `PriceListController` 469, `modules/Storefront/.../Design/Builder.vue` 681, `modules/Catalog/.../VariantMatrixEditor.vue` 854); đã xong 2026-12-18: PHPStan level 6, baseline về 0; trang đơn Admin tách thẻ (`Orders/Show.vue` 2083 → 431 dòng, thẻ con ở `Ordering/resources/js/Components/OrderShow/`), props thẻ trạng thái/lịch sử chuyển sang `Application/OrderShowData` (`OrderController` 678 → 552); 16 hook khai báo `vani.service.*` chưa có plugin dùng, giữ theo quyết định Owner; R10 (không đặt logic nghiệp vụ trong giao diện) chỉ kiểm bằng review. | Admin, Storefront, Catalog, Pricing, Ordering, Extension | Tách dần khi có tính năng chạm tới file, không refactor riêng; rà lại các hook `vani.service.*` khi Owner muốn thu gọn API cho plugin; thêm test grep cho R10 nếu gặp vi phạm thật. |
| L52 ✅ (db-refactor G1; xong 2026-11-26) | Không phải rò bộ nhớ: suite feature ổn định ~250 MB; các test `arch()` của Pest (`ArchitectureTest`) phân tích cú pháp mọi file và giữ cache tĩnh ~900 MB. `phpunit.xml` đặt `memory_limit=2G` — `php artisan test` chạy cả bộ được | Test | — |
| L53 ✅ (db-refactor G1; xong 2026-11-26) | Test cũ theo giao diện trước: `AdminDialogTest` dùng nút "Chọn Ảnh" (MediaField chung) và kiểm loại tệp trong thư viện ảnh — phần gửi `images[]` lên server không kiểm trên trình duyệt vì server thử của Pest không đọc tên trường dạng mảng (feature test `MediaLibraryTest` đã kiểm); `StorefrontMobileBudgetTest` dựng banner bộ sưu tập từ ảnh + mô tả của bộ sưu tập (Builder chỉ còn trang chủ). 89/89 browser test xanh | Test Browser | — |
| L54 ✅ (db-refactor G3; xong 0.5.94, 2026-11-26) | Owner chọn deferred join thay keyset: danh sách đơn, thanh toán, vận đơn, đổi trả, khách hàng lấy id của trang qua index phủ (`DeferredPage`), giữ phân trang theo số trang; tổng số đơn lấy từ số đếm theo bước. Biến động tồn theo SKU (tối đa 100 dòng) không cần | Ordering, Payment, Fulfillment, Returns, Customer | — |
| L55 ✅ (db-refactor G3; xong 0.5.92, 2026-11-26) | Trang bảng giá đọc read model SKU riêng của Pricing `price_variant_index` (như lưới tồn của Inventory); `VariantDirectory::searchIndex()` đã gỡ | Pricing, Catalog | — |
| L56 ✅ (db-refactor G2–G3; xong 0.5.93, 2026-11-26) | Đếm đơn của bước đã kết thúc khi không lọc dùng cache 60 giây; tổng số + facet trang danh sách cache theo phiên bản read model | Ordering, Catalog | — |
| L57 ✅ (rà soát cache 2026-11-26; xong 0.5.99) | Token đăng ký, xác minh email, đặt lại mật khẩu, state đăng nhập mạng xã hội, bản xem trước khi nhập file (sản phẩm, tồn, bảng kê COD) và tiến độ thao tác hàng loạt chuyển sang store `durable` (`DurableCache`, bảng `cache_durable`): không mất khi Redis cache allkeys-lru đẩy khoá ra hay khi `cache:clear`; `vani:cache:prune-durable` dọn mỗi giờ. Bộ đếm lượt xem cố ý ở store mặc định (G3: không ghi DB mỗi lượt xem). | Shared, Customer, Catalog, Inventory, Fulfillment | Plugin `vani.zalo-zns` vẫn giữ refresh token trong cache mặc định (mất thì phải ủy quyền OA lại) — chuyển sang store `durable` khi mở lại kết nối ngoài (L48). Giới hạn đăng nhập sai (RateLimiter) ở store mặc định: cache bị xoá thì bộ đếm về 0. |
| L58 ✅ (rà soát cache 2026-11-26; xong 0.5.99) | Cài đặt cửa hàng cache theo namespace ở store mặc định với khoá có phiên bản; lưu cài đặt hoặc `migrate` đổi phiên bản sau commit — request thường không truy vấn bảng `settings`. Giá trị bí mật nằm trong cache ở dạng đã mã hoá. | Tenancy | — |
| L59 ✅ (rà soát cache 2026-11-26; xong 0.5.103, 2026-11-27; CMS sitemap 2026-12-01) | Sitemap (tươi 1 giờ; URL CMS đổi được làm mới theo lô invalidation), khối bán chạy của `vani.storefront-extras` (1 giờ), menu của `vani.cms` (5 phút) dùng `Cache::flexible`: quá hạn tươi thì trả bản cũ, một request tính lại sau khi trả response (có khoá) — không dựng lại đồng loạt. | Storefront, `vani.storefront-extras`, `vani.cms` | URL catalog/plugin và CMS tự đến giờ xuất bản vẫn dựa vào TTL; số bán của `vani.scarcity-signals` vẫn `remember` theo TTL (ít tốn hơn), đổi khi đo thấy dồn tải. |
| L60 ✅ (rà soát cache 2026-11-26; xong 0.5.102, ADR-051 đợt 4) | GET công khai của Storefront API (danh mục, thương hiệu, bộ sưu tập, sản phẩm, vỏ trang) dùng chung cache trang cho khách vãng lai: cùng tag và lô xoá, `ETag` + 304, `Vary: X-Vani-Locale`; chế độ `cdn` gửi `public, s-maxage` + `Cache-Tag` khi giá công khai. | Storefront | Khách đăng nhập (Bearer, phiên cùng nguồn) không dùng bản chung. Plugin xoá CDN vẫn theo L4. |
| L61 ✅ (rà soát cache 2026-11-26; xong 2026-11-27) | Plugin đang bật (`PluginActivation`), đường dẫn Admin (`AdminPathSetting`), kết quả health plugin (`PluginHealth`) cache có hạn 1 ngày thay cho `forever`: sót một chỗ xoá cache thì tối đa một ngày sau tự đọc lại (`PluginActivationCacheTest`). | Extension, Identity | Refresh token `vani.zalo-zns` vẫn `forever` ở store mặc định — chuyển sang `durable` khi mở lại kết nối ngoài (L57). |
| L62 ✅ (ADR-051 đợt 1; xong 0.5.101, 2026-11-27) | Bộ gom tag trong request `PageCacheTags` (`#[PluginApi]` experimental). `CatalogReader` ghi `product:{id}`, `category:{id}`, `collection:{id}`, `brand:{id}`, `catalog:listing`, `catalog:taxonomy`; `Settings` ghi `settings:{namespace}`; Builder `builder:home`; menu `menu:{vị trí}`. Quá 200 tag sản phẩm thì dùng `catalog:listing`; khối phụ thuộc request gọi `uncacheable()`. | Shared, Catalog, Tenancy, Storefront | — |
| L63 ✅ (ADR-051 đợt 2; xong 0.5.101) | Event → tag: Catalog nghe `ProductListingProjected`, `ProductUpdated`, `ProductArchived`, `PriceChanged`, `AvailabilityChanged` và lưu danh mục/thương hiệu/bộ sưu tập/thuộc tính/tuỳ chọn; Storefront nghe `SettingChanged`. Tag gom trong bộ nhớ, ghi hàng đợi `durable` một lần cuối request/job; `vani:page-cache:invalidate` mỗi phút đổi phiên bản và phát `PageCacheTagsInvalidated`. Xoá ngay: bảo trì, chế độ hiện giá, theme, nút "Xoá cache trang". Không có cron: request thấy lô cuối quá 2 phút thì tự chạy lô sau khi trả response. Plugin khai báo model bằng `pageCacheModels()`. | Shared, Catalog, Storefront, Extension | — |
| L64 ✅ (ADR-051 đợt 3; xong 0.5.101) | `VANI_PAGE_CACHE` = `app` (mặc định) \| `cdn` \| `off`. Khoá cache: host, đường dẫn, query đã sắp xếp bỏ tham số theo dõi, ngôn ngữ, chế độ hiện giá, theme, version + bản build. Kiểm phiên bản tag (chạy trên store `database`), hạn tối đa 1 giờ, ngắn lại tới mốc lịch bảng giá, khung giờ sản phẩm, khung giờ mục menu, `PublicPageExpiry`. Chống dồn tải bằng khoá theo trang. Header `X-Vani-Cache`. `vani:cache:prune-durable` dọn cả bảng `cache`. | Storefront, Shared | — |
| L65 ✅ (ADR-051; xong 0.5.101) | Metric `page_cache.requests` (key `hit`/`miss`/`bypass`) trên Pulse; `vani:page-cache:tags {url}` in trạng thái, tag và tag đang chờ xoá. | Vận hành | — |
| L66 ✅ (2026-12-02, Core 0.5.125) | Mỗi khối sản phẩm ở trang chủ tự dựng thẻ: giá, tồn, tuỳ chọn, `product_listing` lặp cùng câu truy vấn với id khác nhau theo từng khối. Nay khối khai báo trước (`PrefetchesProductCards`), Core dựng thẻ một lượt cho cả trang; id theo bộ lọc giống nhau tìm một lần. Thử production (MISS, dữ liệu demo, MySQL): trang chủ 118 → 52 truy vấn (~90 → ~57 ms), `GET /pages/home` 104 → 39; HTML giống hệt trước. | Storefront, `vani.storefront-extras`, `vani.pricing-campaign`, `vani.bundles` | — (0.5.126: mọi khối có thẻ sản phẩm đã khai báo trước; khối bộ sưu tập nổi bật và combo thêm một truy vấn nhẹ lúc khai báo) |
| L67 ✅ (hoàn tất 2026-12-01) | Đổi số lượng hoặc ngày hàng đang về làm mới trang có sản phẩm. Lookbook, combo, bảng size, banner danh mục và điểm nổi bật sản phẩm của CMS dùng tag riêng, kể cả khi vùng hiển thị đang trống. Trang/bài CMS dùng tag ID; danh sách bài viết, kể cả rỗng, dùng tag bộ sưu tập; chuyên mục và menu có tag riêng. URL CMS ảnh hưởng sitemap được làm mới sau lô invalidation; sửa nội dung không đổi URL không làm mới sitemap. | Extension, Inventory, plugin | URL catalog/plugin và CMS tự đến giờ xuất bản vẫn dùng `Cache::flexible` làm giới hạn an toàn, có thể giữ URL cũ tới khoảng 2 giờ (L59). |
| L68 🟡 | Trang dùng ảnh cắt theo điểm lấy nét ghi tag theo ảnh. Đổi hoặc đặt lại điểm lấy nét làm mới URL trong HTML và Storefront API. Thẻ gợi ý vẫn mang tag sản phẩm vì plugin khan hiếm hiển thị số tồn chính xác. | Catalog, Storefront | Chờ số liệu hit/miss của cửa hàng thật để đánh giá ngưỡng vô hiệu hoá theo tồn. |
| L69 ✅ (phát hiện và đóng 2026-11-27) | Test kiến trúc P4/R26 đỏ sau khi xoá `custom/plugin/HelloWorld`: `CartLineOption`, `ConfirmationChannel`, `PackingSlipTemplate`, `RefundPayout`, `StorefrontEnricher` không còn implementation chạy test hợp đồng. Đã thêm implementation mẫu trong `Tests` của module (Cart, Ordering, Payment, Storefront) chạy bộ contract. | Cart, Ordering, Payment, Storefront | Plugin thật implement các contract này vẫn phải tự chạy bộ contract trong `Tests` của mình. |
| L70 ✅ (phát hiện và đóng 2026-11-27) | Cache plugin của môi trường test (`storage/framework/testing/vanishop-plugins.php`) giữ plugin mà test đã bật (vd. `vani.wishlist`) sang test kế tiếp và lần chạy sau → `StorefrontApiFirstTest` (R37) đỏ tuỳ thứ tự. `TestCase::tearDown()` xoá file này sau mỗi test (chỉ trong `storage/framework/testing`). Cùng đợt: `AdminPluginPageTest`, `PaymentFlowTest` còn dùng plugin HelloWorld đã xoá → đổi sang `vani.wishlist` và fixture `LimitedPayout`. | Extension, test | — |
| L71 ✅ (phát hiện và đóng 2026-11-27) | Browser test `tests/Browser/OperationScreensTest` cài plugin `vani.hello-world` đã xoá để mở màn vận hành cho plugin (EP v3 X1). Nay dùng plugin thử `test.screens` (bản ghi plugin đang bật + công cụ đăng ký thẳng vào registry Admin) cho 5 màn: vận đơn, đổi trả, thanh toán, khuyến mãi, tồn kho. | Extension, test | — |
| L72 ✅ (Extension API 1.58.0, 2026-11-29) | Action khuyến mãi có thể giảm phí của phương thức giao đã chọn; `ShippingPromotionAction`, `PromotionContext` và `PromotionResult::shippingDiscount()` nối vào totals sau khi tính phí giao. Plugin `vani.promotion-rules` cung cấp action `free_shipping`. Từ Core 0.5.194: `free_shipping` có `max_discount`; `vani.coupon-code` 0.1.13 có kiểu mã "Giảm phí giao"; mỗi đơn tối đa một mã mỗi loại. | Promotion, Checkout | Đã có; không suy rộng thành giảm phí theo khu vực hoặc mọi điều kiện vận chuyển |
| L73 ✅ (2026-11-27; xong 2026-12-10) | Phát mã riêng tự động theo sự kiện (đăng ký, lên hạng) qua Workflow chưa có — chưa có `vani.workflow`. Hiện phát tay ở `vani.coupon-code`. | `vani.coupon-code`, `vani.workflow` | **Đã làm** (2026-12-10): `vani.workflow` 1.0 — hành động "Phát mã giảm giá riêng" (`Vouchers::generate`), luật mẫu "Mã chào mừng khi khách đăng ký" — [đặc tả](../05-plugin/specs/workflow.md) |
| L74 ✅ | Khi khách nhập hoặc đổi SĐT, checkout báo giá lại và hiển thị lý do nếu mã hết lượt mỗi khách. API báo giá dùng cùng phép kiểm. | Promotion, Checkout | — |
| L75 ✅ | Gộp hồ sơ chuyển voucher riêng và cộng lượt đã dùng vào khách được giữ. | Promotion, Customer | — |
| L76 🟡 | Phát mã cho nhóm/tag tra khách đã nhận trong từng lô 500 và khoá mã mẫu khi phát. Mỗi mã vẫn chọn một loại phạm vi. | vani.coupon-code | ✅ Phạm vi bộ sưu tập/thương hiệu so theo id, đổi slug mã vẫn chạy (2026-12-23). Rule OR nhiều loại phạm vi chờ nhu cầu SME. |
| L77 (2026-11-28, Core 0.5.114) | Đăng ký mà SĐT đang thuộc hồ sơ khách vãng lai khác nhưng khách chỉ chứng minh email: tài khoản tạo **chưa có SĐT** (không lấy SĐT/lịch sử đơn chưa chứng minh); đơn của hồ sơ SĐT đó chưa về tài khoản. | Customer | Bước xác minh SĐT trong Hồ sơ (OTP) rồi gộp hồ sơ (`AccountLifecycle::merge`) |
| L78 ✅ | Sau đăng ký tức thì hoặc bằng OTP, storefront nhắc khách xác minh email trong Hồ sơ. Email marketing cần consent và đúng địa chỉ đã xác minh, kiểm lại cả khi job gửi. | Customer, Notification, Storefront | — |
| L79 ✅ (2026-12-18) | Thẻ sản phẩm hiển thị badge theo bảng giá thắng. Admin tắt được bảng giá do plugin quản lý sau khi plugin đã tắt. Form bảng giá Core (Sale/Thành viên) có mục "Suất bán": tổng suất cả bảng và tối đa mỗi khách, hiện số đã bán; để trống = gỡ suất cả bảng, suất theo sản phẩm/variant giữ nguyên | Pricing, vani.pricing-campaign | Suất theo từng sản phẩm/SKU cho bảng giá Core chưa có giao diện (plugin chiến dịch giá đã có) — làm khi cần |
| L80 ✅ (2026-12-02) | Job hết hạn thanh toán chạy chậm quá 10 phút, hàng giữ đã tự nhả rồi IPN mới về: thu/giữ tiền cho đơn còn chờ giữ lại hàng theo dòng đơn (cùng khoá giữ hàng, không hạn) rồi mới xác nhận; không đủ hàng → huỷ đơn (`stock_unavailable_after_payment`), tự hoàn tiền / huỷ giữ tiền. | Inventory, Payment | — |
| L81 ✅ (2026-12-02) | Gửi thêm ảnh đổi trả từ nhiều thiết bị cùng lúc: file lưu ngoài transaction, trạng thái và số ảnh kiểm lại trong khoá dòng `return_requests` rồi mới ghi — không vượt `MAX_ATTACHMENTS`; bị từ chối thì xoá file vừa lưu (concurrency test MySQL). | Returns | — |
| L82 ✅ (2026-12-02, Core 0.5.121) | Thử trên stack production (Docker, opcache `validate_timestamps=0`, route cache): plugin cài từ Admin không có route tới lần deploy sau → trang chủ 500 (theme gọi `route('storefront.p.vani-cms.page')`). Nay đổi tập plugin được nạp → dựng lại route cache, loại file khỏi opcache, `queue:restart`; file cache plugin ghi nguyên tử. Vi phạm quy tắc nghiệp vụ (4xx cho khách) ghi log mức info thay vì error; huỷ đơn ngay sau xác nhận không còn cảnh báo "nhân viên xử lý thủ công". | Extension, Shared, Fulfillment | — |
| L83 ✅ (2026-12-02) | Test song song (`--parallel`) lỗi ngẫu nhiên khi nhiều tiến trình cùng publish tài nguyên plugin vào `public/plugins/{id}` dùng chung. Nay test ghi tài nguyên plugin vào `storage/framework/testing/plugin-assets[-{TEST_TOKEN}]` (không đụng `public/plugins` thật), file cache plugin riêng theo tiến trình. | Extension (test) | — |
| L84 ✅ (2026-12-02) | Lệnh CLI (`vani:plugin:*`, `route:cache`, `vani:admin-path`) ghi lại cache plugin/route nhưng không loại được opcache của PHP-FPM (bộ nhớ riêng) → với `validate_timestamps=0` phải reload PHP-FPM. Nay mỗi lần ghi để dấu (`opcache-stamp.json` + file thăm dò); đầu request web PHP-FPM đọc dấu không qua opcache, chưa thấy file thăm dò trong opcache của pool thì bỏ bản biên dịch cũ (kiểm trên stack Docker: cài/gỡ plugin bằng CLI có hiệu lực ngay). | Shared, Extension | — |
| L85 ✅ (2026-12-02) | Thử production: API tra cứu VNPay lỗi/sai chữ ký → cổng trả `Pending` (đúng hợp đồng `QueriesStatus`: không xác định được) nhưng `vani:payment:verify` ghi `gateway_not_captured` cho **mọi** khoản đã thu (98 chênh lệch giả, dễ làm nhân viên xử lý sai). Nay `Pending` = không xác minh được → bỏ qua + cảnh báo log; chỉ `Failed`/`Authorized` mới là cổng chưa thu. | Payment | VNPay chưa phân biệt "không có giao dịch" (91) với lỗi tra cứu — cả hai là `Pending` |
| L86 ✅ (2026-12-02, Core 0.5.123) | Điều chỉnh tồn cùng một dòng song song (nhập kho, kiểm kê, chuyển kho, nhập lại hàng trả, đồng bộ ERP) deadlock: `StockLedger::lock(createMissing)` luôn `INSERT IGNORE` trước — trúng dòng đã có vẫn lấy khoá chia sẻ, hai giao dịch cùng xin khoá ghi. Concurrency test MySQL: 12 tiến trình → 4–6 lỗi; thử production: ERP đẩy tồn song song với đặt hàng → 500. Nay khoá dòng đã có trước, chỉ INSERT dòng thiếu. API: deadlock/chờ khoá quá hạn còn sót sau khi thử lại → 503 `server.busy` + `Retry-After` thay vì 500. | Inventory, Shared | — |
| L87 ✅ (2026-12-02) | Khách huỷ cả đơn ngay sau khi shop huỷ một phần: listener dựng lại vận đơn chạy sau commit gặp đơn đã huỷ → log ERROR "nhân viên xử lý thủ công" sai. Nay bỏ qua (info). | Fulfillment | — |
| L88 ✅ (2026-12-02, Core 0.5.124) | Thử tải production: trang chủ **trúng** cache trang chỉ 97 req/s (trung vị 83 ms, 8 luồng) — Pulse ingest `storage` ghi MySQL ở mỗi request và các request chờ khoá cùng dòng `pulse_aggregates`; thẻ Cache ghi thêm ~30 khoá phiên bản tag mỗi lượt xem (~3.000 khoá trong `pulse_aggregates`). Nay `PULSE_INGEST_DRIVER=redis` + `vani:pulse:digest` mỗi phút (scheduler, không thêm tiến trình), bỏ/gom khoá cache nội bộ, `vani:production:check` cảnh báo: ~650 req/s, trung vị 12 ms. | Observability | Mặc định dev vẫn `storage` (dev không chạy scheduler thì dashboard Pulse trống) |
| L89 ✅ (2026-12-02, Core 0.5.124) | Bản cache trang lưu HTML thô 50–165 KB/trang — Redis nhỏ hay bảng `cache` (store `database` của SME) nhanh đầy. Nay nén deflate + base64: ~7 lần nhỏ hơn, giải nén ~0,1 ms; bản hỏng = MISS. | Storefront | Trang chủ MISS còn ~118 truy vấn (khối sản phẩm nạp riêng, L66) |
| L90 ✅ (2026-12-02, Core 0.5.127) | Thêm vào giỏ dựng giỏ hai lần (tạo khoá giỏ rồi dựng lại sau khi ghi), kiểm SKU mới rồi tra lại catalog/giá/tồn của cả giỏ; trang sản phẩm MISS đọc tồn ba lần (trang, nhãn "sắp hết" ×2) và 5 truy vấn lịch bảng giá/lịch đăng bán giống nhau ở mọi trang. Nay: khoá giỏ không dựng giỏ (`Carts::customerCartKey`, `isOpen`); kiểm SKU mới cùng SKU đã có trong giỏ một lượt, dựng giỏ dùng lại; giỏ đã dựng nhớ theo `lock_version` trong request; trang/API GET công khai đọc tồn mỗi SKU một lần (`AvailabilityReader::readOnly`); mốc lịch nhớ theo generation của cache trang (đổi lịch luôn kéo theo xoá cache). Thử production (Docker, MySQL): POST /gio-hang giỏ mới 45 → 29 truy vấn, đã có giỏ 63 → 29, cùng món 62 → 28, AJAX 85 → 33; trang sản phẩm MISS khi có giỏ 54 → 50 (lượt đầu sau xoá cache), trang sau ~45. | Cart, Inventory, Storefront | Menu và mã giảm giá công khai: L91; `/_vani/phien` 19 chưa xét |
| L91 ✅ (2026-12-02, Core 0.5.128) | Mỗi trang MISS dựng lại menu (cây danh mục, bộ sưu tập, sản phẩm, ảnh, trang CMS — ~11 truy vấn giống nhau ở mọi trang) và plugin mã giảm giá tra lại danh sách mã công khai, số lượt dùng, danh mục/bộ sưu tập của sản phẩm (~5). Nay `SharedPageData`: dữ liệu dùng chung tính một lần, dùng lại tới lượt xoá cache trang kế tiếp (generation), mốc hẹn giờ (mục menu, mã bắt đầu/kết thúc) hoặc hết hạn cache trang; tag/mốc ghi lại cho trang dùng lại. Plugin mã giảm giá chỉ tra danh mục/bộ sưu tập khi có mã theo phạm vi đó; trang sản phẩm hết hạn đúng lúc mã công khai bắt đầu/kết thúc (trước: tới hạn cache 1 giờ). Thử production (Docker, MySQL): trang sản phẩm MISS sau trang đầu ~45 → 30 truy vấn; `GET /gio-hang` 47 → 35. | Storefront, `vani.coupon-code` | Lượt xoá cache đầu tiên sau mỗi lô vẫn dựng lại (trang đầu 47); số lượt còn lại của mã trên trang sản phẩm cập nhật theo cache trang (không xoá cache mỗi đơn); `/_vani/phien` và chiến dịch giá: L92 |
| L92 ✅ (2026-12-02, Core 0.5.129) | `GET /_vani/phien` (mỗi trang khách mở gọi một lần) dựng lại cả giỏ để lấy giỏ mini: ~19 truy vấn catalog/giá/tồn dù giỏ không đổi. Plugin chiến dịch giá tra lại chiến dịch đang bật và sản phẩm của chiến dịch ở mỗi trang MISS. Nay giỏ mini nhớ theo phiên bản giỏ (`Carts::revision`, tăng ở mọi thay đổi giỏ) qua `SharedPageData` — hết hiệu lực khi giỏ đổi, khi có lượt xoá cache trang (đổi giá/sản phẩm), tới mốc bảng giá kế tiếp hoặc hạn cache trang; chiến dịch công khai qua `SharedPageData` (lưu chiến dịch đã xoá toàn bộ cache trang). Thử production (Docker, MySQL): `/_vani/phien` khi giỏ không đổi 19 → 1 truy vấn (17 → 9 ms), lượt đầu sau khi giỏ đổi 20; trang sản phẩm MISS sau trang đầu 30 → 28. | Cart, Storefront, `vani.pricing-campaign` | Giá thành viên trong giỏ mini của khách đổi nhóm cập nhật ở lượt xoá cache trang kế tiếp (tối đa hạn cache trang) |
| L93 ✅ (2026-12-02, Core 0.5.130) | `GET /gio-hang` tra lại cùng giỏ ở 6 chỗ (giỏ, mã giảm giá, báo giá checkout, ví mã, giỏ mini) và nạp lại khuyến mãi đang bật + rule ở mỗi lượt tính tổng (tiền hàng, phí giao, từng mã của ví), voucher mỗi mã một truy vấn. Nay phạm vi request chỉ đọc (`ReadOnlyRequest`: trang/API GET qua cache trang, `GET /gio-hang`, `/_vani/phien` — middleware `vani.read-only`): giỏ theo `public_id`, khuyến mãi đang bật, voucher (cả danh sách ví một lượt — `PromotionContext::VOUCHER_LOOKAHEAD`), lượt dùng của khách tra một lần mỗi request; ghi giỏ bỏ bản nhớ. Ngoài phạm vi (POST, job, trả về cổng thanh toán) đọc mới như cũ. Thử production (Docker, MySQL, ví 2 mã): `GET /gio-hang` 35 → 24 truy vấn, không còn truy vấn lặp. | Shared, Cart, Promotion, Checkout, Storefront | Trang checkout: L94 |
| L94 ✅ (2026-12-02, Core 0.5.131) | Trang checkout (`GET /thanh-toan`) và lượt tính lại báo giá (POST `action=quote`, gọi mỗi lần khách đổi địa chỉ/phương thức) tra lại cùng giỏ 6 lần và nạp lại khuyến mãi + rule, voucher ở mỗi lượt tính tổng — như trang giỏ trước L93. Nay cả hai chạy trong phạm vi chỉ đọc (`vani.read-only` cho GET; lượt tính lại báo giá bọc `ReadOnlyRequest`); bỏ mã hỏng khỏi giỏ vẫn ghi qua `mutate` và bỏ bản giỏ đã nhớ. Đặt hàng (POST) đọc mới như cũ. Thử production (Docker, MySQL, giỏ có 2 mã công khai): `GET /thanh-toan` 35 → 24 truy vấn, tính lại báo giá 36 → 26, không còn truy vấn lặp. | Storefront | — |
| L95 ✅ (2026-12-02, Core 0.5.132) | Đặt hàng (`POST /thanh-toan`) dựng giỏ 3 lần (controller kiểm tra còn giỏ bằng `current()`, ô mã trống vẫn ghi lại giỏ rồi dựng lại, rồi `lockForCheckout`) và đọc danh sách cột từ `information_schema` 3 lần (`Order`, `OrderLine`, `Payment` dùng `$guarded` — Eloquent tra cột ở lần gán đầu mỗi tiến trình, mỗi request FPM). Nay: `NativeCart::exists()` (một truy vấn), `Carts::voucherCodes()` — ô mã trống không ghi giỏ; giỏ chỉ dựng trong khoá; ba model liệt kê `$fillable` (test giữ đủ cột). Thử production (Docker, MySQL, giỏ 2 món): 144 → 103 truy vấn. | Cart, Storefront, Ordering, Payment | Còn đọc 2 lần: quota giá (kiểm trong khoá rồi trừ suất — gộp chạm logic chống vượt suất), snapshot SKU (giữ hàng + listener cập nhật tồn hiển thị); giỏ/đơn tra theo khoá chính vài lần (rẻ). 22 model khác vẫn `$guarded` (ngoài đường đặt hàng) |
| L96 ✅ (2026-12-02, Core 0.5.133) | Giỏ Blade (AJAX): đổi số lượng dựng cả giỏ trước khi sửa chỉ để lấy số lượng cũ (catalog/giá/tồn tra 2 lần), mọi thao tác sửa đọc giỏ theo `public_id` rồi đọc lại để khoá, rồi trả JSON bằng cách đọc lại giỏ của khách (2 lần) dù thao tác sửa đã trả giỏ mới. Nay `CartLineUpdater::updateLineWithDetails` trả số lượng cũ, `mutate` khoá và kiểm quyền trong một lần đọc, controller trả JSON từ giỏ vừa sửa. Đo trong test (SQLite, khách vãng lai, giỏ 4 dòng): đổi số lượng 42 → 24 truy vấn, thêm vào giỏ 26 → 24; khách đăng nhập không còn đọc lại giỏ của khách sau khi sửa. Số truy vấn không tăng theo số dòng giỏ. | Cart, Storefront | Báo giá trong JSON (mã giảm giá) còn đọc giỏ theo `public_id` một lần sau khi sửa (rẻ) |
| L97 ✅ (2026-12-03, Core 0.5.141) | Type coverage dưới cổng CI `--min=97`. 0.5.139: hằng trong `app/`, `modules/`, closure `where`/`whereHas` (92,6% → 95,5%). 0.5.140: hằng interface trong `Contracts/` và hằng của plugin (→ 97,4%). 0.5.141: mọi tham số closure, kiểu trả về `ResilientRedisStore`, test (→ **100%**). | `app/`, `modules/`, `custom/plugin/`, test | Xong. Kiểu chưa rõ (giá trị từ mảng/collection/hook) đang là `mixed`: thu hẹp dần khi sửa file. Cổng CI nâng lên `--min=100` (Owner duyệt 2026-12-03): mọi tham số, kiểu trả về, thuộc tính và hằng mới phải có kiểu. |
| L98 ✅ (2026-12-18) | Nhả/dọn hàng giữ (`ReservationService::finish`, `releaseQuantities`) khoá `stock_reservations` bằng locking read trên chỉ mục `reservation_key` rồi mới khoá dòng tồn; giữ hàng làm ngược lại. Test concurrency (huỷ đơn, hết hạn, giao đi chạy song song với đơn mới giữ cùng SKU): ở `READ COMMITTED` (ADR-016, cấu hình hiện tại) không tái hiện; ở `REPEATABLE READ` code cũ deadlock ~300 lần/lượt, ~1/3 thao tác lỗi. Nay: đọc id hàng giữ (không khoá) → khoá dòng tồn theo `(location_id, variant_id)` tăng dần → khoá hàng giữ theo khoá chính, kiểm lại trạng thái trong PHP | Inventory | Xong: 0 deadlock ở cả hai mức cô lập; test `ReservationConcurrencyTest` (L98) chạy ở `REPEATABLE READ` để giữ an toàn khi đổi mức cô lập |
| L99 ✅ (2026-12-18) | **Bộ lọc danh sách chưa rà theo một chuẩn**: mỗi trang tự dựng thanh lọc, không hiện bộ lọc đang áp, nút "Xoá bộ lọc" riêng từng trang song song với nút chung trong `DataTable`. Nay `@admin/Components/ListFilterBar.vue`: ô tìm + bộ lọc của trang, chip bộ lọc đang áp (bấm × bỏ riêng), một nút "Xoá bộ lọc"; dùng ở Đơn hàng, Sản phẩm, Khách hàng, Vận đơn, Tồn kho, Khuyến mãi, Nhật ký thông báo. `useListQuery` nhớ URL danh sách trong tab → mũi tên quay lại (`PageHeader :back-url`) về đúng bộ lọc ở mọi danh sách | Admin — mọi module có danh sách | Còn: các danh sách nhỏ khác chuyển dần sang `ListFilterBar` khi sửa tới; tab trạng thái kèm số đếm (ngoài Đơn hàng, Đổi trả) và bộ lọc lưu sẵn cho nhân viên — L116 |
| L100 ✅ (2026-12-18) | Danh sách mới phân trang (Mã giảm giá, Chiến dịch giá, Combo, Chuyển kho, Đối soát tồn) chỉ có ô tìm. Nay dùng `ListFilterBar` (chip) và sắp xếp theo cột (`ListSort`, plugin được dùng): Mã giảm giá lọc Đang chạy/Đã lên lịch/Đã kết thúc/Đã tắt; Chiến dịch giá lọc Đang chạy (gồm cả lúc ngoài khung giờ)/Đã lên lịch/Đã kết thúc/Nháp/Đã dừng; Combo lọc Đang áp dụng/Ngoài thời gian/Đã tắt, sắp theo tên và % giảm; Chuyển kho lọc trạng thái và kho (đi hoặc đến); Đối soát lọc nguồn và "còn chênh lệch chưa sửa", sắp theo thời điểm/số kiểm/số lệch | `vani.coupon-code`, `vani.pricing-campaign`, `vani.bundles`, `vani.warehouse`, Inventory | — |
| L101 ✅ (2026-12-18) | Tìm mã giảm giá không tìm được mã riêng đã phát (bảng `vouchers` của Core). Tìm combo/lookbook bằng `LIKE` trên JSON `translations` — JSON lưu `\uXXXX` nên **tên có dấu không bao giờ khớp**, và khớp nhầm khoá JSON. Nay: `Vouchers::promotionIdsByCode()` (khớp đầu mã, dùng chỉ mục) cho danh sách mã giảm giá; combo/lookbook có cột `search_name` (tên mọi ngôn ngữ, model ghi khi lưu, migration điền bản ghi cũ) — MySQL tìm không phân biệt hoa thường và dấu | `vani.coupon-code`, `vani.bundles`, `vani.lookbook`, Promotion | — |
| L102 ✅ (2026-12-18) | Trang Tích điểm (`vani.loyalty`) có phân trang chuẩn nhưng chưa có trạng thái "không có kết quả khớp bộ lọc" + Xoá bộ lọc vì sổ điểm tải lại một phần (`only`), chưa dùng `useListQuery`. Nay `useListQuery(url, { only })` tải lại đúng các prop đó (cả khi Xoá bộ lọc); sổ điểm dùng `ListFilterBar` (chip) và `DataTable :list` | `vani.loyalty`, Shared (Admin UI) | — |
| L103 ✅ (2026-12-18) | Danh sách Chiến dịch giá tra suất bán (`PriceQuotas::status`) từng dòng — tối đa một trang (30–100 truy vấn). Nay `PriceQuotas::statuses()` tra cả trang trong một truy vấn | `vani.pricing-campaign`, Pricing | — |
| L104 (2026-12-16) | Các đợt rà Admin theo chuẩn ecommerce còn lại sau bảng danh sách và bộ lọc: thao tác hàng loạt (thanh chọn, xác nhận, kết quả từng dòng), xuất/nhập file (mẫu, xem trước, báo lỗi theo dòng), trang tổng quan/dashboard. ✅ Thao tác hàng loạt ở Đơn hàng, Vận đơn, Thanh toán (dòng đối soát), Đổi trả và Sản phẩm báo từng mục bị bỏ qua kèm lý do (2026-12-23); còn thao tác hàng loạt của plugin chỉ báo số lượng. ✅ Admin trên màn hình nhỏ xong 2026-12-23: bảng thành thẻ, vùng chạm và ô nhập đủ lớn ([ADR-039](../19-adr/ADR-039-admin-ui-reka.md)) | Admin | Làm theo thứ tự Owner chọn; mỗi đợt hỏi phạm vi trước khi làm |
| L105 ✅ (2026-12-17) | Mã lọc tuỳ chọn đổi (đổi mã/nhóm màu, đổi kiểu hiển thị của loại, xoá giá trị) cập nhật điều kiện bộ sưu tập tự động: mã biến mất được thay bằng mã mới của các giá trị từng mang nó hoặc gỡ; điều kiện hết mã thì chặn (`OptionTypeService::retokenCollections`, `CollectionRules::retokenOption`) | Catalog | — |
| L106 ✅ (2026-12-17) | Lọc, sắp xếp và khoảng giá ở trang danh sách (storefront, Storefront API `price_min`/`price_max`, `price_asc`/`price_desc`) theo giá bán khách vãng lai thấy (`sale_price_min`, gồm sale/chiến dịch đang chạy). Khách thành viên vẫn lọc theo giá chung (giá thành viên không đưa vào chỉ mục) | Catalog, Storefront | — |
| L107 ✅ (2026-12-17) | `vani:pricing:sync-sale-prices` chỉ tính lại giá bán của biến thể có giá trong các bảng giá đang bật vừa qua mốc (bắt đầu, kết thúc, mở/đóng lịch tuần) kể từ lần chạy trước (`PriceListScheduler::listsChangedBetween`) | Pricing | — |
| L108 (2026-12-16) | Plugin chưa góp được loại điều kiện bộ sưu tập tự động (P2 — `CollectionConditionProvider`; Core giữ validation/truy vấn/cache) | Catalog, plugin | Contract cung cấp điều kiện trên read model khi có plugin cần |
| L109 ✅ (2026-12-17) | Sản phẩm đổi chỉ tính lại bộ sưu tập tự động có điều kiện dùng trường đã đổi (`CollectionRules::refreshChanged`, projector so dữ liệu trước/sau; giá bán, còn hàng cùng cơ chế); sửa tên/mô tả/ảnh không chạm bộ sưu tập. Vẫn đọc điều kiện mọi bộ sưu tập một lần mỗi lô — đủ với vài trăm bộ sưu tập | Catalog | Chỉ mục trường → bộ sưu tập khi số bộ sưu tập lên hàng nghìn |
| L110 🟡 (2026-12-18) | Cài đặt bảng Admin (ẩn/hiện cột, mật độ dòng) lưu trong localStorage theo nhân viên trên từng trình duyệt — đổi máy thì về mặc định. Phiên kiểm kê lớn (`Counts/Show`): nay vẽ dần 200 dòng mỗi lần khi cuộn tới cuối (kèm nút "Hiện thêm") và có ô tìm SKU/tên — mỗi lần quét tải lại chỉ vẽ lại phần đang hiện; không dùng `useVirtualList` vì bảng dùng chung `DataTable`, dòng có ô nhập, cao không cố định. Ma trận biến thể vẫn vẽ hết | Shared (Admin UI), Inventory, Catalog | Lưu cài đặt bảng ở server khi cần đồng bộ nhiều máy (hoãn — dùng nội bộ); ma trận biến thể vẽ dần nếu sản phẩm có hàng trăm biến thể |
| L111 ✅ (2026-12-18) | Thanh thao tác hàng loạt Admin chỉ hiện khi đã chọn, dính đáy màn hình (như thanh Lưu) kèm số đã chọn và "Bỏ chọn" — không còn hàng nút mờ trước bảng. Nay là slot `#bulk` của `DataTable` dùng chung: đơn, vận đơn, thanh toán, khuyến mãi, đổi trả, plugin, tác vụ vận hành, bảng giá; trang tồn kho (thanh riêng, chọn cả kết quả lọc) cùng kiểu, chung khối dính với thanh lưu ô đã sửa | Shared (Admin UI), Ordering, Fulfillment, Payment, Promotion, Returns, Inventory | — |
| L112 ✅ (2026-12-18) | Đầu trang đơn có hai nhãn gần trùng nghĩa (giai đoạn "Cần xác nhận" và trạng thái "Chờ xác nhận"); nút "Xác nhận đơn" vừa ở đầu trang vừa ở thẻ Trạng thái đơn. Nay đầu trang chỉ còn nhãn giai đoạn và thanh toán (trạng thái đơn xem ở thẻ Trạng thái đơn); thẻ trạng thái bỏ nút trùng bước tiếp theo ở đầu trang | Ordering | — |
| L113 ✅ (2026-12-18) | Trang đơn trên điện thoại: hai cột thành một dòng thẻ (`display: contents`), thẻ Trạng thái đơn và Khách hàng đứng trước sản phẩm và lịch sử; máy tính giữ hai cột | Ordering | — |
| L114 ✅ (2026-12-18) | Biểu đồ đường/vùng Admin dùng nét cong (`smooth`): đường có thể vượt trên/dưới giá trị thật giữa hai điểm (số liệu tiền). Nay nét gãy cho cả chuỗi chính và đường so sánh | Shared (Admin UI, `Charts/options.ts`) | — |
| L115 ✅ (2026-12-18) | Bộ chọn kỳ (`PeriodPicker`) trên Tổng quan/báo cáo chiếm 4 dòng trên điện thoại. Nay màn hình nhỏ dùng một ô chọn kỳ; ô ngày và nút Xem chỉ hiện khi chọn "Tuỳ chọn"; máy tính giữ hàng nút | Shared (Admin UI) | — |
| L116 ✅ (2026-12-24) | Đã có tab trạng thái kèm số đếm (component chung `StatusTabs`) cho Vận đơn (gom theo hàng đợi việc, `ShipmentQueue`), Thanh toán và Đổi trả; số đếm theo bộ lọc đơn/plugin, tab việc chờ xử lý tô nổi, "Xoá bộ lọc" giữ tab. Đơn hàng vẫn dùng tab giai đoạn riêng (có thêm "Cần xử lý", "Quá 24 giờ"). Bộ lọc lưu sẵn theo nhân viên (vd. "Đơn COD chờ giao của tôi") có ở mọi danh sách dùng `ListFilterBar`, lưu ở server (`staff_saved_filters`); khoảng ngày lưu theo ngày cố định | Admin — Fulfillment, Payment, Returns, Identity | Tab cho danh sách khác (sản phẩm, khách) khi nhân viên cần |
| L117 (2026-12-18) | Sửa đơn trước giao mới có đổi size/màu cùng mẫu (giữ giá). Chưa: thêm sản phẩm/tăng số lượng (tăng thu hộ COD, đơn đã trả phải thu thêm, khuyến mãi tính lại), đổi sang mẫu khác (bù chênh), sửa phí giao. ✅ Đổi size chuyển lượt dùng suất giá theo, huỷ sau đó hoàn đúng (2026-12-23). Suất đặt riêng cho từng size vẫn tính vào size lúc mua. Đổi size chưa phát webhook Integration riêng (`order.line_variant_changed`, Integration đang đóng băng) | Ordering, Payment, Pricing, Integration | Khi CSKH cần thêm hàng vào đơn đang chờ giao |
| L118 ✅ (2026-12-19) | Set bán một SKU ([ADR-059](../19-adr/ADR-059-set-sku-components.md)). Đợt 1 xong: thành phần theo biến thể, tồn, giữ/nhả hàng, snapshot đơn, giá vốn set. Đợt 2 xong (2026-12-19): chia vận đơn theo set, phiếu đóng gói và trang đơn liệt kê món, hàng hoàn và trả nguyên set nhập lại từng món, đổi cỡ cả set, `vani.preorder` chặn đẩy hãng theo món. Đợt 3 xong (2026-12-19): màn hình Admin, giá tự tính theo món, khối lượng cộng từ món, chặn nhập tồn cho SKU set, nhân bản sản phẩm set, "Set gồm" ở storefront và Storefront API — mở bán set được. Đợt 4 xong (2026-12-19): `OrderStatistics::stockUnitSales`, báo cáo "Bán theo món", gợi ý nhập lại và hàng bán chậm tính cả hàng bán trong set, thẻ "Bán trong set" trên trang sản phẩm. | Catalog, Inventory, Ordering, Fulfillment, Returns, Storefront, `vani.reports` | Đơn có set đi hết vòng đời; kho và báo cáo đúng theo món |
| L119 ✅ (2026-12-19) | Huỷ một phần đơn (`InventoryReservation::releaseQuantities`) không phát `AvailabilityChanged`: nhãn còn hàng ở trang danh sách, lưới tồn và cache trang chưa cập nhật ngay sau khi nhả hàng (huỷ cả đơn thì có). Xong: `releaseQuantities` phát `AvailabilityChanged` | Inventory | Huỷ một phần làm mới tồn hiển thị như huỷ cả đơn |
| L120 ✅ (2026-12-19) | Nhận hàng trả của set ghi một tình trạng cho cả set: hỏng một món thì cả set không nhập kho, nhân viên cộng lại món còn tốt bằng điều chỉnh tồn. Xong: tình trạng "Hỏng một phần" với số hỏng từng món | Returns | Ghi tình trạng và nhập lại theo từng món của set |
| L121 ✅ (2026-12-19) | File xuất/nhập sản phẩm chưa có các món của set: khai món từng sản phẩm trong Admin. Xong: cột "Món trong set" và "Giảm giá set (%)" | Catalog (`ProductFile`) | Xuất và nhập lại được các món, số lượng và phần trăm giảm |
| L122 ✅ (2026-12-22) | Lệnh hoàn khoản thu trùng/về muộn chỉ nằm trong callback sau commit; tiến trình chết đúng lúc đó thì mất, không lệnh quét nào thấy. Xong: ghi lệnh hoàn cùng transaction, `vani:payment:verify` báo tiền còn giữ của đơn huỷ/thu trùng. Huỷ giữ tiền (`voidAuthorization`) xong ở P1-8 (2026-12-24) | Payment | [modernization-roadmap P0-1](modernization-roadmap.md#p0-1-ghi-bền-lệnh-hoàn-tiền) — trước mở bán mềm |
| L123 ✅ (2026-12-22) | Loyalty mất sự kiện huỷ đơn thì không trả điểm, `vani:loyalty:verify` vẫn báo đạt. Xong: `vani:loyalty:replay` bù điểm khi mất sự kiện huỷ, trả hàng, hoàn tất. Điểm chờ ghi trong transaction đặt hàng nên không còn phụ thuộc sự kiện sau commit (2026-12-24) | plugin `vani.loyalty` | [P1-1](modernization-roadmap.md#p1-1-đối-chiếu-và-bù-điểm-loyalty) — trước khi bật Loyalty |
| L124 ✅ (2026-12-22) | `vani:inventory:verify` không phát hiện hàng còn giữ cho đơn đã đóng. Xong: `vani:orders:verify-holds` rà hằng ngày, chỉ báo; nhân viên bấm **Nhả hàng** / **Trừ kho** ở màn Đối soát tồn kho (2026-12-23) | Inventory, Ordering | [P1-2](modernization-roadmap.md#p1-2-phát-hiện-hàng-giữ-mồ-côi) — trước mở chính thức |
| L125 ✅ (2026-12-22) | Mất sự kiện gộp hồ sơ khách thì điểm, voucher, lượt dùng mã và khoá "mỗi khách một lần" của Workflow nằm lại hồ sơ cũ; mất sự kiện ẩn danh thì điểm không bị huỷ. Xong: `vani:customers:replay` (04:05) phát lại hai sự kiện cho hồ sơ đổi trong 7 ngày qua, listener chạy lại không cộng trùng | Customer, Promotion, plugin `vani.loyalty`, `vani.workflow` | [R40](../01-principles/architecture-rules.md) |
| L126 ✅ (2026-12-22) | Mất sự kiện đổi giá thì giá set và giá chiến dịch đang chạy giữ số cũ, khách mua theo giá cũ. Xong: `vani:pricing:sync-list-prices` (03:10) tính lại giá set, `vani:pricing-campaign:sync` (03:15) tính lại chiến dịch lệch. Giá có thể sai tối đa tới đêm; cần sửa ngay thì bấm "Chạy ngay" ở tác vụ vận hành | Pricing, plugin `vani.pricing-campaign` | R40 |
| L127 ✅ (2026-12-22) | Mất sự kiện giao hàng, hoàn tất, huỷ hoặc trả hàng thì hoá đơn điện tử không được tạo, bỏ hoặc điều chỉnh. Xong: `vani:einvoice:verify` (04:15) lập bù hoá đơn điều chỉnh và báo đơn chưa có hoá đơn gốc để nhân viên lập (không tự lập: không phân biệt được với đơn giao trước khi bật plugin); `vani:einvoice:process` không phát hành hoá đơn của đơn đã huỷ | plugin `vani.einvoice` | [R40](../01-principles/architecture-rules.md) |
| L128 ✅ (2026-12-22) | Mất sự kiện kích hoạt thì luật Workflow không tạo lượt chạy, khách không nhận voucher của luật đó. Xong: `vani:workflow:catch-up` (hằng giờ) tạo lượt bù cho việc trong 24 giờ qua, dựa trên `CustomerDirectory::registeredBetween()` và `OrderReader::milestones()`. 2026-12-24: bù cả sự kiện thanh toán, vận đơn, yêu cầu đổi/trả mới. Giới hạn chấp nhận: luật "mỗi lần xảy ra" không bù được | Customer, Ordering, plugin `vani.workflow` | [R40](../01-principles/architecture-rules.md) |
| L129 ✅ (2026-12-22) | Mất sự kiện nhập kho thì số hàng đang về của Preorder không giảm, có thể nhận đặt trước dư. Xong: `StockAdjusted` mang mã biến động, `StockJournal::increases` đọc sổ theo mã, `vani:preorder:replay` (hằng giờ) trừ nốt. Kèm sửa lỗi phiếu nhập kho trừ hàng đang về hai lần khi bật Preorder. ERP ghi `IncomingStock::set` ngay sau lúc mất sự kiện thì số mới vẫn bị trừ (bán ít hơn, không bán dư) | Inventory, plugin `vani.preorder` | R40 |
| L130 ✅ (2026-12-22) | CSP chưa cho phép script của `vani.tracking-pixels`. Xong: plugin khai nguồn Google/Meta bằng `contentSources()`; ô biểu thức JS đồng ý (cần `eval`) thay bằng tên và giá trị cookie. Còn: thẻ Custom HTML và biến Custom JavaScript của GTM sẽ không chạy khi CSP chuyển sang chặn | Extension, plugin `vani.tracking-pixels` | Rà thẻ GTM của cửa hàng trước khi chuyển sang chặn |
| L131 ✅ (2026-12-22) | Dọn lượt Workflow sau 90 ngày xoá luôn khoá chống trùng, nên luật "mỗi khách một lần" gửi tin, ghi chú, chuyển nhóm lần nữa cho đơn sau. Xong: lượt mang khoá theo khách không bị dọn | plugin `vani.workflow` | [Đặc tả §6](../05-plugin/specs/workflow.md) |
| L132 ✅ (2026-12-23) | Lịch sử đơn hiện mã lý do do plugin ghi (`cod_auto_confirm`). Xong: contract `OrderReasonLabels` để plugin khai nhãn, `vani.cod` đã dùng; mã trong payload `order.confirmed` giữ nguyên. Tắt plugin thì đơn cũ lại hiện mã | Ordering, plugin `vani.cod` | [catalog](../04-extension/extension-point-catalog.md) |
| L133 ✅ (2026-12-23) | Đơn giao thất bại rồi huỷ biến mất khỏi "Lợi nhuận sau trả hàng và phí giao", lợi nhuận ròng cao hơn thật. Xong: báo cáo trừ phí hãng của mọi kiện đã rời kho, kể cả của đơn đã huỷ | Ordering, `vani.reports` | `OrderStatistics::placedOrderDays(…, cancelled: true)` |
| L134 ✅ (2026-12-23) | Đơn thay thế khi đổi hàng làm lệch "Số đơn", "Giá trị TB/đơn", "Giảm giá"; "Lợi nhuận gộp" trừ giá vốn hai lần cho một lần đổi. Xong: không đếm đơn thay thế, giá vốn chỉ tính phần chênh. Số đơn ở hồ sơ khách và điều kiện Workflow cũng không đếm đơn thay thế; hồ sơ đã lưu từ trước tự đúng lại ở lần đặt hoặc huỷ đơn kế tiếp của khách | Ordering, `vani.reports` | `OrderStatistics::exchangeOrders()` |
| L135 ✅ (2026-12-24) | Dữ liệu hải quan (ADR-061 §8) phải nhập từng sản phẩm. Xong: nút "Điền dữ liệu hải quan" ở danh sách sản phẩm và ba cột trong file sản phẩm; ô để trống giữ nguyên. Chỉ hiện khi cửa hàng có tiền tệ thứ hai | Catalog | `ProductBulkEditor`, `ProductFile` |
| L136 ✅ (2026-12-24) | Hộp báo ở góc phải dưới che nút Lưu. Xong: hộp báo nằm trên thanh lưu và trên hàng nút của hộp thoại đang mở | Admin (Shared) | `[data-toaster]` ở `admin.css` |
| L137 ✅ (2026-12-24) | Loại tin do plugin khai báo mà chưa có mẫu trong Admin luôn gửi bằng ngôn ngữ chính của cửa hàng. Xong: mẫu mặc định gửi theo ngôn ngữ người nhận khi đủ bản dịch; mẫu cửa hàng tự viết vẫn thắng | Notification | `NotificationService::defaultLanguage()` |
| L138 ✅ (2026-12-24) | Khi không trúng cache trang, mỗi trang có sản phẩm đang chạy suất giá nạp cả bộ dữ liệu SKU (6 truy vấn) chỉ để biết SKU thuộc sản phẩm nào, và đọc bảng suất hai lần; `/uu-dai` dựng thẻ, suất riêng từng chiến dịch; trạng thái ngắt mạch hỏi cache từng plugin (store `database`: mỗi lần là một truy vấn); bộ lọc đọc thuộc tính hai lần. Xong: chỉ tra SKU khi suất theo sản phẩm đã hết; suất nhớ trong request chỉ đọc; mã bảng giá lưu cùng chiến dịch trong `SharedPageData`; mọi chiến dịch và mọi plugin nạp một lượt. Dữ liệu demo, MySQL: trang chủ 42 → 34 truy vấn, danh mục 46 → 36, sản phẩm 63 → 55, `/uu-dai` 62 → 20; HTML và JSON không đổi | Pricing, Extension, Catalog, `vani.pricing-campaign` | Store `database`: cài đặt theo namespace và `SharedPageData` vẫn đọc từng khoá (khoảng 15 lần mỗi trang MISS) |
| L139 ✅ (2026-12-24) | `GET /search/suggestions` gọi khi khách đang gõ nhưng dựng cả thẻ sản phẩm (SKU, tuỳ chọn, thương hiệu), số đếm và facet, rồi chỉ trả tên, slug, ảnh; danh mục nạp cả ảnh và mô tả; logo thương hiệu tra từng cái. Xong: sản phẩm gợi ý chỉ nạp tên, slug và ảnh bìa (SKU chỉ khi thiếu ảnh chung), danh mục và thương hiệu chỉ nạp cột cần, logo tra một lượt (cả `GET /brands`). Dữ liệu demo, MySQL: 18 → 8 truy vấn, từ chưa tìm lần nào 27 → 8; store cache `database` 34 → 22; JSON không đổi | Catalog | Không cache theo từ khoá (ADR-051: số khoá không giới hạn) |
| L140 ✅ (2026-12-25) | Trang chủ có trình chiếu từ hai ảnh trở lên tải thêm `swiper.css` (13,6 KB) và `swiper.js` (90 KB) nên vượt ngân sách 96 KB CSS và 64 KB JS; test ngân sách chỉ đo trang không có Swiper | Theme, StorefrontExtras | Trình chiếu dùng cuộn của trình duyệt (`js/carousel.js`), không tải Swiper; test ngân sách đo trang chủ có hai slide |
| L141 (P2) | Controller của 17 plugin tự đọc bảng `plg_*` của mình (44 chỗ). Test R9/D4 chỉ cấm controller Core truy vấn; phần ghi của plugin đã ở service (2026-12-25) | Plugin | Sửa plugin nào thì chuyển truy vấn của plugin đó sang `Application`; hết 44 chỗ thì mở rộng test R9/D4 cho plugin |

## 7. Quyết định của Owner (2026-11-03)

| # | Câu hỏi | Quyết định | Ảnh hưởng |
|---|---|---|---|
| 1 | Có bán sản phẩm không cần giao hàng? | **Chỉ bán hàng vật lý** | §3.10-1 không làm |
| 2 | Ẩn giá với khách chưa đăng nhập? Duyệt tài khoản mới? | **Cần ẩn giá; không duyệt tài khoản** | §3.2 `storefront.price_visibility` lên P0 (R1); §3.15-2 không làm |
| 3 | Bản tiếng Anh có URL riêng cho SEO? | **Có** | §3.16-7 lên P0, cần ADR-038 trước khi code (R0) |
| 4 | Bộ helper `vani_*`? | **Đồng ý** | [ADR-037](../19-adr/ADR-037-vani-helpers.md) Accepted; làm ở R2 |
| 5 | Trợ lý AI trong Admin? | **Tạm đóng băng** | §3.18 ❄️; `AgentTool` giữ *Later*; không thêm scope token `agent` |

## 8. Giới hạn của tài liệu

- Kiểm kê dựa trên đọc cấu trúc, route, service chính và file hàm toàn cục của hệ tham chiếu; **không** đọc toàn bộ view, JS, file ngôn ngữ (và người code cũng không cần — clean-room cấm dùng chúng).
- Phần "VaniShop hiện có" lấy từ [status](../00-overview/status.md) và danh sách `Contracts/` ngày 2026-11-03. Các mục ghi "kiểm tra … trước" là chỗ người viết chưa đối chiếu code VaniShop đến mức hàm; người làm hạng mục kiểm tra rồi cập nhật tài liệu này.
