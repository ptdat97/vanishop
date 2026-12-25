<?php

declare(strict_types=1);

namespace Plugin\BankTransfer\Domain;

/**
 * Ngân hàng nhận chuyển nhanh bằng mã VietQR: mã ngắn => [tên hiển thị, mã BIN của NAPAS].
 * Danh sách nằm trong mã nguồn vì gần như không đổi; ngân hàng mới thì thêm một dòng.
 */
final class Banks
{
    private const array ALL = [
        'ABB' => ['ABBANK', '970425'],
        'ACB' => ['ACB', '970416'],
        'VBA' => ['Agribank', '970405'],
        'BAB' => ['BacABank', '970409'],
        'BVB' => ['BaoVietBank', '970438'],
        'BIDV' => ['BIDV', '970418'],
        'VCCB' => ['BVBank (VietCapitalBank)', '970454'],
        'CAKE' => ['CAKE', '546034'],
        'CIMB' => ['CIMB', '422589'],
        'COOPBANK' => ['COOPBANK', '970446'],
        'EIB' => ['Eximbank', '970431'],
        'HDB' => ['HDBank', '970437'],
        'IVB' => ['IndovinaBank', '970434'],
        'KBANK' => ['KBank', '668888'],
        'KLB' => ['KienLongBank', '970452'],
        'KBHCM' => ['KookminHCM', '970463'],
        'KBHN' => ['KookminHN', '970462'],
        'LPB' => ['LPBank', '970449'],
        'MB' => ['MBBank', '970422'],
        'MBV' => ['MBV (OceanBank)', '970414'],
        'MSB' => ['MSB', '970426'],
        'NAB' => ['NamABank', '970428'],
        'NCB' => ['NCB', '970419'],
        'OCB' => ['OCB', '970448'],
        'PGB' => ['PGBank', '970430'],
        'PVCB' => ['PVcomBank', '970412'],
        'STB' => ['Sacombank', '970403'],
        'SGICB' => ['SaigonBank', '970400'],
        'SCB' => ['SCB', '970429'],
        'SEAB' => ['SeABank', '970440'],
        'SHB' => ['SHB', '970443'],
        'SHBVN' => ['ShinhanBank', '970424'],
        'TCB' => ['Techcombank', '970407'],
        'TIMO' => ['Timo', '963388'],
        'TPB' => ['TPBank', '970423'],
        'UBANK' => ['Ubank', '546035'],
        'CBB' => ['VCBNeo (CBBank)', '970444'],
        'VIB' => ['VIB', '970441'],
        'VAB' => ['VietABank', '970427'],
        'VIETBANK' => ['VietBank', '970433'],
        'VCB' => ['Vietcombank', '970436'],
        'ICB' => ['VietinBank', '970415'],
        'VPB' => ['VPBank', '970432'],
        'WVN' => ['Woori', '970457'],
    ];

    /** @return array<string, string> mã ngắn => tên, cho ô chọn trong Admin */
    public static function options(): array
    {
        return array_map(static fn (array $bank): string => $bank[0], self::ALL);
    }

    public static function name(string $code): ?string
    {
        return self::ALL[$code][0] ?? null;
    }

    public static function bin(string $code): ?string
    {
        return self::ALL[$code][1] ?? null;
    }
}
