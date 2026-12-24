<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Support\StoreCurrency;

/*
 * Tiền tệ khuyến mãi áp dụng (ADR-061 đợt 3b); null = mọi tiền tệ. Khuyến mãi đang có giữ nguyên phạm vi: chỉ đơn bằng tiền tệ
 * cửa hàng, để mở thị trường mới không tự kéo theo ưu đãi cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->char('currency_code', 3)->nullable()->after('action_config');
        });
        DB::table('promotions')->update(['currency_code' => StoreCurrency::code()]);
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn('currency_code');
        });
    }
};
