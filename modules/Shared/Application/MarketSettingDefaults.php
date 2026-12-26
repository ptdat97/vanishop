<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Closure;
use Modules\Shared\Contracts\SettingDefaults;
use Modules\Shared\Support\Countries;

/**
 * Mặc định của cài đặt `core` theo nước của cửa hàng. Danh sách nguồn do composition root cung cấp (Shared không phụ thuộc registry
 * của Extension). Không ghi nhớ kết quả: cài đặt được đọc từ lúc boot, trước khi mọi plugin đăng ký xong.
 */
final class MarketSettingDefaults
{
    /**
     * @param  Closure(): iterable<mixed>  $sources
     */
    public function __construct(private readonly Closure $sources) {}

    public function find(string $key): mixed
    {
        foreach (($this->sources)() as $source) {
            if ($source instanceof SettingDefaults && $source->countryCode() === Countries::store()) {
                $value = $source->defaults()[$key] ?? null;
                if ($value !== null) {
                    return $value;
                }
            }
        }

        return null;
    }
}
