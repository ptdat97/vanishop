<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropUnique('payment_tx_gateway_unique');
            $table->unique(
                ['gateway_code', 'gateway_transaction_id', 'type', 'status'],
                'payment_tx_gateway_status_unique',
            );
        });
    }

    public function down(): void
    {
        $hasMultipleStatuses = DB::table('payment_transactions')
            ->select('gateway_code', 'gateway_transaction_id', 'type')
            ->groupBy('gateway_code', 'gateway_transaction_id', 'type')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleStatuses) {
            throw new RuntimeException('Cannot restore payment transaction uniqueness while one gateway transaction has multiple statuses.');
        }

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropUnique('payment_tx_gateway_status_unique');
            $table->unique(
                ['gateway_code', 'gateway_transaction_id', 'type'],
                'payment_tx_gateway_unique',
            );
        });
    }
};
