<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Trạng thái sản phẩm trên lưới tồn: SKU của mẫu nháp / ngừng bán không phải việc cần nhập hàng, nên "hết hàng" và "sắp hết"
| chỉ tính SKU đang bán của sản phẩm đang bán. Dữ liệu có sẵn: chạy `vani:catalog:rebuild-listing`.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_grid_index', function (Blueprint $table): void {
            $table->string('product_status', 16)->default('active')->after('status');
            $table->dropIndex('stock_grid_attention');
            $table->index(['product_status', 'status', 'tracked', 'sellable'], 'stock_grid_attention');
        });
    }

    public function down(): void
    {
        Schema::table('stock_grid_index', function (Blueprint $table): void {
            $table->dropIndex('stock_grid_attention');
            $table->dropColumn('product_status');
            $table->index(['status', 'tracked', 'sellable'], 'stock_grid_attention');
        });
    }
};
