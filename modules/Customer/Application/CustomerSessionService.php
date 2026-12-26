<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Contracts\Data\ConsentRequirement;
use Modules\Customer\Contracts\Data\CustomerData;
use Modules\Shared\Contracts\Data\OtpIssued;

final class CustomerSessionService implements CustomerSessions
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AddressBook $addresses,
        private readonly RegistrationConsents $registrationConsents,
    ) {}

    public function registrationConsent(string $locale): ?ConsentRequirement
    {
        return $this->registrationConsents->current($locale);
    }

    public function register(string $email, string $password, string $fullName, string $phone, bool $marketingEmail = false, string $ip = '', ?string $device = null, bool $acceptTerms = false): array
    {
        return $this->auth->register($email, $password, $fullName, $phone, $marketingEmail, $ip, $device, $acceptTerms);
    }

    public function verifyRegistrationOtp(string $phone, string $code, ?string $device = null): array
    {
        $session = $this->auth->verifyRegistrationOtp($phone, $code, $device);

        return ['customer' => $session['customer'], 'token' => $session['token']];
    }

    public function verifyRegistration(string $token, ?string $device = null): array
    {
        $session = $this->auth->verifyRegistration($token, $device);

        return ['customer' => $session['customer'], 'token' => $session['token']];
    }

    public function loginWithPassword(string $email, string $password, string $ip, ?string $device = null): array
    {
        $session = $this->auth->loginWithPassword($email, $password, $ip, $device);

        return ['customer' => $session['customer'], 'token' => $session['token']];
    }

    public function phoneLoginEnabled(): bool
    {
        return $this->auth->phoneLoginEnabled();
    }

    public function requestLoginCode(string $phone, string $ip): OtpIssued
    {
        return $this->auth->requestLoginCode($phone, $ip);
    }

    public function loginWithCode(string $challengeId, string $code, ?string $device = null, bool $acceptTerms = false, string $ip = ''): array
    {
        $session = $this->auth->loginWithCode($challengeId, $code, $device, $acceptTerms, $ip);

        return ['customer' => $session['customer'], 'token' => $session['token']];
    }

    public function requestPasswordReset(string $email): void
    {
        $this->auth->requestPasswordReset($email);
    }

    public function resetPassword(string $email, string $token, string $password): void
    {
        $this->auth->resetPassword($email, $token, $password);
    }

    public function authenticate(string $token): ?CustomerData
    {
        $customer = $this->auth->authenticate($token);

        return $customer === null ? null : CustomerService::toData($customer);
    }

    public function logout(string $token): void
    {
        $this->auth->logout($token);
    }

    public function sendEmailVerification(int $customerId): bool
    {
        return $this->auth->sendEmailVerification($customerId);
    }

    public function verifyEmail(string $email, string $token): ?CustomerData
    {
        return $this->auth->verifyEmail($email, $token);
    }

    public function addresses(int $customerId): array
    {
        return $this->addresses->all($customerId);
    }
}
