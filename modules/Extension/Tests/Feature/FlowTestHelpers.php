<?php

declare(strict_types=1);

namespace Modules\Extension\Tests\Feature;

use ArrayObject;
use Modules\Extension\Application\Hooks\HookRegistry;
use Modules\Extension\Contracts\Data\FlowStep;
use Modules\Extension\Domain\Hooks\HookType;
use Modules\Extension\Facades\Hook;
use Modules\Shared\Support\ExternalCalls;

/**
 * `vani:flows`: mô tả luồng phải khớp lần chạy thật — test nghe mọi hook trong mô tả, chạy luồng, rồi so thứ tự gọi và
 * phía của transaction với mô tả. Dùng bởi CheckoutFlowsTest và test luồng của từng chốt vận hành.
 */
final class FlowTestHelpers
{
    /**
     * Nghe mọi hook của luồng, ghi theo thứ tự gọi lần đầu: tên => có đang trong transaction không.
     *
     * @param  list<FlowStep>  $steps
     * @return ArrayObject<string, bool>
     */
    public static function record(array $steps): ArrayObject
    {
        $fired = new ArrayObject;
        $record = function (string $name) use ($fired): void {
            if (! $fired->offsetExists($name)) {
                $fired[$name] = ExternalCalls::insideTransaction();
            }
        };
        foreach (array_unique(array_filter(array_map(fn (FlowStep $step): ?string => $step->hook, $steps))) as $name) {
            match (app(HookRegistry::class)->get($name)->type) {
                HookType::Action => Hook::onAction($name, fn () => $record($name)),
                HookType::Validate => Hook::onValidate($name, function () use ($record, $name): array {
                    $record($name);

                    return [];
                }),
                default => Hook::onFilter($name, function (mixed $value) use ($record, $name): mixed {
                    $record($name);

                    return $value;
                }),
            };
        }

        return $fired;
    }

    /**
     * @param  list<FlowStep>  $steps
     * @return array<string, bool> hook => trong transaction (lần xuất hiện đầu)
     */
    public static function described(array $steps): array
    {
        $hooks = [];
        foreach ($steps as $step) {
            if ($step->hook !== null && ! array_key_exists($step->hook, $hooks)) {
                $hooks[$step->hook] = $step->transaction;
            }
        }

        return $hooks;
    }
}
