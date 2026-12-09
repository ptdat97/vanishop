<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Application;

use Modules\Tenancy\Contracts\Settings;
use Plugin\EInvoice\Contracts\Data\InvoiceParty;
use Plugin\EInvoice\EInvoiceServiceProvider;

/**
 * Cài đặt của `vani.einvoice` (Admin → Cài đặt → Hoá đơn điện tử).
 */
final readonly class EInvoiceSettings
{
    public const string ISSUE_DELIVERED = 'delivered';

    public const string ISSUE_COMPLETED = 'completed';

    public const string ISSUE_MANUAL = 'manual';

    public function __construct(private Settings $settings) {}

    public function issueOn(): string
    {
        return (string) $this->get('issue_on', self::ISSUE_DELIVERED);
    }

    public function consumerInvoices(): bool
    {
        return (bool) $this->get('consumer_invoices', true);
    }

    public function provider(): string
    {
        return trim((string) $this->get('provider', 'manual'));
    }

    public function shippingTaxRateBp(): int
    {
        return max(0, (int) $this->get('shipping_tax_rate_bp', 1000));
    }

    public function templateCode(): ?string
    {
        return $this->text('template_code');
    }

    public function series(): ?string
    {
        return $this->text('series');
    }

    public function issuer(): InvoiceParty
    {
        return new InvoiceParty((string) $this->text('issuer_name'), true, $this->text('issuer_tax_code'), $this->text('issuer_address'));
    }

    private function text(string $key): ?string
    {
        $value = trim((string) $this->get($key, ''));

        return $value === '' ? null : $value;
    }

    private function get(string $key, mixed $default): mixed
    {
        return $this->settings->get(EInvoiceServiceProvider::ID, $key, $default);
    }
}
