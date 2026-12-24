<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Contracts\CustomerGroupDirectory;
use Modules\Pricing\Domain\PriceListType;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Domain\Schedule\WeeklySchedule;
use Modules\Shared\Http\Rules\WeeklyScheduleRule;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;

final class PriceListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('pricing.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $list = $this->route('priceList');
        $list = $list instanceof PriceList ? $list : null;
        $isBase = $list?->type === PriceListType::Base;
        // Mỗi tiền tệ một bảng giá niêm yết (mã `base`, `base-usd`…): đã có thì tạo mới chỉ Sale/Thành viên; bảng niêm yết giữ
        // loại và mã.
        $baseAllowed = $isBase || ($list === null && ! PriceList::query()->where('type', PriceListType::Base)->where('currency_code', $this->currency())->exists());

        return [
            'code' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/',
                Rule::unique('price_lists', 'code')->ignore($list?->id),
                Rule::prohibitedIf($isBase && $this->input('code') !== null && $this->input('code') !== $list->code)],
            'name' => ['required', 'string', 'max:255'],
            // Chỉ nhận lúc tạo; bảng giá đã có giữ nguyên tiền tệ.
            'currency_code' => ['nullable', 'string', Rule::in(app(Markets::class)->currencies())],
            'type' => ['required', Rule::in($isBase ? [PriceListType::Base->value] : array_values(array_filter(
                array_column(PriceListType::cases(), 'value'),
                fn (string $type): bool => $type !== PriceListType::Base->value || $baseAllowed,
            )))],
            // Giá thành viên: bảng `member` bắt buộc gắn nhóm khách; loại khác có thể gắn (vd. sale riêng cho VIP).
            'customer_group_id' => [Rule::requiredIf($this->input('type') === PriceListType::Member->value), 'nullable', 'integer',
                Rule::in(array_column(app(CustomerGroupDirectory::class)->groups(), 'id'))],
            'priority' => ['nullable', 'integer', 'min:-1000', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'recurrence' => ['nullable', 'array', new WeeklyScheduleRule],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'lock_version' => [$list instanceof PriceList ? 'required' : 'nullable', 'integer', 'min:0'],
            // Suất cả bảng giá (L79) — bảng niêm yết không có suất.
            'quota_limit' => ['nullable', 'integer', 'min:1', 'max:1000000', Rule::prohibitedIf($this->input('type') === PriceListType::Base->value)],
            'quota_per_customer' => ['nullable', 'integer', 'min:1', 'max:1000000', Rule::prohibitedIf($this->input('type') === PriceListType::Base->value)],
        ];
    }

    private function currency(): string
    {
        return is_string($this->input('currency_code')) ? $this->input('currency_code') : StoreCurrency::code();
    }

    /**
     * @return array{limit: ?int, per_customer: ?int}
     */
    public function quota(): array
    {
        $value = fn (string $key): ?int => $this->validated($key) === null ? null : (int) $this->validated($key);

        return ['limit' => $value('quota_limit'), 'per_customer' => $value('quota_per_customer')];
    }

    /**
     * @return array{code: string, name: string, type: string, currency_code: string, customer_group_id: ?int, priority: int, starts_at: ?string, ends_at: ?string, recurrence: list<array{days: list<int>, from: string, to: string}>|null, status: string}
     */
    public function toData(): array
    {
        $list = $this->route('priceList');
        $currency = $list instanceof PriceList ? $list->currency_code : $this->currency();

        return [
            'currency_code' => $currency,
            'code' => $this->validated('type') === PriceListType::Base->value ? ListPriceSync::baseCode($currency) : (string) ($this->validated('code') ?? ''),
            'name' => (string) $this->validated('name'),
            'type' => (string) $this->validated('type'),
            'customer_group_id' => $this->validated('customer_group_id') === null ? null : (int) $this->validated('customer_group_id'),
            // Để trống = mặc định theo loại (niêm yết 0, sale 10, thành viên 20) — nhân viên không cần biết "priority".
            'priority' => $this->validated('priority') === null ? PriceListType::from((string) $this->validated('type'))->defaultPriority() : (int) $this->validated('priority'),
            // Nhân viên nhập theo giờ cửa hàng; lưu UTC.
            'starts_at' => $this->validated('starts_at') === null ? null : StoreClock::fromInput((string) $this->validated('starts_at'))->toDateTimeString(),
            'ends_at' => $this->validated('ends_at') === null ? null : StoreClock::fromInput((string) $this->validated('ends_at'))->toDateTimeString(),
            // Lịch lặp theo tuần (0.5.116); bảng giá niêm yết luôn chạy.
            'recurrence' => $this->validated('type') === PriceListType::Base->value ? null : WeeklySchedule::fromArray($this->validated('recurrence'))?->toArray(),
            'status' => (string) $this->validated('status'),
        ];
    }
}
