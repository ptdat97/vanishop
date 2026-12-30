<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Catalog\Contracts\MediaDirectory;

/*
 * Trang khách phải đồng ý khi mở tài khoản và các phiên bản đã công bố (ADR-062). Bảng phiên bản chỉ insert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plg_cms_pages', function (Blueprint $table) {
            $table->boolean('requires_consent')->default(false);
        });
        Schema::create('plg_cms_policy_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->json('documents'); // {ngôn ngữ: [{label, url, html}]}
            $table->string('content_hash', 64);
            $table->string('note', 500)->nullable();
            $table->timestamp('published_at');
        });
    }

    public function down(): void
    {
        app(MediaDirectory::class)->releaseUsages('plg.cms.policy');
        Schema::dropIfExists('plg_cms_policy_versions');
        Schema::table('plg_cms_pages', function (Blueprint $table) {
            $table->dropColumn('requires_consent');
        });
    }
};
