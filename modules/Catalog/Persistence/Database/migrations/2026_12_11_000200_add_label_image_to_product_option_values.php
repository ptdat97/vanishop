<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * 0.5.224: ảnh nhãn là lớp tuỳ chọn trên mọi kiểu hiển thị, gán theo từng sản phẩm (`product_option_values.image_media_id`);
 * bỏ kiểu hiển thị riêng `image` (0.5.222) — loại đang dùng chuyển về `button`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_option_values', function (Blueprint $table): void {
            $table->unsignedBigInteger('image_media_id')->nullable()->after('option_value_id');
        });
        DB::table('option_types')->where('display_type', 'image')->update(['display_type' => 'button']);
    }

    public function down(): void
    {
        Schema::table('product_option_values', function (Blueprint $table): void {
            $table->dropColumn('image_media_id');
        });
    }
};
