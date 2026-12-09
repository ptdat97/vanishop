<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
 * vani.cms 1.9.x: tính năng "Nội dung thêm" (điểm nổi bật sản phẩm, banner danh mục — đặc tả store-content.md) chuyển
 * sang plugin vani.store-contents (bảng plg_store_contents_*). Giai đoạn dev: không chuyển dữ liệu cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('plg_cms_category_banners');
        Schema::dropIfExists('plg_cms_product_extras');
    }

    public function down(): void
    {
        // Không khôi phục: dữ liệu thuộc plugin mới.
    }
};
