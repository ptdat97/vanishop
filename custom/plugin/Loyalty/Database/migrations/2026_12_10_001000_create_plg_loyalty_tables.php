<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * vani.loyalty (spec docs/05-plugin/specs/loyalty.md §11): hạng, tài khoản điểm (bảng tóm tắt), sổ điểm append-only (R17) và
 * lô điểm khả dụng (FIFO, hạn riêng). Chỉ lưu id của Core (không khoá ngoại, ADR-027), không lưu dữ liệu cá nhân.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_loyalty_tiers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 60);
            $table->unsignedBigInteger('threshold_amount')->default(0); // chi tiêu 12 tháng (minor unit)
            $table->unsignedInteger('earn_multiplier_bp')->default(10_000); // 10.000 = ×1
            $table->unsignedBigInteger('customer_group_id')->nullable();
            $table->unsignedInteger('birthday_points')->default(0);
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
        });
        Schema::create('plg_loyalty_accounts', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->primary();
            $table->unsignedBigInteger('tier_id')->nullable();
            $table->timestamp('tier_since')->nullable();
            $table->unsignedInteger('available')->default(0);
            $table->unsignedInteger('pending')->default(0);
            $table->unsignedBigInteger('spend_12m')->default(0);
            $table->timestamps();
            $table->index('tier_id');
        });
        Schema::create('plg_loyalty_ledger', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('type', 16); // earn | release | revert | redeem | refund | expire | adjust | bonus
            $table->string('bucket', 12); // pending | available
            $table->integer('points'); // có dấu: + cộng vào bucket, − trừ khỏi bucket
            $table->unsignedBigInteger('order_id')->default(0); // 0 = không gắn đơn (khoá chống trùng cần NOT NULL)
            $table->string('reference', 64)->default('');
            $table->bigInteger('spend_amount')->default(0); // đóng góp vào chi tiêu xét hạng (release +, thu hồi sau hoàn tất −)
            $table->string('tier_code', 32)->nullable();
            $table->string('actor', 64)->nullable();
            $table->string('reason', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['type', 'order_id', 'reference']);
            $table->index(['customer_id', 'id']);
            $table->index(['order_id']);
            $table->index(['created_at']);
        });
        Schema::create('plg_loyalty_lots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('ledger_id');
            $table->unsignedInteger('points');
            $table->unsignedInteger('remaining');
            $table->timestamp('expires_at');
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'remaining', 'expires_at', 'id']);
            $table->index(['expires_at']);
        });

        // Hạng mặc định (spec D7, D8): Owner sửa ở Admin → Khách hàng → Tích điểm.
        $now = now();
        DB::table('plg_loyalty_tiers')->insert([
            ['code' => 'member', 'name' => 'Member', 'threshold_amount' => 0, 'earn_multiplier_bp' => 10_000, 'birthday_points' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'silver', 'name' => 'Silver', 'threshold_amount' => 3_000_000, 'earn_multiplier_bp' => 12_000, 'birthday_points' => 100, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'gold', 'name' => 'Gold', 'threshold_amount' => 10_000_000, 'earn_multiplier_bp' => 15_000, 'birthday_points' => 200, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'diamond', 'name' => 'Diamond', 'threshold_amount' => 30_000_000, 'earn_multiplier_bp' => 20_000, 'birthday_points' => 500, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_loyalty_lots');
        Schema::dropIfExists('plg_loyalty_ledger');
        Schema::dropIfExists('plg_loyalty_accounts');
        Schema::dropIfExists('plg_loyalty_tiers');
    }
};
