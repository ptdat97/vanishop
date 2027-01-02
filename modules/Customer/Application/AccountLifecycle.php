<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Support\Facades\DB;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Customer\Domain\CustomerStatus;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerAddress;
use Modules\Customer\Persistence\Models\CustomerIdentity;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Ordering\Contracts\OrderWriter;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Support\StoreClock;

/**
 * Hợp nhất khách trùng, ẩn danh hoá (quyền xoá của chủ thể dữ liệu) và xuất dữ liệu cá nhân.
 */
final class AccountLifecycle
{
    public function __construct(
        private readonly OrderWriter $orders,
        private readonly CustomerOrders $customerOrders,
        private readonly ConsentService $consents,
        private readonly AuthService $auth,
        private readonly CustomerStats $stats,
        private readonly AuditLogger $audit,
        private readonly CurrentContext $context,
        private readonly OtpService $otp,
        private readonly Extensions $extensions,
        private readonly PluginDirectory $plugins,
    ) {}

    /**
     * Việc còn dở chặn khách tự xoá tài khoản — do module/plugin sở hữu dữ liệu trả qua hook `vani.customer.before_delete`.
     *
     * @return list<array{type: string, reference: string, label: string}>
     */
    public function deletionBlockers(int $customerId): array
    {
        $blockers = [];
        foreach (Hook::collect('vani.customer.before_delete', $customerId) as $blocker) {
            if (is_array($blocker) && isset($blocker['type'], $blocker['reference'])) {
                $blockers[] = ['type' => (string) $blocker['type'], 'reference' => (string) $blocker['reference'], 'label' => (string) ($blocker['label'] ?? $blocker['reference'])];
            }
        }

        return $blockers;
    }

    /**
     * Khách tự xoá tài khoản (quyền xoá dữ liệu): còn việc dở thì từ chối trước khi kiểm mật khẩu; nhập lại mật khẩu (chưa
     * có → `customer.password_required`, đặt mật khẩu trước); rồi ẩn danh hoá (thu hồi mọi phiên, rút consent có ghi ledger).
     */
    /**
     * Mã một lần xác nhận xoá tài khoản, gửi tới liên hệ trên hồ sơ (kênh email của Core khi có email, hoặc kênh của plugin).
     *
     * @return array{channel: string, expires_in: int}
     */
    public function requestDeletionCode(int $customerId, string $ip): array
    {
        $customer = Customer::query()->find($customerId) ?? throw CustomerRejected::notFound();
        if (($blockers = $this->deletionBlockers($customerId)) !== []) {
            throw CustomerRejected::deletionBlocked($blockers);
        }

        $sent = $this->otp->requestForCustomer($customer->id, $customer->phone, $customer->email, $customer->full_name, OtpPurpose::DeleteAccount, $ip);

        return ['channel' => $sent->channel, 'expires_in' => $sent->expiresIn];
    }

    /**
     * Xác nhận bằng mật khẩu hiện tại hoặc mã một lần (`requestDeletionCode`).
     */
    public function deleteOwnAccount(int $customerId, ?string $password = null, ?string $code = null): void
    {
        $customer = Customer::query()->find($customerId) ?? throw CustomerRejected::notFound();
        if (($blockers = $this->deletionBlockers($customerId)) !== []) {
            throw CustomerRejected::deletionBlocked($blockers);
        }

        if ($code !== null && $code !== '') {
            $this->otp->verifyForCustomer($customer->id, $customer->phone, OtpPurpose::DeleteAccount, $code);
        } elseif ($password !== null && $password !== '') {
            $this->auth->confirmPassword($customerId, $password);
        } else {
            throw CustomerRejected::passwordRequired();
        }
        $this->anonymize($customerId, 'customer_request');
    }

