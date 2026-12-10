<?php

declare(strict_types=1);

namespace Modules\Pricing\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Vì sao variant có giá này (decision trace, 0.5.198): strategy nào chọn, theo lý do nào, các bảng giá đã xét và kết quả
 * của từng bảng, bảng nào bị loại trước khi xét, giá có bị plugin đổi (và kẹp theo trần giảm) không. Chụp vào dòng đơn
 * (`order_lines.meta.pricing_trace.price`) để trả lời khách/nhân viên sau này, kể cả khi bảng giá đã đổi.
 *
 * Mọi số tiền là minor unit theo tiền tệ của giá. Strategy của plugin không điền thì Core ghi lý do {@see self::REASON_STRATEGY}.
 *
 * @phpstan-type Candidate array{price_list_code: string, type: string, priority: int, amount: int, compare_at: ?int, outcome: string}
 * @phpstan-type Excluded array{price_list_code: string, reason: string}
 * @phpstan-type Adjustment array{by: string, original_amount: int, original_compare_at: ?int}
 */
#[PluginApi]
final readonly class PriceDecision
{
    /** Chỉ một bảng giá có giá cho variant. */
    public const string REASON_ONLY_PRICE = 'only_price';

    /** Giá thấp nhất trong các bảng khách được hưởng thắng (0.5.189). */
    public const string REASON_LOWEST_PRICE = 'lowest_price';

    /** Nhiều bảng cùng giá thấp nhất: priority cao hơn thắng. */
    public const string REASON_PRIORITY_TIEBREAK = 'priority_tiebreak';

    /** Cùng giá, cùng priority: bảng tạo trước (id nhỏ hơn) thắng. */
    public const string REASON_ORDER_TIEBREAK = 'order_tiebreak';

    /** Strategy của plugin chọn giá và không giải thích thêm. */
    public const string REASON_STRATEGY = 'strategy';

    public const string OUTCOME_SELECTED = 'selected';

    public const string OUTCOME_HIGHER_PRICE = 'higher_price';

    public const string OUTCOME_LOWER_PRIORITY = 'lower_priority';

    public const string OUTCOME_LATER_LIST = 'later_list';

    /** Bảng giá có lịch lặp theo tuần, đang ngoài khung giờ. */
    public const string EXCLUDED_OUTSIDE_SCHEDULE = 'outside_schedule';

    /** Suất giá của bảng đã hết, hoặc khách đã dùng hết lượt. */
    public const string EXCLUDED_QUOTA_EXHAUSTED = 'quota_exhausted';

    /** Plugin đổi giá qua hook `vani.service.pricing.prices`. */
    public const string ADJUSTED_BY_PLUGIN = 'plugin';

    /** Plugin đổi giá vượt trần giảm của cửa hàng: Core đã kẹp lại (0.5.190). */
    public const string ADJUSTED_BY_PLUGIN_CAPPED = 'plugin_capped';

    /**
     * @param  list<Candidate>  $candidates  các mức giá đã xét, theo thứ tự xếp hạng (mức thắng đầu tiên)
     * @param  list<Excluded>  $excluded
     * @param  Adjustment|null  $adjustment
     */
    public function __construct(
        public string $strategy,
        public string $reason,
        public array $candidates = [],
        public array $excluded = [],
        public ?array $adjustment = null,
    ) {}

    public function withAdjustment(string $by, int $originalAmount, ?int $originalCompareAt): self
    {
        return new self($this->strategy, $this->reason, $this->candidates, $this->excluded,
            ['by' => $by, 'original_amount' => $originalAmount, 'original_compare_at' => $originalCompareAt]);
    }

    /**
     * @return array{strategy: string, reason: string, candidates: list<Candidate>, excluded: list<Excluded>, adjustment: Adjustment|null}
     */
    public function toArray(): array
    {
        return ['strategy' => $this->strategy, 'reason' => $this->reason, 'candidates' => $this->candidates, 'excluded' => $this->excluded, 'adjustment' => $this->adjustment];
    }

    /**
     * @param  array<string, mixed>  $data  từ {@see self::toArray()} (snapshot đã lưu)
     */
    public static function fromArray(array $data): self
    {
        return new self((string) ($data['strategy'] ?? ''), (string) ($data['reason'] ?? self::REASON_STRATEGY),
            array_values((array) ($data['candidates'] ?? [])), array_values((array) ($data['excluded'] ?? [])),
            isset($data['adjustment']) && is_array($data['adjustment']) ? $data['adjustment'] : null);
    }
}
