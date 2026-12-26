<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Modules\Customer\Contracts\Requests\ConsentRequest;
use Modules\Customer\Events\ConsentChanged;
use Modules\Shared\Support\StoreClock;

/**
 * Consent theo kênh liên lạc × mục đích. Cấp phải có nguồn + thời điểm; rút có hiệu lực ngay. Mọi thay đổi
 * ghi ledger `customer_consent_events` (append-only).
 */
final class ConsentService
{
    /**
     * Kênh consent = mã kênh liên lạc (`email`, `sms`, hoặc kênh plugin mới như `webpush`). Không giữ danh
     * sách cố định: plugin kênh mới dùng được consent mà không sửa Core.
     */
    public const string CHANNEL_PATTERN = ConsentRequest::CHANNEL_PATTERN;

    public const array PURPOSES = ConsentRequest::PURPOSES;

    /** Đồng ý với điều khoản và chính sách khi mở tài khoản: không phải kênh nhận tin, khách không bật/tắt ở phần Nhận tin. */
    public const string TERMS_CHANNEL = 'account';

    public const string TERMS_PURPOSE = 'terms';

    public function __construct(private readonly PolicyVersionService $policies) {}

    /**
     * @return list<array{channel: string, purpose: string, granted: bool, granted_at: ?string, revoked_at: ?string, source: string}>
     */
    public function all(int $customerId): array
    {
        return DB::table('customer_consents')->where('customer_id', $customerId)->orderBy('channel')->get()
            ->map(fn (object $row): array => [
                'channel' => (string) $row->channel, 'purpose' => (string) $row->purpose,
                'granted' => $row->revoked_at === null && $row->granted_at !== null,
                'granted_at' => StoreClock::iso($row->granted_at), 'revoked_at' => StoreClock::iso($row->revoked_at), 'source' => (string) $row->source,
            ])->all();
    }

    /**
     * Đồng ý nhận tin (không gồm đồng ý điều khoản).
     *
     * @return list<array{channel: string, purpose: string, granted: bool, granted_at: ?string, revoked_at: ?string, source: string}>
     */
    public function marketing(int $customerId): array
    {
        return array_values(array_filter($this->all($customerId), fn (array $consent): bool => $consent['purpose'] !== self::TERMS_PURPOSE));
    }

    /** Phiên bản chính sách đang áp dụng, ghi kèm đồng ý của khách; null = cửa hàng chưa công bố phiên bản nào. */
    public function currentTermsVersion(): ?int
    {
        return $this->policies->currentNumber();
    }

    /**
     * Khách đồng ý điều khoản ở phiên bản `$version`. Đã đồng ý bản đó hoặc bản mới hơn thì không ghi thêm.
     */
    public function acceptTerms(int $customerId, string $source, string $ip, ?int $version): void
    {
        $ip = $ip === '' ? null : $ip;
        DB::transaction(function () use ($customerId, $source, $ip, $version): void {
            $key = ['customer_id' => $customerId, 'channel' => self::TERMS_CHANNEL, 'purpose' => self::TERMS_PURPOSE];
            if ($this->set($customerId, self::TERMS_CHANNEL, self::TERMS_PURPOSE, true, $source, $ip, $version)) {
                return;
            }
            DB::table('customer_consents')->where($key)->lockForUpdate()->first();
            if ($version === null || $version <= ($this->acceptedTermsVersion($customerId) ?? 0)) {
                return;
            }
            DB::table('customer_consents')->where($key)->update(['granted_at' => now(), 'source' => $source, 'updated_at' => now()]);
            $this->record($key, true, $source, $ip, $version);
        });
    }

    /** Phiên bản khách đang đồng ý; null = chưa đồng ý, đã rút, hoặc đồng ý khi chưa có phiên bản nào. */
    public function acceptedTermsVersion(int $customerId): ?int
    {
        $latest = $this->termsEvents($customerId)->orderByDesc('id')->first(['action', 'policy_version']);

        return $latest?->action === 'granted' && $latest->policy_version !== null ? (int) $latest->policy_version : null;
    }

    /** Có thay đổi quan trọng mà khách chưa đồng ý. */
    public function mustAcceptTerms(int $customerId): bool
    {
        return $this->termsState($customerId)['required'];
    }

