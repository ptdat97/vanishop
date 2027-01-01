<?php

declare(strict_types=1);

namespace Modules\Payment\Contracts;

use DateTimeInterface;
use Illuminate\Http\Request;
use Modules\Ordering\Contracts\Data\PlacedOrder;
use Modules\Payment\Contracts\Data\PaymentContext;
use Modules\Payment\Contracts\Data\PaymentView;
use Modules\Payment\Contracts\Data\ReturnResult;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

/**
 * Service contract của Payment cho Checkout, Storefront, Admin.
 */
#[PluginApi]
interface Payments
{
    public const int MAX_BATCH = 1000;

    /**
     * @return list<array{code: string, label: string}>
     */
    public function availableMethods(PaymentContext $context): array;

    /**
     * Thời gian chờ thanh toán của cổng (giây); null = không hết hạn (COD). Checkout dùng để giữ hàng.
     */
    public function paymentTtl(string $gatewayCode): ?int;

    /** Tên cổng như khách thấy ở trang thanh toán; null = cổng không còn bật. */
    public function methodLabel(string $gatewayCode): ?string;

    /**
     * Cổng thu tiền khi giao hàng (`GatewayCapabilities::collectsOnDelivery`) — Core không suy từ mã cổng.
     */
    public function collectsOnDelivery(string $gatewayCode): bool;

    /**
     * Cổng thu khi giao đang nhận giao dịch mới (0.3.39) — Core cần thu phần chênh mà không gắn mã cổng cụ thể
     * (đơn đổi hàng). Nhiều cổng → cổng đầu tiên theo thứ tự đăng ký; không có → null.
     */
    public function collectOnDeliveryGateway(): ?string;

    /**
     * Mã cổng thu tiền ngoài hệ thống (0.3.39): thu khi giao hoặc nhân viên xác nhận thủ công — không có kết quả
     * online để đo tỷ lệ thất bại.
     *
     * @return list<string>
     */
    public function offlineGateways(): array;

    /**
     * Tạo payment cho đơn — TRONG transaction PlaceOrder. Trả thời gian giữ hàng (giây, null = không hết hạn).
     *
     * `$clientIp`: IP của khách lúc đặt (cổng cần cho chống gian lận); null với đơn tạo trong Admin.
     *
     * @return array{public_id: string, ttl: int|null}
     */
    public function createForOrder(PlacedOrder $order, string $gatewayCode, ?string $clientIp = null): array;

    /**
     * Khởi tạo với cổng — SAU commit. Idempotent. Lỗi cổng không làm mất đơn: trả view kèm actionError.
     */
    public function initiate(string $paymentPublicId): PaymentView;

    public function view(string $paymentPublicId): ?PaymentView;

    /**
     * Return URL chung (`/payments/{gateway}/return`): cổng `HandlesReturn` đọc tham số trả về; Core chỉ nhận kết quả trỏ tới
     * khoản thanh toán của đúng cổng đó. Không ghi nhận thanh toán. null = cổng không có/không hợp lệ/không thấy khoản.
     */
    public function resolveReturn(string $gatewayCode, Request $request): ?ReturnResult;

    /**
     * Khoản thanh toán mới nhất của đơn (0.3.75) — trang đơn hiện trạng thái thanh toán không cần phiên vừa đặt.
     */
    public function latestForOrder(int $orderId): ?PaymentView;

    /**
     * Thanh toán lại (0.3.75, reference-parity §3.11-2): đơn online chưa trả, còn hạn. Khoản đang chờ cùng cổng → khởi tạo
     * lại (lấy link/QR mới nếu cổng cấp); khoản đã lỗi hoặc đổi sang cổng online khác → huỷ khoản cũ, tạo lượt mới cùng
     * số tiền và cùng hạn. Cổng thu khi giao/xác nhận tay, khoản đã trả/hết hạn → PaymentRejected.
     *
     * @throws PaymentRejected
     */
    public function retry(int $orderId, ?string $gatewayCode = null): PaymentView;

