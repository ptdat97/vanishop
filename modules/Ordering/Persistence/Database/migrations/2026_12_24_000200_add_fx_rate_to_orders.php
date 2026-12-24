<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tỷ giá sang tiền tệ cửa hàng lúc đặt (ADR-061 §5): đổi tỷ giá sau đó không đổi đơn cũ. Trống: đơn dùng tiền tệ cửa hàng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('fx_rate_micros')->nullable()->after('currency_code');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('fx_rate_micros');
        });
    }
};
