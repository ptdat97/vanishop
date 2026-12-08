<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ADR-014: mỗi lần nhận khoá idempotency có mã sở hữu riêng (`owner`). `complete`/`release` chỉ chấp nhận đúng mã của lần
 * nhận hiện tại — request A chạy quá hạn bị request B chiếm lại, khi A quay về không xoá/ghi đè bản ghi B đang giữ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('idempotency_keys', function (Blueprint $table) {
            $table->char('owner', 36)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('idempotency_keys', function (Blueprint $table) {
            $table->dropColumn('owner');
        });
    }
};
