<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Contracts\Session\Session;
use Modules\Shared\Contracts\Data\OtpIssued;

/** Lần xác thực bằng mã đang chờ của một phiên web. Mã định danh lần xác thực chỉ nằm trong phiên, không đưa ra trình duyệt. */
final readonly class PendingCode
{
    private function __construct(public string $challengeId, public string $phone, private int $resendAt) {}

    public static function put(Session $session, string $key, OtpIssued $issued, string $phone): void
    {
        $now = now()->getTimestamp();
        $session->put($key, [
            'challenge_id' => $issued->challengeId, 'phone' => $phone, 'resend_at' => $now + $issued->resendIn, 'expires_at' => $now + $issued->expiresIn,
        ]);
    }

    /** Null khi chưa xin mã hoặc mã đã hết hạn. */
    public static function get(Session $session, string $key): ?self
    {
        $pending = $session->get($key);

        return is_array($pending) && $pending['expires_at'] > now()->getTimestamp()
            ? new self($pending['challenge_id'], $pending['phone'], $pending['resend_at'])
            : null;
    }

    /** Giây còn phải đợi trước khi xin mã mới. */
    public function resendIn(): int
    {
        return max(0, $this->resendAt - now()->getTimestamp());
    }
}
