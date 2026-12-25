<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/** Kênh gửi mã đang có hiệu lực (Core và plugin đang bật). Module Extension hiện thực vì chỉ nó biết plugin nào đang bật. */
interface OtpSenders
{
    /**
     * @return list<OtpSender>
     */
    public function active(): array;
}
