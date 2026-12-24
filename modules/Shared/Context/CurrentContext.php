<?php

declare(strict_types=1);

namespace Modules\Shared\Context;

use Closure;
use Modules\Shared\Contracts\Data\Market;
use Modules\Shared\Support\StoreCurrency;

/**
 * Phạm vi (actor, ngôn ngữ, thị trường) của request/job hiện tại.
 * Được đăng ký dạng scoped: mỗi request/job có một instance riêng.
 */
final class CurrentContext
{
    private ?ContextScope $scope = null;

    public function set(ContextScope $scope): void
    {
        $this->scope = $scope;
    }

    public function has(): bool
    {
        return $this->scope !== null;
    }

    public function scope(): ContextScope
    {
        return $this->scope ?? throw new MissingContext;
    }

    public function actor(): Actor
    {
        return $this->scope()->actor;
    }

    public function locale(): ?string
    {
        return $this->scope()->locale;
    }

    public function market(): ?Market
    {
        return $this->scope?->market;
    }

    /** Tiền tệ đang xem: của thị trường trên storefront, còn lại là tiền tệ của cửa hàng. */
    public function currencyCode(): string
    {
        return $this->scope?->market->currencyCode ?? StoreCurrency::code();
    }

    /**
     * Chạy $callback trong một phạm vi khác rồi khôi phục phạm vi cũ.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(ContextScope $scope, Closure $callback): mixed
    {
        $previous = $this->scope;
        $this->scope = $scope;

        try {
            return $callback();
        } finally {
            $this->scope = $previous;
        }
    }

    public function clear(): void
    {
        $this->scope = null;
    }
}
