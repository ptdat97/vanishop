<?php

declare(strict_types=1);

namespace Plugin\Workflow\Http\Controllers\Admin;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Promotion\Contracts\Data\VoucherPromotion;
use Modules\Promotion\Contracts\VoucherPromotions;
use Modules\Shared\Support\StoreLocale;
use Plugin\Workflow\Application\NotificationTypes;
use Plugin\Workflow\Application\RuleInspector;
use Plugin\Workflow\Application\RuleService;
use Plugin\Workflow\Domain\Conditions;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Domain\Triggers;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;

/**
 * Admin → Marketing → Tự động hoá: danh sách luật, form "Khi · Nếu · Thì", thử luật, luật mẫu.
 */
final class RuleController
{
    public function __construct(private readonly RuleService $rules, private readonly RuleInspector $inspector) {}

    public function index(): Response
    {
        Gate::authorize('workflow.view');
        $rules = WorkflowRule::query()->orderByDesc('id')->get();
        $warnings = $this->inspector->warnings($rules);
        $since = now()->subDays(30);
        $counts = WorkflowRun::query()->selectRaw('rule_id, status, count(*) as total')
            ->where(fn ($query) => $query->whereIn('status', [WorkflowRun::FAILED, ...WorkflowRun::OPEN])->orWhere('created_at', '>=', $since))
            ->groupBy('rule_id', 'status')->get();
        $count = fn (int $ruleId, array $statuses): int => (int) $counts->where('rule_id', $ruleId)->whereIn('status', $statuses)->sum('total');
        $recent = WorkflowRun::query()->selectRaw('rule_id, count(*) as total')->where('created_at', '>=', $since)->groupBy('rule_id')->pluck('total', 'rule_id');

        return Inertia::render('Workflow::Index', [
            'rules' => $rules->map(fn (WorkflowRule $rule): array => [
                'id' => $rule->id,
                'name' => $rule->name,
                'trigger' => $rule->trigger,
                'trigger_label' => __("vani-workflow::texts.triggers.{$rule->trigger}"),
                'active' => $rule->active,
                'runs_30d' => (int) ($recent[$rule->id] ?? 0),
                'failed' => $count($rule->id, [WorkflowRun::FAILED]),
                'waiting' => $count($rule->id, WorkflowRun::OPEN),
                'warnings' => $warnings[$rule->id] ?? [],
                'edit_url' => route('admin.plugins.vani-workflow.edit', $rule->id),
                'active_url' => route('admin.plugins.vani-workflow.active', $rule->id),
                'failed_url' => route('admin.plugins.vani-workflow.runs.index', ['rule' => $rule->id, 'status' => WorkflowRun::FAILED]),
            ])->all(),
            'urls' => [
                'create' => route('admin.plugins.vani-workflow.create'),
                'templates' => route('admin.plugins.vani-workflow.templates'),
                'runs' => route('admin.plugins.vani-workflow.runs.index'),
            ],
            'can' => ['manage' => Gate::allows('workflow.manage')],
        ]);
    }

    public function templates(): RedirectResponse
    {
        Gate::authorize('workflow.manage');
        try {
            $created = $this->rules->createTemplates();
        } catch (LockTimeoutException) {
            return back()->withErrors(['business' => __('vani-workflow::texts.templates_busy')]);
        }

        return back()->with('success', __('vani-workflow::texts.templates_created', ['count' => $created]));
    }

    public function create(): Response
    {
        Gate::authorize('workflow.manage');

        return $this->form(null);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('workflow.manage');
        $rule = $this->rules->save($request->all());

        return redirect()->route('admin.plugins.vani-workflow.edit', $rule->id)->with('success', __('vani-workflow::texts.saved'));
    }

    public function edit(WorkflowRule $rule): Response
    {
        Gate::authorize('workflow.view');

        return $this->form($rule);
    }

    public function update(Request $request, WorkflowRule $rule): RedirectResponse
    {
        Gate::authorize('workflow.manage');
        $this->rules->save($request->all(), $rule, (int) $request->input('lock_version'));

        return back()->with('success', __('vani-workflow::texts.saved'));
    }

    public function active(Request $request, WorkflowRule $rule): RedirectResponse
    {
        Gate::authorize('workflow.manage');
        $this->rules->setActive($rule, $request->boolean('active'));

        return back()->with('success', __($request->boolean('active') ? 'vani-workflow::texts.enabled' : 'vani-workflow::texts.disabled'));
    }

    public function destroy(WorkflowRule $rule): RedirectResponse
    {
        Gate::authorize('workflow.manage');
        $this->rules->delete($rule);

        return redirect()->route('admin.plugins.vani-workflow.index')->with('success', __('vani-workflow::texts.deleted'));
    }

    /** Thử luật đang soạn (chưa cần lưu) trên một đơn/khách có thật — không ghi gì. */
    public function dryRun(Request $request): JsonResponse
    {
        Gate::authorize('workflow.view');
        $input = $request->validate([
            'lookup' => ['required', 'string', 'max:40'],
            'event' => ['nullable', 'array'],
            'event.shipment_to' => ['nullable', 'string', 'max:40'],
            'event.reason' => ['nullable', 'string', 'max:190'],
        ]);
        $rule = $this->rules->validated([...$request->except(['lookup', 'event']), 'active' => false]);
        $result = $this->inspector->dryRun($rule, (string) $input['lookup'], $input['event'] ?? []);

        return response()->json(['data' => [
            ...$result,
            'conditions' => array_map(fn (array $row): array => [...$row, 'label' => __("vani-workflow::texts.conditions.{$row['type']}")], $result['conditions']),
            'steps' => array_map(fn (array $row): array => [...$row, 'label' => __("vani-workflow::texts.steps.{$row['type']}"),
                'note' => $row['note'] === null ? null : __("vani-workflow::texts.skip.{$row['note']}")], $result['steps']),
        ]]);
    }

