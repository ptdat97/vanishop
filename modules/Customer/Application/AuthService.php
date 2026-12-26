<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Contracts\Data\ConsentRequirement;
use Modules\Customer\Contracts\Data\CustomerData;
use Modules\Customer\Contracts\Data\ExternalIdentity;
use Modules\Customer\Domain\CustomerStatus;
use Modules\Customer\Events\CustomerRegistered;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerAccessToken;
use Modules\Customer\Persistence\Models\CustomerIdentity;
use Modules\Shared\Contracts\Data\OtpIssued;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\DurableCache;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\StoreLocale;

/**
 * Đăng nhập khách. Mặc định của Core (0.5.12): **email + mật khẩu** — đăng ký chờ xác minh qua link email, tài khoản chỉ tạo
 * (hoặc nhận hồ sơ khách vãng lai cùng email) khi bấm link, nên không ai chiếm được lịch sử đơn của email không thuộc mình.
 * Phương thức khác do plugin thêm qua `AuthProvider`. Phiên API là personal access token của Sanctum (ADR-057).
 */
final class AuthService
{
    private const string REGISTRATION_KEY = 'vani:customer-registration:';

    private const string REGISTRATION_OTP_KEY = 'vani:customer-registration-otp:';

    /** Lần đăng nhập đã đúng mã nhưng chờ khách đồng ý điều khoản: khoá theo lần xác thực + mã, để không bắt nhập mã khác. */
    private const string PROVEN_PHONE_KEY = 'vani:customer-proven-phone:';

    private const int PROVEN_PHONE_TTL = 600;

    /** Cài đặt cửa hàng: xác minh khi đăng ký — `none` (tạo ngay) | `email` (link, mặc định) | `otp` (mã qua SĐT, cần plugin). */
    public const string VERIFICATION_SETTING = 'customer.registration_verification';

    /** Cài đặt cửa hàng: khách đăng nhập bằng mã gửi tới SĐT (mặc định tắt). */
    public const string PHONE_LOGIN_SETTING = 'customer.phone_login';

    public const string VERIFY_NONE = 'none';

    public const string VERIFY_EMAIL = 'email';

    public const string VERIFY_OTP = 'otp';

    /** Password broker của khách (config/auth.php): bảng `customer_password_reset_tokens`, hạn 60 phút. */
    public const string PASSWORD_BROKER = 'customers';

    /** Broker xác minh email đổi/thêm trong hồ sơ (config/auth.php): bảng `customer_email_verification_tokens`, 24 giờ. */
    public const string EMAIL_VERIFICATION_BROKER = 'customer_email_verifications';

    /** Số email đăng ký/đặt lại gửi tới một địa chỉ trong 10 phút (chống dùng cửa hàng để spam hộp thư). */
    private const int EMAILS_PER_ADDRESS = 3;

    public function __construct(
        private readonly OtpService $otp,
        private readonly CustomerService $customers,
        private readonly AccountEmails $emails,
        private readonly ConsentService $consents,
        private readonly Settings $settings,
        private readonly PasswordBrokerFactory $brokers,
        private readonly RegistrationConsents $registrationConsents,
        private readonly int $tokenTtlDays = 90,
        private readonly int $verifyTtlHours = 24,
    ) {}

