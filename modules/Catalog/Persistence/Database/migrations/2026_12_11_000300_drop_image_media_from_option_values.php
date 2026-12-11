<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * 0.5.225: ảnh nhãn chỉ gán theo sản phẩm (`product_option_values.image_media_id`, 0.5.224) — bỏ ảnh nhãn mặc định của giá trị
 * (0.5.223) và ghi nhận dùng ảnh của nó ở Thư viện ảnh.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('mediables')->where('mediable_type', 'catalog.option_value')->delete();
        Schema::table('option_values', function (Blueprint $table): void {
            $table->dropColumn('image_media_id');
        });
    }

    public function down(): void
    {
        Schema::table('option_values', function (Blueprint $table): void {
            $table->unsignedBigInteger('image_media_id')->nullable()->after('family');
        });
    }
};
