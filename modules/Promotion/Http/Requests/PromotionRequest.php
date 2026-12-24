<?php

declare(strict_types=1);

namespace Modules\Promotion\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Promotion\Domain\Stacking;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Domain\Schedule\WeeklySchedule;
use Modules\Shared\Http\Rules\WeeklyScheduleRule;

final class PromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('promotion.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(Markets $markets): array
    {
        $promotion = $this->route('promotion');

        return [
            'name' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'recurrence' => ['nullable', 'array', new WeeklyScheduleRule],
            'priority' => ['required', 'integer', 'min:-1000', 'max:1000'],
            'stacking' => ['required', Rule::enum(Stacking::class)],
            'requires_voucher' => ['required', 'boolean'],
            'action_type' => ['required', 'string', 'max:64'],
            'action_config' => ['present', 'array'],
            'rules' => ['nullable', 'array'],
            'rules.*.type' => ['required', 'string', 'max:64'],
            'rules.*.config' => ['nullable', 'array'],
            'currency_code' => ['nullable', 'string', Rule::in([...$markets->currencies(), $promotion instanceof Promotion ? $promotion->currency_code : null])],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'budget_amount' => ['nullable', 'integer', 'min:1'],
            'lock_version' => [$promotion instanceof Promotion ? 'required' : 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toData(): array
    {
        $data = collect($this->validated())->except('lock_version')->all();
        $data['recurrence'] = WeeklySchedule::fromArray($data['recurrence'] ?? null)?->toArray();
        $data['action_config'] = array_filter((array) $data['action_config'], fn (mixed $value): bool => $value !== null);
        $data['rules'] = array_map(
            fn (array $rule): array => ['type' => $rule['type'], 'config' => (array) ($rule['config'] ?? [])],
            array_values((array) ($data['rules'] ?? [])),
        );

        return $data + ['starts_at' => null, 'ends_at' => null, 'currency_code' => null, 'usage_limit' => null, 'usage_limit_per_customer' => null, 'budget_amount' => null];
    }
}
