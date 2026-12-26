<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Inventory\Domain\ReductionCause;

/**
 * Một thay đổi tồn tại (location, variant): adjust (±delta), count (đặt số kiểm kê), safety (tồn an toàn).
 */
final class StockChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('inventory.adjust');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'location_id' => ['required', 'integer'],
            'variant_id' => ['required', 'integer'],
            'action' => ['required', Rule::in(['adjust', 'count', 'safety'])],
            'quantity' => ['required', 'integer', 'min:-100000', 'max:1000000'],
            ...self::reasonRules($this->input('action'), $this->input('quantity'), $this->input('cause'), ['adjust', 'count']),
        ];
    }

    /**
     * Trừ tồn phải chọn loại lý do, chữ tự do chỉ bắt buộc khi chọn "khác"; các thao tác còn lại trong `$needReason` bắt buộc
     * có chữ.
     *
     * @param  list<string>  $needReason
     * @return array<string, list<mixed>>
     */
    public static function reasonRules(mixed $action, mixed $quantity, mixed $cause, array $needReason): array
    {
        $reduces = $action === 'adjust' && (int) $quantity < 0;

        return [
            'cause' => [Rule::requiredIf($reduces), 'nullable', Rule::in(ReductionCause::selectable())],
            'reason' => [Rule::requiredIf($reduces ? $cause === ReductionCause::Other->value : in_array($action, $needReason, true)), 'nullable', 'string', 'max:255'],
        ];
    }

    public static function cause(mixed $cause): ?ReductionCause
    {
        return is_string($cause) ? ReductionCause::tryFrom($cause) : null;
    }
}