    /**
     * Khách đổi đơn chuyển khoản chưa trả sang trả khi nhận hàng: huỷ khoản chuyển khoản, tạo khoản thu khi giao cùng số tiền,
     * bỏ hạn giữ hàng. Đơn vẫn chờ nhân viên xác nhận. Gọi lại thì trả khoản đã đổi. Đơn không còn chờ, đã thu, quá hạn, hết
     * hàng giữ hoặc cổng thu khi giao không nhận đơn này → PaymentRejected.
     *
     * @throws PaymentRejected
     */
    public function switchToCod(int $orderId): PaymentView;

    /**
     * Nhân viên xác nhận đã nhận tiền (chuyển khoản thủ công). Idempotent. Nhận cả khoản chuyển khoản mà khách đã đổi sang trả
     * khi nhận hàng, khi khoản thu khi giao chưa thu và cùng số tiền; vận đơn đã đặt ở hãng thì bị từ chối.
     */
    public function confirmManually(int $paymentId, string $note): void;

    /**
     * Id nội bộ của payment theo mã công khai (PaymentView::$publicId) — cho plugin gọi các lệnh nhận id (EP v3 X5).
     */
    public function paymentId(string $paymentPublicId): ?int;

    /**
     * Ghi nhận đã thu tiền khi giao theo đơn (bảng kê COD của hãng, EP v3 X5). Idempotent theo `$reference`.
     *
     * Đơn tách nhiều kiện (0.5.36): mỗi kiện một lần gọi, `$expected` = tiền thu hộ của kiện đó; cộng dồn đủ tổng khoản thanh
     * toán mới "đã thu". `$amount` khác `$expected` (mặc định: phần còn phải thu) → "Đối soát lệch", không ghi nhận.
     */
    public function collectCod(int $orderId, int $amount, string $reference, ?int $expected = null): void;

    /**
     * Nhân viên/plugin ghi nhận đã thu COD (shop tự giao, hãng không báo). Idempotent; đơn đã huỷ → PaymentRejected.
     */
    public function collectCodManually(int $paymentId, string $note): void;

    /**
     * Thu khoản đang giữ tiền (cổng CapturesLater). Idempotent; cổng từ chối → PaymentRejected.
     */
    public function captureAuthorized(int $paymentId, string $source): void;

    /**
     * Hoàn tiền (một phần hoặc toàn bộ). Idempotent theo $idempotencyKey. Tổng hoàn ≤ số đã thu.
     *
     * Cửa hàng bật hoàn tiền hai bước: chỉ tạo yêu cầu chờ duyệt, `RefundCreated` phát khi được duyệt.
     */
    public function refund(int $paymentId, Money $amount, string $reason, string $idempotencyKey): void;

    /**
     * Hoàn tiền theo đơn (đổi/trả): chọn payment đã thu của đơn. Idempotent theo $idempotencyKey. Hoàn hai bước như refund().
     *
     * @throws PaymentRejected nếu đơn chưa có khoản đã thu đủ để hoàn
     */
    /**
     * Khoản đã thu và hoàn tiền đã xong của một đơn (đọc, 0.3.21) — đối soát event tích hợp dựng lại payment.*.
     *
     * @return array{captures: list<array{payment_id: string, gateway: string, amount: int, currency: string}>, refunds: list<array{refund_id: string, payment_id: string, amount: int, currency: string}>}
     */
    public function settlementsForOrder(int $orderId): array;

    /**
     * Khoản thu được trong [from, to), id tăng dần, theo lô (keyset: gọi lại với `afterId` = `payment_id` cuối của lô trước)
     * — cho plugin đối chiếu khi mất event `PaymentCaptured`. Gồm cả khoản đã hoàn sau đó. `captured_at`: ISO-8601.
     *
     * @return list<array{payment_id: int, order_id: int, captured_at: string}> tối đa `min($limit, MAX_BATCH)` khoản
     */
    public function capturedBetween(DateTimeInterface $from, DateTimeInterface $to, int $afterId = 0, int $limit = 500): array;

    public function refundOrder(int $orderId, Money $amount, string $reason, string $idempotencyKey): void;
}
