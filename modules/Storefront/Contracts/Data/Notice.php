<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts\Data;

use InvalidArgumentException;
use Modules\Shared\Contracts\PluginApi;

/**
 * Một câu thông báo ở trang sản phẩm hoặc giỏ (`notices[]`, ADR-065 §4). Mọi client in cùng một khuôn; chữ thuần, đã dịch.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
final readonly class Notice
{
    public const array TONES = ['neutral', 'accent', 'success', 'warning', 'danger'];

    /**
     * @param  string  $code  mã ổn định trong plugin (`low_stock`); API trả `<tính năng>.<code>`
     * @param  list<int>|null  $variantIds  trang sản phẩm: chỉ hiện khi khách đang chọn một trong các SKU này; null = luôn hiện
     * @param  int  $order  nhỏ đứng trước
     */
    public function __construct(
        public string $code,
        public string $text,
        public string $tone = 'neutral',
        public ?array $variantIds = null,
        public int $order = 100,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $code) !== 1 || ! in_array($tone, self::TONES, true)) {
            throw new InvalidArgumentException("Thông báo storefront sai mã [{$code}] hoặc sắc thái [{$tone}].");
        }
    }
}
