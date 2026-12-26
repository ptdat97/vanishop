<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Gửi lần lượt theo thứ tự kênh: các dòng nhật ký của cùng một tin chung `group_key`, `position` là thứ tự gửi. Kênh dự
 * phòng nằm chờ ở trạng thái `standby` với nội dung đã dựng sẵn.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->string('group_key', 160)->nullable()->after('idempotency_key');
            $table->unsignedSmallInteger('position')->default(0)->after('channel');
            $table->index(['group_key', 'status'], 'notification_logs_group_index');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropIndex('notification_logs_group_index');
            $table->dropColumn(['group_key', 'position']);
        });
    }
};
