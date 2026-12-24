<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Bản dịch của trang, bài viết, chuyên mục (backlog L1, ADR-038 §4): ngôn ngữ mặc định vẫn nằm ở bảng gốc, bảng này chỉ có
 * ngôn ngữ khác. `area` là không gian đường dẫn: `page` cho /pages/…, `news` dùng chung cho bài viết và chuyên mục.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_cms_translations', function (Blueprint $table): void {
            $table->id();
            $table->string('area', 8);
            $table->string('content_type', 16);
            $table->unsignedBigInteger('content_id');
            $table->string('locale', 12);
            $table->string('slug', 120)->nullable();
            $table->string('title', 200);
            $table->string('excerpt', 500)->nullable();
            $table->mediumText('body')->nullable();
            $table->string('meta_title', 200)->nullable();
            $table->string('meta_description', 300)->nullable();
            $table->timestamps();

            $table->unique(['content_type', 'content_id', 'locale']);
            $table->unique(['area', 'locale', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_cms_translations');
    }
};
