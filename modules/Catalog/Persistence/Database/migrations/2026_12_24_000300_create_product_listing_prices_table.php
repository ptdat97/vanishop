<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Support\StoreCurrency;

/**
 * Giá bán thấp nhất để lọc và sắp xếp lưu theo cặp sản phẩm–tiền tệ (ADR-061 §3), thay cột `product_listing.sale_price_min`.
 * Không có dòng = sản phẩm chưa có giá ở tiền tệ đó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_listing_prices', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id');
            $table->char('currency_code', 3);
            $table->bigInteger('sale_price_min');

            $table->primary(['product_id', 'currency_code']);
            $table->index(['currency_code', 'sale_price_min', 'product_id'], 'product_listing_prices_sort_index');
            $table->foreign('product_id')->references('product_id')->on('product_listing')->cascadeOnDelete();
        });
        DB::table('product_listing_prices')->insertUsing(
            ['product_id', 'currency_code', 'sale_price_min'],
            DB::table('product_listing')->whereNotNull('sale_price_min')->selectRaw('product_id, ?, sale_price_min', [StoreCurrency::code()]),
        );
        Schema::table('product_listing', function (Blueprint $table): void {
            $table->dropIndex(['status', 'sale_price_min', 'product_id']);
            $table->dropColumn('sale_price_min');
        });
    }

    public function down(): void
    {
        Schema::table('product_listing', function (Blueprint $table): void {
            $table->bigInteger('sale_price_min')->nullable()->after('list_price_min');
            $table->index(['status', 'sale_price_min', 'product_id']);
        });
        DB::table('product_listing')->update(['sale_price_min' => DB::raw(
            '(select lp.sale_price_min from product_listing_prices lp where lp.product_id = product_listing.product_id and lp.currency_code = '.DB::getPdo()->quote(StoreCurrency::code()).')',
        )]);
        Schema::dropIfExists('product_listing_prices');
    }
};
