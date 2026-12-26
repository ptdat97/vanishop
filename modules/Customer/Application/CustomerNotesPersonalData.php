<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;

/**
 * Ghi chú CSKH về khách trong bản sao dữ liệu cá nhân: nội dung và ngày, không kèm người ghi.
 */
final class CustomerNotesPersonalData implements PersonalDataProvider
{
    public function code(): string
    {
        return 'service_notes';
    }

    public function label(): string
    {
        return __('customer::texts.personal_data.service_notes');
    }

    public function entries(int $customerId): array
    {
        return array_values(DB::table('customer_notes')->where('customer_id', $customerId)->orderBy('id')->get(['note', 'created_at'])
            ->map(fn (object $row): PersonalDataEntry => new PersonalDataEntry(__('customer::texts.personal_data.service_note'), (string) $row->note, Carbon::parse($row->created_at)))->all());
    }
}
