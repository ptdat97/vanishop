<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Tax;

use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\TaxCalculator;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreCurrency;
use RuntimeException;

/**
 * TaxCalculator theo cấu hình `core.tax.calculator` của cửa hàng (mặc định `vanishop.tax.calculator`). Không có hiệu lực
 * (plugin thuế tắt) → mặc định → `none` của Core.
 * Đơn ở tiền tệ khác tiền tệ cửa hàng là hàng xuất khẩu (ADR-061 §8): dùng cấu hình riêng `core.tax.international_calculator`,
 * mặc định và dự phòng đều là `none`, không bao giờ rơi về cách tính thuế trong nước.
 * Không đăng ký vào tag — chỉ là điểm chọn.
 */
final class ConfiguredTaxCalculator implements TaxCalculator
{
    public const string DOMESTIC = 'tax.calculator';

    public const string INTERNATIONAL = 'tax.international_calculator';

    public function __construct(
        private readonly Extensions $extensions,
        private readonly Settings $settings,
        private readonly string $defaultCode,
    ) {}

    public function code(): string
    {
        return 'configured';
    }

    public function calculate(TotalsContext $context): array
    {
        return $this->selected($context)->calculate($context);
    }

    public function shippingRateBp(TotalsContext $context): int
    {
        return $this->selected($context)->shippingRateBp($context);
    }

    /** Giá niêm yết ở tiền tệ cửa hàng nên theo cách tính thuế trong nước. */
    public function priceEntryRateBp(): int
    {
        return $this->selectedFor(StoreCurrency::code())->priceEntryRateBp();
    }

    private function selected(TotalsContext $context): TaxCalculator
    {
        return $this->selectedFor($context->currencyCode);
    }

    private function selectedFor(string $currencyCode): TaxCalculator
    {
        [$setting, $default] = $currencyCode === StoreCurrency::code() ? [self::DOMESTIC, $this->defaultCode] : [self::INTERNATIONAL, NoTax::CODE];
        $code = (string) $this->settings->get('core', $setting, $default);
        $calculator = $this->extensions->select(TaxCalculator::TAG, $code, $default)
            ?? $this->extensions->select(TaxCalculator::TAG, NoTax::CODE);

        return $calculator instanceof TaxCalculator
            ? $calculator
            : throw new RuntimeException("TaxCalculator [{$code}] chưa được đăng ký.");
    }

    /**
     * Cách tính thuế cửa hàng đã chọn nhưng plugin cung cấp chưa bật: đơn rơi về dự phòng, có thể không có thuế.
     *
     * @return list<string> mã TaxCalculator
     */
    public function inactiveCodes(): array
    {
        $codes = [
            (string) $this->settings->get('core', self::DOMESTIC, $this->defaultCode),
            (string) $this->settings->get('core', self::INTERNATIONAL, NoTax::CODE),
        ];

        return array_values(array_unique(array_filter($codes, fn (string $code): bool => $this->extensions->select(TaxCalculator::TAG, $code) === null)));
    }
}
