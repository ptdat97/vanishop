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

    /** @var array<string, array<string, mixed>> tiền tố => giá trị theo khoá đầy đủ */
    private array $carried = [];

    public function active(): bool
    {
        return $this->active;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $run
     * @param  bool  $afterWrite  dùng lại giá trị vừa `carry()` ở bước ghi của chính request này; mặc định bắt đầu trống
     * @return T
     */
    public function run(Closure $run, bool $afterWrite = false): mixed
    {
        if ($this->active) {
            return $run();
        }
        $this->active = true;
        $this->memo = $afterWrite ? array_merge(...array_values($this->carried)) : [];
        $this->carried = [];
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

    /**
     * Trong phạm vi: thay giá trị đang nhớ bằng giá trị vừa ghi. Ngoài phạm vi: giữ lượt đọc gần nhất của `$prefix` cho `run(afterWrite: true)` trong cùng request (POST sửa giỏ xong rồi
     * dựng phản hồi). Chỉ giữ một lượt mỗi tiền tố nên job đọc nhiều lượt không phình bộ nhớ. Nơi ghi dữ liệu đó phải `forget()`.
     *
     * @param  array<int|string, mixed>  $values  id => giá trị, `null` = đã đọc và không có
     */
    public function carry(string $prefix, array $values): void
    {
        $keyed = [];
        foreach ($values as $id => $value) {
            $keyed[$prefix.$id] = $value;
        }
        if ($this->active) {
            $this->memo = [...$this->memo, ...$keyed];
        } else {
            $this->carried[$prefix] = $keyed;
        }
    }

    /** Bỏ giá trị đã nhớ có khoá bắt đầu bằng `$prefix` (dữ liệu vừa ghi trong request). */
    public function forget(string $prefix): void
    {
        unset($this->carried[$prefix]);
        foreach (array_keys($this->memo) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->memo[$key]);
            }
        }
    }
}
