<?php

declare(strict_types=1);

namespace Plugin\BankTransfer\Domain;

/**
 * Nội dung mã VietQR (chuẩn EMVCo của NAPAS, chuyển nhanh tới số tài khoản) có sẵn số tiền và nội dung chuyển khoản.
 * Mỗi trường là `mã 2 số + độ dài 2 số + giá trị`, cuối chuỗi là CRC-16.
 */
final class VietQrPayload
{
    private const string NAPAS = 'A000000727';

    private const string TO_ACCOUNT = 'QRIBFTTA';

    private const string VND = '704';

    /** Giới hạn của chuẩn cho trường nội dung chuyển khoản. */
    private const int MAX_CONTENT = 25;

    /**
     * null khi dữ liệu không đưa vào mã được mà giữ nguyên: thà không có QR còn hơn QR sai tài khoản hay sai nội dung.
     */
    public static function build(string $bin, string $accountNumber, int $amount, string $content): ?string
    {
        // Nhân viên hay gõ số tài khoản có dấu cách, chấm hoặc gạch.
        $account = (string) preg_replace('/[\s.\-]+/', '', $accountNumber);
        if (preg_match('/^\d{6}$/', $bin) !== 1 || preg_match('/^[A-Za-z0-9]{1,19}$/', $account) !== 1 || $amount <= 0
            || strlen($content) > self::MAX_CONTENT || preg_match('/^[A-Za-z0-9 \-]+$/', $content) !== 1) {
            return null;
        }

        $payload = self::field('00', '01')
            .self::field('01', '12') // mã dùng cho một giao dịch, có số tiền
            .self::field('38', self::field('00', self::NAPAS)
                .self::field('01', self::field('00', $bin).self::field('01', $account))
                .self::field('02', self::TO_ACCOUNT))
            .self::field('53', self::VND)
            .self::field('54', (string) $amount)
            .self::field('58', 'VN')
            .self::field('62', self::field('08', $content))
            .'6304';

        return $payload.self::crc($payload);
    }

    private static function field(string $id, string $value): string
    {
        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /** CRC-16/CCITT-FALSE: đa thức 0x1021, khởi đầu 0xFFFF. */
    private static function crc(string $data): string
    {
        $crc = 0xFFFF;
        foreach (str_split($data) as $char) {
            $crc ^= ord($char) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) !== 0 ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
