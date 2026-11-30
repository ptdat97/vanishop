<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('assignee_id')->nullable()->index()->constrained('staff_users')->nullOnDelete();
        });

        $binaryCollation = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'utf8mb4_bin' : null;
        Schema::create('order_labels', function (Blueprint $table) use ($binaryCollation): void {
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('label', 60)->collation($binaryCollation);
            $table->primary(['order_id', 'label']);
            $table->index(['label', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_labels');
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropForeign(['assignee_id']);
            $table->dropIndex(['assignee_id']);
            $table->dropColumn('assignee_id');
        });
    }
};
