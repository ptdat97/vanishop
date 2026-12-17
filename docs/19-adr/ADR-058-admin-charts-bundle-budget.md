# ADR-058 — Biểu đồ Admin bằng ECharts và ngân sách JS của Admin

- Trạng thái: **Accepted** (2026-12-17) · Người quyết định: Owner · Bổ sung [ADR-039](ADR-039-admin-ui-reka.md)
- Yêu cầu của Owner: nâng cấp giao diện Admin cho trực quan hơn, được nới dung lượng asset ở Admin; duyệt `echarts` + `vue-echarts` và ngân sách bên dưới.
- Liên quan: R25 (dependency phải được duyệt), [ADR-030](ADR-030-extension-surface-v2.md) (`DashboardWidget`, `ReportProvider`), [extension-point-catalog](../04-extension/extension-point-catalog.md).

## Context

Trang Tổng quan và Báo cáo chỉ có ba kiểu hiển thị: một con số, cột tự vẽ bằng `div` (không trục, không chú giải, chỉ nhãn đầu/cuối) và bảng. Không so được với kỳ trước, không xem tỷ trọng hay phân bố theo thứ trong tuần, Tổng quan không chọn được khoảng thời gian (mỗi widget tự cố định "hôm nay", "30 ngày", "14 ngày"). Admin chưa có giới hạn dung lượng JS: số đo trước thay đổi (2026-12-17) — JS mọi trang phải tải 133,2 KB gzip, chunk lớn nhất Tiptap 119,7 KB, tổng JS 758,5 KB.

## Decision

1. **Dependency được duyệt (R25):** `echarts` 6 (Apache-2.0) và `vue-echarts` 8 (MIT). Chỉ nạp phần dùng: biểu đồ cột, đường, vòng, lưới nhiệt; trục, chú giải, tooltip, visualMap, zoom bằng chuột/chạm; renderer canvas.
2. **Chỉ `resources/js/admin/Components/Charts/` được import `echarts`/`vue-echarts`.** `AdminChart.vue` vẽ từ dữ liệu có kiểu; `Charts/index.ts` xuất bản nạp lười (`defineAsyncComponent`, khung chờ nhấp nháy), nên ECharts nằm trong chunk riêng chỉ tải ở trang có biểu đồ. Trang module/plugin dùng `InsightView` với dữ liệu `Series`/`Breakdown`/`Heatmap`, không viết option ECharts — đổi thư viện không làm vỡ plugin. Bộ dựng option thuần ở `Charts/options.ts` (`npm run test:admin`). Màu đọc từ token `resources/css/admin.css` lúc chạy. Kiểm tra: `tests/Architecture/AdminUiTest.php`.
3. **Ngân sách JS của Admin** (gzip, đo trên `public/build/manifest.json` sau `npm run build`; `tests/Architecture/AdminBundleBudgetTest.php`, chưa build thì bỏ qua):
   - JS mọi trang Admin phải tải (entry `resources/js/admin.ts` và import tĩnh): **≤ 200 KB**, không chứa ECharts.
   - Mỗi chunk chỉ tải ở trang cần (trang, Tiptap, ECharts…): **≤ 350 KB**.
   - Tổng JS của Admin chỉ đo và ghi lại, không chặn.
4. **Dữ liệu hiển thị mở rộng** (`Modules\Extension\Contracts\Data`, `#[PluginApi]`): `Metric` thêm `previous` (giá trị kỳ trước → Admin hiện ▲/▼ %) và `trend` (sparkline SVG, không cần ECharts); `Series` thêm `style` (`bar`/`line`/`area`) và `overlays` (`SeriesOverlay`, chuỗi phụ nét đứt — vd. kỳ trước); mới `Breakdown` (biểu đồ vòng) và `Heatmap` (lưới nhiệt hàng × cột). `ReportResult::$chart` nhận `Series|Breakdown|Heatmap`.
5. **Tổng quan theo kỳ:** `DashboardWidget::render(ReportPeriod $period)` nhận khoảng thời gian nhân viên chọn (`?preset=`, mặc định 7 ngày; khoảng sai → mặc định). `ReportPeriod::previous()` cho kỳ trước cùng số ngày. Bộ chọn kỳ `Insights/PeriodPicker.vue` dùng chung với trang báo cáo. Widget không theo thời gian (đơn chờ xử lý, cảnh báo đang mở) bỏ qua tham số.

## Số đo (2026-12-17, sau thay đổi)

| Phần | gzip |
|---|---|
| JS mọi trang Admin phải tải | 133,5 KB |
| Chunk ECharts (`AdminChart`) | 216 KB (Vite) |
| Trang Tổng quan, thêm (gồm `DateInput` của bộ chọn kỳ) | 34,9 KB |
| Tổng JS Admin | 844,6 KB |

## Alternatives

- **Chart.js + vue-chartjs**: nhẹ hơn (~70 KB gzip) nhưng không có lưới nhiệt, zoom và tooltip nhiều chuỗi phải thêm plugin; giao diện mặc định cần chỉnh nhiều. Loại.
- **ApexCharts**: đủ kiểu, nhưng bundle không tree-shake được (~130 KB gzip cho mọi kiểu), dựng DOM SVG chậm với chuỗi dài. Loại.
- **Tự vẽ SVG**: đủ cho sparkline (giữ lại cho ô KPI), không đáng công cho trục, tooltip, chú giải, zoom, lưới nhiệt. Loại cho biểu đồ lớn.
- **Nạp ECharts toàn bộ (`import * as echarts`)**: ~350 KB gzip, vượt ngân sách chunk. Loại.

## Consequences

- (+) Tổng quan và báo cáo có so sánh kỳ trước, xu hướng, tỷ trọng, phân bố theo thứ; một bộ chọn kỳ cho cả hai trang.
- (+) Plugin vẫn chỉ trả dữ liệu có kiểu; ranh giới thư viện được khoá bằng test như `reka-ui` và `vuedraggable`.
- (+) Ngân sách có test: thêm thư viện nặng vào JS chung hoặc chunk quá lớn làm test đỏ.
- (−) Trang có biểu đồ tải thêm ~216 KB gzip lần đầu (trình duyệt cache sau đó).
- (−) **Phá vỡ plugin:** `DashboardWidget::render()` thêm tham số `ReportPeriod` (dev, [ADR-055](ADR-055-laravel-first-simplification.md)).
