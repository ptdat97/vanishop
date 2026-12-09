<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * vani.store-contents 1.0: nội dung thêm theo sản phẩm (điểm nổi bật theo ngôn ngữ, ẩn hộp ưu đãi) và banner đầu trang
 * danh mục / thương hiệu / bộ sưu tập. Thanh thông báo và hộp ưu đãi dùng chung lưu ở cấu hình plugin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_store_contents_product_extras', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->unique();
            $table->json('highlights')->nullable();
            $table->boolean('hide_promo_box')->default(false);
            $table->timestamps();
        });

        Schema::create('plg_store_contents_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->json('content')->nullable();
            $table->string('button_url', 500)->nullable();
            $table->unsignedBigInteger('desktop_media_id')->nullable();
            $table->unsignedBigInteger('mobile_media_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_store_contents_banners');
        Schema::dropIfExists('plg_store_contents_product_extras');
    }
};
