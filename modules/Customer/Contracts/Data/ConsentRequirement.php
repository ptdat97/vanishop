<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Nội dung khách phải đồng ý khi mở tài khoản: link tài liệu theo ngôn ngữ đang xem và mã phiên bản đang áp dụng.
 */
#[PluginApi]
final readonly class ConsentRequirement
{
    /**
     * @param  list<array{label: string, url: string}>  $documents
     * @param  string|null  $version  tối đa 40 ký tự, ghi vào lịch sử đồng ý; null = tài liệu chưa có phiên bản
     */
    public function __construct(public array $documents, public ?string $version = null) {}
}
