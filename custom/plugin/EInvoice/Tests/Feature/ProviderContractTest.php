<?php

use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\EInvoice\Infrastructure\ManualProvider;
use Plugin\EInvoice\Infrastructure\OrderInvoiceEnricher;
use Plugin\EInvoice\Testing\EInvoiceProviderContract;
use Plugin\EInvoice\Tests\Feature\FakeEInvoiceProvider;

require_once __DIR__.'/EInvoiceTestSupport.php';

EInvoiceProviderContract::define('manual', fn () => new ManualProvider);
EInvoiceProviderContract::define('fake (tham chiếu tự động)', fn () => new FakeEInvoiceProvider);

StorefrontEnricherContract::define('vani.einvoice order', fn () => app(OrderInvoiceEnricher::class), items: fn (): array => [['id' => '01JORDERA'], ['id' => '01JORDERB']]);
