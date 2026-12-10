<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * vani.workflow: luật "Khi · Nếu · Thì" và lượt chạy. Chỉ lưu id của Core (không khoá ngoại, ADR-027), không lưu dữ liệu
 * cá nhân hay dữ liệu thô của event.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_workflow_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('trigger', 40);
            $table->json('conditions'); // [{type, value}]
            $table->json('actions'); // [{id (ULID), type, config}]
            $table->string('run_limit', 16)->default('per_subject'); // per_subject | per_customer | per_event
            $table->boolean('active')->default(false);
            $table->string('template', 40)->nullable(); // tạo từ mẫu nào (chống tạo trùng)
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index(['trigger', 'active']);
        });
        Schema::create('plg_workflow_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rule_id')->constrained('plg_workflow_rules')->cascadeOnDelete();
            $table->unsignedInteger('rule_version');
            $table->string('trigger', 40);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('shipment_id')->nullable();
            $table->json('subject')->nullable(); // dữ liệu nhỏ của event cho điều kiện: lý do huỷ, trạng thái vận đơn mới
            $table->string('dedupe_key', 160)->unique();
            // pending | running | waiting | done | skipped | failed | expired | cancelled
            $table->string('status', 16);
            $table->string('step', 26)->nullable(); // ULID của bước sẽ chạy / đang chờ / bị lỗi
            $table->timestamp('due_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->json('log')->nullable(); // [{step, type, result, note, at}]
            $table->timestamps();
            $table->index(['status', 'due_at']);
            $table->index(['rule_id', 'status']);
            $table->index('customer_id');
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_workflow_runs');
        Schema::dropIfExists('plg_workflow_rules');
    }
};
