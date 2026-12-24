<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts;

use DateTimeImmutable;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Modules\Ordering\Contracts\Data\SalesDimension;
use Modules\Ordering\Contracts\Data\SalesTotals;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract (đọc, ADR-030 §4.G): số liệu bán hàng tổng hợp cho báo cáo/dashboard (plugin `vani.reports`).
 * Doanh thu = `total_amount` của đơn **không bị huỷ**, tính theo `placed_at`; khoảng thời gian là [from, to).
 * Đơn thay thế khi đổi hàng (`source = exchange`) không phải một lần mua mới: `totals`, `daily`, `summarize`, `breakdown` không
 * đếm nó vào số đơn, số khách, giảm giá; tiền khách bù chênh vẫn là doanh thu. Riêng `breakdown` theo nguồn đơn giữ số đơn đổi.
 * Tiền chỉ cộng đơn dùng tiền tệ của cửa hàng; số đơn, số khách, số lượng đếm mọi đơn (ADR-061).
 * Ngày được nhóm theo `$timezone` của cửa hàng. Khoảng tối đa {@see self::MAX_DAYS} ngày.
 */
#[PluginApi]
interface OrderStatistics
{
    public const int MAX_DAYS = 366;

    public function totals(DateTimeImmutable $from, DateTimeImmutable $to): SalesTotals;

