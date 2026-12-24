<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Shared\Contracts\Data\Market;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Persistence\Models\MarketRecord;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;
use RuntimeException;
use Throwable;

/**
 * Đọc thị trường: nạp một lần mỗi request/job (scoped), dòng dữ liệu cache theo khoá có phiên bản như `DatabaseSettings`
 * nên trang công khai không tốn thêm truy vấn. Cache lỗi thì đọc thẳng DB.
 */
final class MarketDirectory implements Markets
{
    /** Tag cache trang: đổi cấu hình thị trường thì mọi trang đã dùng thị trường hết hiệu lực. */
    public const string PAGE_TAG = 'markets';

    private const string VERSION_KEY = 'vani:markets:version';

    private const int TTL_SECONDS = 86400;

    /** @var list<Market>|null */
    private ?array $markets = null;

    /** Vừa đổi trong request này: đọc thẳng DB tới hết request. */
    private bool $changed = false;

    public function __construct(private readonly Cache $cache, private readonly PageCacheTags $pageTags) {}

    public function all(): array
    {
        $this->pageTags->add(self::PAGE_TAG);

        return $this->markets ??= array_map(fn (array $row): Market => new Market(
            $row['code'],
            $row['currency'] ?? StoreCurrency::code(),
            $row['locale'] ?? StoreLocale::default(),
            $row['countries'],
            $row['default'],
            $row['active'],
        ), $this->changed ? $this->rows() : $this->cachedRows());
    }

    public function active(): array
    {
        return array_values(array_filter($this->all(), fn (Market $market): bool => $market->isActive));
    }

    public function default(): Market
    {
        foreach ($this->all() as $market) {
            if ($market->isDefault) {
                return $market;
            }
        }

        throw new RuntimeException('Bảng markets thiếu thị trường mặc định: chạy lại migration.');
    }

    public function currencies(): array
    {
        $configured = array_filter($this->all(), fn (Market $market): bool => $market->countries !== []);

        return array_values(array_unique([StoreCurrency::code(), ...array_map(fn (Market $market): string => $market->currencyCode, $configured)]));
    }

    public function find(string $code): ?Market
    {
        return array_find($this->active(), fn (Market $market): bool => $market->code === $code);
    }

    public function forLocale(string $locale): Market
    {
        return array_find($this->active(), fn (Market $market): bool => $market->defaultLocale === $locale) ?? $this->default();
    }

    public function forCountry(string $countryCode): ?Market
    {
        return array_find($this->active(), fn (Market $market): bool => in_array(strtoupper($countryCode), $market->countries, true));
    }

    /** Dữ liệu vừa đổi: request này đọc lại DB, request khác bỏ cache sau khi commit. */
    public function changed(): void
    {
        $this->markets = null;
        $this->changed = true;
        DB::afterCommit(fn () => self::invalidate($this->cache));
    }

    public static function invalidate(Cache $cache): void
    {
        try {
            $cache->forever(self::VERSION_KEY, Str::random(16));
        } catch (Throwable) {
            // Chưa có store (lúc cài đặt) — không có gì để bỏ.
        }
    }

    /**
     * @return list<array{code: string, currency: string|null, locale: string|null, countries: list<string>, default: bool, active: bool}>
     */
    private function cachedRows(): array
    {
        try {
            $version = $this->cache->get(self::VERSION_KEY);
            if (! is_string($version)) {
                $this->cache->add(self::VERSION_KEY, Str::random(16));
                $version = (string) $this->cache->get(self::VERSION_KEY);
            }

            return $this->cache->remember("vani:markets:{$version}", self::TTL_SECONDS, fn (): array => $this->rows());
        } catch (Throwable) {
            return $this->rows();
        }
    }

    /**
     * @return list<array{code: string, currency: string|null, locale: string|null, countries: list<string>, default: bool, active: bool}>
     */
    private function rows(): array
    {
        $countries = DB::table('market_countries')->orderBy('country_code')->get(['market_id', 'country_code'])->groupBy('market_id');

        return MarketRecord::query()->orderByDesc('is_default')->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (MarketRecord $row): array => [
                'code' => $row->code, 'currency' => $row->currency_code, 'locale' => $row->default_locale,
                'countries' => $countries->get($row->id, collect())->pluck('country_code')->map(strval(...))->values()->all(),
                'default' => $row->is_default, 'active' => $row->is_active,
            ])->values()->all();
    }
}