    /**
     * @return array{required: bool, accepted_version: ?int}
     */
    public function termsState(int $customerId): array
    {
        $accepted = $this->acceptedTermsVersion($customerId);
        $important = $this->policies->latestImportantNumber();

        return ['required' => $important !== null && ($accepted ?? 0) < $important, 'accepted_version' => $accepted];
    }

    /**
     * Các lần khách đồng ý điều khoản, mới nhất trước.
     *
     * @return list<array{version: ?int, accepted_at: ?string, source: string}>
     */
    public function termsHistory(int $customerId): array
    {
        return $this->termsEvents($customerId)->where('action', 'granted')->orderByDesc('id')->get(['policy_version', 'created_at', 'source'])
            ->map(fn (object $row): array => [
                'version' => $row->policy_version === null ? null : (int) $row->policy_version,
                'accepted_at' => StoreClock::iso($row->created_at), 'source' => (string) $row->source,
            ])->values()->all();
    }

    /** Hợp nhất khách: chuyển đồng ý đang có của khách nguồn mà khách đích chưa có (điều khoản: giữ phiên bản mới hơn). */
    public function copyGranted(int $sourceId, int $targetId, string $source): void
    {
        foreach ($this->all($sourceId) as $consent) {
            if (! $consent['granted']) {
                continue;
            }
            if ($consent['purpose'] === self::TERMS_PURPOSE) {
                $this->acceptTerms($targetId, $source, '', $this->acceptedTermsVersion($sourceId));
            } else {
                $this->set($targetId, $consent['channel'], $consent['purpose'], true, $source);
            }
        }
    }

    public function allows(int $customerId, string $channel, string $purpose): bool
    {
        return DB::table('customer_consents')->where(['customer_id' => $customerId, 'channel' => $channel, 'purpose' => $purpose])
            ->whereNotNull('granted_at')->whereNull('revoked_at')->exists();
    }

    /**
     * @return bool true = trạng thái thay đổi
     */
    public function set(int $customerId, string $channel, string $purpose, bool $granted, string $source, ?string $ip = null, ?int $policyVersion = null): bool
    {
        return DB::transaction(function () use ($customerId, $channel, $purpose, $granted, $source, $ip, $policyVersion): bool {
            $key = ['customer_id' => $customerId, 'channel' => $channel, 'purpose' => $purpose];
            $row = DB::table('customer_consents')->where($key)->lockForUpdate()->first();
            $current = $row !== null && $row->granted_at !== null && $row->revoked_at === null;
            if ($current === $granted) {
                return false;
            }

            $values = $granted
                ? ['granted_at' => now(), 'revoked_at' => null, 'source' => $source, 'updated_at' => now()]
                : ['revoked_at' => now(), 'source' => $source, 'updated_at' => now()];
            if ($row === null) {
                DB::table('customer_consents')->insert([...$key, ...$values, 'created_at' => now()]);
            } else {
                DB::table('customer_consents')->where('id', $row->id)->update($values);
            }

            $this->record($key, $granted, $source, $ip, $policyVersion);
            event(new ConsentChanged($customerId, $channel, $purpose, $granted));

            return true;
        });
    }

    public function revokeAll(int $customerId, string $source): void
    {
        foreach ($this->all($customerId) as $consent) {
            if ($consent['granted']) {
                $this->set($customerId, $consent['channel'], $consent['purpose'], false, $source);
            }
        }
    }

    private function termsEvents(int $customerId): Builder
    {
        return DB::table('customer_consent_events')->where('customer_id', $customerId)->where('purpose', self::TERMS_PURPOSE);
    }

    /**
     * @param  array{customer_id: int, channel: string, purpose: string}  $key
     */
    private function record(array $key, bool $granted, string $source, ?string $ip, ?int $policyVersion): void
    {
        DB::table('customer_consent_events')->insert([
            ...$key, 'action' => $granted ? 'granted' : 'revoked', 'policy_version' => $policyVersion, 'source' => $source, 'ip' => $ip,
            'correlation_id' => Context::get('correlation_id'), 'created_at' => now(),
        ]);
    }
}
