<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

use Closure;
use InvalidArgumentException;

/**
 * Một phần cache nhân viên xoá riêng được ở Admin → Hệ thống → Tác vụ vận hành → Bộ nhớ đệm. Chỉ khai dữ liệu **tính lại
 * được** ở lượt đọc kế tiếp; token, phiên, bản xem trước (store `durable`) không khai ở đây.
 *
 * `clear` bỏ dữ liệu đã nhớ **và** cache trang dựng từ dữ liệu đó — nhân viên bấm xong là khách thấy bản mới. Phải xong trong
 * vài giây, không gọi dịch vụ ngoài. `label`, `description` là khoá dịch.
 */
final readonly class CacheGroup
{
    /** Trang khách xem. */
    public const string PAGES = 'pages';

    /** Dữ liệu hệ thống nhớ để khỏi đọc lại database. */
    public const string DATA = 'data';

    public const array SECTIONS = [self::PAGES, self::DATA];

    /**
     * @param  Closure(): void  $clear
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $section,
        public Closure $clear,
    ) {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $key) !== 1) {
            throw new InvalidArgumentException("Mã phần cache không hợp lệ: {$key}");
        }
        if (! in_array($section, self::SECTIONS, true)) {
            throw new InvalidArgumentException("Nhóm phần cache không hợp lệ: {$section}");
        }
    }
}
