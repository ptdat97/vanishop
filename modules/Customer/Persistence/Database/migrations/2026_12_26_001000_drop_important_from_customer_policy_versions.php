<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Không còn hỏi khách đồng ý lại nên không phân loại mức thay đổi.
        Schema::table('customer_policy_versions', function (Blueprint $table) {
            $table->dropIndex(['important']);
            $table->dropColumn('important');
        });
    }

    public function down(): void
    {
        Schema::table('customer_policy_versions', function (Blueprint $table) {
            $table->boolean('important')->default(false)->index()->after('content_hash');
        });
    }
};
