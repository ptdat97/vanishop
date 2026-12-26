<?php

use Illuminate\Support\Facades\Mail;
use Spatie\Backup\Config\Config;
use Spatie\Backup\Events\BackupHasFailed;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Address;

/** Dựng lại cấu hình sao lưu theo VANI_ALERT_EMAILS, báo sao lưu hỏng rồi trả về các địa chỉ đã nhận email. */
function backupFailureRecipients(string $emails): array
{
    $previous = $_ENV['VANI_ALERT_EMAILS'] ?? null;
    $_ENV['VANI_ALERT_EMAILS'] = $_SERVER['VANI_ALERT_EMAILS'] = $emails;
    try {
        config(['mail.default' => 'array', 'backup' => require config_path('backup.php')]);
    } finally {
        unset($_ENV['VANI_ALERT_EMAILS'], $_SERVER['VANI_ALERT_EMAILS']);
        if ($previous !== null) {
            $_ENV['VANI_ALERT_EMAILS'] = $_SERVER['VANI_ALERT_EMAILS'] = $previous;
        }
    }
    app()->forgetInstance(Config::class);
    app()->forgetScopedInstances();
    event(new BackupHasFailed(new RuntimeException('Hết dung lượng'), 'local', 'vanishop'));

    return Mail::mailer('array')->getSymfonyTransport()->messages()
        ->flatMap(fn (SentMessage $message): array => array_map(fn (Address $address): string => $address->getAddress(), $message->getEnvelope()->getRecipients()))->all();
}

it('sao lưu hỏng gửi email tới mọi người nhận cảnh báo hệ thống, bỏ địa chỉ gõ sai', function () {
    expect(backupFailureRecipients('truc@vanishop.test, sai-dia-chi, chu@vanishop.test'))->toBe(['truc@vanishop.test', 'chu@vanishop.test']);
});

it('chưa đặt người nhận thì không gửi và không báo lỗi', function () {
    expect(backupFailureRecipients(''))->toBe([]);
});
