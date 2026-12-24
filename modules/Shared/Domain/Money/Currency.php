<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Money;

/**
 * Tiền tệ ISO 4217 cùng số chữ số phần lẻ (minor unit exponent). Danh sách là tiêu chuẩn, không phải lựa chọn của cửa hàng:
 * cửa hàng bán bằng tiền tệ nào do thị trường ở Admin quyết định (ADR-061).
 */
final readonly class Currency
{
    /** Tiền tệ đang lưu hành (không gồm kim loại quý, quỹ và mã thử nghiệm). */
    private const string CODES = 'AED AFN ALL AMD AOA ARS AUD AWG AZN BAM BBD BDT BHD BIF BMD BND BOB BRL BSD BTN BWP BYN BZD CAD CDF CHF CLP CNY '
        .'COP CRC CUP CVE CZK DJF DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR '
        .'ILS INR IQD IRR ISK JMD JOD JPY KES KGS KHR KMF KPW KRW KWD KYD KZT LAK LBP LKR LRD LSL LYD MAD MDL MGA MKD MMK '
        .'MNT MOP MRU MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD OMR PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB RWF '
        .'SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TND TOP TRY TTD TWD TZS UAH UGX USD UYU '
        .'UZS VES VND VUV WST XAF XCD XCG XOF XPF YER ZAR ZMW ZWG';

    private const int DEFAULT_EXPONENT = 2;

    /** @var array<string, int> tiền tệ có số chữ số phần lẻ khác 2 */
    private const array EXPONENTS = [
        'BIF' => 0, 'CLP' => 0, 'DJF' => 0, 'GNF' => 0, 'ISK' => 0, 'JPY' => 0, 'KMF' => 0, 'KRW' => 0, 'PYG' => 0, 'RWF' => 0,
        'UGX' => 0, 'VND' => 0, 'VUV' => 0, 'XAF' => 0, 'XOF' => 0, 'XPF' => 0,
        'BHD' => 3, 'IQD' => 3, 'JOD' => 3, 'KWD' => 3, 'LYD' => 3, 'OMR' => 3, 'TND' => 3,
    ];

    private function __construct(
        public string $code,
        public int $exponent,
    ) {}

    public static function of(string $code): self
    {
        $code = strtoupper($code);

        if (preg_match('/^[A-Z]{3}$/', $code) !== 1 || ! str_contains(self::CODES, $code)) {
            throw new UnsupportedCurrency($code);
        }

        return new self($code, self::EXPONENTS[$code] ?? self::DEFAULT_EXPONENT);
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return explode(' ', self::CODES);
    }

    /**
     * Tiền tệ có số chữ số phần lẻ khác 2, cho nơi định dạng ở client.
     *
     * @return array<string, int>
     */
    public static function unusualExponents(): array
    {
        return self::EXPONENTS;
    }

    public static function vnd(): self
    {
        return self::of('VND');
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
