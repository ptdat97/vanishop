<?php

declare(strict_types=1);

namespace Modules\Checkout\Application;

use Modules\Checkout\Contracts\CheckoutFieldPolicy;
use Modules\Checkout\Contracts\CheckoutFields;
use Modules\Checkout\Contracts\Data\CheckoutFieldContext;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;

final class CheckoutFieldResolver implements CheckoutFields
{
    public function __construct(private readonly PluginDirectory $plugins, private readonly CurrentContext $context) {}

    public function for(Totals $totals): array
    {
        $actor = $this->context->has() ? $this->context->actor() : null;
        $context = new CheckoutFieldContext($actor?->type === ActorType::Customer ? $actor->id : null, $totals);

        return array_filter(array_map(CheckoutFieldPolicy::supported(...), $this->plugins->checkoutFields($context)), fn (array $fields): bool => $fields !== []);
    }
}
