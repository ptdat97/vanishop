<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Contracts\StaffDirectory;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\CurrentContext;

final class OrderWork
{
    public function __construct(
        private readonly StaffDirectory $staff,
        private readonly AuditLogger $audit,
        private readonly CurrentContext $context,
    ) {}

    /** @return array<int, string> */
    public function assignees(): array
    {
        return $this->staff->eligibleFor('orders.view');
    }

    /** @return list<int> */
    public function assignedIds(): array
    {
        return Order::query()->whereNotNull('assignee_id')->distinct()->pluck('assignee_id')->map('intval')->all();
    }

    public static function normalizeLabel(string $label): string
    {
        return Str::lower(Str::squish($label));
    }

    /** @return list<string> */
    public function labels(): array
    {
        return DB::table('order_labels')->distinct()->orderBy('label')->pluck('label')->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<string>>
     */
    public function labelsFor(array $ids): array
    {
        return DB::table('order_labels')->whereIn('order_id', $ids)->orderBy('label')->get()
            ->groupBy('order_id')->map(fn (mixed $rows): array => $rows->pluck('label')->all())->all();
    }

    /**
     * @param  list<int>  $ids
     * @param  array{assignee_id?: ?int, add_labels?: list<string>, remove_labels?: list<string>}  $changes
     * @return array{updated: int, unchanged: int, missing: int}
     */
    public function apply(array $ids, array $changes): array
    {
        $setsAssignee = array_key_exists('assignee_id', $changes);
        $assignee = $changes['assignee_id'] ?? null;
        $add = array_values(array_unique(array_map(self::normalizeLabel(...), $changes['add_labels'] ?? [])));
        $remove = array_values(array_unique(array_map(self::normalizeLabel(...), $changes['remove_labels'] ?? [])));

        if ($assignee !== null && ! array_key_exists($assignee, $this->assignees())) {
            throw ValidationException::withMessages(['assignee_id' => __('ordering::messages.work_assignee_invalid')]);
        }
        $invalidLabels = array_filter([...$add, ...$remove], fn (string $label): bool => $label === '' || mb_strlen($label) > 60);
        if ($invalidLabels !== [] || array_intersect($add, $remove) !== []) {
            throw ValidationException::withMessages(['add_labels' => __('ordering::messages.work_labels_invalid')]);
        }
        if (! $setsAssignee && $add === [] && $remove === []) {
            throw ValidationException::withMessages(['changes' => __('ordering::messages.work_changes_required')]);
        }

        return DB::transaction(function () use ($ids, $setsAssignee, $assignee, $add, $remove): array {
            $orders = Order::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id', 'assignee_id']);
            $labels = $this->labelsFor($orders->modelKeys());
            $updated = 0;
            foreach ($orders as $order) {
                $current = $labels[$order->id] ?? [];
                $added = array_values(array_diff($add, $current));
                $removed = array_values(array_intersect($remove, $current));
                $previous = $order->assignee_id === null ? null : (int) $order->assignee_id;
                $assign = $setsAssignee && $previous !== $assignee;
                if (! $assign && $added === [] && $removed === []) {
                    continue;
                }

                if ($assign) {
                    Order::query()->whereKey($order->id)->toBase()->update(['assignee_id' => $assignee]);
                }
                if ($removed !== []) {
                    DB::table('order_labels')->where('order_id', $order->id)->whereIn('label', $removed)->delete();
                }
                if ($added !== []) {
                    DB::table('order_labels')->insert(array_map(fn (string $label): array => ['order_id' => $order->id, 'label' => $label], $added));
                }

                $details = ['added_labels' => $added, 'removed_labels' => $removed];
                if ($assign) {
                    $details['assignee'] = ['from' => $previous, 'to' => $assignee];
                }
                $actor = $this->context->has() ? $this->context->actor() : null;
                DB::table('order_events')->insert([
                    'order_id' => $order->id, 'type' => 'work_updated', 'source' => 'staff',
                    'actor_type' => $actor?->type->value, 'actor_id' => $actor?->id,
                    'correlation_id' => Context::get('correlation_id'), 'data' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
                ]);
                $this->audit->record('orders.work_updated', 'order', $order->id, $details);
                $updated++;
            }

            return ['updated' => $updated, 'unchanged' => $orders->count() - $updated, 'missing' => count($ids) - $orders->count()];
        }, attempts: 3);
    }
}
