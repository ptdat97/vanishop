<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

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

    public function acceptTerms(int $customerId, string $source, string $ip): void
    {
        $this->set($customerId, self::TERMS_CHANNEL, self::TERMS_PURPOSE, true, $source, $ip === '' ? null : $ip);
    }

    public function allows(int $customerId, string $channel, string $purpose): bool
    {
        return DB::table('customer_consents')->where(['customer_id' => $customerId, 'channel' => $channel, 'purpose' => $purpose])
            ->whereNotNull('granted_at')->whereNull('revoked_at')->exists();
    }

    /**
     * @return bool true = trạng thái thay đổi
     */
    public function set(int $customerId, string $channel, string $purpose, bool $granted, string $source, ?string $ip = null): bool
    {
        return DB::transaction(function () use ($customerId, $channel, $purpose, $granted, $source, $ip): bool {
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

            DB::table('customer_consent_events')->insert([
                ...$key, 'action' => $granted ? 'granted' : 'revoked', 'source' => $source, 'ip' => $ip,
                'correlation_id' => Context::get('correlation_id'), 'created_at' => now(),
            ]);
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
}
