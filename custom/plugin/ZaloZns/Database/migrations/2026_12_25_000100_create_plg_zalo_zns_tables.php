<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * vani.zalo-zns: kết nối Official Account (token mã hoá), mẫu tin đồng bộ từ Zalo, sổ tin đã gửi.
 * Sổ tin không chứa số điện thoại, nội dung hay mã xác thực; người nhận tra ở notification_logs qua `notification_log_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_zalo_zns_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('app_id', 40)->unique();
            $table->string('oa_id', 40)->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('access_expires_at')->nullable();
            $table->timestamp('refresh_expires_at')->nullable();
            $table->unsignedInteger('daily_quota')->nullable();
            $table->unsignedInteger('remaining_quota')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('plg_zalo_zns_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('template_id', 40)->unique();
            $table->string('name', 190)->nullable();
            $table->string('status', 30);
            $table->string('tag', 40)->nullable();
            $table->json('params')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('plg_zalo_zns_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('tracking_id', 48)->unique();
            $table->string('purpose', 20);
            $table->unsignedBigInteger('notification_log_id')->nullable()->index('plg_zalo_zns_msg_log');
            $table->string('template_id', 40);
            $table->string('provider_message_id', 100)->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('created_at')->nullable()->index('plg_zalo_zns_msg_created');
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_zalo_zns_messages');
        Schema::dropIfExists('plg_zalo_zns_templates');
        Schema::dropIfExists('plg_zalo_zns_connections');
    }
};
