<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Connection;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Plugin\ZaloZns\Persistence\Connection;

/**
 * Quyền gửi tin thay mặt Official Account (OAuth v4). Access token sống khoảng 25 giờ; refresh token sống 3 tháng, dùng đúng một
 * lần: làm mới xong phải lưu ngay token mới, và hai tiến trình không được cùng làm mới.
 */
final class ZaloAccount
{
    private const string OAUTH = 'https://oauth.zaloapp.com/v4/oa';

    private const int REFRESH_TOKEN_DAYS = 90;

    /** Làm mới sớm hơn hạn, tránh token hết hạn giữa lúc gửi. */
    private const int EARLY_SECONDS = 300;

    public function __construct(private readonly ZaloSettings $settings) {}

    public function connection(): ?Connection
    {
        $appId = $this->settings->appId();

        return $appId === '' ? null : Connection::query()->where('app_id', $appId)->first();
    }

    public function connected(): bool
    {
        return $this->settings->appSecret() !== '' && ! in_array($this->connection()?->refresh_token, [null, ''], true);
    }

    public function authorizationUrl(string $callbackUrl, string $state, string $verifier): string
    {
        return self::OAUTH.'/permission?'.http_build_query([
            'app_id' => $this->settings->appId(),
            'redirect_uri' => $callbackUrl,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'state' => $state,
        ]);
    }

    /** Đổi mã uỷ quyền (dùng một lần, sống 10 phút) lấy token. */
    public function connect(string $code, string $verifier, ?string $oaId): bool
    {
        $connection = Connection::query()->firstOrNew(['app_id' => $this->settings->appId()]);
        $connection->oa_id = $oaId;

        return $this->exchange($connection, ['code' => $code, 'grant_type' => 'authorization_code', 'code_verifier' => $verifier]);
    }

    public function disconnect(): void
    {
        $this->connection()?->update([
            'access_token' => null, 'refresh_token' => null, 'access_expires_at' => null, 'refresh_expires_at' => null, 'last_error' => null,
        ]);
    }

    /**
     * Access token còn dùng được, tự làm mới khi cần. `$rejected`: token Zalo vừa từ chối, không dùng lại.
     */
    public function accessToken(?string $rejected = null): ?string
    {
        $usable = fn (?Connection $connection): ?string => $connection !== null
            && $connection->access_token !== null
            && $connection->access_token !== $rejected
            && $connection->access_expires_at?->isAfter(now()->addSeconds(self::EARLY_SECONDS)) === true ? $connection->access_token : null;

        $current = $usable($this->connection());
        if ($current !== null) {
            return $current;
        }

        try {
            return Cache::lock('vani.zalo-zns.refresh.'.$this->settings->appId(), 30)->block(8, function () use ($usable): ?string {
                // Đọc lại sau khi có khoá: tiến trình khác có thể vừa làm mới xong.
                $connection = $this->connection();
                $current = $usable($connection);
                if ($current !== null || $connection === null || ($connection->refresh_token ?? '') === '') {
                    return $current;
                }

                return $this->exchange($connection, ['refresh_token' => $connection->refresh_token, 'grant_type' => 'refresh_token'])
                    ? $connection->access_token
                    : null;
            });
        } catch (LockTimeoutException) {
            return null;
        }
    }

    /**
     * @param  array<string, string|null>  $grant
     */
    private function exchange(Connection $connection, array $grant): bool
    {
        try {
            $response = Http::connectTimeout(3)->timeout(10)->asForm()->withHeaders(['secret_key' => $this->settings->appSecret()])
                ->post(self::OAUTH.'/access_token', ['app_id' => $this->settings->appId(), ...$grant]);
        } catch (ConnectionException) {
            return false;
        }

        $access = $response->json('access_token');
        $refresh = $response->json('refresh_token');
        if (! is_string($access) || $access === '' || ! is_string($refresh) || $refresh === '') {
            // Lỗi 5xx là tạm thời; Zalo trả mã lỗi nghĩa là phải cấp quyền lại — ghi để kiểm tra sức khoẻ báo cho nhân viên.
            if ($connection->exists && ! $response->serverError()) {
                $connection->update(['last_error' => mb_substr($response->json('error').' '.$response->json('error_name'), 0, 255)]);
            }

            return false;
        }

        $connection->fill([
            'access_token' => $access, 'refresh_token' => $refresh,
            'access_expires_at' => CarbonImmutable::now()->addSeconds((int) $response->json('expires_in', 3600)),
            'refresh_expires_at' => CarbonImmutable::now()->addDays(self::REFRESH_TOKEN_DAYS),
            'last_error' => null,
        ])->save();

        return true;
    }
}
