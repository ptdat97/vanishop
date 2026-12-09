<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Đơn tối thiểu tính sau giảm (mặc định — đúng số khách trả) hoặc trước giảm (rule `min_order_subtotal` `basis`, Core 0.5.192).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plg_coupons', function (Blueprint $table): void {
            $table->string('min_subtotal_basis', 16)->default('after_discount')->after('min_subtotal'); // after_discount | before_discount
        });
    }

    public function down(): void
    {
        Schema::table('plg_coupons', function (Blueprint $table): void {
            $table->dropColumn('min_subtotal_basis');
        });
    }
};
