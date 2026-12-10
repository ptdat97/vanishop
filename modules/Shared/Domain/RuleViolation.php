<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

use InvalidArgumentException;

/**
 * Lỗi nghiệp vụ dùng sẵn (0.5.204) cho plugin và code không có lớp lỗi riêng: mã ổn định + thông điệp đã dịch.
 * Core hiển thị như mọi `BusinessRuleViolation`: API `{"error": {"code", "message", "details"}}`, form/thao tác Admin
 * báo lỗi kèm thông điệp. Mã dạng `<phạm vi>.<lỗi>` chữ thường, vd. `loyalty.not_enough_points`.
 */
final class RuleViolation extends BusinessRuleViolation
{
    /**
     * @param  array<string, mixed>  $details
     */
    private function __construct(private readonly string $ruleCode, string $message, private readonly int $httpStatus, private readonly array $details)
    {
        parent::__construct($message);
    }

    /**
     * @param  array<string, mixed>  $details  chi tiết an toàn để trả cho client
     */
    public static function of(string $code, string $message, int $status = 422, array $details = []): self
    {
        if (preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $code) !== 1) {
            throw new InvalidArgumentException("Mã lỗi nghiệp vụ không hợp lệ: {$code}");
        }
        if ($status < 400 || $status > 499) {
            throw new InvalidArgumentException("HTTP status của lỗi nghiệp vụ phải là 4xx: {$status}");
        }

        return new self($code, $message, $status, $details);
    }

    public function errorCode(): string
    {
        return $this->ruleCode;
    }

    public function status(): int
    {
        return $this->httpStatus;
    }

    public function details(): array
    {
        return $this->details;
    }
}
