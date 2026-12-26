<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bản chụp chính sách đã công bố: chỉ insert, không sửa, không xoá.
        Schema::create('customer_policy_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->json('documents');                        // {ngôn ngữ: [{label, url, html}]}
            $table->string('content_hash', 64);
            $table->boolean('important')->index();            // true = khách phải đồng ý lại
            $table->string('note', 500)->nullable();
            $table->timestamp('published_at');
        });

        Schema::table('customer_consent_events', function (Blueprint $table) {
            // Chỉ có ở đồng ý điều khoản; null = đồng ý khi chưa có phiên bản nào.
            $table->unsignedInteger('policy_version')->nullable()->after('action');
        });
    }

    public function down(): void
    {
        Schema::table('customer_consent_events', function (Blueprint $table) {
            $table->dropColumn('policy_version');
        });
        Schema::dropIfExists('customer_policy_versions');
    }
};
