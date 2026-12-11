<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 0.5.223: ảnh riêng của giá trị tuỳ chọn (Thư viện ảnh) cho loại kiểu `image`; không chọn thì nhãn là ảnh SKU mang giá trị.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('option_values', function (Blueprint $table): void {
            $table->unsignedBigInteger('image_media_id')->nullable()->after('family');
        });
    }

    public function down(): void
    {
        Schema::table('option_values', function (Blueprint $table): void {
            $table->dropColumn('image_media_id');
        });
    }
};
