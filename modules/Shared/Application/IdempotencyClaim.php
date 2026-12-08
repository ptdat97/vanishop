<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

/**
 * Một lần nhận khoá idempotency: mã sở hữu riêng cho lần nhận này + phản hồi đã lưu trước đó (nếu request này là phát lại).
 *
 * `token` gắn bản ghi đang giữ; `complete`/`release` chỉ có hiệu lực khi token khớp với bản ghi hiện tại.
 */
final readonly class IdempotencyClaim
{
    public function __construct(
        public string $scope,
        public string $key,
        public string $token,
        public ?StoredResponse $replay,
    ) {}
}
