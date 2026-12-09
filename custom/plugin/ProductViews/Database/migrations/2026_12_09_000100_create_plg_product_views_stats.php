<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lượt xem theo (sản phẩm, giờ UTC); dữ liệu cũ hơn 30 ngày gộp một dòng mỗi ngày (giờ 00:00). Không khoá ngoại sang bảng
 * Core (ADR-027).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_product_views_stats', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id');
            $table->dateTime('hour');
            $table->unsignedInteger('views')->default(0);
            $table->primary(['product_id', 'hour']);
            $table->index('hour');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_product_views_stats');
    }
};
