<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * vani.cms 1.9.7 (R39 của Core): ảnh bìa chỉ từ Thư viện ảnh (`cover_media_id`); bỏ cột ảnh bìa tải riêng của CMS 1.0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plg_cms_posts', function (Blueprint $table): void {
            $table->dropColumn('cover_path');
        });
    }

    public function down(): void
    {
        Schema::table('plg_cms_posts', function (Blueprint $table): void {
            $table->string('cover_path')->nullable();
        });
    }
};
