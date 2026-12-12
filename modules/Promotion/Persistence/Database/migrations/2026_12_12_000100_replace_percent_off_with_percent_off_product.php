<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Loại `percent_off` đã gỡ (0.5.238): cùng cách tính và cấu hình với `percent_off_product`.
     */
    public function up(): void
    {
        DB::table('promotions')->where('action_type', 'percent_off')->update(['action_type' => 'percent_off_product']);
        DB::table('promotion_usages')->where('recheck_config->action_type', 'percent_off')->update(['recheck_config->action_type' => 'percent_off_product']);
    }

    /**
     * Không đảo ngược: không phân biệt được khuyến mãi nào vốn là `percent_off`, và hai loại tính như nhau.
     */
    public function down(): void {}
};
