<?php

namespace Tests\Support\SampleMarket;

use Modules\Shared\Contracts\PhoneNumberPolicy;

/**
 * Số di động và số bàn Việt Nam `0…`, `84…`, `+84…`; mang mã mặc định của cấu hình `vanishop.locale.phone_policy`.
 */
final class SamplePhonePolicy implements PhoneNumberPolicy
{
    public function code(): string
    {
        return 'vn';
    }

    public function normalize(string $input): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', $input);

        return preg_match('/^(?:84|0)([35789]\d{8}|2\d{9})$/', $digits, $match) === 1 ? '+84'.$match[1] : null;
    }

    public function national(string $e164): string
    {
        return str_starts_with($e164, '+84') ? '0'.substr($e164, 3) : $e164;
    }
}
