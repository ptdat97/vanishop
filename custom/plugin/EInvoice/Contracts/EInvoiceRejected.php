<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Contracts;

use RuntimeException;

/**
 * Nhà cung cấp từ chối hoặc không phản hồi. `retryable` = lỗi tạm (mạng, bận) → hàng đợi thử lại; ngược lại = dữ liệu
 * sai (MST không hợp lệ…) → chờ nhân viên sửa. Thông điệp hiện cho nhân viên.
 */
final class EInvoiceRejected extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }

    public static function temporary(string $message): self
    {
        return new self($message, true);
    }

    public static function invalid(string $message): self
    {
        return new self($message, false);
    }
}
