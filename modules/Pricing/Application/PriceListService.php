<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Pricing\Contracts\Data\PriceQuotaRule;
use Modules\Pricing\Contracts\Data\PriceQuotaStatus;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Pricing\Events\PriceChanged;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceHistory;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\StoreCurrency;

/**
 * Bảng giá: tạo/sửa, gán kênh, nhập giá hàng loạt (ghi lịch sử giá + audit + event).
 */
final class PriceListService
{
    public const int MAX_AMOUNT = 1_000_000_000_000;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly VariantDirectory $variants,
        private readonly CurrentContext $context,
        private readonly PriceQuotas $quotas,
    ) {}

    /**
     * Suất cả bảng giá sửa ở form bảng giá Core (L79): tổng suất và tối đa mỗi khách; cả hai trống = gỡ suất cả bảng. Suất theo
     * sản phẩm/variant giữ nguyên.
     */
    public function saveListQuota(PriceList $list, ?int $limit, ?int $perCustomer): void
    {
        $rules = array_values(array_map(
            fn (PriceQuotaStatus $status): PriceQuotaRule => new PriceQuotaRule($status->scope, $status->scopeId, $status->limit, $status->perCustomerLimit),
            array_filter($this->quotas->status($list->id), fn (PriceQuotaStatus $status): bool => $status->scope !== PriceQuotaRule::SCOPE_LIST),
        ));
        if ($limit !== null || $perCustomer !== null) {
            $rules[] = new PriceQuotaRule(PriceQuotaRule::SCOPE_LIST, 0, $limit, $perCustomer);
        }
        $this->quotas->define($list->id, $rules);
    }

    /**
     * @param  array{code: string, name: string, type: string, currency_code?: string|null, customer_group_id?: ?int, priority: int, starts_at: ?string, ends_at: ?string, recurrence?: list<array{days: list<int>, from: string, to: string}>|null, status: string, managed_by?: string, managed_key?: string, managed_route?: ?string}  $data
     */
    public function save(array $data, ?PriceList $list = null, ?int $expectedLockVersion = null): PriceList
    {
        if ($data['starts_at'] !== null && $data['ends_at'] !== null && strtotime($data['ends_at']) <= strtotime($data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => __('pricing::messages.window_invalid')]);
        }

        return DB::transaction(function () use ($data, $list, $expectedLockVersion): PriceList {
            if ($list !== null) {
                $updated = PriceList::query()->whereKey($list->id)->where('lock_version', $expectedLockVersion)->increment('lock_version');
                if ($updated === 0) {
                    throw ValidationException::withMessages(['lock_version' => __('pricing::messages.stale')]);
                }
            }

            // Tiền tệ chỉ đặt lúc tạo: đổi sau đó làm sai mọi giá đã nhập.
            $list ??= new PriceList(['currency_code' => $data['currency_code'] ?? StoreCurrency::code()]);
            unset($data['currency_code']);
            if ($data['code'] === '') {
                // Mã tự sinh từ tên khi tạo (vd. "Sale 11.11" → sale-11-11, trùng thì thêm -2…); sửa để trống = giữ mã cũ.
                $data['code'] = $list->exists ? $list->code : $this->uniqueCode($data['name']);
            }
            $list->fill($data)->save();

            $this->audit->record($list->wasRecentlyCreated ? 'pricing.price_list.created' : 'pricing.price_list.updated', 'price_list', $list->id, ['code' => $list->code]);
            event(new PriceChanged($list->id, $list->prices()->pluck('variant_id')->all()));

            return $list;
        });
    }

    private function uniqueCode(string $name): string
    {
        $base = Str::limit(Str::slug($name), 56, '') ?: 'bang-gia';
        $code = $base;
        for ($suffix = 2; PriceList::query()->where('code', $code)->exists(); $suffix++) {
            $code = "{$base}-{$suffix}";
        }

        return $code;
    }

    /**
     * Nhập giá cho nhiều variant. amount null = gỡ giá khỏi bảng giá.
     *
     * @param  list<array{variant_id: int, amount: int|null, compare_at_amount: int|null}>  $rows
     */
    public function setPrices(PriceList $list, array $rows): int
    {
        $known = $this->variants->find(array_column($rows, 'variant_id'));
        foreach ($rows as $index => $row) {
            if (! isset($known[$row['variant_id']])) {
                throw ValidationException::withMessages(["prices.{$index}.variant_id" => __('pricing::messages.variant_not_found')]);
            }
            if ($row['amount'] !== null && $row['compare_at_amount'] !== null && $row['compare_at_amount'] <= $row['amount']) {
                throw ValidationException::withMessages(["prices.{$index}.compare_at_amount" => __('pricing::messages.compare_at_invalid')]);
            }
        }

        return DB::transaction(function () use ($list, $rows): int {
            $existing = Price::query()->where('price_list_id', $list->id)->where('min_qty', 1)
                ->whereIn('variant_id', array_column($rows, 'variant_id'))->lockForUpdate()->get()->keyBy('variant_id');
            $changed = [];
            $upserts = [];
            $deletes = [];
            $history = [];
            $now = now();
            $actor = $this->context->has() ? $this->context->actor() : null;

            // Ghi theo lô (đo 2026-11-16: đổi giá 600 SKU từng dòng ≈ 1.900 truy vấn, 4 s): một upsert, một delete, một insert
            // lịch sử cho mỗi 500 dòng. Hàng đã khoá ở trên nên không có ghi chen giữa đọc và ghi.
            foreach ($rows as $row) {
                $current = $existing->get($row['variant_id']);
                $oldAmount = $current?->amount;
                $oldCompare = $current?->compare_at_amount;
                $newCompare = $row['amount'] === null ? null : $row['compare_at_amount'];

                if ($oldAmount === $row['amount'] && $oldCompare === $newCompare) {
                    continue;
                }

                if ($row['amount'] === null) {
                    if ($current !== null) {
                        $deletes[] = $current->id;
                    }
                } else {
                    $upserts[$row['variant_id']] = [
                        'price_list_id' => $list->id, 'variant_id' => $row['variant_id'], 'min_qty' => 1,
                        'amount' => $row['amount'], 'compare_at_amount' => $newCompare, 'created_at' => $now, 'updated_at' => $now,
                    ];
                }

                $history[] = [
                    'price_list_id' => $list->id, 'variant_id' => $row['variant_id'],
                    'old_amount' => $oldAmount, 'new_amount' => $row['amount'], 'old_compare_at_amount' => $oldCompare, 'new_compare_at_amount' => $newCompare,
                    'actor_type' => $actor?->type->value, 'actor_id' => $actor?->id, 'correlation_id' => Context::get('correlation_id'), 'created_at' => $now,
                ];
                $changed[] = $row['variant_id'];
            }

            foreach (array_chunk(array_values($upserts), 500) as $chunk) {
                Price::query()->upsert($chunk, ['price_list_id', 'variant_id', 'min_qty'], ['amount', 'compare_at_amount', 'updated_at']);
            }
            foreach (array_chunk($deletes, 500) as $chunk) {
                Price::query()->whereKey($chunk)->delete();
            }
            foreach (array_chunk($history, 500) as $chunk) {
                PriceHistory::query()->insert($chunk);
            }

            if ($changed !== []) {
                $this->audit->record('pricing.prices.updated', 'price_list', $list->id, ['variants' => count($changed)]);
                event(new PriceChanged($list->id, $changed));
            }

            return count($changed);
        });
    }

    /** Tắt bảng giá của plugin đang tắt (L79): giá hết hiệu lực như khi lưu hoặc xoá bảng giá. */
    public function deactivate(PriceList $list): void
    {
        DB::transaction(function () use ($list): void {
            $list->forceFill(['status' => 'inactive', 'lock_version' => $list->lock_version + 1])->save();
            $this->audit->record('pricing.price_list.deactivated', 'price_list', $list->id, ['code' => $list->code, 'managed_by' => $list->managed_by]);
            event(new PriceChanged($list->id, $list->prices()->pluck('variant_id')->all()));
        });
    }

    public function delete(PriceList $list): void
    {
        DB::transaction(function () use ($list): void {
            $variantIds = $list->prices()->pluck('variant_id')->all();
            $list->delete();
            $this->audit->record('pricing.price_list.deleted', 'price_list', $list->id, ['code' => $list->code]);
            event(new PriceChanged($list->id, $variantIds));
        });
    }
}
