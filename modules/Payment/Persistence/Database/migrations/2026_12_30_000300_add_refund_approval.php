<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Hoàn tiền hai bước: số đang chờ duyệt giữ chỗ trên khoản thanh toán, nên tổng hoàn vẫn không vượt số đã thu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->bigInteger('refund_pending_amount')->default(0)->after('refunded_amount');
        });
        Schema::table('refunds', function (Blueprint $table) {
            $table->boolean('owed')->default(false)->after('requested_by_id');
            $table->unsignedBigInteger('decided_by_id')->nullable()->after('owed');
            $table->timestamp('decided_at')->nullable()->after('decided_by_id');
            $table->string('decision_note')->nullable()->after('decided_at');
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_refund_pending_within_amount CHECK (refund_pending_amount >= 0 AND refunded_amount + refund_pending_amount <= amount)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE payments DROP CHECK payments_refund_pending_within_amount');
        }
        Schema::table('refunds', fn (Blueprint $table) => $table->dropColumn(['owed', 'decided_by_id', 'decided_at', 'decision_note']));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('refund_pending_amount'));
    }
};
