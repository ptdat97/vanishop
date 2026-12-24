<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\Customers;
use Modules\Customer\Contracts\Data\CustomerData;
use Modules\Customer\Domain\CustomerStatus;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Shared\Domain\Phone\InvalidPhoneNumber;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\StoreLocale;

final class CustomerService implements Customers
{
    public function find(int $customerId): ?CustomerData
    {
        $customer = Customer::query()->find($customerId);

        return $customer === null ? null : self::toData($customer);
    }

    public function hasConsent(int $customerId, string $channel, string $purpose): bool
    {
        return app(ConsentService::class)->allows($customerId, $channel, $purpose);
    }

    public function idByPhone(string $e164): ?int
    {
        return $this->activeByPhone($e164)?->id;
    }

    /**
     * Khách vãng lai đặt hàng: đơn gắn hồ sơ theo SĐT liên hệ (kể cả khi SĐT đó đã là tài khoản). SĐT chưa có hồ sơ mà email
     * liên hệ là email **đã xác minh** của một tài khoản → đơn vào lịch sử của tài khoản đó (0.5.12; không ghi SĐT vào tài khoản).
     * Còn lại → tạo hồ sơ ẩn theo SĐT.
     */
    public function resolveForCheckout(string $phone, string $fullName, ?string $email): int
    {
        // Checkout đã kiểm số theo nước giao (ADR-061 §6): ở đây chỉ đọc lại, có thể là số nước ngoài.
        $e164 = (Phones::recognize($phone) ?? throw new InvalidPhoneNumber($phone))->e164;
        $email = $email === null ? '' : mb_strtolower(trim($email));
        $existing = $this->activeByPhone($e164);
        if ($email !== '' && $existing === null) {
            $account = Customer::query()->where('email_normalized', $email)->whereNotNull('registered_at')->whereNotNull('email_verified_at')->first();
            if ($account !== null) {
                return $account->id;
            }
        }

        // Đã tra theo SĐT ở trên: chỉ tạo khi chưa có (không tra lại).
        $customer = $existing ?? $this->createByPhone($e164, $fullName);

        // Bổ sung tên/email chỉ cho hồ sơ ẩn: người đặt hàng chưa chứng minh gì, không được ghi vào tài khoản đã đăng ký
        // (email lạ trên tài khoản → "quên mật khẩu" gửi link chiếm tài khoản tới người đặt).
        if ($customer->isRegistered()) {
            return $customer->id;
        }
        $changes = [];
        if (($customer->full_name ?? '') === '' && trim($fullName) !== '') {
            $changes['full_name'] = trim($fullName);
        }
        if ($customer->email === null && $email !== '' && ! $this->emailInUse($email, $customer->id)) {
            $changes['email'] = $email;
        }
        if ($changes !== []) {
            try {
                $customer->update($changes);
            } catch (UniqueConstraintViolationException) {
                // Đơn song song cùng email vừa ghi email đó cho hồ sơ khác: email liên hệ vẫn nằm trên đơn.
                unset($changes['email']);
                if ($changes !== []) {
                    $customer->update($changes);
                }
            }
        }

        return $customer->id;
    }

    /**
     * Khách đang hoạt động có SĐT này; chưa có thì tạo profile ẩn. An toàn khi hai request cùng tạo (unique phone_active).
     */
    public function findOrCreateByPhone(string $e164, ?string $fullName = null): Customer
    {
        return $this->activeByPhone($e164) ?? $this->createByPhone($e164, $fullName);
    }

    public function activeByPhone(string $e164): ?Customer
    {
        return Customer::query()->where('phone_active', $e164)->first();
    }

    /**
     * Tạo profile ẩn cho SĐT chưa có khách đang hoạt động; request song song vừa tạo trước → trả khách đó.
     */
    private function createByPhone(string $e164, ?string $fullName): Customer
    {
        try {
            // Savepoint riêng: lỗi trùng khoá không làm hỏng transaction bên ngoài. Gọi ngoài transaction (checkout):
            // tự thử lại khi deadlock do nhiều request cùng chèn một SĐT.
            return DB::transaction(fn (): Customer => Customer::query()->create([
                'public_id' => (string) Str::ulid(),
                'phone' => $e164,
                'full_name' => $fullName === null || trim($fullName) === '' ? null : trim($fullName),
                'status' => CustomerStatus::Active,
            ]), 3);
        } catch (UniqueConstraintViolationException) {
            return $this->activeByPhone($e164) ?? throw CustomerRejected::notFound();
        }
    }

    public function emailInUse(string $email, ?int $exceptId = null): bool
    {
        return Customer::query()->where('email_normalized', mb_strtolower(trim($email)))
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))->exists();
    }

    /**
     * @param  array{full_name?: ?string, email?: ?string, birth_date?: ?string, gender?: ?string}  $attributes
     */
    public function updateProfile(int $customerId, array $attributes): CustomerData
    {
        $customer = Customer::query()->findOrFail($customerId);
        if (array_key_exists('email', $attributes)) {
            $email = $attributes['email'] === null ? null : mb_strtolower(trim($attributes['email']));
            if ($email !== null && $email !== '' && $this->emailInUse($email, $customer->id)) {
                throw CustomerRejected::emailTaken();
            }
            $attributes['email'] = $email === '' ? null : $email;
            if ($attributes['email'] !== $customer->email) {
                // Email mới chưa được chứng minh sở hữu: không dùng để gộp đơn cho tới khi khách bấm link xác minh (nơi gọi gửi
                // link qua CustomerSessions::sendEmailVerification) hoặc đặt lại mật khẩu qua link.
                $attributes['email_verified_at'] = null;
            }
        }

        // Khách sửa hồ sơ ở trang/ứng dụng ngôn ngữ nào thì đó là ngôn ngữ khách dùng (ADR-038 §8).
        $locale = App::getLocale();
        if (StoreLocale::isSupported($locale)) {
            $attributes['preferred_locale'] = $locale;
        }

        try {
            $customer->update($attributes);
        } catch (UniqueConstraintViolationException) {
            throw CustomerRejected::emailTaken();
        }

        return self::toData($customer->fresh() ?? $customer);
    }

    public static function toData(Customer $customer): CustomerData
    {
        return new CustomerData(
            $customer->id, $customer->public_id, $customer->phone, $customer->email, $customer->full_name, $customer->status->value,
            $customer->isRegistered(), $customer->birth_date?->format('Y-m-d'), $customer->gender, $customer->password !== null,
            $customer->preferred_locale, $customer->email !== null && $customer->email_verified_at !== null,
        );
    }
}
