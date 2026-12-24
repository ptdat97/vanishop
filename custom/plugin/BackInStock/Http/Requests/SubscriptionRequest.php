<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Customer\Contracts\Customers;
use Modules\Shared\Contracts\PhoneNumberPolicy;
use Modules\Shared\Contracts\Settings;
use Plugin\BackInStock\BackInStockServiceProvider;

/**
 * Đăng ký chờ hàng — `POST x/vani-back-in-stock/subscriptions`. Ô nào nhận do cài đặt `enabled_channels`; ô không bật bị bỏ qua.
 * Khách đăng nhập gửi không kèm liên hệ thì dùng liên hệ của tài khoản.
 */
final class SubscriptionRequest extends FormRequest
{
    public const string EMAIL = 'email';

    public const string PHONE = 'phone';

    public const string BOTH = 'email_phone';

    protected function prepareForValidation(): void
    {
        $customerId = $this->customerId();
        if ($customerId === null || $this->filled('email') || $this->filled('phone')) {
            return;
        }
        $customer = app(Customers::class)->find($customerId);
        $this->merge(['email' => $customer?->email, 'phone' => $customer?->phone]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Settings $settings): array
    {
        $channels = (string) $settings->get(BackInStockServiceProvider::ID, 'enabled_channels', self::EMAIL);
        $email = ['nullable', 'string', 'email', 'max:190'];
        $phone = ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
            if (self::normalizedPhone($value) === null) {
                $fail(__('vani-back-in-stock::storefront.phone_invalid'));
            }
        }];

        return [
            'variant_id' => ['required', 'integer', 'min:1'],
            ...match ($channels) {
                self::PHONE => ['phone' => ['required', ...array_slice($phone, 1)]],
                self::BOTH => ['email' => ['required_without:phone', ...$email], 'phone' => $phone],
                default => ['email' => ['required', ...array_slice($email, 1)]],
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => __('vani-back-in-stock::storefront.email_required'),
            'email.email' => __('vani-back-in-stock::storefront.email_invalid'),
            'email.required_without' => __('vani-back-in-stock::storefront.contact_required'),
            'phone.required' => __('vani-back-in-stock::storefront.phone_required'),
        ];
    }

    public function email(): ?string
    {
        return ($this->validated('email') ?? '') === '' ? null : (string) $this->validated('email');
    }

    /** E.164 */
    public function phone(): ?string
    {
        return self::normalizedPhone($this->validated('phone'));
    }

    public function customerId(): ?int
    {
        $customer = $this->attributes->get('customer');

        return $customer === null ? null : (int) $customer->id;
    }

    private static function normalizedPhone(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? app(PhoneNumberPolicy::class)->normalize($value) : null;
    }
}