    /**
     * Đăng ký (0.5.114): họ tên, email, SĐT, mật khẩu. Theo cài đặt `customer.registration_verification`:
     * - `none`: tạo tài khoản và đăng nhập ngay — trừ khi email/SĐT trùng hồ sơ khách vãng lai đã đặt hàng: khi đó phải xác minh
     *   (email trùng → link email; chỉ SĐT trùng → OTP nếu có kênh gửi tới SĐT, không thì link email) rồi mới nhận lịch sử đơn;
     * - `email`: giữ yêu cầu trong cache, gửi link xác minh (như trước);
     * - `otp`: gửi mã tới SĐT qua kênh của plugin; không có kênh tới SĐT, hoặc email trùng hồ sơ đã có đơn → link email.
     * Email/SĐT đã là tài khoản → `customer.email_taken` / `customer.phone_taken`; chưa đồng ý điều khoản → `customer.terms_required`.
     *
     * @return array{status: 'registered'|'verify_email'|'verify_otp', reason: 'setting'|'existing_customer'|null, email: string, phone: string, expires_in: int|null, channel: string|null, session: array{customer: CustomerData, token: string}|null}
     */
    public function register(string $email, string $password, string $fullName, string $phone, bool $marketingEmail = false, string $ip = '', ?string $device = null, bool $acceptTerms = false): array
    {
        $terms = $this->requiredTerms($acceptTerms);
        $email = self::normalizeEmail($email);
        $e164 = Phones::parse($phone)->e164 ?? throw CustomerRejected::phoneInvalid();
        $byEmail = $this->activeByEmail($email);
        if ($byEmail?->isRegistered() === true) {
            throw CustomerRejected::emailTaken();
        }
        $byPhone = $this->customers->activeByPhone($e164);
        if ($byPhone?->isRegistered() === true) {
            throw CustomerRejected::phoneTaken();
        }

        $pending = [
            'email' => $email, 'phone' => $e164, 'password' => Hash::make($password), 'full_name' => trim($fullName),
            'locale' => App::getLocale(), 'marketing_email' => $marketingEmail,
            // Link xác minh có thể được bấm sau khi chính sách đổi: giữ phiên bản khách đã đồng ý lúc gửi form.
            'accept_terms' => $terms !== null, 'policy_version' => $terms?->version, 'ip' => $ip,
        ];
        $mode = $this->verificationMode();
        $existing = $byEmail !== null || $byPhone !== null;
        $result = [
            'reason' => $existing ? CustomerSessions::REGISTRATION_REASON_EXISTING_CUSTOMER : CustomerSessions::REGISTRATION_REASON_SETTING,
            'email' => $email, 'phone' => $e164, 'expires_in' => null, 'channel' => null, 'session' => null,
        ];

        if ($mode === self::VERIFY_NONE && ! $existing) {
            $session = $this->completeRegistration($pending, null, $device);

            return ['status' => 'registered', ...$result, 'reason' => null, 'session' => ['customer' => $session['customer'], 'token' => $session['token']]];
        }

        $useOtp = $byEmail === null && ($mode === self::VERIFY_OTP || $mode === self::VERIFY_NONE) && $this->otp->canReachPhone($e164);
        if ($useOtp) {
            $sent = $this->otp->requestToPhone($e164, OtpPurpose::Register, $ip);
            DurableCache::store()->put(self::REGISTRATION_OTP_KEY.hash('sha256', $e164), $pending, now()->addSeconds($sent->expiresIn * 2));

            return ['status' => 'verify_otp', ...$result, 'expires_in' => $sent->expiresIn, 'channel' => $sent->channel];
        }

        $this->throttleEmails("customer-register:{$email}");
        $token = Str::random(64);
        DurableCache::store()->put(self::REGISTRATION_KEY.hash('sha256', $token), $pending, now()->addHours($this->verifyTtlHours));
        $this->emails->sendVerification($email, trim($fullName), $token, $this->verifyTtlHours);

        return ['status' => 'verify_email', ...$result, 'expires_in' => $this->verifyTtlHours * 3600];
    }

    /** Cách xác minh đang dùng; `otp` khi cửa hàng không có kênh gửi tới SĐT vẫn đi qua email (xem register). */
    public function verificationMode(): string
    {
        $mode = (string) $this->settings->get('core', self::VERIFICATION_SETTING, self::VERIFY_EMAIL);

        return in_array($mode, [self::VERIFY_NONE, self::VERIFY_EMAIL, self::VERIFY_OTP], true) ? $mode : self::VERIFY_EMAIL;
    }

