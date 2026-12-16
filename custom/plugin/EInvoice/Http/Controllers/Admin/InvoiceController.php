<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Shared\Http\ListPage;
use Plugin\EInvoice\Application\InvoiceQueries;
use Plugin\EInvoice\Application\Invoices;
use Plugin\EInvoice\Contracts\Data\InvoiceParty;
use Plugin\EInvoice\Domain\InvoiceStatus;
use Plugin\EInvoice\Persistence\Invoice;

/**
 * Hoá đơn điện tử: danh sách + thao tác của nhân viên (thẻ trên trang đơn gửi về đây).
 */
final class InvoiceController
{
    public function index(Request $request, InvoiceQueries $queries): Response
    {
        Gate::authorize('einvoice.view');
        $status = $request->string('status')->toString();
        $status = InvoiceStatus::tryFrom($status)?->value;
        $page = $queries->paginate($status, $request->string('q')->trim()->toString(), ListPage::perPage($request));

        return Inertia::render('EInvoice::Invoices/Index', [
            'labels' => __('vani-einvoice::labels'),
            'filters' => ['status' => $status, 'q' => $request->string('q')->trim()->toString()],
            'invoices' => $page->items(),
            'pagination' => ListPage::props($page),
            'counts' => $queries->counts(),
        ]);
    }

    public function issue(int $order, Invoices $invoices): RedirectResponse
    {
        Gate::authorize('einvoice.manage');
        $invoice = $invoices->requestFor($order, $this->actor(), force: true);
        if ($invoice === null) {
            throw ValidationException::withMessages(['invoice' => __('vani-einvoice::messages.cannot_issue')]);
        }

        return back()->with('success', __('vani-einvoice::messages.requested'));
    }

    public function retry(Invoice $invoice, Invoices $invoices): RedirectResponse
    {
        Gate::authorize('einvoice.manage');
        $invoices->retry($invoice, $this->actor());

        return back()->with('success', __('vani-einvoice::messages.retrying'));
    }

    public function record(Invoice $invoice, Request $request, Invoices $invoices): RedirectResponse
    {
        Gate::authorize('einvoice.manage');
        $data = $request->validate([
            'number' => ['required', 'string', 'max:64'],
            'template_code' => ['nullable', 'string', 'max:32'],
            'series' => ['nullable', 'string', 'max:32'],
            'lookup_code' => ['nullable', 'string', 'max:128'],
            'lookup_url' => ['nullable', 'url', 'max:500'],
        ]);
        $invoices->record($invoice, array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : $value, $data), $this->actor());

        return back()->with('success', __('vani-einvoice::messages.recorded'));
    }

    public function buyer(Invoice $invoice, Request $request, Invoices $invoices): RedirectResponse
    {
        Gate::authorize('einvoice.manage');
        $invoices->updateBuyer($invoice, $this->party($request, (array) $invoice->buyer), $this->actor());

        return back()->with('success', __('vani-einvoice::messages.buyer_updated'));
    }

    public function cancel(Invoice $invoice, Request $request, Invoices $invoices): RedirectResponse
    {
        Gate::authorize('einvoice.manage');
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $invoices->cancel($invoice, $data['reason'], $this->actor());

        return back()->with('success', __('vani-einvoice::messages.cancelled'));
    }

    public function replace(Invoice $invoice, Request $request, Invoices $invoices): RedirectResponse
    {
        Gate::authorize('einvoice.manage');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        $invoices->replace($invoice, $this->party($request, (array) $invoice->buyer), $reason, $this->actor());

        return back()->with('success', __('vani-einvoice::messages.replacing'));
    }

    /**
     * Người mua từ form: có MST → công ty.
     *
     * @param  array<string, mixed>  $current
     */
    private function party(Request $request, array $current): InvoiceParty
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'tax_code' => ['nullable', 'string', 'max:14'],
            'address' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);
        $taxCode = trim((string) ($data['tax_code'] ?? ''));

        return InvoiceParty::fromArray([...$data, 'company' => $taxCode !== '', 'tax_code' => $taxCode, 'phone' => $current['phone'] ?? null]);
    }

    private function actor(): string
    {
        return 'staff:'.(string) auth('staff')->id();
    }
}
