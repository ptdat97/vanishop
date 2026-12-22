<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Dấu vết của bộ giá đã ghi sang Core: `vani:pricing-campaign:sync` so với giá tính lại để biết chiến dịch nào lệch. */
    public function up(): void
    {
        Schema::table('plg_pricing_campaigns', function (Blueprint $table) {
            $table->char('prices_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plg_pricing_campaigns', function (Blueprint $table) {
            $table->dropColumn('prices_hash');
        });
    }
};