    /**
     * Bấm link xác minh → tạo tài khoản (hoặc nhận hồ sơ khách vãng lai cùng email — email đã được chứng minh) và đăng nhập.
     * Link dùng một lần; sai/hết hạn → `customer.registration_link_invalid`.
     *
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    public function verifyRegistration(string $token, ?string $device = null): array
    {
        $pending = DurableCache::store()->pull(self::REGISTRATION_KEY.hash('sha256', $token));
        if (! is_array($pending) || ! isset($pending['email'], $pending['password'])) {
            throw CustomerRejected::registrationLinkInvalid();
        }

        return $this->completeRegistration($pending, 'email', $device);
    }

    /**
     * Mã OTP gửi tới SĐT lúc đăng ký (0.5.114) → tạo tài khoản (hoặc nhận hồ sơ khách vãng lai cùng SĐT) và đăng nhập.
     * Sai mã → `customer.otp_invalid`; hết hạn yêu cầu → `customer.registration_expired`.
     *
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    public function verifyRegistrationOtp(string $phone, string $code, ?string $device = null): array
    {
        $e164 = Phones::parse($phone)->e164 ?? throw CustomerRejected::phoneInvalid();
        $key = self::REGISTRATION_OTP_KEY.hash('sha256', $e164);
        if (! is_array(DurableCache::store()->get($key))) {
            throw CustomerRejected::registrationExpired();
        }
        $this->otp->verify($e164, OtpPurpose::Register, $code);
        $pending = DurableCache::store()->pull($key);
        if (! is_array($pending) || ! isset($pending['email'], $pending['password'])) {
            throw CustomerRejected::registrationExpired();
        }

        return $this->completeRegistration($pending, 'phone', $device);
    }

    /**
     * Tạo tài khoản từ yêu cầu đăng ký. `$proof`: thứ khách đã chứng minh sở hữu — `email` (link), `phone` (OTP), null (tự chấp
     * nhận). Chỉ hồ sơ khách vãng lai khớp thứ đã chứng minh mới được nhận (giữ lịch sử đơn); SĐT chưa chứng minh mà đang thuộc
     * hồ sơ khác thì tài khoản chưa có SĐT (khách thêm sau / đăng nhập OTP).
     *
     * @param  array<string, mixed>  $pending
     * @param  'email'|'phone'|null  $proof
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    private function completeRegistration(array $pending, ?string $proof, ?string $device): array
    {
        try {
            return DB::transaction(function () use ($pending, $proof, $device): array {
                $email = (string) $pending['email'];
                $phone = isset($pending['phone']) ? (string) $pending['phone'] : null;
                $byEmail = Customer::query()->where('email_normalized', $email)->lockForUpdate()->first();
                $byPhone = $phone === null ? null : Customer::query()->where('phone_active', $phone)->lockForUpdate()->first();
                if ($byEmail?->isRegistered() === true) {
                    throw CustomerRejected::emailTaken();
                }
                if ($byPhone?->isRegistered() === true) {
                    throw CustomerRejected::phoneTaken();
                }

                $target = match ($proof) {
                    'email' => $byEmail,
                    'phone' => $byPhone,
                    default => null,
                };
                if ($byEmail !== null && $byEmail->id !== $target?->id) {
                    // Email thuộc hồ sơ khác chưa được chứng minh (vd. vừa có đơn sau lúc đăng ký): không lấy email của người khác.
                    throw CustomerRejected::emailTaken();
                }
                if ($proof === null && $byPhone !== null) {
                    throw CustomerRejected::phoneTaken();
                }

                $locale = StoreLocale::isSupported((string) ($pending['locale'] ?? '')) ? (string) $pending['locale'] : null;
                $fullName = (string) ($pending['full_name'] ?? '');
                $attributes = ['password' => $pending['password'], 'registered_at' => now()]
                    + ($proof === 'email' ? ['email_verified_at' => now()] : [])
                    + ($proof === 'phone' ? ['phone_verified_at' => now()] : [])
                    // SĐT: hồ sơ nhận lại đã có SĐT (SĐT đặt hàng) thì giữ; SĐT đang thuộc hồ sơ khác chưa chứng minh thì bỏ.
                    + ($phone !== null && ($target->phone ?? null) === null && ($byPhone === null || $byPhone->id === $target?->id) ? ['phone' => $phone] : []);

                if ($target !== null) {
                    // Email tài khoản là email người đăng ký nhập: email cũ của hồ sơ vãng lai do người đặt hàng gõ, chưa ai
                    // chứng minh — giữ lại thì "quên mật khẩu" gửi link tới người đó. Email đổi → chưa xác minh (trừ khi vừa
                    // chứng minh bằng link email).
                    $emailChanged = self::normalizeEmail((string) $target->email) !== $email;
                    $target->update($attributes + ['email' => $email] + ($emailChanged && $proof !== 'email' ? ['email_verified_at' => null] : [])
                        + (($target->full_name ?? '') === '' && $fullName !== '' ? ['full_name' => $fullName] : []));
                    $customer = $target;
                } else {
                    $customer = Customer::query()->create($attributes + [
                        'public_id' => (string) Str::ulid(), 'email' => $email, 'status' => CustomerStatus::Active,
                        'full_name' => $fullName === '' ? null : $fullName, 'preferred_locale' => $locale,
                    ]);
                }
                if (($pending['marketing_email'] ?? false) === true) {
                    $this->consents->set($customer->id, 'email', 'marketing', true, 'storefront:register');
                }
                if (($pending['accept_terms'] ?? false) === true) {
                    $this->consents->acceptTerms($customer->id, 'storefront:register', (string) ($pending['ip'] ?? ''), $pending['policy_version'] ?? null);
                }
                event(new CustomerRegistered($customer->id, $customer->public_id, claimedGuestProfile: $target !== null));

                return $this->startSession($customer, $device);
            });
        } catch (UniqueConstraintViolationException) {
            throw CustomerRejected::emailTaken();
        }
    }

    /**
     * Đăng nhập bằng danh tính bên ngoài (AuthProvider). Ghép theo thứ tự: danh tính đã liên kết → email đã xác minh (khách
     * đang có, hồ sơ vãng lai, hoặc tạo tài khoản mới) → SĐT đã xác minh của khách đang có. Không có →
     * `customer.social_email_required`. Phải mở tài khoản mà khách chưa đồng ý điều khoản → `customer.terms_required`, không ghi gì.
     *
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    public function loginWithIdentity(ExternalIdentity $identity, ?string $device = null, bool $acceptTerms = false, string $ip = ''): array
    {
        return DB::transaction(function () use ($identity, $device, $acceptTerms, $ip): array {
            $linked = CustomerIdentity::query()->where('provider', $identity->provider)->where('subject', $identity->subject)->first();
            $customer = $linked === null ? null : Customer::query()->whereKey($linked->customer_id)->where('status', CustomerStatus::Active)->first();
            $emailVerified = $identity->emailVerified && $identity->email !== null && filter_var($identity->email, FILTER_VALIDATE_EMAIL) !== false;

            if ($customer === null) {
                $phone = $identity->phoneVerified ? Phones::parse((string) $identity->phone) : null;
                $customer = match (true) {
                    $emailVerified => $this->activeByEmail((string) $identity->email) ?? Customer::query()->create([
                        'public_id' => (string) Str::ulid(), 'email' => self::normalizeEmail((string) $identity->email), 'status' => CustomerStatus::Active,
                        'full_name' => $identity->fullName === null || trim($identity->fullName) === '' ? null : trim($identity->fullName),
                    ]),
                    $phone !== null => $this->customers->activeByPhone($phone->e164),
                    default => null,
                } ?? throw CustomerRejected::socialEmailRequired();

                CustomerIdentity::query()->updateOrCreate(
                    ['provider' => $identity->provider, 'subject' => $identity->subject],
                    ['customer_id' => $customer->id],
                );
            }

            $customer = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($emailVerified && $customer->email_verified_at === null && self::normalizeEmail((string) $customer->email) === self::normalizeEmail((string) $identity->email)) {
                $customer->update(['email_verified_at' => now()]);
            }
            if (! $customer->isRegistered()) {
                $terms = $this->requiredTerms($acceptTerms);
                if ($terms !== null) {
                    $this->consents->acceptTerms($customer->id, "social:{$identity->provider}", $ip, $terms->version);
                }
                $customer->update(['registered_at' => now()] + ($customer->phone !== null && $identity->phoneVerified ? ['phone_verified_at' => now()] : []));
                event(new CustomerRegistered($customer->id, $customer->public_id, claimedGuestProfile: $customer->orders_count > 0));
            }
            CustomerIdentity::query()->where('provider', $identity->provider)->where('subject', $identity->subject)->update(['last_used_at' => now()]);

            return $this->startSession($customer, $device);
        });
    }

    /**
     * Đăng nhập bằng email + mật khẩu (tài khoản đã đăng ký). Sai 5 lần/phút theo email + IP → `customer.too_many_attempts`.
     *
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    public function loginWithPassword(string $email, string $password, string $ip, ?string $device = null): array
    {
        $email = self::normalizeEmail($email);
        $key = "customer-login:{$email}|{$ip}";
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw CustomerRejected::tooManyAttempts(RateLimiter::availableIn($key));
        }

        $customer = $this->activeByEmail($email);
        if ($customer === null || ! $customer->isRegistered() || $customer->password === null || ! Hash::check($password, $customer->password)) {
            RateLimiter::hit($key, 60);
            throw CustomerRejected::invalidCredentials();
        }

        RateLimiter::clear($key);

        return $this->startSession($customer, $device);
    }

    /** Khách đăng nhập được bằng mã không: cửa hàng bật và đang có kênh tới SĐT. */
    public function phoneLoginEnabled(): bool
    {
        return (bool) $this->settings->get('core', self::PHONE_LOGIN_SETTING, false) && $this->otp->reachesPhones();
    }

