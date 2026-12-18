<?php

use Plugin\EInvoice\Infrastructure\ManualProvider;
use Plugin\EInvoice\Testing\EInvoiceProviderContract;
use Plugin\EInvoice\Tests\Feature\FakeEInvoiceProvider;

require_once __DIR__.'/EInvoiceTestSupport.php';

EInvoiceProviderContract::define('manual', fn () => new ManualProvider);
EInvoiceProviderContract::define('fake (tham chiếu tự động)', fn () => new FakeEInvoiceProvider);
