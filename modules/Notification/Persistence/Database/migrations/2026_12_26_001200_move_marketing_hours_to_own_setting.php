<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\DatabaseSettings;

/*
 * ADR-062: khung giờ gửi tin quảng cáo có khoá cài đặt riêng, để plugin đặt được mặc định theo thị trường.
 */
return new class extends Migration
{
    public function up(): void
    {
        $delivery = $this->value('notification.delivery');
        $hours = $delivery['marketing_hours'] ?? null;
        if ($hours === null) {
            return;
        }
        unset($delivery['marketing_hours']);
        $this->store('notification.marketing_hours', $hours);
        $this->store('notification.delivery', $delivery);
    }

    public function down(): void
    {
        $hours = $this->value('notification.marketing_hours');
        if ($hours === null) {
            return;
        }
        $this->store('notification.delivery', [...$this->value('notification.delivery') ?? [], 'marketing_hours' => $hours]);
        DB::table('settings')->where('namespace', 'core')->where('key', 'notification.marketing_hours')->delete();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function value(string $key): ?array
    {
        $value = DB::table('settings')->where('namespace', 'core')->where('key', $key)->value('value');

        return $value === null ? null : (array) json_decode((string) $value, true);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function store(string $key, array $value): void
    {
        DB::table('settings')->updateOrInsert(['namespace' => 'core', 'key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_UNICODE), 'encrypted' => false, 'updated_at' => now()]);
        DatabaseSettings::invalidate(Cache::store());
    }
};
