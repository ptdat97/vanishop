<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Giá bán thấp nhất khách vãng lai thấy lúc này (gồm bảng giá sale/chiến dịch đang chạy) — Pricing ghi qua contract
| ListPrices, tính lại khi giá đổi và tại mốc lịch bảng giá. Dùng cho điều kiện khoảng giá của bộ sưu tập tự động.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_listing', function (Blueprint $table): void {
            $table->bigInteger('sale_price_min')->nullable()->after('list_price_min');
            $table->index(['status', 'sale_price_min', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::table('product_listing', function (Blueprint $table): void {
            $table->dropIndex(['status', 'sale_price_min', 'product_id']);
            $table->dropColumn('sale_price_min');
        });
    }
};
