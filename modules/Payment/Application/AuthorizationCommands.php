<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Illuminate\Support\Facades\DB;
use Modules\Payment\Contracts\Reconciliations;
use Modules\Payment\Domain\AuthorizationAction;
use Modules\Payment\Domain\AuthorizationCommandStatus;
use Modules\Payment\Persistence\Models\AuthorizationCommand;
use Modules\Payment\Persistence\Models\Payment;

/**
 * Sổ lệnh thu/huỷ khoản giữ tiền: lệnh được ghi trước khi gọi cổng, còn `pending` thì `vani:payment:authorizations` gửi lại
 * với cùng khoá idempotency. Cổng từ chối hoặc lỗi quá MAX_ATTEMPTS lần → dừng, vào "Đối soát lệch" cho nhân viên.
 */
final class AuthorizationCommands
{
    public const int MAX_ATTEMPTS = 5;

    /** Lần gọi đầu chạy ngay trong tiến trình ghi lệnh; quá số phút này mà lệnh còn `pending` thì lệnh quét gửi lại. */
    private const int RETRY_MINUTES = 10;

    public function __construct(private readonly Reconciliations $reconciliations) {}

    /** Ghi lệnh (đã có thì giữ nguyên). */
    public function request(Payment $payment, AuthorizationAction $action, string $reason): AuthorizationCommand
    {
        return AuthorizationCommand::query()->createOrFirst(['payment_id' => $payment->id, 'action' => $action], [
            'status' => AuthorizationCommandStatus::Pending, 'reason' => mb_substr($reason, 0, 255), 'attempts' => 0,
            'next_attempt_at' => now()->addMinutes(self::RETRY_MINUTES),
        ]);
    }

    /** Mở lại lệnh đã dừng (nhân viên bấm thu lần nữa). */
    public function reopen(AuthorizationCommand $command, string $reason): void
    {
        if ($command->status !== AuthorizationCommandStatus::Pending) {
            $command->update(['status' => AuthorizationCommandStatus::Pending, 'reason' => mb_substr($reason, 0, 255), 'attempts' => 0]);
        }
    }

    public function find(int $paymentId, AuthorizationAction $action): ?AuthorizationCommand
    {
        return AuthorizationCommand::query()->where('payment_id', $paymentId)->where('action', $action)->first();
    }

    /** Ghi một lần gọi cổng trước khi gọi: tiến trình chết trong lúc gọi vẫn tính là một lần thử. */
    public function begin(AuthorizationCommand $command): void
    {
        $attempts = $command->attempts + 1;
        $command->update(['attempts' => $attempts, 'next_attempt_at' => now()->addMinutes(self::RETRY_MINUTES * 2 ** min($attempts - 1, 6))]);
    }

    public function exhausted(AuthorizationCommand $command): bool
    {
        return $command->attempts >= self::MAX_ATTEMPTS;
    }

    /** Lỗi chưa rõ kết quả (mạng, cổng sập): giữ lệnh để gửi lại; hết lượt thử thì dừng. */
    public function interrupted(AuthorizationCommand $command, Payment $payment, string $error): void
    {
        if ($this->exhausted($command)) {
            $this->fail($command, $payment, $error);

            return;
        }
        $command->update(['last_error' => mb_substr($error, 0, 255)]);
    }

    /** Xong, hoặc không còn gì để làm. Dòng "Đối soát lệch" đang mở của lệnh này được khép lại. */
    public function complete(AuthorizationCommand $command, Payment $payment): void
    {
        // Lệnh được nạp ngoài transaction của nơi gọi: transaction chạy lại sau deadlock thì model vẫn giữ `done` của lần đã
        // rollback và update() bỏ qua vì tưởng không có gì đổi.
        $command->refresh()->update(['status' => AuthorizationCommandStatus::Done, 'last_error' => null]);
        $settled = $command->action === AuthorizationAction::Capture ? (int) $payment->amount : 0;
        $this->reconciliations->matchOpen('payment', $this->reference($command, $payment), $payment->order_id, $settled, $settled,
            __("payment::texts.authorization_commands.{$command->action->value}_done"));
    }

    /** Dừng lệnh, chờ nhân viên. Lần chạy khác vừa làm xong (cổng báo "đã thu/đã huỷ" cho lần sau) thì bỏ qua. */
    public function fail(AuthorizationCommand $command, Payment $payment, string $error): void
    {
        DB::transaction(function () use ($command, $payment, $error): void {
            $command = AuthorizationCommand::query()->whereKey($command->id)->lockForUpdate()->firstOrFail();
            if ($command->status === AuthorizationCommandStatus::Done) {
                return;
            }
            $command->update(['status' => AuthorizationCommandStatus::Failed, 'last_error' => mb_substr($error, 0, 255)]);
            $capture = $command->action === AuthorizationAction::Capture;
            $this->reconciliations->record('payment', $this->reference($command, $payment), false, $payment->order_id, $payment->id,
                $capture ? (int) $payment->amount : 0, $capture ? 0 : (int) $payment->amount,
                __("payment::texts.authorization_commands.{$command->action->value}_failed").($error === '' ? '' : ": {$error}"));
        }, attempts: 3);
    }

    private function reference(AuthorizationCommand $command, Payment $payment): string
    {
        return "authorization:{$command->action->value}:{$payment->public_id}";
    }
}