    public function lookup(Request $request, CatalogLookup $catalog, string $kind): JsonResponse
    {
        Gate::authorize('workflow.manage');
        $query = (string) ($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '');
        if ($kind === 'tag') {
            return response()->json(['data' => array_map(fn (array $row): array => ['value' => $row['tag'],
                'label' => trans_choice('vani-workflow::admin.form.tag_customers', $row['customers'], ['count' => $row['customers']])],
                app(CustomerSegments::class)->tags($query, 20))]);
        }

        return response()->json(['data' => array_map(fn (array $row): array => ['value' => (string) $row['id'], 'label' => $row['name']],
            $catalog->search($kind, $query, StoreLocale::default()))]);
    }

    private function form(?WorkflowRule $rule): Response
    {
        $segments = app(CustomerSegments::class);
        $catalog = app(CatalogLookup::class);
        $locale = StoreLocale::default();
        $ids = fn (string $type): array => $rule === null ? [] : array_values(array_unique(array_merge([], ...array_map(
            fn (array $condition): array => array_map('intval', (array) ($condition['value'] ?? [])),
            array_filter($rule->conditions, fn (array $condition): bool => $condition['type'] === $type)))));

        return Inertia::render('Workflow::Form', [
            'rule' => $rule === null ? null : [
                'id' => $rule->id, 'name' => $rule->name, 'trigger' => $rule->trigger, 'conditions' => $rule->conditions,
                'actions' => array_map(fn (array $action): array => [...$action, 'notification_type' => $action['type'] === Steps::NOTIFY ? Steps::notificationType($action['id']) : null], $rule->actions),
                'run_limit' => $rule->run_limit, 'active' => $rule->active, 'lock_version' => $rule->lock_version,
                'warnings' => $this->inspector->warnings([$rule])[$rule->id] ?? [],
                'open_runs' => WorkflowRun::query()->where('rule_id', $rule->id)->whereIn('status', WorkflowRun::OPEN)->count(),
            ],
            'catalog' => [
                'triggers' => array_map(fn (string $code): array => [
                    'value' => $code, 'label' => __("vani-workflow::texts.triggers.{$code}"),
                    'conditions' => Conditions::forTrigger($code),
                    'steps' => array_values(array_filter(Steps::types(), fn (string $type): bool => Steps::allowed($type, $code))),
                    'lookup' => __(Triggers::provides($code, Triggers::ORDER) ? 'vani-workflow::texts.form.lookup_order' : 'vani-workflow::texts.form.lookup_customer'),
                ], Triggers::codes()),
                'conditions' => array_map(fn (string $type): array => ['value' => $type, 'label' => __("vani-workflow::texts.conditions.{$type}"), 'input' => Conditions::ALL[$type]['input']], array_keys(Conditions::ALL)),
                'steps' => array_map(fn (string $type): array => ['value' => $type, 'label' => __("vani-workflow::texts.steps.{$type}")], Steps::types()),
                'run_limits' => array_map(fn (string $code): array => ['value' => $code, 'label' => __("vani-workflow::texts.run_limits.{$code}")], WorkflowRule::RUN_LIMITS),
                'groups' => array_map(fn (array $group): array => ['value' => $group['id'], 'label' => $group['name']], $segments->groups()),
                'promotions' => array_map(fn (VoucherPromotion $promotion): array => ['value' => $promotion->id, 'label' => $promotion->name], app(VoucherPromotions::class)->available(now()->getTimestamp())),
                'shipment_statuses' => array_map(fn (string $code): array => ['value' => $code, 'label' => __("vani-workflow::texts.shipment_statuses.{$code}")], ['picked_up', 'in_transit', 'out_for_delivery', 'failed_attempt', 'delivered', 'returning', 'returned', 'cancelled']),
                'payment_methods' => array_map(fn (string $code): array => ['value' => $code, 'label' => __("vani-workflow::texts.payment_methods.{$code}")], ['cod', 'bank_transfer', 'vietqr', 'vnpay']),
                'sources' => array_map(fn (string $code): array => ['value' => $code, 'label' => __("vani-workflow::texts.sources.{$code}")], ['web', 'admin', 'app', 'zalo']),
                'categories' => array_map(fn (array $row): array => ['value' => (string) $row['id'], 'label' => $row['name']], array_values($catalog->adminCategories($ids('order_has_category'), $locale))),
                'brands' => array_map(fn (array $row): array => ['value' => (string) $row['id'], 'label' => $row['name']], array_values($catalog->visible('brand', $ids('order_has_brand'), $locale))),
                'variables' => NotificationTypes::VARIABLES,
                'max_steps' => WorkflowRule::MAX_STEPS,
                'wait' => ['min' => Steps::MIN_WAIT_HOURS, 'max' => Steps::MAX_WAIT_HOURS],
            ],
            'urls' => [
                'index' => route('admin.plugins.vani-workflow.index'),
                'save' => $rule === null ? route('admin.plugins.vani-workflow.store') : route('admin.plugins.vani-workflow.update', $rule->id),
                'delete' => $rule === null ? null : route('admin.plugins.vani-workflow.destroy', $rule->id),
                'dry_run' => route('admin.plugins.vani-workflow.dry-run'),
                'lookup' => route('admin.plugins.vani-workflow.lookup', ['kind' => '__kind__']),
                'templates' => route('admin.notifications.templates.index'),
                'runs' => $rule === null ? null : route('admin.plugins.vani-workflow.runs.index', ['rule' => $rule->id]),
            ],
            'can' => ['manage' => Gate::allows('workflow.manage')],
        ]);
    }
}
