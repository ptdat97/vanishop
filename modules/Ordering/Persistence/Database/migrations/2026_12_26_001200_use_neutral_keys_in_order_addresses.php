<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Địa chỉ giao của đơn (và địa chỉ cũ/mới trong lịch sử đổi địa chỉ) dùng một khuôn cho mọi nước (ADR-062): `region_code`, `region`,
 * `city_code`, `city` thay cho tỉnh/phường.
 */
return new class extends Migration
{
    private const array KEYS = ['province_code' => 'region_code', 'province_name' => 'region', 'ward_code' => 'city_code', 'ward_name' => 'city'];

    public function up(): void
    {
        // Đơn đặt trước ADR-061 chưa ghi nước: là nước của cửa hàng.
        $country = strtoupper((string) config('vanishop.locale.country'));
        $this->convert(function (array $address) use ($country): array {
            foreach (self::KEYS as $old => $new) {
                // Đơn nước ngoài có cả hai bộ trường, bộ tỉnh/phường để trống.
                $address[$new] = ($address[$old] ?? '') !== '' ? $address[$old] : ($address[$new] ?? '');
                unset($address[$old]);
            }

            return [...$address, 'postal_code' => $address['postal_code'] ?? '', 'country_code' => ($address['country_code'] ?? '') ?: $country];
        });
    }

    public function down(): void
    {
        $this->convert(function (array $address): array {
            $divisions = ($address['country_code'] ?? 'VN') === 'VN';
            foreach (self::KEYS as $old => $new) {
                $address[$old] = $divisions ? ($address[$new] ?? '') : '';
            }

            return array_diff_key($address, array_flip($divisions ? ['region_code', 'region', 'city_code', 'city', 'postal_code'] : ['region_code', 'city_code']));
        });
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    private function convert(callable $change): void
    {
        DB::table('orders')->select(['id', 'shipping_address'])->chunkById(500, function (Collection $orders) use ($change): void {
            foreach ($orders as $order) {
                $address = json_decode((string) $order->shipping_address, true);
                if (is_array($address) && $address !== []) {
                    DB::table('orders')->where('id', $order->id)->update(['shipping_address' => json_encode($change($address), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
                }
            }
        });
        DB::table('order_events')->where('type', 'address_changed')->select(['id', 'data'])->chunkById(500, function (Collection $events) use ($change): void {
            foreach ($events as $event) {
                $data = json_decode((string) $event->data, true);
                if (! is_array($data)) {
                    continue;
                }
                foreach (['from', 'to'] as $side) {
                    if (is_array($data[$side] ?? null) && $data[$side] !== []) {
                        $data[$side] = $change($data[$side]);
                    }
                }
                DB::table('order_events')->where('id', $event->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
        });
    }
};
