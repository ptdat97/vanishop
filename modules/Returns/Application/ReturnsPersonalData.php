<?php

declare(strict_types=1);

namespace Modules\Returns\Application;

use Illuminate\Support\Facades\App;
use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Returns\Persistence\Models\ReturnAttachment;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Yêu cầu đổi trả của khách trong bản sao dữ liệu cá nhân.
 */
final class ReturnsPersonalData implements PersonalDataProvider
{
    private const int ORDER_CHUNK = 200;

    public function __construct(
        private readonly OrderReader $orders,
        private readonly ReturnReasons $reasons,
        private readonly MoneyFormatter $money,
    ) {}

    public function code(): string
    {
        return 'returns';
    }

    public function label(): string
    {
        return __('returns::texts.personal_data.label');
    }

    public function entries(int $customerId): array
    {
        $entries = [];
        foreach (array_chunk($this->orders->customerOrderIds($customerId), self::ORDER_CHUNK) as $orderIds) {
            $requests = ReturnRequest::query()->with('lines')->whereIn('order_id', $orderIds)->orderBy('id')->get();
            $names = $this->productNames(array_values(array_unique($requests->pluck('order_id')->all())));
            $photos = ReturnAttachment::query()->whereIn('return_request_id', $requests->modelKeys())->selectRaw('return_request_id, count(*) as photos')->groupBy('return_request_id')->pluck('photos', 'return_request_id');
            foreach ($requests as $request) {
                $entries[] = $this->entry($request, $names, (int) ($photos[$request->id] ?? 0));
            }
        }

        return $entries;
    }

    /**
     * @param  array<int, string>  $names  id dòng đơn → tên sản phẩm
     */
    private function entry(ReturnRequest $request, array $names, int $photos): PersonalDataEntry
    {
        $lines = [];
        foreach ($request->lines as $line) {
            $lines[] = ($names[$line->order_line_id] ?? '#'.$line->order_line_id)." × {$line->quantity}";
        }

        return PersonalDataEntry::of($request->number, [
            __("returns::labels.return_status.{$request->status->value}"),
            $this->reasons->label($request->reason_code, App::getLocale()),
            implode(', ', $lines),
            $request->refunded_amount === null ? null : __('returns::texts.personal_data.refunded', ['amount' => $this->money->format(Money::of($request->refunded_amount, $request->currency_code))]),
            $request->customer_note === null ? null : __('returns::texts.personal_data.note', ['note' => $request->customer_note]),
            $request->return_tracking_number === null ? null : __('returns::texts.personal_data.tracking', ['number' => $request->return_tracking_number]),
            $photos === 0 ? null : __('returns::texts.personal_data.photos', ['count' => $photos]),
        ], $request->created_at);
    }

    /**
     * @param  list<int>  $orderIds
     * @return array<int, string>
     */
    private function productNames(array $orderIds): array
    {
        $names = [];
        foreach ($orderIds === [] ? [] : $this->orders->linesOf($orderIds) as $lines) {
            foreach ($lines as $line) {
                $names[$line->id] = $line->productName;
            }
        }

        return $names;
    }
}
