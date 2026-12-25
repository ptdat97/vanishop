<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Phone;

use Modules\Shared\Contracts\PhoneNumberPolicy;

/**
 * Mặc định trung lập của Core: nhận số ở dạng quốc tế (`+84 912 345 678`, `0084912345678`). Composition root truyền mã gọi
 * nước của cửa hàng khi luật riêng của thị trường (plugin) không có hiệu lực: số trong nước bắt đầu bằng `0` ghép mã đó, để
 * cửa hàng vẫn nhận đơn. Chỉ kiểm độ dài; đầu số hợp lệ là việc của luật thị trường.
 */
final class InternationalPhonePolicy implements PhoneNumberPolicy
{
    public const string CODE = 'international';

    public function __construct(private readonly ?string $callingCode = null) {}

    public function code(): string
    {
        return self::CODE;
    }

    public function normalize(string $input): ?string
    {
        $compact = preg_replace('/[\s().\-]+/', '', trim($input)) ?? '';
        if (str_starts_with($compact, '00')) {
            $compact = '+'.substr($compact, 2);
        } elseif ($this->callingCode !== null && str_starts_with($compact, '0')) {
            $compact = "+{$this->callingCode}".substr($compact, 1);
        }

        return preg_match('/^\+[1-9]\d{6,14}$/', $compact) === 1 ? $compact : null;
    }

    public function national(string $e164): string
    {
        return $this->callingCode !== null && str_starts_with($e164, "+{$this->callingCode}")
            ? '0'.substr($e164, strlen($this->callingCode) + 1)
            : $e164;
    }
}
