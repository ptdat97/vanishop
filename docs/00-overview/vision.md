# Vision

> Trạng thái: **Designed**. Hiện trạng code: [status](status.md).

## 1. Bối cảnh

Cửa hàng mục tiêu là một **shop thời trang SME bán thẳng cho người tiêu dùng**: vài nhân viên kiêm nhiều việc, một kho, COD là chính, giao qua nhiều hãng nhập tay. Có thể bán một hoặc vài thương hiệu. Khó khăn hằng ngày:

- Đơn từ website và tin nhắn xử lý rời rạc; dễ sót đơn, giao nhầm, bán quá số hàng còn.
- Đối soát tiền thu hộ, chuyển khoản, đổi trả làm tay trên bảng tính.
- Dữ liệu khách và đơn nằm trên nền tảng thuê, khó sửa theo cách làm của cửa hàng.

Vì vậy ưu tiên là vận hành dễ và đúng tiền, đúng hàng trước ([§2.1](#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)). Nhiều kho, cửa hàng vật lý và ERP là việc của giai đoạn sau: có điểm mở rộng để bật, không xây trước; kết nối ERP đang **đóng băng** ([roadmap](../20-roadmap/roadmap.md)). Không kết nối với sàn ([ADR-033](../19-adr/ADR-033-out-of-scope.md)).

## 2. Tầm nhìn

> **VaniShop là nền tảng để từng công ty sở hữu cửa hàng, khách hàng, sản phẩm và trải nghiệm riêng. Một cửa hàng, một chủ sở hữu; không định hướng multi-vendor hay multi-tenant.** (Owner, 2026-12-27 — [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md#bổ-sung-2026-12-27--nền-tảng-cho-từng-công-ty-owner))

| Công ty sở hữu | Nghĩa là |
|---|---|
| Cửa hàng | Một bản cài đặt riêng: tên miền, cơ sở dữ liệu, cấu hình và pháp nhân bán hàng của chính công ty |
| Khách hàng | Tài khoản, lịch sử mua và consent nằm trong cơ sở dữ liệu của cửa hàng, không dùng chung với cửa hàng khác |
| Sản phẩm | Catalog, giá, tồn kho và khuyến mãi do chủ cửa hàng quyết định |
| Trải nghiệm | Giao diện, nội dung và luồng mua hàng của riêng cửa hàng; thêm nghiệp vụ bằng plugin, không sửa Core |

"Nền tảng" ở đây là bộ mã nguồn để dựng cửa hàng, không phải một hệ thống chung cho nhiều chủ cùng thuê hay cùng bán. Hai công ty thì dùng **hai bản cài đặt**.

**Công ty** là Owner của bản cài đặt. **Thương hiệu (brand)** chỉ là nhãn hàng trong catalog (`products.brand_id`), không phải chủ sở hữu; một cửa hàng có thể bán một hoặc nhiều nhãn.

Bên trong một cửa hàng:

> **Một cửa hàng — một website — một giao diện — một hoặc nhiều nhãn hàng trong cùng catalog — một hồ sơ cho mỗi khách — một bức tranh tồn kho.**

VaniShop là **Commerce Kernel** của Owner, chạy **một cửa hàng** ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)). Brand là **nhóm sản phẩm** trong catalog: khách duyệt theo danh mục hoặc theo brand, cho sản phẩm của nhiều brand vào cùng một giỏ, thanh toán một lần.

| Nhu cầu | Cách đáp ứng |
|---|---|
| Một website, nhiều thương hiệu | Brand là thực thể Catalog: trang brand, bộ lọc, khuyến mãi theo brand ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)) |
| Fashion commerce | Core: Product → 1–3 trục tuỳ chọn (Màu, Size…) → SKU ([catalog-pricing](../03-domains/catalog-pricing.md)) |
| Native storefront và headless/API-first | Core: Storefront Application + API dùng chung catalog/giá/tồn ([storefront](../14-storefront/storefront.md)) |
| ERP và tích hợp ngoài | Core: Integration platform; connector là plugin. Kết nối ERP đang đóng băng, chỉ mở lại khi Owner quyết định |
| Nghiệp vụ riêng | Plugin qua Extension Points |

