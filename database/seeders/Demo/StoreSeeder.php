<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Inventory\Application\LocationService;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\PopularSearches;

/**
 * Cửa hàng trước khi có hàng và đơn: "Kho chính" giao online, một cửa hàng nhận tại quầy, và cấu hình của plugin cần có trước khi
 * khách đặt đơn (tài khoản nhận chuyển khoản, pháp nhân xuất hoá đơn, SĐT trong danh sách đen). Chỉ ghi ô cửa hàng chưa đặt.
 */
final class StoreSeeder extends Seeder
{
    public const STORE_CODE = 'CH-Q1';

    /** SĐT bị chặn xác nhận đơn COD — đơn của khách này nằm ở "Cần xác nhận" với cảnh báo rủi ro. */
    public const BLACKLISTED_PHONE = '0909000111';

    /** plugin => [khoá => giá trị]. Số liệu minh hoạ, không phải tài khoản hay mã số thuế thật. */
    private const PLUGIN_SETTINGS = [
        'vani.bank-transfer' => ['bank' => 'Ngân hàng Demo', 'account_number' => '0000000000', 'account_name' => 'CONG TY VANI STUDIO DEMO'],
        'vani.einvoice' => ['issuer_name' => 'Công ty TNHH Vani Studio (demo)', 'issuer_tax_code' => '0100000000', 'issuer_address' => '12 Lê Lợi, Phường Bến Thành, TP. Hồ Chí Minh', 'template_code' => '1', 'series' => 'K26TDE'],
        'vani.cod-risk-guard' => ['blacklist' => self::BLACKLISTED_PHONE, 'returned_threshold' => 2],
    ];

    public function run(LocationService $locations, Settings $settings): void
    {
        $locations->ensureDefault();
        if (! Location::query()->where('code', self::STORE_CODE)->exists()) {
            $locations->save([
                'code' => self::STORE_CODE, 'name' => 'Cửa hàng Quận 1', 'type' => 'store', 'address' => '12 Lê Lợi, Phường Bến Thành, TP. Hồ Chí Minh',
                'ships_online_orders' => false, 'allows_pickup' => true, 'accepts_returns' => true,
                'stock_authority' => Location::AUTHORITY_VANISHOP, 'priority' => 0, 'status' => 'active',
            ]);
        }

        if (! array_key_exists(PopularSearches::SETTING, $settings->explicit('core'))) {
            $settings->set('core', PopularSearches::SETTING, "Đầm\nÁo\nChân váy\nSet đồ\nPhụ kiện");
        }

        $installed = PluginRecord::query()->whereKey(array_keys(self::PLUGIN_SETTINGS))->pluck('id')->all();
        foreach (array_intersect_key(self::PLUGIN_SETTINGS, array_flip($installed)) as $plugin => $values) {
            foreach (array_diff_key($values, $settings->explicit($plugin)) as $key => $value) {
                $settings->set($plugin, $key, $value);
            }
        }
    }
}
