<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Returns\Contracts\Returns;
use Modules\Storefront\Application\ReturnSubmission;
use Modules\Storefront\Http\Requests\ReturnPhotosRequest;
use Modules\Storefront\Http\Requests\ReturnRequestForm;
use Modules\Storefront\Http\Requests\ReturnShippedRequest;

/**
 * Khách gửi / huỷ yêu cầu đổi-trả trên storefront native (order §7, §7.1). Quyền xem đơn như trang đơn: token đơn trong
 * phiên (vừa đặt) hoặc khách đăng nhập là chủ đơn. Lỗi nghiệp vụ (quá hạn, vượt số lượng…) hiện ở đầu trang.
 */
final class ReturnController
{
    public function __construct(
        private readonly CustomerOrders $orders,
        private readonly Returns $returns,
        private readonly ReturnSubmission $submission,
    ) {}

    public function store(ReturnRequestForm $request, string $order, Session $session): RedirectResponse
    {
        // Cùng hợp đồng đầu vào và cùng luồng với Storefront API (ADR-044): form Blade được đổi sang dạng chuẩn trong
        // ReturnRequestForm. Khoá idempotency là trường ẩn sinh khi hiện form — bấm gửi hai lần chỉ tạo một yêu cầu.
        $detail = $this->detail($request, $order, $session);
        $key = (string) ($request->validated('idempotency_key') ?? Str::ulid());

        $return = $this->submission->submit($detail->id, $request->toReturnInput(), $key);

        return back()->with('status', __('storefront::messages.return_requested', ['number' => $return['number']]));
    }

    public function cancel(Request $request, string $order, string $return, Session $session): RedirectResponse
    {
        $this->returns->cancel($this->detail($request, $order, $session)->id, $return, 'customer');

        return back()->with('status', __('storefront::messages.return_cancelled'));
    }

    /**
     * Khách báo đã gửi hàng về (§3.13-2), kèm mã vận đơn trả nếu có.
     */
    public function shipped(ReturnShippedRequest $request, string $order, string $return, Session $session): RedirectResponse
    {
        $data = $request->validated();
        $this->returns->markShipped($this->detail($request, $order, $session)->id, $return, $data['tracking_number'] ?? null, 'customer');

        return back()->with('status', __('storefront::messages.return_shipped'));
    }

    /**
     * Gửi thêm ảnh cho yêu cầu còn mở (chờ duyệt / đã duyệt, tối đa 5 ảnh) — L16.
     */
    public function photos(ReturnPhotosRequest $request, string $order, string $return, Session $session): RedirectResponse
    {
        $data = $request->validated();
        $this->returns->attachPhotos($this->detail($request, $order, $session)->id, $return, array_values($data['photos']), 'customer');

        return back()->with('status', __('storefront::messages.return_photos_added'));
    }

    private function detail(Request $request, string $order, Session $session): OrderDetail
    {
        $stored = (array) $session->get("vani.orders.{$order}", []);
        $token = (string) ($stored['token'] ?? '');
        $customer = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);
        $detail = $this->orders->show($order, $token) ?? ($customer === null ? null : $this->orders->showForCustomer((int) $customer->id, $order));
        abort_if($detail === null, 404);

        return $detail;
    }
}
