<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts;

use Modules\Customer\Contracts\Data\PolicyVersionData;

/**
 * Service contract: phiên bản điều khoản và chính sách của cửa hàng. Bên giữ nội dung (Storefront) chụp lại rồi công bố; đồng ý
 * của khách ghi kèm số phiên bản. Bản đã công bố không sửa, không xoá được.
 */
interface PolicyVersions
{
    /** Phiên bản mới nhất; null = chưa công bố lần nào. */
    public function current(): ?PolicyVersionData;

    /**
     * Nội dung giống phiên bản mới nhất.
     *
     * @param  array<string, list<array{label: string, url: string, html: ?string}>>  $documents
     */
    public function isCurrent(array $documents): bool;

    /**
     * Công bố phiên bản mới, có hiệu lực ngay. `$important` = khách đã có tài khoản phải đồng ý lại.
     * Không có tài liệu nào có nội dung → `customer.policy_empty`; giống phiên bản mới nhất → `customer.policy_unchanged`, trừ khi
     * chuyển bản đó từ thay đổi nhỏ thành quan trọng.
     *
     * @param  array<string, list<array{label: string, url: string, html: ?string}>>  $documents
     */
    public function publish(array $documents, bool $important, ?string $note = null): PolicyVersionData;

    /**
     * Danh sách phiên bản, mới nhất trước (không kèm nội dung).
     *
     * @return array{data: list<array{number: int, important: bool, note: ?string, published_at: string}>, total: int}
     */
    public function history(int $page, int $perPage): array;
}
