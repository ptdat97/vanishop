<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fulfillment\Application\CodStatement;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Support\SpreadsheetRows;
use RuntimeException;

/**
 * Nhập bảng kê COD của hãng vận chuyển (stabilization A9): tải file → xem trước (chưa ghi gì, chọn lại cột được) → áp dụng.
 */
final class CodStatementController
{
    public function preview(Request $request, CodStatement $statement, OrderReader $orders): Response
    {
        Gate::authorize('payments.confirm');
        $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv,txt']]);
        try {
            $rows = SpreadsheetRows::fromUpload($request->file('file'));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        return $this->page($statement->preview($rows, $request->file('file')->getClientOriginalName()), $orders);
    }

    /**
     * Chọn lại cột (mã vận đơn, thu hộ, phí) cho file vừa tải rồi xem lại — không phải tải lại file (L42).
     */
    public function columns(string $token, Request $request, CodStatement $statement, OrderReader $orders): Response|RedirectResponse
    {
        Gate::authorize('payments.confirm');
        $data = $request->validate([
            'tracking' => ['nullable', 'integer', 'min:0', 'max:200'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:200'],
            'fee' => ['nullable', 'integer', 'min:0', 'max:200'],
        ]);
        $preview = $statement->remap($token, [
            'tracking' => isset($data['tracking']) ? (int) $data['tracking'] : null,
            'amount' => isset($data['amount']) ? (int) $data['amount'] : null,
            'fee' => isset($data['fee']) ? (int) $data['fee'] : null,
        ]);

        return $preview === null
            ? redirect()->route('admin.fulfillment.shipments.index')->withErrors(['file' => __('fulfillment::messages.cod_statement_expired')])
            : $this->page($preview, $orders);
    }

    public function apply(string $token, Request $request, CodStatement $statement): RedirectResponse
    {
        Gate::authorize('payments.confirm');
        $result = $statement->apply($token, $request->boolean('overwrite_fees'));
        $back = redirect()->route('admin.payment.payments.index');

        return $result === null
            ? $back->withErrors(['file' => __('fulfillment::messages.cod_statement_expired')])
            : $back->with('success', __('fulfillment::messages.cod_statement_imported', ['matched' => $result['matched'], 'mismatched' => $result['mismatched'], 'fees' => $result['fees']]));
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    private function page(array $preview, OrderReader $orders): Response
    {
        $numbers = $orders->numbers(array_values(array_filter(array_column($preview['lines'], 'order_id'))));
        $preview['lines'] = array_map(fn (array $line): array => [
            ...$line,
            'order_number' => $line['order_id'] === null ? null : ($numbers[$line['order_id']] ?? null),
            'order_url' => $line['order_id'] === null ? null : route('admin.orders.orders.show', ['order' => $line['order_id']]),
        ], $preview['lines']);

        return Inertia::render('Fulfillment::CodStatements/Preview', [
            'preview' => $preview,
            'statusLabels' => __('fulfillment::labels.cod_statement_status'),
            'urls' => [
                'back' => route('admin.fulfillment.shipments.index'),
                'apply' => $preview['token'] === null || ! $preview['writable'] ? null : route('admin.fulfillment.cod-statements.apply', $preview['token']),
                'columns' => $preview['token'] === null ? null : route('admin.fulfillment.cod-statements.columns', $preview['token']),
            ],
        ]);
    }
}
