<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Nhật ký thông báo được ghi trước khi đẩy job. Khi đẩy job lỗi, bản ghi còn `queued` nhưng chưa có job — lần gọi lại cùng
 * key phải đẩy lại được. `dispatched_at` đánh dấu "đã đẩy job thành công" để phân biệt bản ghi chờ gửi bình thường với bản
 * ghi mồ côi (ghi xong mà chưa đẩy được job).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->timestamp('dispatched_at')->nullable()->after('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropColumn('dispatched_at');
        });
    }
};
