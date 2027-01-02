<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Mỗi khách một giỏ đang mở: hai request đầu tiên cùng lúc không tạo hai giỏ rồi che mất hàng của nhau. */
    public function up(): void
    {
        $this->mergeDuplicates();

        Schema::table('carts', function (Blueprint $table) {
            $table->unsignedBigInteger('open_customer_id')->nullable()->virtualAs("CASE WHEN status = 'active' THEN customer_id END");
            $table->unique('open_customer_id');
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->dropUnique(['open_customer_id']);
        });
        Schema::table('carts', function (Blueprint $table) {
            $table->dropColumn('open_customer_id');
        });
    }

    /** Khách đang có nhiều giỏ mở: giữ giỏ dùng gần nhất, chuyển sang đó những món nó chưa có. */
    private function mergeDuplicates(): void
    {
        $customers = DB::table('carts')->where('status', 'active')->whereNotNull('customer_id')
            ->groupBy('customer_id')->havingRaw('COUNT(*) > 1')->pluck('customer_id');
        foreach ($customers as $customerId) {
            $carts = DB::table('carts')->where('status', 'active')->where('customer_id', $customerId)
                ->orderByDesc('last_activity_at')->orderByDesc('id')->get(['id', 'currency_code']);
            $kept = $carts->shift();
            foreach ($carts as $cart) {
                foreach (DB::table('cart_lines')->where('cart_id', $cart->id)->orderBy('id')->get(['id', 'variant_id', 'options_hash']) as $line) {
                    $exists = DB::table('cart_lines')->where('cart_id', $kept->id)->where('variant_id', $line->variant_id)->where('options_hash', $line->options_hash)->exists();
                    if (! $exists) {
                        // Khác tiền tệ thì giá lúc thêm không so được nữa.
                        DB::table('cart_lines')->where('id', $line->id)->update(['cart_id' => $kept->id] + ($cart->currency_code === $kept->currency_code ? [] : ['unit_price_snapshot' => null]));
                    }
                }
                DB::table('carts')->where('id', $cart->id)->update(['status' => 'merged']);
            }
        }
    }
};
