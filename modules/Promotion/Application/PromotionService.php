<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Promotion\Contracts\MonetaryPromotionConfig;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\Voucher;
use Modules\Shared\Support\StoreCurrency;

/**
 * Khuyến mãi và voucher trong Admin.
 */
final class PromotionService
{
    private const string VOUCHER_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PromotionRegistry $registry,
        private readonly PromotionUsageLedger $usage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, ?Promotion $promotion = null, ?int $expectedLockVersion = null): Promotion
    {
        if ($data['starts_at'] !== null && $data['ends_at'] !== null && strtotime((string) $data['ends_at']) <= strtotime((string) $data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => __('pricing::messages.window_invalid')]);
        }

        $action = $this->registry->action((string) $data['action_type']);
        $errors = $action === null ? [__('promotion::texts.promotion_service.unsupported_discount_type')] : $action->validateConfig($data['action_config']);
        if ($errors !== []) {
            throw ValidationException::withMessages(['action_config' => $errors]);
        }

        $rules = $this->validateRules((array) ($data['rules'] ?? []));
        unset($data['rules']);
        $usesMoney = $data['budget_amount'] !== null
            || ($action instanceof MonetaryPromotionConfig && $action->usesMoney($data['action_config']))
            || array_any($rules, function (array $rule): bool {
                $implementation = $this->registry->rule($rule['rule_type']);

                return $implementation instanceof MonetaryPromotionConfig && $implementation->usesMoney($rule['config']);
            });
        // Số tiền chỉ có nghĩa trong một tiền tệ (ADR-061): không chọn thì là tiền tệ cửa hàng.
        $data['currency_code'] ??= $usesMoney ? StoreCurrency::code() : null;

        return DB::transaction(function () use ($data, $rules, $promotion, $expectedLockVersion): Promotion {
            if ($promotion !== null) {
                $updated = Promotion::query()->whereKey($promotion->id)->where('lock_version', $expectedLockVersion)->increment('lock_version');
                if ($updated === 0) {
                    throw ValidationException::withMessages(['lock_version' => __('promotion::messages.stale')]);
                }
            }

            $promotion ??= new Promotion;
            $promotion->fill($data);
            $currencyChanged = $promotion->exists && $promotion->isDirty('currency_code');
            $promotion->save();
            if ($currencyChanged) {
                $this->usage->recountBudget($promotion->id);
            }
            $this->syncRules($promotion, $rules);
            $this->audit->record($promotion->wasRecentlyCreated ? 'promotion.created' : 'promotion.updated', 'promotion', $promotion->id,
                ['name' => $promotion->name, 'action' => $promotion->action_type, 'config' => $promotion->action_config, 'currency' => $promotion->currency_code, 'rules' => $rules]);

            return $promotion;
        });
    }

    /**
     * Kiểm tra danh sách rule: `type` phải do Core/plugin đang bật cung cấp, `config` do chính rule đó kiểm tra.
     *
     * @param  list<mixed>  $rules
     * @return list<array{rule_type: string, config: array<string, mixed>}>
     */
    private function validateRules(array $rules): array
    {
        $validated = [];

        foreach ($rules as $index => $rule) {
            $type = is_array($rule) ? (string) ($rule['type'] ?? '') : '';
            $config = is_array($rule) ? (array) ($rule['config'] ?? []) : [];
            $implementation = $this->registry->rule($type);

            if ($implementation === null) {
                throw ValidationException::withMessages(["rules.{$index}.type" => __('promotion::messages.rule_unknown', ['type' => $type])]);
            }

            $errors = $implementation->validateConfig($config);
            if ($errors !== []) {
                throw ValidationException::withMessages(["rules.{$index}.config" => $errors]);
            }

            $validated[] = ['rule_type' => $implementation->type(), 'config' => $config];
        }

        return $validated;
    }

    /**
     * @param  list<array{rule_type: string, config: array<string, mixed>}>  $rules
     */
    private function syncRules(Promotion $promotion, array $rules): void
    {
        $promotion->rules()->delete();

        foreach ($rules as $rule) {
            $promotion->rules()->create($rule);
        }
    }

    public function delete(Promotion $promotion): void
    {
        if (DB::table('promotion_usages')->where('promotion_id', $promotion->id)->exists()) {
            throw ValidationException::withMessages(['business' => __('promotion::messages.in_use')]);
        }

        DB::transaction(function () use ($promotion): void {
            $promotion->delete();
            $this->audit->record('promotion.deleted', 'promotion', $promotion->id, ['name' => $promotion->name]);
        });
    }

    /**
     * Tạo một mã cụ thể (code) hoặc sinh hàng loạt (prefix + count mã ngẫu nhiên). `customerId` = mã riêng của khách đó.
     *
     * @return list<string> các mã đã tạo
     */
    public function createVouchers(Promotion $promotion, ?string $code, ?string $prefix, int $count, ?int $usageLimit, ?string $expiresAt, ?int $customerId = null): array
    {
        $codes = $code !== null && $code !== ''
            ? [Voucher::normalize($code)]
            : $this->generateCodes(Voucher::normalize((string) $prefix), max(1, min(5000, $count)));

        if ($codes !== [] && Voucher::query()->whereIn('code', $codes)->exists()) {
            throw ValidationException::withMessages(['code' => __('promotion::texts.promotion_service.code_already_exists')]);
        }

        $expiresAt = $expiresAt === null || $expiresAt === '' ? null : Carbon::parse($expiresAt)->toDateTimeString();
        DB::transaction(function () use ($promotion, $codes, $usageLimit, $expiresAt, $customerId): void {
            $now = now();
            foreach (array_chunk($codes, 500) as $chunk) {
                Voucher::query()->insert(array_map(fn (string $voucherCode): array => [
                    'promotion_id' => $promotion->id, 'customer_id' => $customerId, 'code' => $voucherCode, 'usage_limit' => $usageLimit,
                    'used_count' => 0, 'expires_at' => $expiresAt, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }
            $this->audit->record('promotion.vouchers_created', 'promotion', $promotion->id,
                ['count' => count($codes), 'sample' => array_slice($codes, 0, 3), 'customer_id' => $customerId]);
        });

        return $codes;
    }

    /** Xoá voucher chưa dùng; đã dùng thì tắt để giữ lịch sử đơn. */
    public function removeVoucher(Voucher $voucher): void
    {
        if (DB::table('promotion_usages')->where('voucher_id', $voucher->id)->exists()) {
            $this->setVoucherStatus($voucher, 'inactive');

            return;
        }
        DB::transaction(function () use ($voucher): void {
            $voucher->delete();
            $this->audit->record('promotion.voucher_deleted', 'voucher', $voucher->id, ['code' => $voucher->code]);
        });
    }

    public function setVoucherStatus(Voucher $voucher, string $status): void
    {
        $voucher->update(['status' => $status]);
        $this->audit->record('promotion.voucher_status', 'voucher', $voucher->id, ['code' => $voucher->code, 'status' => $status]);
    }

    /**
     * @return list<string>
     */
    private function generateCodes(string $prefix, int $count): array
    {
        $codes = [];
        while (count($codes) < $count) {
            $random = '';
            for ($i = 0; $i < 8; $i++) {
                $random .= self::VOUCHER_ALPHABET[random_int(0, strlen(self::VOUCHER_ALPHABET) - 1)];
            }
            $codes[$prefix.$random] = true;
        }

        $codes = array_keys($codes);
        $taken = Voucher::query()->whereIn('code', $codes)->pluck('code')->all();

        return $taken === [] ? $codes : [...array_values(array_diff($codes, $taken)), ...$this->generateCodes($prefix, count($taken))];
    }
}