> **Core cung cấp commerce primitives và business invariants. Capability đặc thù nghiệp vụ được xây ngoài Core qua Extension Points.** Mục tiêu cuối cùng: một Commerce Kernel ổn định, extension point rõ ràng, plugin phát triển độc lập, nâng cấp an toàn, không fork Core.

**Core nhỏ, extension point có chủ đích, plugin độc lập và hiệu năng được đo bằng test** ([G10](#3-mục-tiêu-goals)):

- **Core nhỏ** — Core chỉ giữ commerce primitives và bất biến nghiệp vụ; tính năng tuỳ chọn là plugin, Core không biết plugin nào.
- **Extension point có chủ đích** — chỉ thêm khi có plugin thật cần, theo đề xuất được Owner duyệt ([plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core)); mỗi điểm mở rộng là hợp đồng có snapshot, đổi phải cập nhật snapshot có chủ ý và ghi [CHANGELOG](../04-extension/CHANGELOG-extension.md).
- **Plugin độc lập** — plugin chỉ dùng API `#[PluginApi]`, có version riêng, bật/tắt và nâng cấp không cần sửa Core hay plugin khác.
- **Hiệu năng được đo bằng test** — số truy vấn của trang/API nóng được khoá bằng test, không tăng theo số sản phẩm/SKU/dòng; mỗi lần tối ưu có số đo trước/sau và test đỏ trên code cũ.

### Hướng tới nhiều nước, Core không theo luật nước nào

> **VaniShop hướng tới bán ở nhiều nước. Core trung lập với thị trường; thuế, địa giới, số điện thoại, thanh toán, giao hàng và yêu cầu pháp lý của từng nước nằm ở plugin.** (Owner, 2026-12-26 — [ADR-062](../19-adr/ADR-062-market-neutral-core.md))

- Việt Nam là thị trường đầu tiên và là bộ plugin đầu tiên, không phải mặc định viết trong Core.
- Mở thêm một nước là bật thị trường, thêm plugin và cấu hình; không sửa Core.
- Vẫn là một cửa hàng D2C của Owner bán ra nhiều nước, không phải nền tảng cho nhiều người bán ([§4](#4-không-nằm-trong-phạm-vi-non-goals)).

Với Owner, điều đó có nghĩa là:

- **Một website** trên một domain, **một giao diện** (theme `vani-base`), một bộ cấu hình, một pháp nhân đứng tên bán hàng.
- Thương hiệu có **trang riêng trong website** (`/thuong-hieu/{slug}`), logo, mô tả, bộ lọc; giá, khuyến mãi, tồn dùng chung cơ chế của cửa hàng.
- **Một tài khoản khách hàng**, loyalty chung, báo cáo hợp nhất (lọc được theo brand).
- Tồn kho **đa điểm** (kho tổng, cửa hàng) khi bật `vani.warehouse`; đồng bộ với ERP/ODO chỉ làm khi mở lại kết nối ERP.
- **Omnichannel là hướng sau này, chưa có**: nhận tại cửa hàng, giao từ cửa hàng, nối POS. Chỉ làm khi có cửa hàng thật cần dùng; Core còn thiếu điểm mở rộng `FulfillmentMethod` ([extension-point-catalog §7](../04-extension/extension-point-catalog.md)).

### D2C tối giản cho khách đặt, website trước

> **Bán thẳng cho người tiêu dùng (D2C), khách đặt hàng theo cách tối giản nhất. Hiện tại ưu tiên website; chưa ưu tiên làm mobile app.** (Owner, 2026-12-26)

- **Đặt hàng tối giản:** khách đặt được mà không phải tạo tài khoản, chỉ nhập thông tin cần để giao hàng và thu tiền. Thêm một bước, một ô nhập hay một lựa chọn vào luồng đặt hàng thì phải nêu được lý do; nếu không bắt buộc thì để tuỳ chọn hoặc mặc định tắt.
- **Website trước:** đầu tư vào website chạy tốt trên trình duyệt điện thoại (tốc độ, giỏ hàng, thanh toán). Tính năng cho khách làm trên website trước.
- **Chưa ưu tiên mobile app:** không lập kế hoạch app iOS/Android ở giai đoạn này. Storefront API vẫn giữ vì website đang dùng chung, nên làm app sau này không phải viết lại phần bán hàng.

## 2.1 Định hướng giai đoạn: bắt đầu từ SME, mở rộng khi doanh nghiệp lớn lên

> **VaniShop bắt đầu từ mô hình SME. Ưu tiên số một là vận hành tối ưu, dễ thao tác. Các điểm mở rộng cần thiết được giữ sẵn để bật khi doanh nghiệp phát triển — không xây trước giao diện hay quy trình của doanh nghiệp lớn.** (Owner, 2026-11-06)

Cửa hàng bán lẻ trực tiếp cho người tiêu dùng (D2C/B2C — bán cho doanh nghiệp nằm ngoài phạm vi, [ADR-033](../19-adr/ADR-033-out-of-scope.md)). Cửa hàng mục tiêu hiện tại là một shop thời trang SME: vài nhân viên kiêm nhiều việc (CSKH, đóng gói, đẩy đơn lên hãng vận chuyển), một kho, COD là chính, khách nhắn tin thì nhân viên gửi link sản phẩm để khách tự đặt, giao qua nhiều hãng nhập tay.

**Ba nguyên tắc:**

1. **Mặc định đơn giản cho SME.** Cài xong là chạy được với cấu hình mặc định. Tính năng của doanh nghiệp lớn không hiện ra khi chưa bật — vd. nhiều kho, chuyển kho, đối soát nguồn ngoài nằm trong plugin `vani.warehouse` ([ADR-042](../19-adr/ADR-042-inventory-warehouse-plugins.md)); Admin Core chỉ có "Kho chính". **Menu Admin không ẩn mục Core theo quy mô cửa hàng** (Owner 2026-12-16): menu theo cấu trúc ecommerce chuẩn (Đơn hàng, Giao hàng, Đổi trả, Thanh toán, Sản phẩm, Kho, Khách hàng, Marketing…), chỉ ẩn theo quyền hoặc khi plugin chưa bật; đơn giản nằm ở luồng thao tác hằng ngày (nguyên tắc 2), không ở việc giấu mục menu.
2. **Vận hành trước tiên.** Màn hình Admin thiết kế theo công việc hằng ngày của nhân viên, không theo cấu trúc dữ liệu: hàng đợi việc có số đếm, thao tác ngay tại chỗ, thao tác hàng loạt, nút "bước tiếp theo", nhãn tiếng Việt thay cho mã kỹ thuật. Một việc lặp lại mỗi ngày phải làm được trên ít trang, ít bước nhất có thể.
3. **Giữ điểm mở rộng, không làm trước.** Chỉ giữ những điểm mở rộng mà doanh nghiệp sẽ cần khi lớn lên (contract, slot, plugin, schema chừa chỗ). Khi phải chọn giữa "đủ cho SME, dễ dùng" và "đầy đủ cho doanh nghiệp lớn": chọn dễ dùng, để sẵn điểm mở rộng, ghi phần còn thiếu vào backlog ([§6b](../20-roadmap/reference-parity-refactor.md)).

| Mảng | Giai đoạn SME (hiện tại) | Khi doanh nghiệp lớn lên — mở bằng |
|---|---|---|
| Kho | Một "Kho chính", sửa tồn trên lưới, nhập CSV | Plugin `vani.warehouse`: nhiều kho, chuyển kho, đối soát; ERP qua Integration API |
| Đơn hàng | Khách tự đặt trên website; khách nhắn tin hoặc gọi điện thì nhân viên gửi link sản phẩm, không tạo đơn hộ ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 6). Nhân viên xử lý đơn trên Admin theo hàng đợi việc | Integration API v1 (đồng bộ đơn, ERP/ODO) |
| Xác nhận đơn COD | Nhân viên gọi/nhắn xác nhận ([§2.2](#22-vận-hành-tại-việt-nam-có-người-ở-mỗi-chốt)); đơn đã trả online tự xác nhận | Bật `vani.cod` tự xác nhận (khách quen / mọi đơn), hoặc plugin nghe `OrderPlaced` gọi lệnh xác nhận |
| Giao hàng | Nhân viên lọc đơn chờ đóng gói, in phiếu, đóng gói, đẩy lên nhiều hãng (bấm hàng loạt hoặc nhập mã/nhập file); web ghi mã vận đơn và trạng thái | Plugin hãng (`ShippingCarrier`), webhook trạng thái; đặt Admin → Cài đặt → Kho & giao hàng → "Đẩy vận đơn lên hãng" = `on_create` (`core.fulfillment.booking`) hoặc plugin đặt theo đợt |
| Đổi trả | Khách gửi yêu cầu hoặc CSKH tạo hộ; CSKH duyệt, nhận hàng, hoàn tiền | `ReturnPolicy` của plugin tự duyệt ca đủ điều kiện (`autoApprove`) |
| Ngôn ngữ, tiền tệ | Tiếng Việt, VND | Bật ngôn ngữ và thêm thị trường ở Admin ([§4](#4-không-nằm-trong-phạm-vi-non-goals)) |
| Báo cáo | Báo cáo cơ bản trong Admin | Plugin báo cáo, dữ liệu sang ERP |

### Giai đoạn hiện tại: tập trung Core

> **Tập trung hoàn thiện Core.** (Owner, 2026-12-30)

- **Core đứng một mình được:** cài, tạo dữ liệu demo, build và chạy test khi không có `custom/plugin` (thử 2026-12-30). Core gồm `modules/`, theme `vani-base` và sáu plugin hệ thống ở `custom/plugin-base`.
- **Plugin tuỳ chọn tạm dừng phát triển thêm**; repo `vanishop-plugins` giữ nguyên. Core đổi hợp đồng thì ghi CHANGELOG, plugin cập nhật sau (R38).
- **Không kéo plugin vào Core** để bù phần thiếu: Core vẫn trung lập thị trường ([ADR-062](../19-adr/ADR-062-market-neutral-core.md)). Mục tiêu G5 và G7 cho Việt Nam chỉ đạt khi cài kèm `vanishop-plugins`.
- **Chọn việc theo cửa hàng cần gì** (Owner, 2026-12-31): chỉ mở việc khi thiếu nó thì cửa hàng không vận hành được, sai tiền, sai hàng hoặc sai luật; không đưa vào chỉ vì hệ khác có ([§6b](../20-roadmap/reference-parity-refactor.md#6b-việc-cửa-hàng-còn-cần-và-việc-không-làm)).
- Thứ tự việc: [roadmap — việc kế tiếp](../20-roadmap/roadmap.md#việc-kế-tiếp).

## 2.2 Vận hành tại Việt Nam: có người ở mỗi chốt

> **Quy trình tự động ở Việt Nam chưa hoàn thiện: COD là chính, khách đặt rồi bỏ, địa chỉ ghi tắt, hãng vận chuyển lấy hàng theo đợt, đổi trả thoả thuận qua tin nhắn. VaniShop thiết kế cho cửa hàng vận hành bằng người: hệ thống giữ đúng tồn, tiền, trạng thái và gom việc thành hàng đợi; con người quyết định ở ba chốt.** (Owner, 2026-11-15 — [ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md))

```mermaid
flowchart LR
    A[Khách đặt hàng<br/>giữ hàng ngay] --> B{{"① Nhân viên vận hành<br/>gọi/nhắn xác nhận đơn COD"}}
    A -- "đã trả online /<br/>NV xác nhận chuyển khoản" --> C
    B --> C[Chờ đóng gói<br/>vận đơn nháp, có COD]
    C --> D{{"② Nhân viên kho lọc đơn, in phiếu,<br/>đóng gói, đẩy lên hãng"}}
    D --> E[Hãng lấy hàng<br/>trừ tồn] --> F[Giao thành công<br/>ghi nhận COD] --> G[Hoàn tất<br/>sau hạn đổi trả]
    F -. khách muốn đổi/trả .-> H{{"③ CSKH duyệt, nhận hàng,<br/>kiểm tra, hoàn tiền/đổi"}}
```

| Chốt | Người làm | Việc của hệ thống | Mặc định không làm (bật được — quy tắc 4) |
|---|---|---|---|
| ① Xác nhận đơn COD | Nhân viên vận hành (thường kiêm CSKH) | Hàng đợi "Cần xác nhận" có số đếm; lịch sử giao/hoàn theo SĐT; sửa địa chỉ, huỷ dòng ngay trên trang đơn; xác nhận hàng loạt | Tự xác nhận đơn COD, kể cả khách quen |
| ② Đóng gói, đẩy lên hãng | Nhân viên kho | Hàng đợi "Chờ đóng gói" lọc theo hãng/kho/ngày; in phiếu giao có mã vạch; đẩy hàng loạt lên hãng API hoặc xuất/nhập file cho hãng nhập tay; bàn giao cho shipper hàng loạt | Đặt vận đơn ở hãng khi nhân viên chưa bấm |
| ③ Đổi trả | CSKH | Nhận yêu cầu từ web hoặc CSKH tạo hộ; kiểm số lượng ≤ đã giao, hạn đổi trả; tính tiền hoàn; nhập lại kho hàng bán được; hàng đợi "Đổi/trả chờ duyệt", "Hoàn tiền chờ chuyển trả" | Tự duyệt yêu cầu; tự chuyển tiền cho khách khi cổng không hỗ trợ |

**Quy tắc thiết kế rút ra:**

1. **Tự động hoá phần ghi chép; quyết định mặc định là người.** Giữ hàng, trừ tồn, tính tiền hoàn, ghi COD, cập nhật trạng thái từ hãng — luôn tự động và có bất biến. Xác nhận đơn COD, đặt vận đơn, duyệt đổi trả — mặc định người bấm, bật tự động được (quy tắc 4).
2. **Mỗi chốt là một hàng đợi, làm được hàng loạt.** Nhân viên mở Tổng quan → bấm ô có số đếm → danh sách đã lọc → chọn nhiều → một thao tác. Không phải mở từng đơn cho việc lặp lại.
3. **Sửa được tại chốt.** Ở chốt ① sửa được địa chỉ, số điện thoại, huỷ dòng, thêm hàng, đổi size hoặc đổi mẫu trước khi xác nhận; ở chốt ② huỷ hoặc tạo lại vận đơn; ở chốt ③ hoàn ít hơn (trừ phí), đổi hàng thay hoàn tiền. Không bắt nhân viên huỷ đơn rồi tạo lại.
4. **Mặc định có người, tự động là điểm mở rộng.** Luồng tự động đã chuẩn (tự xác nhận COD, tự đặt vận đơn, tự duyệt đổi trả) **không gỡ**: giữ trong Core, tắt mặc định, bật bằng cấu hình hoặc plugin khi shop lớn lên. Mọi tự động hoá — của Core hay plugin — chỉ gọi **đúng lệnh của nhân viên** (cùng kiểm tra, khoá, bất biến, lịch sử với nguồn `system`), không có đường tắt ghi thẳng trạng thái. Điểm mở rộng của từng chốt: [ADR-046 §4](../19-adr/ADR-046-staffed-operations-vietnam.md#decision).
5. **Một đơn — một vận đơn — một kho** là mặc định; tách kiện, nhiều kho là `vani.warehouse` ([ADR-042](../19-adr/ADR-042-inventory-warehouse-plugins.md), [ADR-043](../19-adr/ADR-043-fulfillment-stays-in-core.md)).
6. **Nhãn và lý do bằng tiếng Việt của nghề:** "Cần xác nhận", "Chờ đóng gói", "Đã đẩy lên hãng", "Bom hàng", "Hoàn về"; mọi thao tác đổi trạng thái ngoài trình tự bắt buộc lý do.

Trạng thái thực thi: **Implemented** (Core 0.4.53–0.4.54) — đợt V1–V4 ([ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md)); G9 kiểm bằng `tests/Feature/Operations/StaffedCheckpointsTest`.

## 3. Mục tiêu (Goals)

| # | Mục tiêu | Đo lường |
|---|---|---|
| G1 | Một cửa hàng nhiều thương hiệu | Thêm brand mới = tạo brand trong Catalog + gán sản phẩm, không cần deploy, trong ngày |
| G2 | Single customer view | 100% đơn web gắn với 1 hồ sơ khách hàng hợp nhất |
| G3 | Tồn kho chính xác | Chênh lệch tồn web so với kiểm kê thực tế < 0,5%; oversell < 0,1% đơn |
| G4 | Tích hợp tự động qua module Integration (**đóng băng**) | Chỉ đo khi Owner mở lại kết nối ERP: ≥ 99% message tới hệ thống ngoài (ERP, ODO khi có) không cần can thiệp tay; độ trễ P95 < 60 giây |
| G5 | Core trung lập, thị trường là plugin ([ADR-062](../19-adr/ADR-062-market-neutral-core.md)) | Core và theme không có tên luật hay cơ quan của nước nào (`MarketNeutralTest`); thêm một nước không sửa Core. Bộ plugin Việt Nam: COD, chuyển khoản bằng mã QR, hoá đơn điện tử, địa chỉ 2 cấp mới; ví điện tử (MoMo, ZaloPay) chưa có, nằm trong [danh mục plugin](../05-plugin/plugin-catalog.md) |
| G6 | Hiệu năng | TTFB storefront P95 < 300 ms (cache nóng), LCP mobile < 2,5 s |
| G7 | Pháp lý theo từng nước | Mỗi nước đang bán có plugin tuân thủ; Việt Nam: `vani.compliance-vn`, `vani.einvoice`, `vani.tax-vn-vat` ([vietnam-localization](../03-domains/vietnam-localization.md)) |
| G8 | Vận hành dễ thao tác cho SME ([§2.1](#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)) | Một đơn COD thường đi từ "Cần xác nhận" tới "Đang giao" chỉ trên danh sách đơn + trang đơn, không mở trang khác; việc lặp lại hằng ngày (xác nhận, đẩy lên hãng, bàn giao) có thao tác hàng loạt; nhân viên mới tự xử lý đơn trong ngày đầu |
| G9 | Có người ở ba chốt ([§2.2](#22-vận-hành-tại-việt-nam-có-người-ở-mỗi-chốt)) | Với cấu hình mặc định: 100% đơn COD có nhân viên xác nhận trước khi tạo được mã vận đơn; 0 vận đơn đặt ở hãng mà nhân viên chưa bấm; 100% yêu cầu đổi trả có CSKH duyệt. Khi bật tự động: mọi bước tự động có lịch sử nguồn `system` + lý do. Mỗi chốt xử lý 50 đơn trong ≤ 5 thao tác (lọc → chọn tất cả → một nút) |
| G10 | Core nhỏ, extension point có chủ đích, plugin độc lập, hiệu năng đo bằng test ([§2](#2-tầm-nhìn)) | Core không biết plugin, plugin chỉ dùng `#[PluginApi]` (`ArchitectureTest`, `MicrokernelTest`); mọi extension point nằm trong snapshot, đổi mà chưa cập nhật snapshot thì test đỏ (`PluginApiSnapshotTest`, `PublicApiSnapshotTest`); tăng version Core, API và plugin chỉ bắt buộc từ giai đoạn `stable` ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)); trang/API nóng có test đếm truy vấn không tăng theo dữ liệu — 32 file test (2026-12-25, `grep -rln QueryLog modules custom tests --include='*Test.php' \| wc -l`). Hiện có 17 module Core (`config/modules.php`) và 39 plugin: 10 hệ thống, 29 tuỳ chọn ở repo `vanishop-plugins` (`ls custom/{plugin-base,plugin}/*/vanishop.json \| wc -l`) |

## 4. Không nằm trong phạm vi (Non-goals)

- Danh sách hạng mục **không phải mục tiêu của dự án** (không hoãn, không đóng băng): [ADR-033](../19-adr/ADR-033-out-of-scope.md). Không thiết kế, không plugin, không extension point chuẩn bị cho chúng.
- **Không** multi-tenant: không SaaS, không nhiều chủ hay nhiều cửa hàng trên một bản cài đặt. Một bản cài đặt = một cửa hàng = một Owner ([ADR-033 mục 10](../19-adr/ADR-033-out-of-scope.md#bổ-sung-2026-12-27--không-multi-vendor-không-multi-tenant-owner)).
- **Không** multi-vendor: không làm nền tảng TMĐT cho nhiều người bán, cũng không cho mọi quy mô: bán ở nhiều nước vẫn là một cửa hàng. Mặc định không chạy luồng khép kín không người, Core không xây chấm điểm gian lận/rủi ro hay quy trình kho nhiều bước (wave picking, đóng gói theo trạm). Ba chốt có người là thiết kế mặc định, không phải tạm thời; tự động hoá từng chốt là điểm mở rộng cho plugin ([§2.2](#22-vận-hành-tại-việt-nam-có-người-ở-mỗi-chốt)).
- **Không** thay thế ERP (kế toán, giá vốn, mua hàng, sản xuất) hay ODO (vận hành kho, pick–pack, điều phối vận chuyển).
- **Không** tự xây POS (POS hiện hữu tích hợp qua API; POS riêng là tuỳ chọn về sau).
- **Bán ra nước ngoài** từ chính cửa hàng này đã được đưa vào phạm vi, làm theo đợt: [ADR-061](../19-adr/ADR-061-cross-border-markets.md). Vẫn một cửa hàng, một pháp nhân, chung tồn kho.
- **Mặc định vẫn là tiếng Việt và VND** (Owner 2026-11-05). Thị trường nước ngoài, tiền tệ (USD) và tiếng Anh đã làm xong đợt 1–4 của ADR-061, bật ở Admin. Cơ chế đa ngôn ngữ (bật ở Admin, bản dịch, URL theo ngôn ngữ — [ADR-038](../19-adr/ADR-038-localized-storefront-urls.md)) và tiền tệ trong dữ liệu (`currency`, [ADR-011](../19-adr/ADR-011-money-representation.md)) có test; bật thêm không phải đổi schema.

## 5. Các bên liên quan (Stakeholders)

| Vai trò | Nhu cầu chính |
|---|---|
| Ban điều hành Owner | Báo cáo hợp nhất, lọc theo brand/danh mục/nguồn đơn/cửa hàng vật lý |
| Quản lý ngành hàng | Catalog, giá, khuyến mãi, nội dung; theo dõi hiệu quả từng brand |
| E-commerce / Merchandiser | Sắp xếp danh mục, bộ sưu tập, landing page, SEO |
| Nhân viên vận hành (chốt ①) | Gọi/nhắn xác nhận đơn COD, sửa địa chỉ, nhìn lịch sử bom hàng của SĐT, xác nhận hàng loạt |
| Nhân viên kho (chốt ②) | Lọc đơn chờ đóng gói, in phiếu, đóng gói, đẩy lên hãng, bàn giao shipper theo đợt |
| CSKH (chốt ③) | Tra cứu đơn/khách, duyệt đổi trả, nhận và kiểm hàng trả, chuyển trả tiền |
| Vận hành kho / ODO | Nhận đơn chuẩn hoá, trả trạng thái giao nhận (vai trò ODO tạm hoãn — [ADR-007](../19-adr/ADR-007-erp-integration.md)) |
| Kế toán / ERP | Đối soát thanh toán, COD, hoá đơn điện tử, doanh thu (theo brand khi cần) |
| Cửa hàng vật lý (hướng sau này) | Nhận đơn BOPIS, ship-from-store, đổi trả hàng mua online |
| Khách hàng cuối | Đặt nhanh, ít bước trên website bằng điện thoại, thanh toán quen thuộc, theo dõi đơn, đổi trả dễ |
| Đội IT | Hệ thống dễ bảo trì, test được, mở rộng được |

## 6. Phạm vi chức năng tổng quát

```mermaid
mindmap
  root((VaniShop))
    Cửa hàng
      Pháp nhân vận hành
      Một website
      Một giao diện
    Catalog
      Brand
      Product / Variant
      Tuỳ chọn màu-size
      Danh mục & Bộ sưu tập
      Bảng giá
    Tồn kho
      Kho / Cửa hàng
      Giữ hàng
      Có thể bán ATS
    Bán hàng
      Giỏ hàng
      Checkout
      Đơn hàng
      Thanh toán VN
      Giao hàng VN
      Đổi trả
    Khách hàng
      Tài khoản chung
      Loyalty
      Khuyến mãi
    Tích hợp
      ODO
      ERP
      Hãng vận chuyển
      Cổng thanh toán
      Hoá đơn điện tử
    Nền tảng
      Hook & Plugin
      Phân quyền
      Audit
      CMS
```

## 7. Nguyên tắc định hướng

1. **SME trước, vận hành trước** ([§2.1](#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)): mặc định đơn giản cho cửa hàng nhỏ, Admin theo công việc hằng ngày, điểm mở rộng giữ sẵn cho lúc doanh nghiệp lớn — không làm trước.
2. **Có người ở mỗi chốt** ([§2.2](#22-vận-hành-tại-việt-nam-có-người-ở-mỗi-chốt)): hệ thống tự động phần ghi chép (tồn, tiền, trạng thái), con người quyết định xác nhận đơn COD, đẩy đơn lên hãng, duyệt đổi trả — mặc định; tự động hoá từng chốt bật được bằng cấu hình/plugin, đi qua cùng lệnh của nhân viên.
3. **Clean-room tuyệt đối**: không copy mã, schema, asset, file ngôn ngữ từ BeikeShop. Chỉ học ý tưởng ở mức khái niệm.
4. **Một cửa hàng, một chủ sở hữu, không phân mảnh**: dữ liệu nghiệp vụ ở cấp cửa hàng; brand là thuộc tính catalog để duyệt/lọc/báo cáo, không phải ranh giới dữ liệu ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)).
5. **Authority dữ liệu rõ ràng** cho từng loại dữ liệu, xem ma trận trong [erp-integration](../11-integration/erp-integration.md).
6. **Tích hợp bất đồng bộ, idempotent**: không để lỗi ERP/ODO làm hỏng checkout.
7. **Core tối giản, nghiệp vụ bằng plugin** ([commerce-kernel](../02-architecture/commerce-kernel.md)): Core chỉ gồm primitives, invariants và extension points.
8. **Modular monolith**: ranh giới module rõ ràng trong một ứng dụng, không tách service chạy riêng ([ADR-033](../19-adr/ADR-033-out-of-scope.md)).
9. **Website trước, thiết kế cho màn hình điện thoại, Việt Nam-first**: chưa ưu tiên mobile app ([§2](#d2c-tối-giản-cho-khách-đặt-website-trước)); VNĐ, tiếng Việt có dấu, COD, địa chỉ mới.
10. **Test là một phần của tính năng**: không merge nếu thiếu test cho nghiệp vụ lõi.
11. **Tài liệu phản ánh implementation**: trạng thái thật nằm ở [status](status.md). Các quy tắc bắt buộc nằm ở [architecture-rules](../01-principles/architecture-rules.md).