    /**
     * Mỗi ngày trong khoảng một phần tử (kể cả ngày không có đơn), `key` = Y-m-d theo `$timezone`.
     *
     * @return list<SalesBucket>
     */
    public function daily(DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array;

    /**
     * Một sản phẩm theo ngày (2026-12-18 — thẻ "Đã bán" trên trang sản phẩm Admin): như `topProducts` (đơn không huỷ, số
     * lượng sau huỷ một phần, không tính đơn thay thế khi đổi hàng); `ordersCount` = số đơn có sản phẩm, `revenue` =
     * `order_lines.total_amount`. Mỗi ngày một phần tử (kể cả ngày không bán), `key` = Y-m-d theo `$timezone`.
     *
     * @return list<SalesBucket>
     */
    public function productDaily(int $productId, DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array;

    /**
     * Đơn của một khách theo tháng (2026-12-18 — biểu đồ trên trang khách Admin): đơn không huỷ theo `placed_at`, doanh
     * thu = `total_amount`. Mỗi tháng một phần tử (kể cả tháng không mua), `key` = Y-m theo `$timezone`.
     *
     * @return list<SalesBucket>
     */
    public function customerMonthly(int $customerId, DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array;

    /**
     * Nhóm theo một chiều (phương thức thanh toán, kênh, sản phẩm, thương hiệu), doanh thu giảm dần.
     * Chiều theo dòng đơn (`Product`, `Brand`) dùng `order_lines.total_amount` và `quantity`.
     *
     * @return list<SalesBucket>
     */
    public function breakdown(SalesDimension $dimension, DateTimeImmutable $from, DateTimeImmutable $to, int $limit = 20): array;

    /**
     * Số lượng và doanh thu theo SKU, theo ngày (0.5.19 — báo cáo lợi nhuận gộp): đơn không huỷ theo `placed_at`, ngày theo
     * `$timezone`; số lượng sau huỷ một phần, doanh thu = `order_lines.total_amount` (đã trừ giảm giá phân bổ, chưa gồm phí
     * giao); hàng trả lại không trừ. `sku`/`product_name` là ảnh chụp lúc đặt (lấy dòng mới nhất). Sắp theo ngày rồi SKU.
     *
     * `costed_quantity` và `costed_revenue` chỉ đếm dòng đã chụp giá vốn; `cost_at_sale` là tổng giá vốn của các dòng đó.
     *
     * @return list<array{day: string, variant_id: int, sku: string, product_name: string, quantity: int, revenue: int, costed_quantity: int, costed_revenue: int, cost_at_sale: int}>
     */
    public function variantSales(DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array;

    /**
     * Lượng bán theo **hàng trong kho** (ADR-059 — báo cáo bán theo món, gợi ý nhập lại, hàng bán chậm): như `variantSales`
     * nhưng dòng set được tách ra từng món đã chụp lúc đặt, SKU set không có mặt. `quantity`/`revenue` là tổng; `set_quantity`/
     * `set_revenue` là phần bán trong set. Doanh thu dòng set chia theo giá niêm yết các món lúc đặt, tổng không đổi. Số lượng
     * giảm dần. `$productIds` (null = mọi sản phẩm) lọc theo sản phẩm của món.
     *
     * @param  list<int>|null  $productIds
     * @return list<array{variant_id: int, product_id: int|null, sku: string, product_name: string, quantity: int, set_quantity: int, revenue: int, set_revenue: int}>
     */
    public function stockUnitSales(DateTimeImmutable $from, DateTimeImmutable $to, ?array $productIds = null): array;

    /** @return list<array{code: string|null, label: string, count: int}> Tổng theo mốc huỷ trong [from, to). */
    public function cancellations(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Sản phẩm bán chạy theo **số lượng** trong khoảng (0.3.43): đơn không huỷ, số lượng dòng sau huỷ một phần (`quantity` đã trừ phần huỷ), không tính
     * đơn thay thế khi đổi hàng; hàng trả lại không trừ; dòng không có id product (đơn cũ) bị bỏ. Số lượng giảm dần, cùng số lượng thì id nhỏ trước. Tối đa 100.
     *
     * @return list<array{product_id: int, quantity: int}>
     */
    public function topProducts(DateTimeImmutable $from, DateTimeImmutable $to, int $limit = 20): array;

    /**
     * Số lượng đã bán **chắc chắn** theo product trong khoảng (0.3.85 — "đã bán N" công khai trên storefront): như
     * `topProducts` (không huỷ, sau huỷ một phần, không tính đơn thay thế) nhưng chỉ đơn đã thu tiền (`authorized`, `paid`,
     * `partially_refunded`, `cod_collected`) hoặc đã rời kho (`partially_shipped`, `shipped`, `delivered`). Đơn COD vừa đặt,
     * đơn online chưa trả, đơn hoàn tiền toàn bộ không tính — để con số không bơm được bằng đơn đặt rồi bỏ.
     *
     * @param  list<int>|null  $productIds  null = mọi product
     * @return array<int, int> product id => số lượng (> 0)
     */
    public function confirmedQuantitiesByProduct(DateTimeImmutable $from, DateTimeImmutable $to, ?array $productIds = null): array;

    /**
     * Số đơn hiện tại theo trạng thái đơn (`order_status`) — dùng cho "đơn cần xử lý".
     *
     * @return array<string, int>
     */
    public function countByStatus(): array;

    /**
     * Tổng hợp một tập đơn bất kỳ (0.3.36, vd. đơn dùng khuyến mãi của một campaign): doanh thu/giảm giá/phí giao của
     * đơn không huỷ, số đơn huỷ, số khách. Không giới hạn thời gian.
     *
     * @param  list<int>  $orderIds
     */
    public function summarize(array $orderIds): SalesTotals;

    /**
     * Đơn có ít nhất một dòng mua theo một trong các bảng giá (0.3.37, `order_lines.price_list_code`) — vd. đơn hưởng giá
     * sale của campaign.
     *
     * @param  list<string>  $priceListCodes
     * @return list<int>
     */
    public function orderIdsWithPriceLists(array $priceListCodes): array;

    /**
     * Đơn không huỷ đặt trong [from, to), theo id tăng dần, từng lô (0.5.95 — báo cáo theo kỳ bán của đơn gốc, reference-parity
     * L43). Trang sau: truyền id cuối của lô trước. `$cancelled` = true: chỉ đơn đã huỷ, vd. để tính phí hãng của đơn giao
     * thất bại rồi huỷ (L133).
     *
     * @return array<int, string> order id => ngày đặt (Y-m-d theo `$timezone`)
     */
    public function placedOrderDays(DateTimeImmutable $from, DateTimeImmutable $to, string $timezone, int $afterId = 0, int $limit = 1000, bool $cancelled = false): array;

    /**
     * Đơn thay thế khi đổi hàng, không huỷ, đặt trong [from, to) (L134): để báo cáo chỉ tính phần giá vốn chênh với món khách
     * trả lại. `cost_at_sale` = giá vốn cả dòng đã chụp, null = không có.
     *
     * @return array<int, array{parent_order_id: int, day: string, lines: list<array{variant_id: int, quantity: int, cost_at_sale: int|null}>}> order id => đơn; `day` = Y-m-d theo `$timezone`
     */
    public function exchangeOrders(DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array;

    /**
     * Giá vốn đơn vị đã chụp lúc đặt theo dòng đơn (0.5.95); null = dòng không có giá vốn.
     *
     * @param  list<int>  $orderLineIds
     * @return array<int, int|null> order line id => giá vốn đơn vị
     */
    public function unitCostsAtSale(array $orderLineIds): array;
}
