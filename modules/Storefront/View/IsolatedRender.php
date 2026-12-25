<?php

declare(strict_types=1);

namespace Modules\Storefront\View;

use Closure;
use Illuminate\View\Factory;
use Throwable;

/**
 * Render phần tử của plugin nằm giữa trang đang dựng (slot). Khi một view ném lỗi, Laravel xoá mọi trạng thái dựng trang
 * (section, component, stack, bộ đếm render) kể cả của các view bao ngoài; ở đây khôi phục trạng thái trước lúc gọi rồi ném lại lỗi, để
 * nơi gọi bỏ đúng phần tử hỏng và phần còn lại của trang vẫn đủ.
 */
final readonly class IsolatedRender
{
    public function __construct(private Factory $views) {}

    /**
     * @param  Closure(): string  $render
     */
    public function run(Closure $render): string
    {
        // Trạng thái của Factory là protected và không có API lưu/khôi phục: đọc, ghi trong phạm vi của chính lớp đó.
        $state = Closure::bind(fn (): array => get_object_vars($this), $this->views, Factory::class)();
        try {
            return $render();
        } catch (Throwable $exception) {
            Closure::bind(function () use ($state): void {
                foreach ($state as $property => $value) {
                    $this->{$property} = $value;
                }
            }, $this->views, Factory::class)();

            throw $exception;
        }
    }
}
