<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Support\Str;
use Modules\Customer\Contracts\AuthProvider;
use Modules\Customer\Contracts\AuthProviderFailed;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\Data\CustomerData;
use Modules\Customer\Contracts\Data\ExternalIdentity;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Support\DurableCache;

/**
 * Đăng nhập qua AuthProvider của plugin: `state` một lần (10 phút, gắn nhà cung cấp + redirect_uri), redirect_uri theo
 * danh sách cho phép, rồi ghép danh tính → token Bearer (AuthService::loginWithIdentity).
 */
final class SocialLogin
{
    private const int STATE_TTL = 600;

    public function __construct(
        private readonly Extensions $extensions,
        private readonly AuthService $auth,
    ) {}

    /**
     * @return list<array{code: string, label: string}>
     */
    public function providers(): array
    {
        return array_values(array_map(fn (AuthProvider $provider): array => ['code' => $provider->code(), 'label' => $provider->label()], $this->all()));
    }

    /**
     * @return array{url: string, state: string}
     */
    public function begin(string $provider, string $redirectUri): array
    {
        $implementation = $this->provider($provider);
        $this->assertRedirectAllowed($redirectUri);

        $state = Str::random(40);
        DurableCache::store()->put("vani:social-state:{$state}", ['provider' => $provider, 'redirect_uri' => $redirectUri], self::STATE_TTL);

        return ['url' => $implementation->authorizationUrl($state, $redirectUri), 'state' => $state];
    }

    /**
     * Phải mở tài khoản mà khách chưa đồng ý điều khoản → `customer.terms_required`; danh tính đã xác nhận được giữ theo `state` để
     * client hỏi khách rồi gọi lại với cùng `state` + `params` (mã của nhà cung cấp chỉ dùng được một lần).
     *
     * @param  array<string, string>  $params
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    public function complete(string $provider, string $state, array $params, ?string $device = null, bool $acceptTerms = false, string $ip = ''): array
    {
        $implementation = $this->provider($provider);
        $stored = DurableCache::store()->pull("vani:social-state:{$state}");
        if (! is_array($stored) || $stored['provider'] !== $provider) {
            throw CustomerRejected::socialState();
        }

        $proof = hash('sha256', (string) json_encode($params));
        if (isset($stored['identity'])) {
            $identity = hash_equals((string) $stored['proof'], $proof) ? new ExternalIdentity(...$stored['identity']) : throw CustomerRejected::socialState();
        } else {
            try {
                $identity = $implementation->resolve($params, (string) $stored['redirect_uri']);
            } catch (AuthProviderFailed) {
                throw CustomerRejected::socialFailed();
            }
        }
        if ($identity->provider !== $provider || trim($identity->subject) === '') {
            throw CustomerRejected::socialFailed();
        }

        try {
            return $this->auth->loginWithIdentity($identity, $device, $acceptTerms, $ip);
        } catch (CustomerRejected $rejected) {
            if ($rejected->errorCode() === CustomerRejected::TERMS_REQUIRED) {
                DurableCache::store()->put("vani:social-state:{$state}", [...$stored, 'identity' => get_object_vars($identity), 'proof' => $proof], self::STATE_TTL);
            }
            throw $rejected;
        }
    }

    private function provider(string $code): AuthProvider
    {
        return $this->all()[$code] ?? throw CustomerRejected::socialUnknown();
    }

    /**
     * @return array<string, AuthProvider>
     */
    private function all(): array
    {
        return $this->extensions->implementations(AuthProvider::TAG, AuthProvider::class);
    }

    private function assertRedirectAllowed(string $redirectUri): void
    {
        foreach ((array) config('vanishop.customer.auth_redirect_uris', []) as $prefix) {
            if ($prefix !== '' && str_starts_with($redirectUri, rtrim((string) $prefix, '/').'/')) {
                return;
            }
        }

        throw CustomerRejected::socialRedirect();
    }
}
