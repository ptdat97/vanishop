<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts;

use Modules\Checkout\Contracts\Data\CheckoutIssue;
use Modules\Promotion\Contracts\Data\VoucherRejection;
use Modules\Shared\Domain\BusinessRuleViolation;

final class CheckoutRejected extends BusinessRuleViolation
{
    /**
     * @param  array<string, mixed>  $details_
     */
    private function __construct(private readonly string $code_, private readonly int $status_, string $message, private readonly array $details_ = [])
    {
        parent::__construct($message);
    }

    /**
     * @param  list<CheckoutIssue>  $issues
     */
    public static function invalid(array $issues): self
    {
        return new self('checkout.invalid', 422, $issues[0]->message ?? __('checkout::messages.invalid'), [
            'issues' => array_map(fn (CheckoutIssue $issue): array => ['code' => $issue->code, 'field' => $issue->field, 'message' => $issue->message], $issues),
        ]);
    }

    /**
     * Giá/khuyến mãi/phí đổi so với lúc khách xem → khách xác nhận lại với tổng mới.
     */
    public static function totalsChanged(int $expected, int $actual, string $currency): self
    {
        return new self('checkout.totals_changed', 409, __('checkout::messages.totals_changed'), ['expected_total' => $expected, 'total' => $actual, 'currency' => $currency]);
    }

    /**
     * Giỏ đổi sau khi khách xem báo giá (tab khác, hoặc lần bấm trước đã đặt xong) → khách xem lại giỏ rồi xác nhận.
     */
    public static function cartChanged(): self
    {
        return new self('checkout.cart_changed', 409, __('checkout::messages.cart_changed'));
    }

    /**
     * Mã giảm giá của giỏ không còn dùng được lúc đặt hàng (0.5.194): từ chối, không tự bỏ mã — khách bỏ mã rồi đặt lại.
     * `vouchers[]`: mã, lý do (`VoucherRejection::$reason`), gợi ý của rule nếu có.
     *
     * @param  list<VoucherRejection>  $rejections
     */
    public static function voucherRejected(array $rejections): self
    {
        return new self('checkout.voucher_rejected', 422, __('checkout::messages.voucher_rejected', ['codes' => implode(', ', array_map(fn (VoucherRejection $rejection): string => $rejection->code, $rejections))]), [
            'vouchers' => array_map(fn (VoucherRejection $rejection): array => ['code' => $rejection->code, 'reason' => $rejection->reason, 'hint' => $rejection->hint], $rejections),
        ]);
    }

    /**
     * Cửa hàng tắt đặt hàng không đăng nhập (`storefront.guest_checkout`): khách đăng nhập rồi đặt lại.
     */
    public static function signInRequired(): self
    {
        return new self('checkout.sign_in_required', 403, __('checkout::messages.sign_in_required'));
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
