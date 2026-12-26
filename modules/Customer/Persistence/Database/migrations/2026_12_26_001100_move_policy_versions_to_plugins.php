<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ADR-062: phiên bản chính sách do plugin giữ nội dung quản lý; Core chỉ ghi mã phiên bản khách đã đồng ý.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('customer_policy_versions');
        Schema::table('customer_consent_events', function (Blueprint $table) {
            $table->string('policy_version', 40)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('customer_consent_events', function (Blueprint $table) {
            $table->unsignedInteger('policy_version')->nullable()->change();
        });
        Schema::create('customer_policy_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->json('documents');
            $table->string('content_hash', 64);
            $table->string('note', 500)->nullable();
            $table->timestamp('published_at');
        });
    }
};
