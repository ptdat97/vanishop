<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Validation\ValidationException;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Contracts\OrderActionRejected;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Support\Phones;

final class CustomerOrderService implements CustomerOrders
{
    public function __construct(
        private readonly OrderQueries $queries,
        private readonly OrderCommands $commands,
        private readonly CancellationReasons $reasons,
    ) {}

    public function track(string $number, string $phone): ?OrderDetail
    {
        $e164 = Phones::recognize($phone)?->e164;
        if ($e164 === null) {
            return null;
        }

        $order = Order::query()->with(['lines.components', 'adjustments', 'fees'])->where('number', strtoupper(trim($number)))->where('customer_phone', $e164)->first();

        return $order === null ? null : $this->queries->detail($order, masked: true);
    }

    public function show(string $publicId, string $accessToken): ?OrderDetail
    {
        $order = $this->authorized($publicId, $accessToken);

        return $order === null ? null : $this->queries->detail($order);
    }

    public function cancel(string $publicId, string $accessToken, string $reason, ?string $reasonCode = null): OrderDetail
    {
        $order = $this->authorized($publicId, $accessToken) ?? throw OrderActionRejected::notFound();

        return $this->cancelOrder($order, $reason, $reasonCode);
    }

    public function cancellationReasons(): array
    {
        return $this->reasons->customerOptions();
    }

    public function ofCustomer(int $customerId, int $page = 1, int $perPage = 10): array
    {
        $paginator = Order::query()->with(['lines.components', 'adjustments', 'fees'])->where('customer_id', $customerId)
            ->orderByDesc('placed_at')->orderByDesc('id')->paginate($perPage, page: max(1, $page));

        return [
            'data' => array_map(fn (Order $order): OrderDetail => $this->queries->detail($order), $paginator->items()),
            'total' => $paginator->total(),
        ];
    }

    public function references(int $customerId): array
    {
        return Order::query()->where('customer_id', $customerId)->get(['id', 'public_id', 'number'])
            ->mapWithKeys(fn (Order $order): array => [(int) $order->id => ['id' => (string) $order->public_id, 'number' => (string) $order->number]])->all();
    }

    public function showForCustomer(int $customerId, string $publicId): ?OrderDetail
    {
        $order = $this->owned($customerId, $publicId);

        return $order === null ? null : $this->queries->detail($order);
    }

    public function cancelForCustomer(int $customerId, string $publicId, string $reason, ?string $reasonCode = null): OrderDetail
    {
        $order = $this->owned($customerId, $publicId) ?? throw OrderActionRejected::notFound();

        return $this->cancelOrder($order, $reason, $reasonCode);
    }

    private function cancelOrder(Order $order, string $reason, ?string $reasonCode): OrderDetail
    {
        if ($reasonCode !== null) {
            $label = $this->cancellationReasons()[$reasonCode] ?? null;
            if ($label === null) {
                throw ValidationException::withMessages(['reason_code' => __('ordering::messages.invalid_cancellation_reason')]);
            }
            $reason = trim($reason) === '' ? $label : $reason;
        }
        $this->commands->cancel($order->id, "customer:{$reason}", 'customer', $reasonCode);

        return $this->queries->detail($order->fresh(['lines.components', 'adjustments', 'fees']));
    }

    public function confirmReceived(string $publicId, string $accessToken, bool $waiveReturns = false): OrderDetail
    {
        $order = $this->authorized($publicId, $accessToken) ?? throw OrderActionRejected::notFound();
        $this->commands->confirmReceived($order->id, $waiveReturns, 'customer');

        return $this->queries->detail($order->fresh(['lines.components', 'adjustments', 'fees']));
    }

    public function confirmReceivedForCustomer(int $customerId, string $publicId, bool $waiveReturns = false): OrderDetail
    {
        $order = $this->owned($customerId, $publicId) ?? throw OrderActionRejected::notFound();
        $this->commands->confirmReceived($order->id, $waiveReturns, 'customer');

        return $this->queries->detail($order->fresh(['lines.components', 'adjustments', 'fees']));
    }

    private function owned(int $customerId, string $publicId): ?Order
    {
        return Order::query()->with(['lines.components', 'adjustments', 'fees'])->where('public_id', $publicId)->where('customer_id', $customerId)->first();
    }

    /**
     * Token sai → không nạp dòng/phí/điều chỉnh của đơn (dò token chỉ tốn một truy vấn).
     */
    private function authorized(string $publicId, string $accessToken): ?Order
    {
        $order = Order::query()->where('public_id', $publicId)->first();
        if ($order === null || $order->access_token_hash === null || ! hash_equals($order->access_token_hash, hash('sha256', $accessToken))) {
            return null;
        }

        return $order->load(['lines.components', 'adjustments', 'fees']);
    }
}
