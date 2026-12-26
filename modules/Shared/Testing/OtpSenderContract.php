<?php

declare(strict_types=1);

namespace Modules\Shared\Testing;

use Closure;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\OtpDeliveryFailed;
use Modules\Shared\Contracts\OtpSender;
use Throwable;

/**
 * Contract test cho OtpSender. Kiểm tra: mã kênh ổn định; priority là số nguyên; gửi thành công không ném; nhà cung
 * cấp lỗi → CHỈ ném OtpDeliveryFailed (Core dựa vào đó để chuyển kênh), không ném exception khác.
 */
final class OtpSenderContract
{
    /**
     * @param  Closure(): OtpSender  $sender
     * @param  Closure(): void  $succeed
     * @param  Closure(): void  $fail
     */
    public static function define(string $label, Closure $sender, Closure $succeed, Closure $fail, ?OtpRecipient $recipient = null): void
    {
        $recipient ??= new OtpRecipient('+84912345678', 'lan@example.com', 'Nguyễn Thị Lan');

        describe("OtpSender contract: {$label}", function () use ($sender, $succeed, $fail, $recipient): void {
            it('có mã kênh ổn định và khả dụng với liên hệ mẫu', function () use ($sender, $recipient): void {
                expect($sender()->channel())->toMatch('/^[a-z][a-z0-9_]*$/')
                    ->and($sender()->priority())->toBeInt()
                    ->and($sender()->isAvailable($recipient))->toBeTrue();
            });

            it('gửi thành công không ném exception', function () use ($sender, $succeed, $recipient): void {
                $succeed();
                $sender()->send($recipient, '123456', OtpPurpose::Register);
                expect(true)->toBeTrue();
            });

            it('nhà cung cấp lỗi → chỉ ném OtpDeliveryFailed', function () use ($sender, $fail, $recipient): void {
                $fail();
                $thrown = null;
                try {
                    $sender()->send($recipient, '123456', OtpPurpose::Register);
                } catch (Throwable $exception) {
                    $thrown = $exception;
                }
                expect($thrown)->toBeInstanceOf(OtpDeliveryFailed::class);
            });
        });
    }
}
