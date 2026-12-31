<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Catalog\Contracts\Data\SellableVariant;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;

/**
 * Dữ liệu mẫu cho xem trước mẫu tin, theo ngôn ngữ đang đặt của ứng dụng. Hàng lấy từ sản phẩm đang bán để thấy tên và ảnh
 * thật; người nhận, đơn và số tiền là bịa. Biến chỉ có ở một số đơn vẫn được điền để nhân viên thấy đủ các dòng.
 */
final class SampleVariables
{
    private const string ORDER = 'VN0000123';

    private const string RETURN = 'RT0000045';

    public function __construct(private readonly CatalogReader $catalog, private readonly MoneyFormatter $money) {}

    /**
     * Biến không có dữ liệu mẫu (của plugin): tên kết thúc bằng `_url` là link cửa hàng, còn lại hiện `[tên_biến]`.
     *
     * @param  list<string>  $names
     * @return array{variables: array<string, string>, images: array<string, string>}
     */
    public function for(string $type, array $names): array
    {
        $variants = $this->variants();
        $isReturn = in_array('return_items', $names, true);
        $items = OrderItems::of($isReturn ? array_slice($this->returnItems($variants), 0, 1) : $this->items($variants));
        $known = $this->known($items->text, $variants);
        $variables = [];
        foreach ($names as $name) {
            $variables[$name] = $known[$name] ?? (str_ends_with($name, '_url') ? LocalizedUrls::route('storefront.home', [], App::getLocale()) : "[{$name}]");
        }

        return ['variables' => $variables, 'images' => in_array($type, OrderMessages::WITH_IMAGES, true) ? $items->images : []];
    }

    /**
     * @param  list<array{name: string, variant: string, sku: string, image: string|null}>  $variants
     * @return array<string, string>
     */
    private function known(string $items, array $variants): array
    {
        $text = fn (string $key, array $replace = []): string => (string) __("notification::messages.{$key}", $replace);
        $money = fn (int $amount): string => $this->money->format(Money::of($amount, StoreCurrency::code()), App::getLocale());
        $deadline = $text('payment_request.deadline', ['time' => (string) StoreClock::format(StoreClock::now()->modify('+1 day'))]);

        return [
            'store_name' => (string) config('app.name'),
            'customer_name' => $text('sample.customer_name'),
            'order_number' => self::ORDER,
            'original_order_number' => 'VN0000098',
            'total' => $money(1_230_000),
            'order_url' => LocalizedUrls::route('storefront.track', ['number' => self::ORDER], App::getLocale()),
            'items' => $items,
            'shipment_items' => $items,
            'return_items' => $items,
            'import_duties_note' => $text('import_duties_note'),
            'payment_note' => $text('order_updated.due_on_delivery', ['amount' => $money(1_230_000)]),
            'change' => $text('order_updated.changes.lines_added'),
            'total_note' => $text('order_updated.total_increased', ['amount' => $money(200_000)]),
            'cancel_reason' => $text('order_cancelled.payment_timeout'),
            'carrier' => $text('sample.carrier'),
            'tracking_number' => 'ABC123456789',
            'package_note' => $text('shipment.package', ['items' => $items]),
            'remaining_note' => $text('shipment.remaining'),
            'amount_due' => $money(1_230_000),
            'paid_amount' => $money(1_230_000),
            'refund_amount' => $money(450_000),
            'payment_instructions' => implode("\n", [
                $text('payment_request.bank', ['value' => $text('sample.bank')]),
                $text('payment_request.account_number', ['value' => '0123456789']),
                $text('payment_request.account_name', ['value' => (string) config('app.name')]),
                $text('payment_request.transfer_content', ['value' => self::ORDER]),
            ]),
            'payment_deadline' => $deadline,
            'return_number' => self::RETURN,
            'return_reason' => $text('sample.return_reason'),
            'return_address' => $text('return_updated.address', ['value' => $text('sample.address')]),
            'reject_reason' => $text('return_updated.reject_reason', ['value' => $text('sample.reject_reason')]),
            'stock_count' => (string) count($variants),
            'stock_items' => implode("\n", array_map(fn (array $variant): string => '- '.implode(' · ', array_filter([$variant['name'], $variant['variant']]))." ({$variant['sku']}): ".$text('staff_low_stock.left', ['count' => 2]), $variants)),
        ];
    }

    /**
     * @param  list<array{name: string, variant: string, sku: string, image: string|null}>  $variants
     * @return list<array{text: string, image: string|null}>
     */
    private function items(array $variants): array
    {
        return array_map(fn (array $variant): array => ['text' => "1 × {$variant['name']}".($variant['variant'] === '' ? '' : " ({$variant['variant']})"), 'image' => $variant['image']], $variants);
    }

    /**
     * @param  list<array{name: string, variant: string, sku: string, image: string|null}>  $variants
     * @return list<array{text: string, image: string|null}>
     */
    private function returnItems(array $variants): array
    {
        return array_map(fn (array $variant): array => ['text' => "1 × {$variant['name']} ({$variant['sku']})", 'image' => $variant['image']], $variants);
    }

    /**
     * Hai sản phẩm mới nhất đang bán; cửa hàng chưa có hàng thì dùng tên bịa, không ảnh.
     *
     * @return non-empty-list<array{name: string, variant: string, sku: string, image: string|null}>
     */
    private function variants(): array
    {
        $locale = App::getLocale();
        $now = time();
        $ids = $this->catalog->productIds(new ProductFilters($now, perPage: 2), $locale);
        $first = array_filter(array_map(fn (array $product): ?int => $product['variant_ids'][0] ?? null, $this->catalog->productsByIds($ids, $locale, $now)));
        $variants = array_map(fn (SellableVariant $variant): array => [
            'name' => $variant->name, 'variant' => VariantOptionsText::label($variant->options), 'sku' => $variant->sku, 'image' => $variant->imageUrl,
        ], array_values($this->catalog->sellableVariants(array_values($first), $locale, $now)));

        return $variants !== [] ? $variants : [['name' => (string) __('notification::messages.sample.product'), 'variant' => 'M', 'sku' => 'SKU-001', 'image' => null]];
    }
}
