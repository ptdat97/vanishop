<?php

declare(strict_types=1);

namespace Modules\Shared\Context;

use Closure;

/**
 * Phạm vi request chỉ đọc (§6b L93): trang/API GET công khai, trang giỏ, `/_vani/phien` — dữ liệu đọc nhiều lần trong một
 * request (giỏ theo `public_id`, khuyến mãi đang chạy, voucher theo mã) được nhớ trong phạm vi và dùng lại. Ngoài phạm vi
 * (POST, job, trả về từ cổng thanh toán) luôn đọc mới. Chỉ mở cho request không ghi dữ liệu nghiệp vụ. Đăng ký `scoped`.
 */
final class ReadOnlyRequest
{
    private bool $active = false;

    /** @var array<string, mixed> */
    private array $memo = [];

    public function active(): bool
    {
        return $this->active;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $run
     * @return T
     */
    public function run(Closure $run): mixed
    {
        if ($this->active) {
            return $run();
        }
        $this->active = true;
        try {
            return $run();
        } finally {
            $this->active = false;
            $this->memo = [];
        }
    }

    /**
     * Trong phạm vi: tính một lần theo khoá, lần sau dùng lại. Ngoài phạm vi: luôn tính.
     *
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public function remember(string $key, Closure $compute): mixed
    {
        if (! $this->active) {
            return $compute();
        }
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $compute();
        }

        return $this->memo[$key];
    }

    /**
     * Như `remember` cho nhiều khoá: một lượt `$load` cho các id chưa nhớ; id `$load` không trả về được nhớ là null.
     *
     * @template T
     *
     * @param  list<int|string>  $ids
     * @param  Closure(list<int|string>): array<int|string, T>  $load
     * @return array<int|string, T|null>
     */
    public function rememberMany(string $prefix, array $ids, Closure $load): array
    {
        if (! $this->active) {
            return $load($ids);
        }
        $missing = array_values(array_filter($ids, fn (int|string $id): bool => ! array_key_exists($prefix.$id, $this->memo)));
        if ($missing !== []) {
            $loaded = $load($missing);
            foreach ($missing as $id) {
                $this->memo[$prefix.$id] = $loaded[$id] ?? null;
            }
        }

        $found = [];
        foreach ($ids as $id) {
            $found[$id] = $this->memo[$prefix.$id];
        }

        return $found;
    }

    /** Bỏ giá trị đã nhớ có khoá bắt đầu bằng `$prefix` (dữ liệu vừa ghi trong request). */
    public function forget(string $prefix): void
    {
        foreach (array_keys($this->memo) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->memo[$key]);
            }
        }
    }
}
