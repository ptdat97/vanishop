<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Illuminate\Support\Carbon;
use Modules\Customer\Contracts\Customers;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Contracts\Notifier;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Plugin\Loyalty\LoyaltyServiceProvider;
use Plugin\Loyalty\Persistence\LoyaltyTier;

/**
 * Tin của plugin (spec §5, §6): đổi hạng (giao dịch), điểm sắp hết hạn (tiếp thị — chỉ khách đồng ý nhận tin). Nội dung sửa
 * ở Admin → Thông báo → Mẫu tin.
 */
final class LoyaltyAlerts
{
    public const string TIER_CHANGED = 'loyalty_tier_changed';

    public const string POINTS_EXPIRING = 'loyalty_points_expiring';

    public function __construct(private readonly Notifier $notifier, private readonly Customers $customers, private readonly MoneyFormatter $money) {}

    public static function define(NotificationCatalog $catalog): void
    {
        $catalog->define(new NotificationType(self::TIER_CHANGED, 'vani-loyalty::texts.notifications.tier_changed', ['customer_name', 'tier', 'previous_tier'], [
            'mail' => ['subject' => 'vani-loyalty::texts.notifications.tier_changed_subject', 'body' => 'vani-loyalty::texts.notifications.tier_changed_body'],
        ]));
        $catalog->define(new NotificationType(self::POINTS_EXPIRING, 'vani-loyalty::texts.notifications.points_expiring', ['customer_name', 'points', 'expires_at'], [
            'mail' => ['subject' => 'vani-loyalty::texts.notifications.points_expiring_subject', 'body' => 'vani-loyalty::texts.notifications.points_expiring_body'],
        ]));
    }

    public function tierChanged(int $customerId, LoyaltyTier $from, LoyaltyTier $to): void
    {
        $this->send(self::TIER_CHANGED, "{$customerId}:{$to->code}:".now()->format('YmdHis'), $customerId,
            ['tier' => $to->name, 'previous_tier' => $from->name], NotificationRequest::TRANSACTIONAL);
    }

    public function pointsExpiring(int $customerId, int $points, Carbon $expiresAt, int $lotId): void
    {
        $this->send(self::POINTS_EXPIRING, "{$customerId}:lot:{$lotId}", $customerId,
            ['points' => $this->money->number($points), 'expires_at' => StoreClock::format($expiresAt, 'date')], NotificationRequest::MARKETING);
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function send(string $type, string $key, int $customerId, array $variables, string $category): void
    {
        $customer = $this->customers->find($customerId);
        if ($customer === null || $customer->status !== 'active') {
            return;
        }
        $this->notifier->notify(new NotificationRequest(
            type: $type,
            key: LoyaltyServiceProvider::ID.":{$type}:{$key}",
            recipient: new Recipient(phone: $customer->phone, email: $customer->email, name: $customer->fullName, customerId: $customer->id, locale: $customer->preferredLocale ?? StoreLocale::default()),
            variables: ['customer_name' => $customer->fullName ?? '', ...$variables],
            category: $category,
        ));
    }
}