    /**
     * Chuyển đơn, địa chỉ, consent của khách nguồn sang khách đích; nguồn thành `merged` (giải phóng SĐT/email).
     * Không mất đơn: đơn chuyển trong cùng transaction.
     */
    public function merge(int $sourceId, int $targetId): int
    {
        if ($sourceId === $targetId) {
            throw CustomerRejected::mergeInvalid(__('customer::texts.account_lifecycle.customer_cannot_merged_itself'));
        }

        $moved = DB::transaction(function () use ($sourceId, $targetId): int {
            $locked = Customer::query()->whereIn('id', [$sourceId, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked[$sourceId] ?? throw CustomerRejected::notFound();
            $target = $locked[$targetId] ?? throw CustomerRejected::notFound();
            if (! $source->isActive() || ! $target->isActive()) {
                throw CustomerRejected::mergeInvalid(__('customer::texts.account_lifecycle.only_two_active_customers_merged'));
            }

            $moved = $this->orders->reassignCustomer($sourceId, $targetId);
            CustomerAddress::query()->where('customer_id', $sourceId)->update(['customer_id' => $targetId, 'is_default' => false]);
            CustomerIdentity::query()->where('customer_id', $sourceId)->update(['customer_id' => $targetId]);

            $this->consents->copyGranted($sourceId, $targetId, "merge:{$source->public_id}");

            $source->update(['status' => CustomerStatus::Merged, 'merged_into_id' => $targetId]);
            $target->update(array_filter([
                'email' => $target->email ?? $source->email,
                'full_name' => $target->full_name ?? $source->full_name,
                'registered_at' => $target->registered_at ?? $source->registered_at,
            ], fn (mixed $value): bool => $value !== null));
            $this->auth->revokeAll($sourceId);
            $this->stats->recompute($sourceId);
            $this->stats->recompute($targetId);

            $this->audit->record('customer.merged', 'customer', $targetId, ['source' => $source->public_id, 'orders' => $moved]);
            event(new CustomerMerged($sourceId, $targetId, $moved));

            return $moved;
        });

        return $moved;
    }

    /**
     * Ẩn danh hoá: xoá thông tin cá nhân trên hồ sơ, địa chỉ, phiên đăng nhập; rút mọi consent. Đơn hàng giữ
     * snapshot theo nghĩa vụ kế toán/thuế (security §quyền chủ thể dữ liệu).
     */
    public function anonymize(int $customerId, string $source): void
    {
        DB::transaction(function () use ($customerId, $source): void {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first() ?? throw CustomerRejected::notFound();
            if ($customer->status === CustomerStatus::Anonymized) {
                return;
            }

            $this->consents->revokeAll($customerId, "anonymize:{$source}");
            CustomerAddress::query()->where('customer_id', $customerId)->delete();
            CustomerIdentity::query()->where('customer_id', $customerId)->delete();
            $this->auth->revokeAll($customerId);
            $customer->update([
                'status' => CustomerStatus::Anonymized, 'phone' => null, 'email' => null, 'full_name' => null, 'birth_date' => null,
                'gender' => null, 'password' => null, 'meta' => null,
            ]);

            $this->audit->record('customer.anonymized', 'customer', $customerId, ['source' => $source]);
            event(new CustomerAnonymized($customerId));
        });
    }

    /**
     * Dữ liệu cá nhân của khách (quyền truy cập/di chuyển dữ liệu).
     *
     * @return array<string, mixed>
     */
    public function export(int $customerId): array
    {
        $customer = Customer::query()->findOrFail($customerId);
        $orders = $this->context->runAs(ContextScope::system('customer data export'), fn (): array => $this->customerOrders->ofCustomer($customerId, 1, 1000)['data']);

        return [
            'exported_at' => StoreClock::iso(now()),
            'profile' => CustomerService::toData($customer)->toArray() + [
                'registered_at' => StoreClock::iso($customer->registered_at), 'created_at' => StoreClock::iso($customer->created_at),
            ],
            'addresses' => app(AddressBook::class)->all($customerId),
            'consents' => $this->consents->all($customerId),
            'linked_accounts' => CustomerIdentity::query()->where('customer_id', $customerId)->orderBy('id')->get()
                ->map(fn (CustomerIdentity $identity): array => ['provider' => $identity->provider, 'linked_at' => StoreClock::iso($identity->created_at)])->all(),
            'consent_history' => DB::table('customer_consent_events')->where('customer_id', $customerId)->orderBy('id')
                ->get(['channel', 'purpose', 'action', 'policy_version', 'source', 'created_at'])->map(fn (object $row): array => [...(array) $row, 'created_at' => StoreClock::iso($row->created_at)])->all(),
            'orders' => array_map(fn (mixed $order): array => [
                'number' => $order->number, 'placed_at' => $order->placedAt, 'status' => $order->customerStatus['label'],
                'total' => $order->amounts['total'], 'currency' => $order->currencyCode,
                'contact' => $order->customer, 'note' => $order->note, 'shipping_address' => $order->shippingAddress, 'lines' => array_map(fn (array $line): array => isset($line['options']) ? [...$line, 'options' => $this->plugins->byFeature($line['options'])] : $line, $order->lines),
            ], $orders),
            'sections' => $this->personalDataSections($customerId),
        ];
    }

    /**
     * Phần do module và plugin đang bật góp; phần rỗng thì bỏ. Một bên lỗi thì cả lần xuất lỗi, không trả bản thiếu.
     *
     * @return list<array{code: string, label: string, entries: list<array{item: string, content: string, at: string|null}>}>
     */
    private function personalDataSections(int $customerId): array
    {
        $sections = [];
        foreach ($this->extensions->implementations(PersonalDataProvider::TAG, PersonalDataProvider::class) as $provider) {
            $entries = $provider->entries($customerId);
            if ($entries !== []) {
                $sections[] = ['code' => $this->plugins->featureOf($provider->code()), 'label' => $provider->label(), 'entries' => array_map(
                    fn (PersonalDataEntry $entry): array => ['item' => $entry->item, 'content' => $entry->content, 'at' => StoreClock::iso($entry->at)], $entries,
                )];
            }
        }

        return $sections;
    }
}
