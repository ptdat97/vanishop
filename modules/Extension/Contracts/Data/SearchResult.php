<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Một kết quả của `AdminSearchProvider`: tiêu đề, trang mở khi chọn, dòng phụ (trạng thái, SĐT đã che…) tuỳ chọn.
 */
#[PluginApi]
final readonly class SearchResult
{
    public function __construct(
        public string $title,
        public string $url,
        public ?string $subtitle = null,
    ) {}

    /**
     * @return array{title: string, url: string, subtitle: string|null}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'url' => $this->url, 'subtitle' => $this->subtitle];
    }
}
