<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts\Data;

use InvalidArgumentException;
use Modules\Shared\Contracts\PluginApi;

/**
 * Nhãn ngắn ở thẻ và trang sản phẩm (`badges[]`, ADR-065 §4). Mọi client in cùng một khuôn; chữ thuần, đã dịch.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
final readonly class Badge
{
    public const array TONES = ['neutral', 'primary', 'accent', 'success', 'info', 'warning', 'danger', 'dark'];

    /**
     * @param  string  $code  mã ổn định trong plugin (`low_stock`); API trả `<tính năng>.<code>`
     * @param  string|null  $suffix  phần ngắn luôn hiện đủ khi `$label` bị rút gọn (số suất còn lại)
     * @param  string|null  $color  màu nền `#rrggbb` nhân viên chọn, thay màu của `$tone`; chữ trên nền là màu trắng
     * @param  int  $order  nhỏ đứng trước
     */
    public function __construct(
        public string $code,
        public string $label,
        public string $tone = 'neutral',
        public ?string $suffix = null,
        public ?string $color = null,
        public int $order = 100,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $code) !== 1 || ! in_array($tone, self::TONES, true)) {
            throw new InvalidArgumentException("Nhãn storefront sai mã [{$code}] hoặc sắc thái [{$tone}].");
        }
        if ($color !== null && preg_match('/\A#[0-9a-f]{6}\z/i', $color) !== 1) {
            throw new InvalidArgumentException("Màu nhãn storefront phải dạng #rrggbb, nhận [{$color}].");
        }
    }
}
