<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Application\Listeners\CaptureAuthorizedOnShipment;
use Modules\Payment\Domain\AuthorizationAction;
use Modules\Payment\Domain\AuthorizationCommandStatus;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Persistence\Models\AuthorizationCommand;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Shared\Contracts\Settings;
use Throwable;

/**
 * Bù việc thu/huỷ khoản giữ tiền bị mất (`vani:payment:authorizations`): gửi lại lệnh còn dở, và thu khoản của đơn đã rời
 * kho mà sự kiện vận đơn không tới (tiến trình chết sau commit).
 */
final class AuthorizationSweep
{
    private const array LEFT_WAREHOUSE = ['partially_shipped', 'shipped', 'delivered'];

    public function __construct(
        private readonly PaymentSettlement $settlement,
        private readonly AuthorizationCommands $commands,
        private readonly OrderReader $orders,
        private readonly Settings $settings,
    ) {}

    /** @return int số khoản đã xử lý (kể cả lần thử chưa thành công) */
    public function run(): int
    {
        return $this->resendDue() + $this->captureMissed();
    }

    private function resendDue(): int
    {
        $handled = 0;
        AuthorizationCommand::query()->where('status', AuthorizationCommandStatus::Pending)->where('next_attempt_at', '<=', now())
            ->chunkById(100, function (Collection $batch) use (&$handled): void {
                foreach ($batch as $command) {
                    $handled++;
                    $payment = Payment::query()->whereKey($command->payment_id)->firstOrFail();
                    if ($this->commands->exhausted($command)) {
                        $this->commands->fail($command, $payment, (string) $command->last_error);
                    } elseif ($command->action === AuthorizationAction::Void) {
                        $this->attempt($payment, fn () => $this->settlement->voidAuthorization($payment->id));
                    } elseif ($payment->status !== PaymentStatus::Authorized || $this->orders->find($payment->order_id)?->status === OrderStatus::Cancelled) {
                        $this->commands->complete($command, $payment); // đã thu, hoặc đơn đã huỷ (lệnh huỷ giữ tiền lo phần còn lại)
                    } else {
                        $this->attempt($payment, fn () => $this->settlement->captureAuthorized($payment->id, $command->reason));
                    }
                }
            });

        return $handled;
    }

    private function captureMissed(): int
    {
        if ($this->settings->get('core', CaptureAuthorizedOnShipment::SETTING) !== 'shipped') {
            return 0;
        }

        $handled = 0;
        Payment::query()->where('status', PaymentStatus::Authorized)
            ->whereNotExists(fn (Builder $query) => $query->from('payment_authorization_commands')->whereColumn('payment_authorization_commands.payment_id', 'payments.id'))
            ->chunkById(100, function (Collection $batch) use (&$handled): void {
                foreach ($batch as $payment) {
                    $order = $this->orders->find($payment->order_id);
                    if ($order !== null && $order->status !== OrderStatus::Cancelled && in_array($order->fulfillmentStatus, self::LEFT_WAREHOUSE, true)) {
                        $handled++;
                        $this->attempt($payment, fn () => $this->settlement->captureAuthorized($payment->id, 'shipment:missed'));
                    }
                }
            });

        return $handled;
    }

    /** Một khoản lỗi không chặn các khoản sau; lỗi đã nằm ở lệnh (gửi lại hoặc vào "Đối soát lệch"). */
    private function attempt(Payment $payment, callable $send): void
    {
        try {
            $send();
        } catch (Throwable $exception) {
            Log::warning('Chưa thu/huỷ được khoản giữ tiền.', ['payment' => $payment->public_id, 'error' => $exception->getMessage()]);
        }
    }
}
