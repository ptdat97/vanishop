<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Modules\Identity\Contracts\CurrentStaff;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;

final class ContextCurrentStaff implements CurrentStaff
{
    public function __construct(private readonly CurrentContext $context) {}

    public function id(): ?int
    {
        if (! $this->context->has()) {
            return null;
        }
        $actor = $this->context->actor();

        return $actor->type === ActorType::Staff ? $actor->id : null;
    }
}
