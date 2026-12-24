<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Modules\Ordering\Contracts\Data\OrderSettings;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Shared\Contracts\Data\Market;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\AddressLines;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;

/**
 * Hoá đơn thương mại kèm kiện hàng quốc tế (ADR-061 §8), dựng từ dữ liệu hải quan đã chụp vào dòng đơn. Người nhận trả thuế
 * nhập khẩu nên điều kiện giao hàng là DAP. Không phải hoá đơn thuế.
 */
final readonly class CommercialInvoice
{
    public const string TERMS = 'DAP';

    public function __construct(private Settings $settings, private MoneyFormatter $money, private Markets $markets) {}

    /** Đơn bán bằng tiền tệ khác tiền tệ cửa hàng và chưa huỷ. */
    public static function appliesTo(string $currencyCode, OrderStatus $status): bool
    {
        return $currencyCode !== StoreCurrency::code() && $status !== OrderStatus::Cancelled;
    }

    /**
     * Thị trường của đơn, kể cả đã tắt: quyết định ngôn ngữ và cách viết số trên chứng từ. Nhiều thị trường có thể cùng tiền tệ nên
     * xét nước nhận trước; nước đã chuyển thị trường thì theo tiền tệ.
     */
    public function market(Order $order): Market
    {
        $sameCurrency = array_filter($this->markets->all(), fn (Market $market): bool => $market->currencyCode === $order->currency_code);
        $country = strtoupper((string) ($order->shipping_address['country_code'] ?? ''));

        return array_find($sameCurrency, fn (Market $market): bool => in_array($country, $market->countries, true))
            ?? array_first($sameCurrency) ?? $this->markets->default();
    }

    /**
     * Thông tin còn thiếu để in đủ, là khoá dịch `ordering::texts.commercial_invoice.missing.*`.
     *
     * @return list<string>
     */
    public function missing(Order $order): array
    {
        return array_values(array_filter([
            $this->exporter() === '' ? 'exporter' : null,
            $order->lines->contains(fn (OrderLine $line): bool => $line->quantity > 0 && ! isset($line->meta['customs'])) ? 'customs' : null,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Order $order): array
    {
        $locale = $this->market($order)->defaultLocale;
        $format = fn (int $amount): string => $this->money->formatAmount($amount, $order->currency_code);
        $lines = $order->lines->filter(fn (OrderLine $line): bool => $line->quantity > 0)->values();
        $goods = (int) $lines->sum('total_amount');
        $weight = fn (OrderLine $line): int => (int) ($line->meta['customs']['weight_gram'] ?? 0) * $line->quantity;
        $origin = fn (OrderLine $line): string => (string) ($line->meta['customs']['origin_country'] ?? '');

        return [
            'number' => $order->number,
            'date' => substr((string) StoreClock::toInput($order->placed_at), 0, 10),
            'terms' => self::TERMS,
            'currency' => $order->currency_code,
            'exporter' => preg_split('/\R/', $this->exporter()) ?: [],
            'consignee' => array_values(array_filter([
                (string) ($order->customer_snapshot['full_name'] ?? ''), ...AddressLines::of($order->shipping_address, $locale),
                (string) ($order->customer_snapshot['phone'] ?? $order->customer_phone), (string) ($order->customer_snapshot['email'] ?? ''),
            ])),
            'lines' => $lines->map(fn (OrderLine $line): array => [
                'sku' => $line->sku,
                'description' => (string) ($line->meta['customs']['description'] ?? ''),
                'hs_code' => (string) ($line->meta['customs']['hs_code'] ?? ''),
                'origin' => $origin($line) === '' ? '' : Countries::name($origin($line), $locale),
                'quantity' => $line->quantity,
                'weight' => self::kilograms($weight($line)),
                'unit' => $format($line->unit_amount),
                'discount' => $line->discount_amount === 0 ? null : $format($line->discount_amount),
                'total' => $format($line->total_amount),
            ])->all(),
            'weight' => self::kilograms((int) $lines->sum($weight)),
            'goods' => $format($goods),
            'fees' => $order->fee_amount === 0 ? null : $format($order->fee_amount),
            // Cước sau giảm: phần còn lại của tổng đơn, để các dòng luôn cộng đúng số khách trả.
            'freight' => $format($order->total_amount - $goods - $order->fee_amount),
            'total' => $format($order->total_amount),
        ];
    }

    private function exporter(): string
    {
        return trim((string) $this->settings->get('core', OrderSettings::EXPORTER));
    }

    private static function kilograms(int $grams): string
    {
        return sprintf('%d.%03d', intdiv($grams, 1000), $grams % 1000);
    }
}
