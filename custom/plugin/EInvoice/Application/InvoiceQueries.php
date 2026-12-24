<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Application;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Shared\Support\StoreClock;
use Plugin\EInvoice\Domain\InvoiceStatus;
use Plugin\EInvoice\Persistence\Invoice;

/**
 * Danh sách hoá đơn cho Admin.
 */
final class InvoiceQueries
{
    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(?string $status, string $search, int $perPage): LengthAwarePaginator
    {
        $query = Invoice::query()->orderByDesc('id');
        if ($status !== null) {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $query->where(fn (Builder $inner) => $inner->where('order_number', strtoupper($search))->orWhere('number', $search)->orWhere('buyer->tax_code', $search));
        }

        return $query->paginate($perPage)->withQueryString()->through(fn (Invoice $invoice): array => $this->row($invoice));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'order_id' => $invoice->order_id,
            'order_number' => $invoice->order_number,
            'order_url' => route('admin.orders.orders.show', ['order' => $invoice->order_id]),
            'kind' => $invoice->kind,
            'status' => $invoice->status->value,
            'buyer' => (string) ($invoice->buyer['name'] ?? ''),
            'tax_code' => $invoice->buyer['tax_code'] ?? null,
            'label' => $invoice->label(),
            'provider' => $invoice->provider,
            'total' => $invoice->total_amount,
            'currency' => $invoice->draft['currency'] ?? null,
            'error' => $invoice->status === InvoiceStatus::Issued ? null : $invoice->error,
            'issued_at' => StoreClock::format($invoice->issued_at),
            'created_at' => StoreClock::format($invoice->created_at),
        ];
    }

    /**
     * @return array<string, int> trạng thái → số hoá đơn
     */
    public function counts(): array
    {
        return Invoice::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn (mixed $total): int => (int) $total)->all();
    }
}