    /**
     * Gửi mã đăng nhập. Không tra tài khoản: số có hay chưa có tài khoản nhận cùng câu trả lời (chống dò số).
     */
    public function requestLoginCode(string $phone, string $ip): OtpIssued
    {
        $this->assertPhoneLogin();

        return $this->otp->requestToPhone(Phones::parse($phone)->e164 ?? throw CustomerRejected::phoneInvalid(), OtpPurpose::Login, $ip);
    }

    /**
     * Đúng mã → đăng nhập; số chưa có hồ sơ thì tạo tài khoản, hồ sơ khách vãng lai cùng số thì thành tài khoản. Phải mở tài
     * khoản mà khách chưa đồng ý điều khoản → `customer.terms_required`; gọi lại với cùng mã và `$acceptTerms` trong 10 phút.
     * Chỉ người nhập đúng mã mới biết số chưa có tài khoản, nên không lộ thêm gì so với lúc xin mã.
     *
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    public function loginWithCode(string $challengeId, string $code, ?string $device = null, bool $acceptTerms = false, string $ip = ''): array
    {
        $this->assertPhoneLogin();
        $key = self::PROVEN_PHONE_KEY.hash('sha256', "{$challengeId}|{$code}");
        $proven = DurableCache::store()->get($key);
        $phone = is_string($proven) ? $proven : $this->otp->verifyChallenge(OtpPurpose::Login, $challengeId, $code);
        try {
            $session = $this->sessionForProvenPhone($phone, $device, $acceptTerms, $ip);
        } catch (UniqueConstraintViolationException) {
            // Hồ sơ cùng số vừa được tạo ở nơi khác (đặt hàng, đăng ký): đọc lại, mã đã dùng nên không bắt khách nhập lại.
            $session = $this->sessionForProvenPhone($phone, $device, $acceptTerms, $ip);
        } catch (CustomerRejected $rejected) {
            if ($proven === null && $rejected->errorCode() === CustomerRejected::TERMS_REQUIRED) {
                DurableCache::store()->put($key, $phone, self::PROVEN_PHONE_TTL);
            }
            throw $rejected;
        }
        DurableCache::store()->forget($key);

        return $session;
    }

    /**
     * Mã xác minh SĐT trên hồ sơ của khách đã đăng nhập.
     */
    public function requestPhoneCode(int $customerId, string $ip): OtpIssued
    {
        return $this->otp->requestToPhone($this->unverifiedPhone(Customer::query()->findOrFail($customerId)), OtpPurpose::VerifyPhone, $ip);
    }

