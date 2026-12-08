<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ADR-013: `lock_token` đánh dấu lần nhận message của một worker. Khi ghi kết quả (sent/processed/pending/failed…), worker
 * chỉ được ghi nếu vẫn giữ đúng token — worker cũ quay về trễ sau khi message đã bị reclaim và worker khác xử lý xong
 * không thể ghi đè trạng thái mới.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_outbox', function (Blueprint $table) {
            $table->char('lock_token', 36)->nullable()->after('locked_at');
        });

        Schema::table('integration_inbox', function (Blueprint $table) {
            $table->char('lock_token', 36)->nullable()->after('locked_at');
        });
    }

    public function down(): void
    {
        Schema::table('integration_outbox', function (Blueprint $table) {
            $table->dropColumn('lock_token');
        });

        Schema::table('integration_inbox', function (Blueprint $table) {
            $table->dropColumn('lock_token');
        });
    }
};
