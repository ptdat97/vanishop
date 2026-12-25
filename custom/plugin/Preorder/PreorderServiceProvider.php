<?php

declare(strict_types=1);

namespace Plugin\Preorder;

use DateTimeImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\Data\VariantData;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Extension\PluginServiceProvider;
use Modules\Fulfillment\Contracts\Data\ShipmentData;
use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Inventory\Contracts\BackorderPolicy;
use Modules\Inventory\Contracts\Backorders;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Inventory\Events\StockAdjusted;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\SpreadsheetRows;
use Modules\Shared\Support\StoreClock;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\Preorder\Application\ReceivedStock;
use Plugin\Preorder\Console\ReplayReceivedStockCommand;
use Plugin\Preorder\Infrastructure\IncomingBackorderPolicy;
use Plugin\Preorder\Infrastructure\PreorderProductEnricher;

/**
 * Đặt trước hàng đang về (ADR-047, EP v3 X7 — tham chiếu cho `BackorderPolicy` và `IncomingStock`): nhân viên nhập hàng
 * đang về từ file ở trang Tồn kho → SKU hết hàng mở bán đặt trước tối đa theo số đang về; nhập kho thì trừ dần số đang về.
 * Đơn còn chờ hàng không được đẩy lên hãng (chốt có người, ADR-046).
 */
