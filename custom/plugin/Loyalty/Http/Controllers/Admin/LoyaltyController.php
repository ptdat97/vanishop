<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customer\Contracts\CustomerDirectory;
use Modules\Customer\Contracts\Customers;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Contracts\PhoneNumberPolicy;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\StoreClock;
use Plugin\Loyalty\Application\AdminPanels;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;
use Plugin\Loyalty\Persistence\LoyaltyTier;

/**
 * Admin → Marketing → Tích điểm (spec §7.1): bảng hạng (tên, ngưỡng, hệ số, nhóm khách, điểm sinh nhật) và sổ điểm.
 * Cấu hình tỷ lệ/giới hạn/hạn điểm ở trang cấu hình plugin (form do Core sinh).
 */
final class LoyaltyController
{
    public const array TYPES = [Entry::EARN, Entry::RELEASE, Entry::REVERT, Entry::REDEEM, Entry::REFUND, Entry::EXPIRE, Entry::ADJUST, Entry::BONUS];

    public function index(Request $request, CustomerDirectory $directory, Customers $customers, CustomerSegments $segments, OrderReader $orders, PhoneNumberPolicy $phones, AdminPanels $panels): Response
    {
        Gate::authorize('loyalty.view');
        $filters = $request->validate([
            'phone' => ['nullable', 'string', 'max:20'], 'type' => ['nullable', Rule::in(self::TYPES)],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $phone = filled($filters['phone'] ?? null) ? $phones->normalize((string) $filters['phone']) : null;
        $customerId = filled($filters['phone'] ?? null) ? ($phone === null ? 0 : ($customers->idByPhone($phone) ?? 0)) : null;

        $entries = Entry::query()
            ->when($customerId !== null, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->when($filters['type'] ?? null, fn (Builder $query, mixed $type) => $query->where('type', $type))
            ->when($filters['from'] ?? null, fn (Builder $query, mixed $from) => $query->where('created_at', '>=', StoreClock::fromInput($from.'T00:00')))
            ->when($filters['to'] ?? null, fn (Builder $query, mixed $to) => $query->where('created_at', '<', StoreClock::fromInput($to.'T00:00')->addDay()))
            ->orderByDesc('id')->paginate(ListPage::perPage($request))->withQueryString();
        $people = $directory->summaries(array_values(array_unique($entries->getCollection()->pluck('customer_id')->all())));
        // Tối đa một trang khách; CustomerSummary không có public id nên tra một lần mỗi khách.
        $links = array_map(fn (int $id): ?string => ($publicId = $customers->find($id)?->publicId) === null ? null : route('admin.customers.show', $publicId), array_combine(array_keys($people), array_keys($people)));
        $numbers = $orders->numbers(array_values(array_unique(array_filter($entries->getCollection()->pluck('order_id')->all()))));
        $tierCounts = LoyaltyAccount::query()->whereNotNull('tier_id')->groupBy('tier_id')->selectRaw('tier_id, count(*) as total')->pluck('total', 'tier_id');

        return Inertia::render('Loyalty::Index', [
            'tiers' => LoyaltyTier::query()->orderBy('threshold_amount')->get()->map(fn (LoyaltyTier $tier): array => [
                'id' => $tier->id, 'code' => $tier->code, 'name' => $tier->name, 'threshold_amount' => $tier->threshold_amount,
                'earn_multiplier' => $tier->earn_multiplier_bp / 10_000, 'customer_group_id' => $tier->customer_group_id,
                'birthday_points' => $tier->birthday_points, 'customers' => (int) ($tierCounts[$tier->id] ?? 0),
            ])->all(),
            'lock_version' => (int) LoyaltyTier::query()->sum('lock_version'),
            'groups' => array_map(fn (array $group): array => ['value' => $group['id'], 'label' => $group['name']], $segments->groups()),
            'entries' => $entries->through(fn (Entry $entry): array => [
                'id' => $entry->id,
                'at' => StoreClock::format($entry->created_at),
                'type' => $entry->type,
                'type_label' => __("vani-loyalty::texts.types.{$entry->type}"),
                'points' => $entry->points,
                'points_label' => $panels->signed($entry),
                'customer' => $people[$entry->customer_id]->fullName ?? $people[$entry->customer_id]->phone ?? "#{$entry->customer_id}",
                'customer_url' => $links[$entry->customer_id] ?? null,
                'order' => $numbers[$entry->order_id] ?? null,
                'reason' => $panels->note($entry) ?: null,
            ])->items(),
            'pagination' => ListPage::props($entries),
            'filters' => ['phone' => $filters['phone'] ?? '', 'type' => $filters['type'] ?? '', 'from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? ''],
            'types' => array_map(fn (string $type): array => ['value' => $type, 'label' => __("vani-loyalty::texts.types.{$type}")], self::TYPES),
            'urls' => ['index' => route('admin.plugins.vani-loyalty.index'), 'tiers' => route('admin.plugins.vani-loyalty.tiers'), 'settings' => route('admin.plugins.settings', ['plugin' => 'vani.loyalty'])],
            'can' => ['manage' => Gate::allows('loyalty.manage')],
        ]);
    }

    /**
     * Lưu cả bảng hạng (khoá lạc quan theo tổng `lock_version`). Hạng thấp nhất luôn ngưỡng 0.
     */
    public function tiers(Request $request, CustomerSegments $segments, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('loyalty.manage');
        $groupIds = array_column($segments->groups(), 'id');
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'tiers' => ['required', 'array', 'min:1', 'max:10'],
            'tiers.*.id' => ['required', 'integer', 'distinct', Rule::exists('plg_loyalty_tiers', 'id')],
            'tiers.*.name' => ['required', 'string', 'max:60'],
            'tiers.*.threshold_amount' => ['required', 'integer', 'min:0', 'max:100000000000', 'distinct'],
            'tiers.*.earn_multiplier' => ['required', 'numeric', 'min:0', 'max:10'],
            'tiers.*.customer_group_id' => ['nullable', 'integer', Rule::in($groupIds)],
            'tiers.*.birthday_points' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);
        if (min(array_column($data['tiers'], 'threshold_amount')) !== 0) {
            throw ValidationException::withMessages(['tiers' => __('vani-loyalty::admin.errors.base_tier')]);
        }
        $groups = array_filter(array_column($data['tiers'], 'customer_group_id'));
        if (count($groups) !== count(array_unique($groups))) {
            throw ValidationException::withMessages(['tiers' => __('vani-loyalty::admin.errors.group_reused')]);
        }
        DB::transaction(function () use ($data, $audit): void {
            if ((int) LoyaltyTier::query()->lockForUpdate()->sum('lock_version') !== (int) $data['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => __('vani-loyalty::admin.errors.stale')]);
            }
            foreach ($data['tiers'] as $row) {
                $tier = LoyaltyTier::query()->findOrFail($row['id']);
                $tier->fill([
                    'name' => $row['name'], 'threshold_amount' => (int) $row['threshold_amount'], 'earn_multiplier_bp' => (int) round(((float) $row['earn_multiplier']) * 10_000),
                    'customer_group_id' => $row['customer_group_id'] ?? null, 'birthday_points' => (int) $row['birthday_points'], 'lock_version' => $tier->lock_version + 1,
                ])->save();
            }
            $audit->record('loyalty.tiers.updated', 'loyalty_tier', 0, ['tiers' => array_map(fn (array $row): array => ['id' => $row['id'], 'threshold_amount' => $row['threshold_amount']], $data['tiers'])]);
        });

        return back()->with('success', __('vani-loyalty::admin.saved'));
    }
}
