<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 0.5.183 (core-plugin-extraction T2): thống kê lượt xem chuyển sang plugin `vani.product-views` (bảng riêng của plugin).
 * Core chỉ còn beacon + event ProductViewed. Chưa go-live nên không chép dữ liệu cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('product_view_stats');
    }

    public function down(): void
    {
        Schema::create('product_view_stats', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id');
            $table->dateTime('hour');
            $table->unsignedInteger('views')->default(0);
            $table->primary(['product_id', 'hour']);
            $table->index('hour');
        });
    }
};
