<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Returns\Contracts\Data\ReturnView;
use Modules\Returns\Contracts\Returns;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Storefront\Application\ReturnPresenter;

/**
 * Yêu cầu đổi/trả của khách đã đăng nhập (route có middleware `vani.customer`), gộp từ mọi đơn của khách.
 */
final class AccountReturnController
{
    public function __construct(
        private readonly CustomerOrders $orders,
        private readonly Returns $returns,
        private readonly ReturnPresenter $presenter,
        private readonly CurrentContext $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $perPage = (int) ($data['per_page'] ?? 10);
        $page = (int) ($data['page'] ?? 1);
        $orders = $this->orders->references($this->customerId());
        $result = $this->returns->ofOrders(array_keys($orders), $page, $perPage);

        return response()->json([
            'data' => array_map(fn (ReturnView $return): array => $this->presenter->present($return, $orders[$return->orderId]), $result['data']),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $result['total']],
        ]);
    }

    private function customerId(): int
    {
        $actor = $this->context->actor();
        abort_unless($actor->type === ActorType::Customer && $actor->id !== null, 401);

        return $actor->id;
    }
}
