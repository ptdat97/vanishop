<?php

declare(strict_types=1);

namespace Modules\Ordering\Http\Controllers\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Modules\Ordering\Application\CommercialInvoice;
use Modules\Ordering\Contracts\Data\OrderPermissions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * In hoá đơn thương mại của đơn quốc tế. Chứng từ theo ngôn ngữ của thị trường; thanh công cụ theo ngôn ngữ của nhân viên.
 */
final class CommercialInvoiceController
{
    public function __invoke(Order $order, CommercialInvoice $invoice, CurrentContext $context): View
    {
        Gate::authorize('orders.view');
        Gate::authorize(OrderPermissions::CUSTOMER_CONTACTS);
        abort_unless(CommercialInvoice::appliesTo($order->currency_code, $order->order_status), 404);
        $order->loadMissing('lines');
        $toolbar = [
            'print' => __('ordering::texts.print.print'),
            'missing' => array_map(fn (string $key): string => __("ordering::texts.commercial_invoice.missing.{$key}"), $invoice->missing($order)),
        ];
        $market = $invoice->market($order);
        App::setLocale($market->defaultLocale);
        $data = $context->runAs(new ContextScope($context->actor(), $market->defaultLocale, $market), fn (): array => $invoice->present($order));

        return view('ordering::admin.commercial-invoice', ['invoice' => $data, 'toolbar' => $toolbar]);
    }
}
