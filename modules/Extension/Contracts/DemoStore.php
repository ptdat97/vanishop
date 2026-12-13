<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Dữ liệu demo của cửa hàng mà `DemoContent` dựa vào: sản phẩm, ảnh, danh mục, khách và nhóm khách đã seed. Seeder của
 * dự án cung cấp bản cài đặt và truyền vào `DemoContent::seed()`; Core không đăng ký binding. Test của plugin tự viết
 * bản giả.
 */
#[PluginApi]
interface DemoStore
{
    /**
     * Sản phẩm demo, theo thứ tự tạo.
     *
     * @return list<int>
     */
    public function productIds(): array;

    /**
     * Id của các sản phẩm đang bán có mã trong `$codes`; mã không có hoặc không bán thì không có trong kết quả.
     *
     * @param  list<string>  $codes
     * @return array<string, int> mã sản phẩm => id
     */
    public function activeProductIds(array $codes): array;

    /**
     * Ảnh chung của sản phẩm demo đang bán, bỏ sản phẩm không có ảnh.
     *
     * @return array<string, list<int>> mã sản phẩm => id ảnh trong Thư viện ảnh
     */
    public function productImages(): array;

    /**
     * Ảnh đầu tiên của `$count` sản phẩm, bỏ qua `$offset` sản phẩm đầu.
     *
     * @return list<int>
     */
    public function covers(int $count, int $offset = 0): array;

    public function categoryId(string $slug): ?int;

    public function customerId(string $email): ?int;

    public function customerGroupId(string $code): ?int;
}
