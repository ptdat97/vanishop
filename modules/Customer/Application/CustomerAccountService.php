<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Support\Facades\URL;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\Data\CustomerData;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Extension\Facades\Hook;
use Modules\Shared\Contracts\Data\OtpIssued;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Shared\Support\StoreLocale;

final class CustomerAccountService implements CustomerAccounts
{
    public function __construct(
        private readonly CustomerService $customers,
        private readonly AuthService $auth,
        private readonly AddressBook $addresses,
        private readonly AccountLifecycle $lifecycle,
        private readonly PersonalDataFile $dataFile,
        private readonly ConsentService $consents,
        private readonly OtpService $otp,
        private readonly PolicyVersionService $policies,
    ) {}

    public function updateProfile(int $customerId, array $attributes): CustomerData
    {
        $attributes = Hook::filter('vani.service.customer.profile_attributes', $attributes, $customerId);

        return $this->customers->updateProfile($customerId, array_intersect_key($attributes, array_flip(['full_name', 'email', 'birth_date', 'gender'])));
    }

    public function setPassword(int $customerId, ?string $current, string $new, ?string $keepToken = null): void
    {
        $this->auth->setPassword($customerId, $current, $new, $keepToken);
    }

    public function canVerifyPhone(CustomerData $customer): bool
    {
        return $customer->phone !== null && ! $customer->phoneVerified && $this->otp->canReachPhone($customer->phone);
    }

    public function requestPhoneCode(int $customerId, string $ip): OtpIssued
    {
        return $this->auth->requestPhoneCode($customerId, $ip);
    }

    public function verifyPhone(int $customerId, string $code): CustomerData
    {
        return $this->auth->verifyPhone($customerId, $code);
    }

    public function address(int $customerId, int $addressId): ?array
    {
        foreach ($this->addresses->all($customerId) as $address) {
            if ($address['id'] === $addressId) {
                return $address;
            }
        }

        return null;
    }

    public function addAddress(int $customerId, array $data): array
    {
        return $this->addresses->add($customerId, $data);
    }

    public function updateAddress(int $customerId, int $addressId, array $data): array
    {
        return $this->addresses->update($customerId, $addressId, $data);
    }

    public function deleteAddress(int $customerId, int $addressId): void
    {
        $this->addresses->delete($customerId, $addressId);
    }

    public function personalDataFile(int $customerId): string
    {
        return $this->dataFile->write($customerId);
    }

    public function deletionBlockers(int $customerId): array
    {
        return $this->lifecycle->deletionBlockers($customerId);
    }

    public function requestDeletionCode(int $customerId, string $ip): array
    {
        return $this->lifecycle->requestDeletionCode($customerId, $ip);
    }

    public function deleteAccount(int $customerId, ?string $password = null, ?string $code = null): void
    {
        $this->lifecycle->deleteOwnAccount($customerId, $password, $code);
    }

    public function marketingConsents(int $customerId): array
    {
        return $this->consents->marketing($customerId);
    }

    public function mustAcceptTerms(int $customerId): bool
    {
        return $this->consents->mustAcceptTerms($customerId);
    }

    public function terms(int $customerId, string $locale): array
    {
        $current = $this->policies->current();

        return [
            ...$this->consents->termsState($customerId),
            'current' => $current === null ? null : [
                'version' => $current->number, 'published_at' => $current->publishedAt, 'note' => $current->note,
                'documents' => $current->documents[$locale] ?? $current->documents[StoreLocale::default()] ?? array_values($current->documents)[0] ?? [],
            ],
        ];
    }

    public function acceptTerms(int $customerId, int $version, string $source, ?string $ip = null): void
    {
        if ($version !== $this->policies->currentNumber()) {
            throw CustomerRejected::termsOutdated();
        }
        $this->consents->acceptTerms($customerId, $source, (string) $ip, $version);
    }

    public function marketingConsent(int $customerId, string $channel): bool
    {
        return $this->consents->allows($customerId, $channel, 'marketing');
    }

    public function setMarketingConsent(int $customerId, string $channel, bool $granted, string $source, ?string $ip = null): void
    {
        $this->consents->set($customerId, $channel, 'marketing', $granted, $source, $ip);
    }

    public function unsubscribeUrl(int $customerId, string $channel): string
    {
        $publicId = (string) Customer::query()->whereKey($customerId)->value('public_id');
        $origin = StorefrontOrigin::url();
        $template = (string) (config('vanishop.customer.email_auth.unsubscribe_url') ?? ($origin === null ? '' : $origin.'/huy-nhan-tin/{token}'));
        if (str_contains($template, '{token}')) {
            return str_replace('{token}', rawurlencode(self::unsubscribeToken($publicId, $channel)), $template);
        }

        return URL::signedRoute('storefront.account.unsubscribe', ['customer' => $publicId, 'channel' => $channel]);
    }

    public function unsubscribeByToken(string $token, ?string $ip = null): string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || ! hash_equals(self::unsubscribeToken($parts[0], $parts[1]), $token)
            || preg_match('/^[a-z][a-z0-9_]{1,31}$/', $parts[1]) !== 1 || ! $this->unsubscribe($parts[0], $parts[1], $ip)) {
            throw CustomerRejected::unsubscribeInvalid();
        }

        return $parts[1];
    }

    /**
     * `<mã công khai>.<kênh>.<HMAC>` — không hết hạn như link có chữ ký cũ; đổi APP_KEY thì link cũ hết dùng.
     */
    private static function unsubscribeToken(string $customerPublicId, string $channel): string
    {
        $signature = substr(hash_hmac('sha256', "unsubscribe|{$customerPublicId}|{$channel}", (string) config('app.key')), 0, 40);

        return "{$customerPublicId}.{$channel}.{$signature}";
    }

    public function unsubscribe(string $customerPublicId, string $channel, ?string $ip = null): bool
    {
        $customerId = Customer::query()->where('public_id', $customerPublicId)->value('id');
        if ($customerId === null) {
            return false;
        }
        $this->consents->set((int) $customerId, $channel, 'marketing', false, 'unsubscribe_link', $ip);

        return true;
    }
}