    public function verifyPhone(int $customerId, string $code): CustomerData
    {
        $phone = $this->unverifiedPhone(Customer::query()->findOrFail($customerId));
        $this->otp->verify($phone, OtpPurpose::VerifyPhone, $code);
        // Điều kiện `phone`: số trên hồ sơ vừa đổi thì không đánh dấu nhầm số mới.
        Customer::query()->whereKey($customerId)->where('phone', $phone)->update(['phone_verified_at' => now()]);

        return CustomerService::toData(Customer::query()->findOrFail($customerId));
    }

    /**
     * Quên mật khẩu: gửi link đặt lại (Password broker `customers`) nếu email là tài khoản đã đăng ký. Không báo email có
     * tồn tại hay không (chống dò tài khoản) — kể cả khi bị giới hạn tần suất.
     */
    public function requestPasswordReset(string $email): void
    {
        $email = self::normalizeEmail($email);
        $customer = $this->activeByEmail($email);
        if ($customer === null || ! $customer->isRegistered() || RateLimiter::tooManyAttempts("customer-reset:{$email}", self::EMAILS_PER_ADDRESS)) {
            return;
        }
        RateLimiter::hit("customer-reset:{$email}", 600);

        $this->broker(self::PASSWORD_BROKER)->sendResetLink(['email_normalized' => $email], function (Customer $customer, string $token) use ($email): void {
            $this->emails->sendPasswordReset($email, $customer->full_name, $token, (int) config('auth.passwords.'.self::PASSWORD_BROKER.'.expire'));
        });
    }

