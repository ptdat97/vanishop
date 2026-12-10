<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Customer\Contracts\CustomerNotes;
use Modules\Customer\Contracts\Customers;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Ordering\Contracts\OrderActions;
use Modules\Promotion\Contracts\Data\VoucherData;
use Modules\Promotion\Contracts\VoucherPromotions;
use Modules\Promotion\Contracts\Vouchers;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Domain\Triggers;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\WorkflowServiceProvider;

/**
 * Chạy một bước bằng đúng lệnh nhân viên dùng (ADR-046 quy tắc 4), `source = system:vani.workflow`. Mọi bước idempotent:
 * tag/nhóm ghi đè được, tin có khoá idempotency theo (lượt, bước), mã kiểm đã phát cho khách.
 */
final class StepExecutor
{
    public const string SOURCE = 'system:'.WorkflowServiceProvider::ID;

    public function __construct(
        private readonly Notifier $notifier,
        private readonly Vouchers $vouchers,
        private readonly VoucherPromotions $promotions,
        private readonly CustomerSegments $segments,
        private readonly CustomerNotes $notes,
        private readonly OrderActions $orders,
        private readonly Customers $customers,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * Lý do bước bị bỏ qua vì thiếu đối tượng (đơn không gắn khách); null = chạy được.
     */
    public static function missingSubject(string $type, RunSubject $subject): ?string
    {
        return match (Steps::NEEDS[$type] ?? null) {
            Triggers::CUSTOMER => $subject->customerId === null ? 'no_customer' : null,
            Triggers::ORDER => $subject->orderId === null ? 'no_order' : null,
            'any' => $subject->customerId === null && $subject->orderId === null ? 'no_customer' : null,
            default => null,
        };
    }

    /**
     * @param  array{id: string, type: string, config: array<string, mixed>}  $step
     * @return array{result: string, note: string|null} result: done | skipped
     *
     * @throws StepFailed lỗi cấu hình, không thử lại
     */
    public function run(int $runId, WorkflowRule $rule, array $step, SubjectReader $reader): array
    {
        $subject = $reader->subject;
        $missing = self::missingSubject($step['type'], $subject);
        if ($missing !== null) {
            return ['result' => 'skipped', 'note' => $missing];
        }
        $config = $step['config'];

        try {
            return match ($step['type']) {
                Steps::NOTIFY => $this->notify($runId, $rule, $step, $reader),
                Steps::ISSUE_VOUCHER => $this->issueVoucher((int) $subject->customerId, $config),
                Steps::TAG => $this->done(fn () => $this->segments->tag((int) $subject->customerId, (string) $config['tag'], self::SOURCE)),
                Steps::UNTAG => $this->done(fn () => $this->segments->untag((int) $subject->customerId, (string) $config['tag'], self::SOURCE)),
                Steps::ASSIGN_GROUP => $this->done(fn () => $this->segments->assignGroup((int) $subject->customerId, (int) $config['group_id'], self::SOURCE)),
                Steps::CUSTOMER_NOTE => $this->done(fn () => $this->notes->add((int) $subject->customerId, $this->render((string) $config['note'], $rule, $reader), self::SOURCE)),
                Steps::ORDER_NOTE => $this->done(fn () => $this->orders->addNote((int) $subject->orderId, $this->render((string) $config['note'], $rule, $reader), self::SOURCE)),
                default => throw new StepFailed("unknown step {$step['type']}"),
            };
        } catch (ValidationException $exception) {
            throw new StepFailed($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @return array{result: string, note: null}
     */
    private function done(callable $action): array
    {
        $action();

        return ['result' => 'done', 'note' => null];
    }

    /**
     * @param  array{id: string, type: string, config: array<string, mixed>}  $step
     * @return array{result: string, note: string|null}
     */
    private function notify(int $runId, WorkflowRule $rule, array $step, SubjectReader $reader): array
    {
        $subject = $reader->subject;
        $customer = $subject->customerId === null ? null : $this->customers->find($subject->customerId);
        $order = $reader->order();
        $locale = $customer->preferredLocale ?? $order->locale ?? StoreLocale::default();
        $recipient = $customer !== null
            ? new Recipient(phone: $customer->phone, email: $customer->email, name: $customer->fullName, customerId: $customer->id, locale: $locale)
            : new Recipient(phone: $order?->recipient['phone'] ?? null, name: $order?->recipient['full_name'] ?? null, locale: $locale);
        $voucher = $subject->customerId === null ? null : $this->latestVoucher($rule, $subject->customerId);

        $queued = $this->notifier->notify(new NotificationRequest(
            type: Steps::notificationType($step['id']),
            key: WorkflowServiceProvider::ID.":{$runId}:{$step['id']}",
            recipient: $recipient,
            variables: [
                'customer_name' => $customer->fullName ?? $order->recipient['full_name'] ?? '',
                'order_number' => $order?->number,
                'order_total' => $order === null ? null : $this->money->format(Money::of($order->totalAmount, $order->currencyCode)),
                'order_url' => $order === null || $customer === null || ! $customer->registered ? null : LocalizedUrls::route('storefront.account.order', [$order->publicId], $locale),
                'voucher_code' => $voucher?->code,
                'voucher_expires_at' => $voucher?->expiresAt === null ? null : StoreClock::format(Carbon::createFromTimestamp($voucher->expiresAt), 'date'),
            ],
            category: ($step['config']['category'] ?? null) === NotificationRequest::MARKETING ? NotificationRequest::MARKETING : NotificationRequest::TRANSACTIONAL,
        ));

        return ['result' => 'done', 'note' => $queued === [] ? 'no_channel' : implode(',', $queued)];
    }

    /**
     * Mỗi khách tối đa một mã của khuyến mãi (spec §5): đã có thì dùng lại mã đó cho bước "Gửi tin" phía sau.
     *
     * @param  array<string, mixed>  $config
     * @return array{result: string, note: string|null}
     */
    private function issueVoucher(int $customerId, array $config): array
    {
        $promotionId = (int) ($config['promotion_id'] ?? 0);
        $promotion = $this->promotions->find($promotionId, now()->getTimestamp());
        if ($promotion === null || ! $promotion->usable) {
            throw new StepFailed('promotion_unavailable');
        }
        if ($this->vouchers->issuedCustomerIds($promotionId, [$customerId]) !== []) {
            return ['result' => 'skipped', 'note' => 'already_issued'];
        }
        $days = max(1, (int) ($config['valid_days'] ?? 30));
        $expiresAt = $promotion->endsAt === null ? now()->addDays($days)->getTimestamp() : min($promotion->endsAt, now()->addDays($days)->getTimestamp());
        $this->vouchers->generate($promotionId, (string) ($config['prefix'] ?? ''), 1, usageLimit: 1, expiresAt: $expiresAt, customerId: $customerId);

        return ['result' => 'done', 'note' => null];
    }

    /** Mã mới nhất của khách thuộc khuyến mãi ở bước "Phát mã" của luật. */
    private function latestVoucher(WorkflowRule $rule, int $customerId): ?VoucherData
    {
        $promotionIds = array_map(fn (array $action): int => (int) ($action['config']['promotion_id'] ?? 0),
            array_filter($rule->actions, fn (array $action): bool => $action['type'] === Steps::ISSUE_VOUCHER));
        if ($promotionIds === []) {
            return null;
        }
        foreach ($this->vouchers->forCustomer($customerId) as $voucher) {
            if (in_array($voucher->promotionId, $promotionIds, true)) {
                return $voucher;
            }
        }

        return null;
    }

    /** Biến trong ghi chú: {{ order_number }}, {{ reason }}, {{ rule_name }}. */
    private function render(string $template, WorkflowRule $rule, SubjectReader $reader): string
    {
        return trim(strtr($template, [
            '{{ order_number }}' => (string) $reader->order()?->number,
            '{{ reason }}' => (string) ($reader->subject->data['reason'] ?? $reader->subject->data['shipment_to'] ?? ''),
            '{{ rule_name }}' => $rule->name,
        ]));
    }
}
