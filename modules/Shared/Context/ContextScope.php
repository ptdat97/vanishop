<?php

declare(strict_types=1);

namespace Modules\Shared\Context;

use Modules\Shared\Contracts\Data\Market;

/**
 * Phạm vi thực thi của request/job hiện tại: ai đang làm (actor), ngôn ngữ và thị trường.
 *
 * `market` chỉ có ở storefront (ADR-061); Admin, job và lệnh để null = tiền tệ của cửa hàng.
 *
 * Một bản cài đặt là một cửa hàng (ADR-028): không có phạm vi brand/kênh.
 */
final readonly class ContextScope
{
    public function __construct(
        public Actor $actor,
        public ?string $locale = null,
        public ?Market $market = null,
    ) {}

    /** Cùng ngôn ngữ và thị trường, đổi người làm (khách vừa được nhận diện). */
    public function withActor(Actor $actor): self
    {
        return new self($actor, $this->locale, $this->market);
    }

    /**
     * Phạm vi cho tác vụ hệ thống (job, CLI, listener) — gọi tường minh, kèm lý do.
     */
    public static function system(string $reason): self
    {
        return new self(Actor::system($reason));
    }
}
