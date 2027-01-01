<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use DateTimeImmutable;
use Illuminate\Support\Facades\Gate;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\StaffNames;
use Modules\Ordering\Contracts\ConfirmationChannel;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\Data\OrderStatusActionView;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderReasonLabels;
use Modules\Ordering\Contracts\OrderStatusAction;
use Modules\Ordering\Domain\OrderPolicy;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Support\ActorLabel;
use Modules\Shared\Support\StoreClock;

/**
 * Dữ liệu dựng trang đơn Admin (`Ordering::Orders/Show`) ngoài chi tiết đơn: thẻ "Trạng thái đơn" (trạng thái + thao tác của
 * Core và plugin + ô đổi trạng thái), sự kiện đơn theo giờ cửa hàng và mục lịch sử do module khác góp. Kênh xác nhận và
 * thao tác trạng thái của plugin cũng lấy ở đây để danh sách đơn và action dùng chung một nguồn.
 */
final class OrderShowData
{
    /** Loại mục của lịch sử đơn (bộ lọc trên trang đơn); slot `vani.admin.order.timeline` góp mục với `kind` thuộc danh sách này. */
    private const array TIMELINE_KINDS = ['status', 'payment', 'shipping', 'note', 'other'];

    /** Loại của sự kiện đơn theo `order_events.type`; loại khác → `other`. */
    private const array EVENT_KINDS = [
        'placed' => 'status', 'status_changed' => 'status', 'status_overridden' => 'status', 'payment_status_changed' => 'payment',
        'payment_method_changed' => 'payment',
        'delivery_issue_changed' => 'shipping', 'shipping_fee_changed' => 'payment', 'note' => 'note',
    ];

    public function __construct(
        private readonly Extensions $extensions,
        private readonly OrderReader $reader,
        private readonly OrderStatusChanger $changer,
        private readonly CancellationReasons $cancellationReasons,
        private readonly StaffNames $staff,
    ) {}

    /**
     * Thẻ "Trạng thái đơn": trạng thái đơn / thanh toán / giao hàng / đổi trả (mã + nhãn), các nút đổi trạng thái — của Core
     * (xác nhận, hoàn tất, huỷ) và của plugin qua extension point `OrderStatusAction` (thanh toán, vận chuyển…) — và ô chọn
     * trạng thái (mọi trạng thái, kèm chế độ theo/ngoài trình tự, lý do bị chặn, quyền).
     *
     * @return array{rows: list<array{key: string, label: string, code: string, text: string}>, actions: list<array<string, mixed>>, change: array{url: string, options: list<array<string, mixed>>}}
     */
    public function statusCard(Order $order): array
    {
        $url = route('admin.orders.orders.show', $order->id);
        $actions = [];
        if (Gate::allows('orders.manage') && $order->awaitsConfirmation()) {
            $actions[] = ['key' => 'confirm', 'label' => __('ordering::texts.order_controller.confirm_order'), 'url' => "{$url}/confirm", 'primary' => true, 'tone' => 'primary'];
            foreach ($this->confirmationChannels() as $channel) {
                $actions[] = ['key' => "confirmation-{$channel->code()}", 'label' => __('ordering::texts.order_controller.send_confirmation_via_label', ['label' => $channel->label()]), 'url' => "{$url}/confirmation/{$channel->code()}", 'tone' => 'secondary',
                    'confirm' => __('ordering::texts.order_controller.send_order_confirmation_request_customer', ['label' => $channel->label()])];
            }
        }
        if (Gate::allows('orders.manage') && OrderPolicy::staffCanComplete($order->order_status, (string) $order->fulfillment_status, (string) $order->return_status)) {
            $actions[] = ['key' => 'complete', 'label' => __('ordering::texts.order_controller.complete_order'), 'url' => "{$url}/complete", 'tone' => 'secondary',
                'fields' => [
                    ['key' => 'reason_code', 'label' => __('ordering::admin.status_change.reason'), 'required' => true, 'options' => $this->changer->reasonOptions(OrderStatus::Completed)],
                    ['key' => 'reason', 'label' => __('ordering::admin.status_change.note')],
                ]];
        }

        $data = $this->reader->find($order->id);
        foreach ($data === null ? [] : $this->statusActions() as $code => $implementation) {
            $view = $this->extensions->call($implementation, fn (): ?OrderStatusActionView => $implementation->describe($data), null, 'order_status_action.describe');
            if (! $view instanceof OrderStatusActionView || ! Gate::allows($view->permission)) {
                continue;
            }
            $actions[] = [
                'key' => "ext-{$code}", 'label' => $view->label, 'url' => route('admin.orders.orders.status-action', [$order->id, $code]),
                'fields' => array_map(fn (FieldDefinition $field): array => ['key' => $field->key, 'label' => $field->label, 'required' => $field->required, 'placeholder' => $field->help ?? ''], $view->fields),
                'confirm' => $view->confirm, 'tone' => $view->tone, 'primary' => $view->primary,
            ];
        }

        if (Gate::allows('orders.cancel') && OrderPolicy::staffCanCancel($order->order_status, (string) $order->fulfillment_status)) {
            $reasons = $this->cancellationReasons->options();
            $actions[] = ['key' => 'cancel', 'label' => __('ordering::texts.order_controller.cancel_order'), 'url' => "{$url}/cancel", 'tone' => 'danger',
                'fields' => [
                    ['key' => 'reason_code', 'label' => __('ordering::texts.order_controller.cancellation_reason_code'), 'required' => true,
                        'options' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($reasons), array_values($reasons))],
                    ['key' => 'reason', 'label' => __('ordering::texts.order_controller.cancellation_note')],
                ]];
        }

