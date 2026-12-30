<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Persistence\Models\StaffUser;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Email về tài khoản gửi cho chính nhân viên (lời mời, đặt lại mật khẩu, đăng nhập từ IP lạ). Máy chủ thư lỗi thì ghi log,
 * không làm hỏng thao tác đang chạy.
 */
final class StaffMail
{
    public function send(StaffUser $staff, string $subject, string $body): void
    {
        try {
            Mail::raw($body, function (Message $message) use ($staff, $subject): void {
                $message->to($staff->email, $staff->name)->subject($subject);
            });
        } catch (TransportExceptionInterface $exception) {
            Log::error('Không gửi được email cho nhân viên.', ['staff_id' => $staff->id, 'error' => $exception->getMessage()]);
        }
    }
}
