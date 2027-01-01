<?php

declare(strict_types=1);

namespace Modules\Payment\Contracts;

use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Support\MoneyFormatter;

final class PaymentRejected extends BusinessRuleViolation
{
    /**
     * @param  array<string, mixed>  $details_
     */
    private function __construct(private readonly string $code_, private readonly int $status_, string $message, private readonly array $details_ = [])
    {
        parent::__construct($message);
    }

    public static function gatewayUnavailable(string $code): self
    {
        return new self('payment.gateway_unavailable', 422, __('payment::messages.gateway_unavailable'), ['gateway' => $code]);
    }

    /** Đơn đã trả cần thu thêm khi giao mà không có cổng thu khi giao nào đang bật (L117). */
    public static function noCollectOnDelivery(): self
    {
        return new self('payment.no_collect_on_delivery', 422, __('payment::messages.no_collect_on_delivery'));
    }

    public static function notFound(): self
    {
        return new self('payment.not_found', 404, __('payment::messages.not_found'));
    }

    public static function invalidState(string $status): self
    {
        return new self('payment.invalid_state', 409, __('payment::messages.invalid_state', ['status' => $status]), ['status' => $status]);
    }

    public static function expired(): self
    {
        return new self('payment.expired', 409, __('payment::messages.expired'));
    }

    /** Đổi sang trả khi nhận hàng: đơn không còn chờ, đã thu tiền hoặc hàng giữ đã nhả. */
    public static function cannotSwitchToCod(): self
    {
        return new self('payment.cannot_switch_to_cod', 409, __('payment::messages.cannot_switch_to_cod'));
    }

    /** Không có cổng thu khi giao nào nhận đơn này (tắt, vượt số tiền tối đa, nơi giao). */
    public static function codUnavailable(): self
    {
        return new self('payment.cod_unavailable', 422, __('payment::messages.cod_unavailable'));
    }

    /** Tiền chuyển khoản về sau khi đơn đã đổi sang trả khi nhận hàng, mà khoản thu khi giao đã thu một phần. */
    public static function codPartlyCollected(): self
    {
        return new self('payment.cod_partly_collected', 409, __('payment::messages.cod_partly_collected'));
    }

    public static function captureFailed(string $gatewayMessage): self
    {
        return new self('payment.capture_failed', 502, __('payment::messages.capture_failed'), ['gateway_message' => $gatewayMessage]);
    }

    /**
     * Hook `vani.payment.before_refund` chặn (EP v3 X2).
     *
     * @param  list<string>  $reasons
     */
    public static function refundBlocked(array $reasons): self
    {
        return new self('payment.refund_blocked', 422, __('payment::messages.refund_blocked', ['reasons' => implode('; ', $reasons)]), ['reasons' => $reasons]);
    }

    /** Người tạo yêu cầu hoàn không tự duyệt được. */
    public static function refundSelfApproval(): self
    {
        return new self('payment.refund_self_approval', 422, __('payment::messages.refund_self_approval'));
    }

    /** Yêu cầu hoàn không còn chờ duyệt (đã duyệt, từ chối, hoặc đơn đã huỷ). */
    public static function refundDecided(): self
    {
        return new self('payment.refund_decided', 409, __('payment::messages.refund_decided'));
    }

    public static function payoutFailed(string $channel, string $message): self
    {
        return new self('payment.payout_failed', 422, __('payment::messages.payout_failed', ['channel' => $channel, 'message' => $message]));
    }

    public static function refundExceeds(int $refundable): self
    {
        return new self('payment.refund_exceeds', 422, __('payment::messages.refund_exceeds', ['amount' => app(MoneyFormatter::class)->formatAmount($refundable, (string) config('vanishop.currency'))]), ['refundable' => $refundable]);
    }

    public function errorCode(): string
    {
        return $this->code_;
    }

    public function status(): int
    {
        return $this->status_;
    }

    public function details(): array
    {
        return $this->details_;
    }
}
