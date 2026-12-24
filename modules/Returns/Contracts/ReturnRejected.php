<?php

declare(strict_types=1);

namespace Modules\Returns\Contracts;

use Modules\Shared\Domain\BusinessRuleViolation;

final class ReturnRejected extends BusinessRuleViolation
{
    /**
     * @param  array<string, mixed>  $details_
     */
    private function __construct(private readonly string $code_, private readonly int $status_, string $message, private readonly array $details_ = [])
    {
        parent::__construct($message);
    }

    /**
     * Hook `vani.returns.before_approve` chặn (EP v3 X2).
     *
     * @param  list<string>  $reasons
     */
    public static function approveBlocked(array $reasons): self
    {
        return new self('return.approve_blocked', 422, __('returns::messages.approve_blocked', ['reasons' => implode('; ', $reasons)]), ['reasons' => $reasons]);
    }

    public static function notEligible(string $reason): self
    {
        return new self('return.not_eligible', 422, __("returns::messages.policy.{$reason}"), ['reason' => $reason]);
    }

    public static function quantityExceeded(int $orderLineId, int $allowed): self
    {
        return new self('return.quantity_exceeded', 422, __('returns::messages.quantity_exceeded', ['allowed' => $allowed]), ['order_line_id' => $orderLineId, 'allowed' => $allowed]);
    }

    public static function attachmentsInvalid(string $reason): self
    {
        return new self('return.attachments_invalid', 422, __("returns::messages.attachments.{$reason}", ['max' => Returns::MAX_ATTACHMENTS]), ['reason' => $reason]);
    }

    public static function reasonInvalid(string $code): self
    {
        return new self('return.reason_invalid', 422, __('returns::messages.reason_invalid'), ['reason_code' => $code]);
    }

    public static function invalidTransition(string $from, string $to): self
    {
        return new self('return.transition_invalid', 409, __('returns::messages.transition_invalid', ['from' => $from, 'to' => $to]), ['from' => $from, 'to' => $to]);
    }

    public static function refundExceeds(int $max): self
    {
        return new self('return.refund_exceeds', 422, __('returns::messages.refund_exceeds'), ['max' => $max]);
    }

    /**
     * @param  list<int|string>  $lineIds
     */
    public static function unknownLines(array $lineIds): self
    {
        return new self('return.unknown_lines', 422, __('returns::messages.unknown_lines'), ['return_line_ids' => $lineIds]);
    }

    /**
     * Số món hỏng của set không khớp các món trong dòng trả (ADR-059).
     */
    public static function damagedItemsInvalid(int $returnLineId): self
    {
        return new self('return.damaged_items_invalid', 422, __('returns::messages.damaged_items_invalid'), ['return_line_id' => $returnLineId]);
    }

    /**
     * @param  'lines'|'variant'|'international'  $reason
     */
    public static function exchangeInvalid(string $reason): self
    {
        return new self('return.exchange_invalid', 422, __("returns::messages.exchange_invalid.{$reason}"), ['reason' => $reason]);
    }

    public static function exchangeUnavailable(string $reason): self
    {
        return new self('return.exchange_unavailable', 409, __('returns::messages.exchange_unavailable', ['reason' => $reason]));
    }

    public static function stale(): self
    {
        return new self('return.stale', 409, __('returns::messages.stale'));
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