        $row = function (string $key, string $label, string $code, string $labels): array {
            $text = __("ordering::labels.{$labels}.{$code}");

            return ['key' => $key, 'label' => $label, 'code' => $code, 'text' => $text === "ordering::labels.{$labels}.{$code}" ? $code : $text];
        };

        return [
            'rows' => [
                $row('order', __('ordering::texts.order_controller.orders'), $order->order_status->value, 'order_status'),
                $row('payment', __('ordering::texts.order_controller.payment'), (string) $order->payment_status, 'payment_status'),
                $row('fulfillment', __('ordering::texts.order_controller.fulfilment'), (string) $order->fulfillment_status, 'fulfillment_status'),
                $row('return', __('ordering::texts.order_controller.return_exchange'), (string) $order->return_status, 'return_status'),
            ],
            'actions' => $actions,
            'change' => [
                'url' => route('admin.orders.orders.status', $order->id),
                'options' => array_map(function (array $option): array {
                    $allowed = $option['mode'] !== null && Gate::allows((string) $option['permission']);

                    return [...$option, 'allowed' => $allowed, 'reasons' => $allowed ? $this->changer->reasonOptions(OrderStatus::from($option['value'])) : []];
                }, $this->changer->options($order)),
            ],
        ];
    }

    /**
     * Sự kiện của đơn kèm ngày/giờ theo giờ cửa hàng và loại (bộ lọc lịch sử); trạng thái đích, lý do và người làm là chữ
     * cho người đọc, không phải mã.
     *
     * @param  list<array<string, mixed>>  $events
     * @return list<array<string, mixed>>
     */
    public function events(array $events): array
    {
        $names = $this->staff->names(ActorLabel::staffIds(array_column($events, 'actor')));

        $labels = $this->reasonLabels();

        return array_map(fn (array $event): array => [
            ...$event, 'to_label' => $this->statusLabel((string) $event['type'], $event['to']), 'reason' => $this->reason($event['reason'], $labels),
            'actor' => ActorLabel::of($event['actor'] ?? $event['source'], $names),
            'at' => StoreClock::format($event['at']), 'day' => StoreClock::format($event['at'], 'date'), 'time' => StoreClock::format($event['at'], 'time'),
            'kind' => self::EVENT_KINDS[$event['type']] ?? 'other',
        ], $events);
    }

    /**
     * Mã bảng giá xuất hiện trong phần giá của đơn, để tra tên hiển thị.
     *
     * @param  array<string, mixed>  $pricing  PriceBreakdown::toArray(withTrace: true)
     * @return list<string>
     */
    public function priceListCodes(array $pricing): array
    {
        $codes = array_column($pricing['price_lists'] ?? [], 'code');
        foreach ($pricing['line_traces'] ?? [] as $trace) {
            foreach (['candidates', 'excluded'] as $list) {
                array_push($codes, ...array_column($trace['price'][$list] ?? [], 'price_list_code'));
            }
        }

        return array_values(array_unique(array_map('strval', $codes)));
    }

    private function statusLabel(string $eventType, ?string $status): ?string
    {
        if ($status === null) {
            return null;
        }
        if ($eventType === 'payment_method_changed') {
            return PaymentMethodLabels::for([$status])[$status];
        }
        $labels = (array) __('ordering::labels.'.match ($eventType) {
            'payment_status_changed' => 'payment_status',
            'fulfillment_status_changed' => 'fulfillment_status',
            'return_status_changed' => 'return_status',
            'delivery_issue_changed' => 'delivery_issue',
            default => 'order_status',
        });

        return $labels[$status] ?? $status;
    }

    /**
     * Nhãn cho mã lý do trong lịch sử đơn: của Core, rồi của plugin (`OrderReasonLabels`); trùng mã thì Core thắng.
     *
     * @return array<string, string>
     */
    private function reasonLabels(): array
    {
        $labels = (array) __('ordering::labels.event_reason');
        foreach ($this->extensions->implementations(OrderReasonLabels::TAG, OrderReasonLabels::class, fn (OrderReasonLabels $source): string => $source::class) as $source) {
            $labels += $this->extensions->call($source, fn (): array => $source->labels(), [], 'order_reason_labels.labels');
        }

        return $labels;
    }

    /**
     * `staff_changed: Khách hẹn lại` → "Khách hẹn lại"; mã đứng riêng → nhãn; id khoản thanh toán/hoàn tiền thì bỏ.
     *
     * @param  array<string, string>  $labels
     */
    private function reason(?string $reason, array $labels): ?string
    {
        $text = preg_replace('/^(staff_changed|staff_confirmed|staff_completed|override): /', '', (string) $reason) ?? '';
        if ($text === '' || preg_match('/^(payment|refund):[0-9A-Z]{26}$/', $text) === 1) {
            return null;
        }

        return $labels[$text] ?? $text;
    }

    /**
     * Sự kiện do module khác góp (slot vani.admin.order.timeline), sắp theo thời gian; Vue gộp với lịch sử của đơn. `kind`
     * lạ hoặc thiếu → `other`; ngày/giờ hiển thị theo giờ cửa hàng (nhóm theo ngày).
     *
     * @return list<array{ts: int, at: string, day: string, time: string, kind: string, title: string, detail: string|null, source: string|null}>
     */
    public function timeline(OrderDetail $detail): array
    {
        $entries = [];
        foreach (array_filter(Hook::slot('vani.admin.order.timeline', $detail), 'is_array') as $contributed) {
            foreach ($contributed as $entry) {
                $at = new DateTimeImmutable('@'.(int) $entry['ts']);
                $entries[] = [
                    'ts' => (int) $entry['ts'], 'at' => (string) $entry['at'], 'day' => (string) StoreClock::format($at, 'date'), 'time' => (string) StoreClock::format($at, 'time'),
                    'kind' => in_array($entry['kind'] ?? null, self::TIMELINE_KINDS, true) ? $entry['kind'] : 'other',
                    'title' => (string) $entry['title'], 'detail' => $entry['detail'] ?? null, 'source' => ActorLabel::of($entry['source'] ?? null),
                ];
            }
        }
        usort($entries, fn (array $a, array $b): int => $a['ts'] <=> $b['ts']);

        return $entries;
    }

    /**
     * Kênh gửi yêu cầu xác nhận đơn của plugin (EP v3 X2), theo mã.
     *
     * @return array<string, ConfirmationChannel>
     */
    public function confirmationChannels(): array
    {
        return $this->extensions->implementations(ConfirmationChannel::TAG, ConfirmationChannel::class);
    }

    /**
     * Thao tác đổi trạng thái của plugin (OrderStatusAction), theo mã.
     *
     * @return array<string, OrderStatusAction>
     */
    public function statusActions(): array
    {
        return $this->extensions->implementations(OrderStatusAction::TAG, OrderStatusAction::class);
    }
}
