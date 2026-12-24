<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Modules\Shared\Application\Phone\InternationalPhonePolicy;
use Modules\Shared\Contracts\PhoneNumberPolicy;
use Modules\Shared\Domain\Phone\InvalidPhoneNumber;
use Modules\Shared\Domain\Phone\PhoneNumber;

/**
 * Đọc số điện thoại người dùng nhập theo luật của một nước (PhoneNumberPolicy). Không nêu nước → luật của cửa hàng
 * (`vanishop.locale.phone_policy`). Nước khác → policy có mã trùng mã nước viết thường, không có thì chỉ nhận số dạng `+…`
 * (ADR-061 §6). Composition root chọn policy.
 */
final class Phones
{
    public static function parse(string $input, ?string $country = null): ?PhoneNumber
    {
        $policy = app()->make(PhoneNumberPolicy::class, $country === null ? [] : ['country' => $country]);
        $e164 = $policy->normalize($input);

        return $e164 === null ? null : PhoneNumber::of($e164, $policy->national($e164));
    }

    /**
     * Số đã lưu hoặc đang tra cứu, có thể của khách nước ngoài: luật của cửa hàng trước, không khớp thì nhận dạng `+…`.
     * Không dùng để kiểm số khách khai (đăng ký, đăng nhập): cửa hàng chỉ gửi OTP theo luật của mình.
     */
    public static function recognize(string $input): ?PhoneNumber
    {
        $number = self::parse($input);
        if ($number !== null) {
            return $number;
        }
        $e164 = (new InternationalPhonePolicy)->normalize($input);

        return $e164 === null ? null : PhoneNumber::of($e164);
    }

    /**
     * Số để hiển thị / điền sẵn vào ô nhập: dạng trong nước theo luật thị trường ("+84912345678" → "0912345678").
     * Dữ liệu lưu (E.164) không đổi. Chuỗi không đọc được là số điện thoại thì giữ nguyên; null → "".
     */
    public static function display(?string $phone): string
    {
        return $phone === null || $phone === '' ? '' : (self::parse($phone)?->national() ?? $phone);
    }

    /**
     * @throws InvalidPhoneNumber
     */
    public static function fromString(string $input, ?string $country = null): PhoneNumber
    {
        return self::parse($input, $country) ?? throw new InvalidPhoneNumber($input);
    }
}
