<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * vani.einvoice 1.0 (docs/05-plugin/specs/einvoice.md §5): hoá đơn điện tử của đơn (gốc, điều chỉnh khi trả hàng, thay thế)
 * và nhật ký phát hành (chỉ insert).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_einvoice_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('order_public_id', 40);                       // bản sao để storefront/danh sách không đọc bảng orders
            $table->string('order_number', 40);
            $table->string('kind', 16)->default('original');            // original | adjustment | replacement
            $table->foreignId('parent_id')->nullable()->constrained('plg_einvoice_invoices')->restrictOnDelete();
            $table->unsignedBigInteger('return_id')->nullable();         // phiếu trả hàng sinh hoá đơn điều chỉnh
            $table->string('reference', 64)->unique();                   // khoá idempotent gửi nhà cung cấp
            $table->string('provider', 64)->nullable();
            $table->string('status', 16)->default('pending');
            $table->json('buyer');
            $table->json('draft')->nullable();
            $table->string('template_code', 32)->nullable();
            $table->string('series', 32)->nullable();
            $table->string('number', 64)->nullable();
            $table->string('lookup_code', 128)->nullable();
            $table->string('lookup_url', 500)->nullable();
            $table->string('authority_code', 128)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->bigInteger('total_amount')->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->index(['order_id', 'kind']);
            $table->index('order_public_id');
            $table->index(['status', 'next_attempt_at']);
            $table->unique(['return_id', 'kind']);
        });

        Schema::create('plg_einvoice_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('plg_einvoice_invoices')->cascadeOnDelete();
            $table->string('type', 32);                                  // requested | issued | failed | retried | recorded | cancelled | replaced | buyer_updated
            $table->string('message', 500)->nullable();
            $table->string('actor', 64)->nullable();                     // staff:<id> | system
            $table->timestamp('created_at')->useCurrent();
            $table->index('invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_einvoice_events');
        Schema::dropIfExists('plg_einvoice_invoices');
    }
};
