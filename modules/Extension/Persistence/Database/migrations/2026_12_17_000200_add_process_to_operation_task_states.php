<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Tiến trình của lượt đang chạy (PID + máy chủ): trang Tác vụ vận hành biết ngay lượt đã chết (worker bị kill vì hết giờ,
| tiến trình nền bị dừng) thay vì chờ ngưỡng thời gian.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operation_task_states', function (Blueprint $table) {
            $table->unsignedInteger('pid')->nullable()->after('error');
            $table->string('host', 255)->nullable()->after('pid');
        });
    }

    public function down(): void
    {
        Schema::table('operation_task_states', function (Blueprint $table) {
            $table->dropColumn(['pid', 'host']);
        });
    }
};