    /**
     * Đặt mật khẩu mới bằng link email (dùng một lần): thu hồi mọi phiên cũ; link chứng minh sở hữu email nên email được
     * đánh dấu đã xác minh. Email đã đổi sau khi gửi link, tài khoản bị khoá/gộp → link không còn hiệu lực.
     */
    public function resetPassword(string $email, string $token, string $password): void
    {
        $status = DB::transaction(fn (): string => $this->broker(self::PASSWORD_BROKER)->reset(
            ['email_normalized' => self::normalizeEmail($email), 'token' => $token, 'password' => $password],
            function (Customer $customer, string $password): void {
                $customer->update(['password' => $password, 'email_verified_at' => $customer->email_verified_at ?? now()]);
                $this->revokeAll($customer->id);
            },
        ));
        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw CustomerRejected::passwordResetInvalid();
        }
    }

    /**
     * Nhập lại mật khẩu cho thao tác nhạy cảm (xoá tài khoản). Chưa có mật khẩu → `customer.password_required`.
     */
    public function confirmPassword(int $customerId, string $password): void
    {
        $customer = Customer::query()->findOrFail($customerId);
        if ($customer->password === null) {
            throw CustomerRejected::passwordRequired();
        }
        $key = "customer-confirm:{$customerId}";
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw CustomerRejected::tooManyAttempts(RateLimiter::availableIn($key));
        }
        if (! Hash::check($password, $customer->password)) {
            RateLimiter::hit($key, 60);
            throw CustomerRejected::passwordMismatch();
        }
        RateLimiter::clear($key);
    }

    /** Token phiên (Sanctum, ADR-057) → khách; sai/hết hạn/khách không còn hoạt động → null. */
    public function authenticate(string $token): ?Customer
    {
        $record = $token === '' ? null : CustomerAccessToken::findToken($token)?->load('tokenable');
        if (! $record instanceof CustomerAccessToken || ! $record->isUsableByCustomer()) {
            return null;
        }
        $record->forceFill(['last_used_at' => now()])->save();

        /** @var Customer */
        return $record->tokenable;
    }

    public function logout(string $token): void
    {
        $record = $token === '' ? null : CustomerAccessToken::findToken($token);
        if ($record instanceof CustomerAccessToken && $record->tokenable instanceof Customer) {
            $record->delete();
        }
    }

    public function revokeAll(int $customerId): void
    {
        $this->tokensOf($customerId)->delete();
    }

    public function setPassword(int $customerId, ?string $current, string $new, ?string $keepToken = null): void
    {
        $customer = Customer::query()->findOrFail($customerId);
        if ($customer->password !== null && ($current === null || ! Hash::check($current, $customer->password))) {
            throw CustomerRejected::passwordMismatch();
        }
        $kept = $keepToken === null || $keepToken === '' ? null : CustomerAccessToken::findToken($keepToken);

        DB::transaction(function () use ($customer, $new, $kept): void {
            $customer->update(['password' => $new]);
            $this->tokensOf($customer->id)->when($kept instanceof CustomerAccessToken, fn (Builder $query) => $query->whereKeyNot($kept->getKey()))->delete();
        });
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Link xác minh email hiện tại của tài khoản (broker `customer_email_verifications`, 24 giờ): token khoá theo email,
     * link mới thay link cũ.
     */
    public function sendEmailVerification(int $customerId): bool
    {
        $customer = Customer::query()->find($customerId);
        if ($customer === null || $customer->email === null || $customer->email === '' || $customer->email_verified_at !== null) {
            return false;
        }
        $email = self::normalizeEmail($customer->email);
        $this->throttleEmails("customer-email-verify:{$email}");

        $token = $this->broker(self::EMAIL_VERIFICATION_BROKER)->createToken($customer);
        $this->emails->sendEmailChangeVerification($customer->email, $customer->full_name, $token, intdiv((int) config('auth.passwords.'.self::EMAIL_VERIFICATION_BROKER.'.expire'), 60));

        return true;
    }

    /** Link dùng một lần; email của tài khoản đã đổi tiếp, tài khoản không còn hoạt động, token sai/hết hạn → null. */
    public function verifyEmail(string $email, string $token): ?CustomerData
    {
        return DB::transaction(function () use ($email, $token): ?CustomerData {
            $customer = Customer::query()->where('email_normalized', self::normalizeEmail($email))->lockForUpdate()->first();
            $broker = $this->broker(self::EMAIL_VERIFICATION_BROKER);
            if ($customer === null || ! $broker->tokenExists($customer, $token)) {
                return null;
            }
            $broker->deleteToken($customer);
            if ($customer->email_verified_at === null) {
                $customer->update(['email_verified_at' => now()]);
            }

            return CustomerService::toData($customer->refresh());
        });
    }

    private function assertPhoneLogin(): void
    {
        if (! $this->phoneLoginEnabled()) {
            throw CustomerRejected::phoneLoginDisabled();
        }
    }

    private function unverifiedPhone(Customer $customer): string
    {
        return $customer->phone === null || $customer->phone_verified_at !== null ? throw CustomerRejected::phoneAlreadyVerified() : $customer->phone;
    }

    /**
     * Tài khoản đã đăng ký mà số chưa xác minh thì từ chối: người khác có thể đã đăng ký trước bằng số này, cho vào là đưa khách
     * vào tài khoản người đó vẫn giữ mật khẩu.
     *
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    private function sessionForProvenPhone(string $phone, ?string $device, bool $acceptTerms, string $ip): array
    {
        return DB::transaction(function () use ($phone, $device, $acceptTerms, $ip): array {
            $customer = Customer::query()->where('phone_active', $phone)->lockForUpdate()->first();
            if ($customer?->isRegistered() === true) {
                return $customer->phone_verified_at === null ? throw CustomerRejected::phoneNotVerified() : $this->startSession($customer, $device);
            }
            $terms = $this->requiredTerms($acceptTerms);

            $proven = ['registered_at' => now(), 'phone_verified_at' => now()];
            $claimed = $customer !== null;
            if ($customer !== null) {
                // Email do người đặt đơn vãng lai gõ, chưa ai chứng minh: giữ lại thì "quên mật khẩu" gửi link tới người đó.
                $customer->update($proven + ($customer->email_verified_at === null ? ['email' => null] : []));
            } else {
                $customer = Customer::query()->create($proven + [
                    'public_id' => (string) Str::ulid(), 'phone' => $phone, 'status' => CustomerStatus::Active, 'preferred_locale' => App::getLocale(),
                ]);
            }
            if ($terms !== null) {
                $this->consents->acceptTerms($customer->id, 'storefront:phone_login', $ip, $terms->version);
            }
            event(new CustomerRegistered($customer->id, $customer->public_id, claimedGuestProfile: $claimed));

            return $this->startSession($customer, $device);
        });
    }

    /** Điều khoản phải ghi đồng ý cho tài khoản sắp mở; null = cửa hàng không yêu cầu. Yêu cầu mà khách chưa đồng ý → từ chối. */
    private function requiredTerms(bool $accepted): ?ConsentRequirement
    {
        $terms = $this->registrationConsents->current(App::getLocale());

        return $terms === null || $accepted ? $terms : throw CustomerRejected::termsRequired();
    }

    private function broker(string $name): PasswordBroker
    {
        /** @var PasswordBroker */
        return $this->brokers->broker($name);
    }

    private function activeByEmail(string $email): ?Customer
    {
        return Customer::query()->where('email_normalized', self::normalizeEmail($email))->first();
    }

    private function throttleEmails(string $key): void
    {
        if (RateLimiter::tooManyAttempts($key, self::EMAILS_PER_ADDRESS)) {
            throw CustomerRejected::tooManyAttempts(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 600);
    }

    /**
     * @return Builder<CustomerAccessToken>
     */
    private function tokensOf(int $customerId): Builder
    {
        return CustomerAccessToken::query()->where('tokenable_type', (new Customer)->getMorphClass())->where('tokenable_id', $customerId);
    }

    /**
     * @return array{customer: CustomerData, token: string, customer_id: int}
     */
    private function startSession(Customer $customer, ?string $device): array
    {
        $token = $customer->createToken(mb_substr($device ?? 'storefront', 0, 64), ['*'], now()->addDays($this->tokenTtlDays))->plainTextToken;
        $customer->update(['last_login_at' => now()]);

        return ['customer' => CustomerService::toData($customer), 'token' => $token, 'customer_id' => $customer->id];
    }
}
