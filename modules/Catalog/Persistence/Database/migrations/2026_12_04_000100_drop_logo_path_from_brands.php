<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 0.5.144 (R39): logo thương hiệu chỉ từ Thư viện ảnh (`logo_media_id`); bỏ cột file logo cũ (trước 0.3.90).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table): void {
            $table->dropColumn('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table): void {
            $table->string('logo_path', 512)->nullable()->after('description');
        });
    }
};
