<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Modules\Extension\Contracts\Data\SearchResult;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.admin.search`): một nhóm kết quả trong bảng lệnh Ctrl+K của Admin (đơn, sản phẩm, khách…).
 * Core kiểm tra `permission()`, gọi `search()` khi nhân viên gõ từ 2 ký tự (lỗi → bỏ nhóm đó, ghi log kèm plugin) và vẽ kết
 * quả. Tìm nhanh bằng index (mã chính xác, SĐT, tiền tố) — không quét toàn bảng; che liên hệ khi nhân viên thiếu quyền xem.
 */
#[PluginApi]
interface AdminSearchProvider
{
    public const string TAG = 'vani.admin.search';

    /** Mã ổn định (snake_case), duy nhất trong các nhóm đang bật. */
    public function key(): string;

    /** Tên nhóm hiện trên bảng lệnh ("Đơn hàng"). */
    public function label(): string;

    /** Quyền cần có để thấy nhóm; null = mọi nhân viên vào được Admin. */
    public function permission(): ?string;

    /** Thứ tự nhóm (nhỏ trước). */
    public function order(): int;

    /**
     * @param  string  $term  từ khoá đã cắt khoảng trắng, ít nhất 2 ký tự
     * @return list<SearchResult> tối đa `$limit` kết quả, khớp nhất trước
     */
    public function search(string $term, int $limit): array;
}
