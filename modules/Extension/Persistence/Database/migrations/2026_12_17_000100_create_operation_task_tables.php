<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Tác vụ vận hành (Admin → Hệ thống → Tác vụ vận hành, production.md §14): trạng thái lượt chạy gần nhất của mỗi tác vụ và
| lịch sử lượt chạy cần xem lại (lỗi, chạy tay, tác vụ chạy từ hằng giờ trở lên). Lịch sử giữ 30 ngày (`vani:operations:prune`).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operation_task_states', function (Blueprint $table) {
            $table->string('task_key', 128)->primary();
            $table->string('status', 16)->nullable();
            $table->string('trigger', 16)->nullable();
            $table->dateTime('started_at', 3)->nullable();
            $table->dateTime('finished_at', 3)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->smallInteger('exit_code')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('last_succeeded_at')->nullable();
            $table->dateTime('last_failed_at')->nullable();
            $table->dateTime('queued_at')->nullable();
            $table->unsignedBigInteger('queued_by')->nullable();
        });

        Schema::create('operation_task_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task_key', 128);
            $table->string('trigger', 16);
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('status', 16);
            $table->dateTime('started_at', 3);
            $table->dateTime('finished_at', 3)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->smallInteger('exit_code')->nullable();
            $table->text('output')->nullable();
            $table->text('error')->nullable();
            $table->index(['task_key', 'id']);
            $table->index('started_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_task_runs');
        Schema::dropIfExists('operation_task_states');
    }
};
