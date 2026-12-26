<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts;

use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\BusinessRuleViolation;

#[PluginApi]
final class OrderActionRejected extends BusinessRuleViolation
{
    private function __construct(private readonly string $code_, private readonly int $status_, string $message)
    {
        parent::__construct($message);
    }

    /**
     * Hook `vani.order.before_confirm` chặn (EP v3 X2): lý do của plugin hiện cho nhân viên.
     *
     * @param  list<string>  $reasons
     */
    public static function confirmBlocked(array $reasons): self
    {
        return new self('order.confirm_blocked', 422, __('ordering::messages.confirm_blocked', ['reasons' => implode('; ', $reasons)]));
    }

    public static function cannotCancel(): self
    {
        return new self('order.cannot_cancel', 409, __('ordering::messages.cannot_cancel'));
    }

    public static function cannotChangeAddress(): self
    {
        return new self('order.cannot_change_address', 409, __('ordering::messages.cannot_change_address'));
    }

    public static function cannotChangePhone(): self
    {
        return new self('order.cannot_change_phone', 409, __('ordering::messages.cannot_change_phone'));
    }

    public static function invalidAddress(): self
    {
        return new self('order.address_invalid', 422, __('ordering::messages.address_invalid'));
    }

    public static function cannotComplete(): self
    {
        return new self('order.cannot_complete', 409, __('ordering::messages.cannot_complete'));
    }

    public static function statusChangeBlocked(string $message): self
    {
        return new self('order.status_change_blocked', 409, $message);
    }

    public static function statusActionUnavailable(): self
    {
        return new self('order.status_action_unavailable', 409, __('ordering::messages.status_action_unavailable'));
    }

    public static function statusActionFailed(): self
    {
        return new self('order.status_action_failed', 500, __('ordering::messages.status_action_failed'));
    }

    public static function cannotCancelLines(): self
    {
        return new self('order.cannot_cancel_lines', 409, __('ordering::messages.cannot_cancel_lines'));
    }

    public static function cannotCancelUndelivered(): self
    {
        return new self('order.cannot_cancel_undelivered', 409, __('ordering::messages.cannot_cancel_undelivered'));
    }

    public static function invalidCancelQuantities(): self
    {
        return new self('order.invalid_cancel_quantities', 422, __('ordering::messages.invalid_cancel_quantities'));
    }

    public static function cannotChangeVariant(): self
    {
        return new self('order.cannot_change_variant', 409, __('ordering::messages.cannot_change_variant'));
    }

    /**
     * @param  string  $why  `quantity` | `same_variant` | `other_product` | `unavailable` | `line_fees`
     */
    public static function invalidVariantChange(string $why): self
    {
        return new self('order.invalid_variant_change', 422, __("ordering::messages.invalid_variant_change.{$why}"));
    }

    public static function cannotChangeShippingFee(): self
    {
        return new self('order.cannot_change_shipping_fee', 409, __('ordering::messages.cannot_change_shipping_fee'));
    }

    /**
     * @param  string  $why  `negative` | `unchanged` | `zero_total`
     */
    public static function invalidShippingFee(string $why): self
    {
        return new self('order.invalid_shipping_fee', 422, __("ordering::messages.invalid_shipping_fee.{$why}"));
    }

    public static function cannotAddLines(): self
    {
        return new self('order.cannot_add_lines', 409, __('ordering::messages.cannot_add_lines'));
    }

    /**
     * @param  string  $why  `unavailable` | `price_changed`
     */
    public static function invalidAddedLines(string $why): self
    {
        return new self('order.invalid_added_lines', 422, __("ordering::messages.invalid_added_lines.{$why}"));
    }

    public static function addedLineOutOfStock(string $sku, int $available): self
    {
        return new self('order.added_line_out_of_stock', 409, __('ordering::messages.added_line_out_of_stock', ['sku' => $sku, 'available' => $available]));
    }

    /**
     * @param  list<string>  $issues  lý do của Pricing, đã dịch
     */
    public static function addedLinesOverQuota(array $issues): self
    {
        return new self('order.added_lines_over_quota', 422, implode(' ', $issues));
    }

    public static function cannotReplaceLine(): self
    {
        return new self('order.cannot_replace_line', 409, __('ordering::messages.cannot_replace_line'));
    }

    /**
     * @param  string  $why  `quantity` | `same_product` | `unavailable` | `line_fees` | `price_changed` | `zero_total`
     */
    public static function invalidReplacement(string $why): self
    {
        return new self('order.invalid_replacement', 422, __("ordering::messages.invalid_replacement.{$why}"));
    }

    /** Tổng đơn tăng mà nhân viên chưa xác nhận khách đã đồng ý (L117). */
    public static function customerAgreementRequired(): self
    {
        return new self('order.customer_agreement_required', 422, __('ordering::messages.customer_agreement_required'));
    }

    public static function stale(): self
    {
        return new self('order.stale', 409, __('ordering::messages.stale'));
    }

    public static function cannotConfirmReceipt(): self
    {
        return new self('order.cannot_confirm_receipt', 409, __('ordering::messages.cannot_confirm_receipt'));
    }

    public static function notFound(): self
    {
        return new self('order.not_found', 404, __('ordering::messages.not_found'));
    }

    public function errorCode(): string
    {
        return $this->code_;
    }

    public function status(): int
    {
        return $this->status_;
    }
}