final class PreorderServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.preorder';

    private const string STOCK_FILTER = 'preorder';

    private const string OVERDUE = 'overdue';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-preorder');
        $this->settings([
            ['key' => 'share_percent', 'label' => 'vani-preorder::texts.preorder_service_provider.open_pre_orders_what_incoming', 'type' => 'int', 'default' => 100, 'rules' => ['min:0', 'max:100'],
                'help' => 'vani-preorder::texts.preorder_service_provider.text_50_40_units_incoming_20'],
            ['key' => 'block_push', 'label' => 'vani-preorder::texts.preorder_service_provider.do_not_hand_orders_still', 'type' => 'bool', 'default' => true],
        ]);
        $this->contribute(BackorderPolicy::TAG, IncomingBackorderPolicy::class);

        // Nhập kho (+) → trừ dần số đang về để hạn mức không cộng trùng với hàng đã về.
        $this->onEvent(StockAdjusted::class, function (StockAdjusted $event): void {
            $this->app->make(ReceivedStock::class)->received($event->movementId, $event->variantId, $event->onHandDelta, $event->type);
        });
        if ($this->app->runningInConsole()) {
            $this->commands([ReplayReceivedStockCommand::class]);
        }
        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:preorder:replay')->hourly()->withoutOverlapping()->onOneServer();
        });
        $this->operationTasks([
            new OperationTask('preorder.replay', 'vani:preorder:replay', 'vani-preorder::texts.operations.replay.label', 'vani-preorder::texts.operations.replay.description', OperationTask::INVENTORY),
        ]);

        $this->extendStockScreen();
        $this->guardFulfillment();

        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-preorder');
        $this->contribute(StorefrontEnricher::TAG, PreorderProductEnricher::class);
        $this->onSlot('vani.storefront.pdp.add_to_cart_fields', function (array $product): ?SlotView {
            $dates = (array) ($product['extensions'][self::ID]['variants'] ?? []);

            return $dates === [] ? null : new SlotView('vani-preorder::pdp-preorder', ['dates' => array_map(fn (?string $date): ?string => self::shortDate($date), $dates), 'scriptSrc' => $this->asset('preorder.js')]);
        });
    }

    /**
     * Trang Tồn kho (EP v3 X1): cột "Đang về", bộ lọc "Đặt trước" + công cụ nhập hàng đang về từ file.
     */
    private function extendStockScreen(): void
    {
        $this->adminColumn('stock', 'incoming', 'vani-preorder::texts.preorder_service_provider.incoming', resolve: function (array $variantIds): array {
            $status = $this->app->make(Backorders::class)->status($variantIds);
            $rows = [];
            foreach ($this->app->make(IncomingStock::class)->forVariants($variantIds) as $variantId => $incoming) {
                $rows[$variantId] = $incoming->quantity.($incoming->expectedOn === null ? '' : __('vani-preorder::texts.preorder_service_provider.arriving').self::shortDate($incoming->expectedOn))
                    .(($status[$variantId]['waiting'] ?? 0) > 0 ? __('vani-preorder::texts.preorder_service_provider.awaiting_stock').$status[$variantId]['waiting'] : '');
            }

            return $rows;
        });
        $this->adminFilter('stock', self::STOCK_FILTER, 'vani-preorder::texts.preorder_service_provider.pre_order',
            [self::OVERDUE => 'vani-preorder::texts.preorder_service_provider.past_expected_date'],
            fn (string $value): array => $value === self::OVERDUE ? $this->overdueVariants() : []);
        $this->adminTool('stock', 'import_incoming', 'vani-preorder::texts.preorder_service_provider.import_incoming_stock', 'inventory.adjust',
            handle: function (UploadedFile $file, array $fields): string {
                $rows = array_values(array_filter(SpreadsheetRows::fromUpload($file), fn (array $row): bool => trim((string) ($row[0] ?? '')) !== ''));
                $variants = $this->app->make(VariantDirectory::class)->findBySkus(array_map(fn (array $row): string => trim((string) $row[0]), $rows));
                $incoming = $this->app->make(IncomingStock::class);
                $this->app->make(ReceivedStock::class)->settled(array_values(array_map(fn (VariantData $variant): int => $variant->id, $variants)));
                $saved = 0;
                $unknown = [];
                foreach ($rows as $index => $row) {
                    $sku = trim((string) $row[0]);
                    $variant = $variants[$sku] ?? null;
                    if ($variant === null) {
                        // Dòng tiêu đề (vd. "SKU") không báo lỗi.
                        if ($index > 0) {
                            $unknown[] = $sku;
                        }

                        continue;
                    }
                    $date = self::parseDate(trim((string) ($row[2] ?? '')));
                    if ($date === false) {
                        throw ValidationException::withMessages(['file' => __('vani-preorder::texts.preorder_service_provider.arrival_date_sku_invalid_use', ['sku' => $sku])]);
                    }
                    $quantity = self::parseQuantity(trim((string) ($row[1] ?? '')));
                    if ($quantity === null) {
                        throw ValidationException::withMessages(['file' => __('vani-preorder::texts.preorder_service_provider.quantity_sku_invalid', ['sku' => $sku])]);
                    }
                    $incoming->set($variant->id, $quantity, $date, 'staff');
                    $saved++;
                }
                if ($saved === 0) {
                    throw ValidationException::withMessages(['file' => __('vani-preorder::texts.preorder_service_provider.file_has_no_matching_sku')]);
                }

                return __('vani-preorder::texts.preorder_service_provider.updated_incoming_stock_saved_skus', ['saved' => $saved]).($unknown === [] ? '' : __('vani-preorder::texts.preorder_service_provider.not_found').implode(', ', array_slice($unknown, 0, 10)).(count($unknown) > 10 ? '…' : '').'.');
            },
            help: 'vani-preorder::texts.preorder_service_provider.csv_xlsx_file_column_1',
        );
    }

    /**
     * SKU còn đơn chờ hàng mà ngày dự kiến đã qua.
     *
     * @return list<int>
     */
    private function overdueVariants(): array
    {
        $due = $this->app->make(IncomingStock::class)->dueBy(now(StoreClock::timezone())->subDay()->toDateString());

        return $due === [] ? [] : array_keys(array_filter($this->app->make(Backorders::class)->status(array_keys($due)), fn (array $row): bool => $row['waiting'] > 0));
    }

    /**
     * Chốt đẩy hãng (hook vani.fulfillment.before_push) và thẻ "Đặt trước" trên trang đơn.
     */
    private function guardFulfillment(): void
    {
        $waiting = function (?string $reservationKey): array {
            $quantities = $reservationKey === null || $reservationKey === '' ? [] : $this->app->make(Backorders::class)->waitingFor($reservationKey);
            if ($quantities === []) {
                return [];
            }
            $variants = $this->app->make(VariantDirectory::class)->find(array_keys($quantities));
            $status = $this->app->make(Backorders::class)->status(array_keys($quantities));
            $rows = [];
            $today = now(StoreClock::timezone())->toDateString();
            foreach ($quantities as $variantId => $quantity) {
                $date = $status[$variantId]['expected_on'] ?? null;
                $value = match (true) {
                    $date === null => __('vani-preorder::texts.preorder_service_provider.awaiting_stock_2'),
                    $date < $today => __('vani-preorder::texts.preorder_service_provider.overdue_expected', ['date' => self::shortDate($date)]),
                    default => __('vani-preorder::texts.preorder_service_provider.expected').self::shortDate($date),
                };
                $rows[] = ['label' => ($variants[$variantId]->sku ?? "#{$variantId}")." × {$quantity}", 'value' => $value];
            }

            return $rows;
        };

        $this->onValidate('vani.fulfillment.before_push', function (ShipmentData $shipment): array {
            if (! (bool) $this->app->make(Settings::class)->get(self::ID, 'block_push', true)) {
                return [];
            }
            $order = $this->app->make(OrderReader::class)->findByNumber($shipment->orderNumber);
            $short = $order === null ? [] : $this->shortInShipment($order->id, (string) $order->reservationKey, $shipment->publicId);

            return $short === [] ? [] : [__('vani-preorder::texts.preorder_service_provider.shipment_has_items_awaiting_stock').implode(', ', $short).__('vani-preorder::texts.preorder_service_provider.receive_stock_when_arrives_then')];
        });
        // Nhắc CSKH (L37): SKU đặt trước còn đơn chờ mà đã quá ngày dự kiến có hàng → cập nhật ngày hàng về hoặc báo khách.
        $this->onSlot('vani.admin.dashboard.tasks', fn (): array => Gate::allows('inventory.view') ? [[
            'key' => 'preorder.overdue', 'label' => __('vani-preorder::texts.preorder_service_provider.pre_orders_past_their_expected'), 'count' => count($this->overdueVariants()),
            'url' => route('admin.inventory.stock.index', ['ext' => [self::ID.':'.self::STOCK_FILTER => self::OVERDUE]]), 'tone' => 'warning', 'order' => 35,
        ]] : []);
        $this->onSlot('vani.admin.order.sidebar', function (OrderDetail $order) use ($waiting): ?array {
            $rows = $waiting($this->app->make(OrderReader::class)->find($order->id)?->reservationKey);

            return $rows === [] ? null : ['title' => __('vani-preorder::texts.preorder_service_provider.pre_order_awaiting_stock'), 'rows' => $rows];
        });
    }

    /**
     * Món của vận đơn `$shipmentPublicId` chưa có hàng: số có hàng của mỗi SKU (đặt − chờ) chia cho các vận đơn của đơn theo
     * thứ tự tạo (vận đơn trước nhận trước); vận đơn này thiếu thì chặn đẩy. Đơn đã "Giao trước phần có hàng" → kiện có
     * hàng đẩy được, kiện giao sau bị chặn tới khi hàng về.
     *
     * @return list<string> "SKU × số thiếu"
     */
    private function shortInShipment(int $orderId, string $reservationKey, string $shipmentPublicId): array
    {
        $waiting = $reservationKey === '' ? [] : $this->app->make(Backorders::class)->waitingFor($reservationKey);
        if ($waiting === []) {
            return [];
        }
        $shipments = array_values(array_filter($this->app->make(ShipmentReader::class)->forOrder($orderId), fn (ShipmentView $view): bool => $view->status !== 'cancelled'));
        usort($shipments, fn (ShipmentView $a, ShipmentView $b): int => $a->id <=> $b->id);
        // Hàng trong kho của từng vận đơn: set tính theo món (ADR-059) vì hàng chờ được ghi theo món.
        $orderLines = array_column($this->app->make(OrderReader::class)->lines($orderId), null, 'id');
        $stockOf = function (ShipmentView $view) use ($orderLines): array {
            $items = [];
            foreach ($view->lines as $line) {
                $orderLine = $orderLines[$line['order_line_id']] ?? null;
                foreach ($orderLine === null ? [$line['variant_id'] => $line['quantity']] : $orderLine->stockQuantities($line['quantity']) as $variantId => $quantity) {
                    $items[$variantId] = ($items[$variantId] ?? 0) + $quantity;
                }
            }

            return $items;
        };
        $ordered = [];
        foreach ($shipments as $view) {
            foreach ($stockOf($view) as $variantId => $quantity) {
                $ordered[$variantId] = ($ordered[$variantId] ?? 0) + $quantity;
            }
        }
        $available = [];
        foreach ($ordered as $variantId => $quantity) {
            $available[$variantId] = max(0, $quantity - ($waiting[$variantId] ?? 0));
        }
        $variants = $this->app->make(VariantDirectory::class)->find(array_keys($waiting));
        foreach ($shipments as $view) {
            $short = [];
            foreach ($stockOf($view) as $variantId => $quantity) {
                $given = min($quantity, $available[$variantId] ?? 0);
                $available[$variantId] = ($available[$variantId] ?? 0) - $given;
                if ($quantity > $given) {
                    $short[] = ($variants[$variantId]->sku ?? "#{$variantId}").' × '.($quantity - $given);
                }
            }
            if ($view->publicId === $shipmentPublicId) {
                return $short;
            }
        }

        return [];
    }

    private static function shortDate(?string $date): ?string
    {
        if ($date === null) {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed === false ? $date : $parsed->format('d/m');
    }

    /**
     * Số lượng theo cách viết của bảng tính VN: "1.200", "1,200" → 1200; "40.00" → 40; trống → 0 (xoá hàng đang về);
     * số âm hoặc chữ → null.
     */
    private static function parseQuantity(string $value): ?int
    {
        if ($value === '') {
            return 0;
        }
        $digits = str_replace(['.', ',', ' '], '', (string) preg_replace('/[.,]\d{1,2}$/', '', $value));

        return preg_match('/^\d+$/', $digits) === 1 ? (int) $digits : null;
    }

    /**
     * dd/mm/yyyy hoặc yyyy-mm-dd → Y-m-d; trống → null; sai → false.
     */
    private static function parseDate(string $value): string|false|null
    {
        if ($value === '') {
            return null;
        }
        foreach (['!d/m/Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false && $date->format(substr($format, 1)) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return false;
    }
}
