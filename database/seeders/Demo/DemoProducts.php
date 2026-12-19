<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Danh sách sản phẩm demo, tên và màu khớp với trang phục trong ảnh. Thứ tự mảng = thứ tự tạo.
 *
 * Mã `VS-D*` đầm, `VS-A*` áo, `VS-Q*` quần, `VS-V*` chân váy, `VS-K*` phụ kiện, `VS-S*` set bán một SKU. SKU = mã-màu-size
 * (thêm chất liệu ở mẫu ba trục): `VS-A02-BRK-M`.
 *
 * Mẫu minh hoạ bộ chọn biến thể và tồn kho:
 * - {@see self::MULTI_COLOR} (Màu × Size): mỗi màu một bộ ảnh; Đen/M hết hàng, Nâu/S còn 2, Trắng/XL ngừng bán, XL giá cao hơn;
 * - {@see self::THREE_AXIS} (Màu × Size × Chất liệu): không có Đen/L/Cotton lụa, Trắng/M/Cotton lụa hết hàng, Đen/S/Cotton còn 2 và
 *   dùng ảnh chung;
 * - {@see self::SOLD_OUT}: hết hàng cả mẫu; {@see self::INCOMING}: hết hàng nhưng đang về (đặt trước);
 * - {@see self::DRAFT}, {@see self::SCHEDULED}, {@see self::ARCHIVED}: nháp, hẹn ngày mở bán, ngừng bán.
 */
final class DemoProducts
{
    public const MULTI_COLOR = 'VS-Q02';

    public const THREE_AXIS = 'VS-A03';

    public const SOLD_OUT = 'VS-D06';

    public const INCOMING = 'VS-D05';

    public const SINGLE_SKU = 'VS-K01';

    public const DRAFT = 'VS-D90';

    public const SCHEDULED = 'VS-D91';

    public const ARCHIVED = 'VS-A90';

    /** mã => [tên, hex, họ màu]. */
    public const COLORS = [
        'BUT' => ['Vàng bơ', '#DDD3A0', 'yellow'], 'TEA' => ['Xanh trà', '#C7CDA9', 'green'], 'FLR' => ['Hoa rực rỡ', '#8E7BC9', 'multi'],
        'ESP' => ['Nâu espresso', '#3A322F', 'brown'], 'CRM' => ['Trắng kem', '#F3EDE1', 'white'], 'BLK' => ['Đen', '#141414', 'black'],
        'SKY' => ['Xanh thiên thanh', '#C9D5E2', 'blue'], 'BRK' => ['Nâu gạch', '#7C4029', 'brown'], 'WHT' => ['Trắng', '#FAFAF8', 'white'],
        'NUD' => ['Hồng ngà', '#EEDCCB', 'beige'], 'STR' => ['Kẻ xanh', '#4C6C86', 'blue'],
    ];

    /** mã => [tên, giá cộng thêm]. */
    public const MATERIALS = ['COT' => ['Cotton', 0], 'SLK' => ['Cotton lụa', 100_000]];

    /**
     * @return array<string, array{
     *     name: string, category: string, brand: string, price: int, weight: int, fabric: string, fit: string, occasions: list<string>, text: string,
     *     colors: array<string, list<string>>, sizes: list<string>, materials?: list<string>, photos?: list<string>,
     *     sale?: int, stock?: int, age?: int, status?: string, xl_extra?: int,
     *     skip?: list<string>, inactive?: list<string>, levels?: array<string, int>, shared_gallery?: list<string>
     * }>  mã sản phẩm => dữ liệu; `colors` là mã màu => khung ảnh, `levels`/`skip`/… theo phần sau mã sản phẩm của SKU
     */
    public static function all(): array
    {
        $sizes = ['S', 'M', 'L'];

        return [
            // Đầm
            'VS-D01' => ['name' => 'Đầm midi tay bồng eo nhún', 'category' => 'dam', 'brand' => 'vani-studio', 'price' => 1_290_000, 'weight' => 520, 'fabric' => 'silk', 'fit' => 'regular', 'occasions' => ['work', 'party'],
                'text' => 'Cổ cao buộc dây sau gáy, tay bồng, phần eo nhún ô chéo giữ phom mà không bó.', 'colors' => ['BUT' => ['dsc6826', 'dsc6767', 'dsc6834', 'dsc6841', 'dsc6863', 'dsc6793']], 'sizes' => $sizes, 'age' => 6],
            'VS-D02' => ['name' => 'Đầm bút chì vai lệch kèm đai', 'category' => 'dam', 'brand' => 'vani-studio', 'price' => 1_390_000, 'weight' => 560, 'fabric' => 'crepe', 'fit' => 'slim', 'occasions' => ['work', 'party'],
                'text' => 'Một bên vai xếp nếp buông nhẹ, đai mảnh cùng màu, dài qua gối.', 'colors' => ['TEA' => ['dsc7333', 'dsc7277', 'dsc7352', 'dsc7304', 'dsc7359', 'dsc7406']], 'sizes' => $sizes, 'age' => 14],
            'VS-D03' => ['name' => 'Đầm maxi hoa hai dây', 'category' => 'dam', 'brand' => 'vani-studio', 'price' => 1_190_000, 'weight' => 430, 'fabric' => 'chiffon', 'fit' => 'relaxed', 'occasions' => ['travel', 'casual'],
                'text' => 'Thân trên nhún co giãn, chân váy nhiều tầng bay nhẹ, hợp đi biển và dã ngoại.', 'colors' => ['FLR' => ['dtt9009', 'dtt8954', 'dtt9123', 'dtt9150', 'dtt9258']], 'sizes' => $sizes],
            'VS-D04' => ['name' => 'Đầm xoè cổ gập sát nách', 'category' => 'dam', 'brand' => 'vani-studio', 'price' => 1_250_000, 'weight' => 540, 'fabric' => 'crepe', 'fit' => 'regular', 'occasions' => ['party', 'work'],
                'text' => 'Cổ gập bất đối xứng, eo cao, chân xoè vừa, mặc được cả ngày lẫn tối.', 'colors' => ['ESP' => ['img5806', 'img5804', 'img5807', 'img5805']], 'sizes' => $sizes, 'age' => 10],
            'VS-D05' => ['name' => 'Đầm bút chì cài khuy', 'category' => 'dam', 'brand' => 'vani-studio', 'price' => 1_350_000, 'weight' => 550, 'fabric' => 'tweed', 'fit' => 'slim', 'occasions' => ['work', 'party'],
                'text' => 'Hàng khuy kim loại dọc thân, xẻ trước vừa phải. Mẫu đang may bổ sung, đặt trước được.', 'colors' => ['CRM' => ['vnq06526', 'vnq06518', 'vnq06565']], 'sizes' => $sizes, 'stock' => 0],
            'VS-D06' => ['name' => 'Đầm ôm cổ V phối ren eo', 'category' => 'dam', 'brand' => 'vani-studio', 'price' => 1_450_000, 'weight' => 530, 'fabric' => 'crepe', 'fit' => 'slim', 'occasions' => ['party'],
                'text' => 'Cổ V chéo, tay phồng nhẹ, mảng ren lộ khéo ở eo.', 'colors' => ['BLK' => ['vnq06971', 'vnq06955', 'vnq06903', 'vnq06910']], 'sizes' => $sizes, 'stock' => 0],
            // Áo
            'VS-A01' => ['name' => 'Áo sơ mi cổ tàu khuy thắt', 'category' => 'ao', 'brand' => 'vani-studio', 'price' => 590_000, 'weight' => 220, 'fabric' => 'linen', 'fit' => 'regular', 'occasions' => ['work', 'casual'],
                'text' => 'Khuy thắt thủ công, cổ trắng phối, phom lửng vừa tới cạp.', 'colors' => ['SKY' => ['dtt9566', 'dtt9540', 'dtt9853']], 'sizes' => $sizes],
            'VS-A02' => ['name' => 'Áo polo dệt kim', 'category' => 'ao', 'brand' => 'vani-basic', 'price' => 650_000, 'weight' => 260, 'fabric' => 'knit', 'fit' => 'regular', 'occasions' => ['casual', 'work'],
                'text' => 'Dệt gân nổi, cổ bẻ, ba khuy. Mềm và giữ phom sau nhiều lần giặt.', 'colors' => ['BRK' => ['vnq00473', 'vnq00471', 'vnq00480', 'vnq00498', 'vnq00536']], 'sizes' => $sizes],
            self::THREE_AXIS => ['name' => 'Áo thun cổ tròn', 'category' => 'ao', 'brand' => 'vani-basic', 'price' => 390_000, 'weight' => 180, 'fabric' => 'cotton', 'fit' => 'regular', 'occasions' => ['casual', 'work'],
                'text' => 'Vai đứng nhẹ, cổ tròn ôm. Chọn cotton dày dặn hoặc cotton lụa rủ mềm.', 'colors' => ['WHT' => ['vnq00887', 'vnq00869', 'vnq00905'], 'BLK' => ['vnq07113', 'vnq07105', 'vnq07102']], 'sizes' => $sizes, 'materials' => ['COT', 'SLK'],
                'photos' => ['vnq00887', 'vnq07113'], 'stock' => 30, 'skip' => ['BLK-L-SLK'], 'levels' => ['WHT-M-SLK' => 0, 'BLK-S-COT' => 2], 'shared_gallery' => ['BLK-S-COT']],
            'VS-A04' => ['name' => 'Áo sơ mi lụa khoá kéo', 'category' => 'ao', 'brand' => 'vani-studio', 'price' => 790_000, 'weight' => 210, 'fabric' => 'silk', 'fit' => 'relaxed', 'occasions' => ['work', 'party'],
                'text' => 'Khoá kéo giấu nẹp, gấu bo chun, ánh lụa rất nhẹ.', 'colors' => ['NUD' => ['vnq05166', 'vnq05184', 'vnq05152']], 'sizes' => $sizes],
            'VS-A05' => ['name' => 'Áo organza xếp vai', 'category' => 'ao', 'brand' => 'vani-studio', 'price' => 720_000, 'weight' => 190, 'fabric' => 'organza', 'fit' => 'regular', 'occasions' => ['party', 'work'],
                'text' => 'Một bên vai xếp nơ lớn, chất organza đứng phom.', 'colors' => ['CRM' => ['vnq06590', 'vnq06585', 'vnq06609']], 'sizes' => $sizes, 'sale' => 570_000],
            'VS-A06' => ['name' => 'Áo len sọc cổ V', 'category' => 'ao', 'brand' => 'vani-studio', 'price' => 690_000, 'weight' => 280, 'fabric' => 'knit', 'fit' => 'relaxed', 'occasions' => ['casual', 'travel'],
                'text' => 'Sọc bản lớn hai tông xanh, cổ bẻ chữ V, dáng lửng.', 'colors' => ['STR' => ['vnq09918', 'vnq09943']], 'sizes' => $sizes],
            // Quần
            'VS-Q01' => ['name' => 'Quần short linen xếp ly', 'category' => 'quan', 'brand' => 'vani-basic', 'price' => 550_000, 'weight' => 270, 'fabric' => 'linen', 'fit' => 'relaxed', 'occasions' => ['travel', 'casual'],
                'text' => 'Cạp cao, hai ly trước, ống rộng che đùi.', 'colors' => ['CRM' => ['dtt9618', 'dtt9602']], 'sizes' => $sizes, 'sale' => 440_000],
            self::MULTI_COLOR => ['name' => 'Quần ống rộng cạp cao', 'category' => 'quan', 'brand' => 'vani-basic', 'price' => 690_000, 'weight' => 480, 'fabric' => 'twill', 'fit' => 'relaxed', 'occasions' => ['work', 'casual'],
                'text' => 'Ống suông rộng kéo dài chân, cạp cao tôn eo. Ba màu, có size XL.', 'colors' => ['ESP' => ['vnq00480', 'vnq00536'], 'BLK' => ['vnq00869', 'vnq00905'], 'WHT' => ['dtt9853']], 'sizes' => ['S', 'M', 'L', 'XL'],
                'photos' => ['vnq00869', 'vnq00480', 'dtt9853'], 'stock' => 30, 'xl_extra' => 50_000, 'inactive' => ['WHT-XL'], 'levels' => ['BLK-M' => 0, 'ESP-S' => 2]],
            // Chân váy
            'VS-V01' => ['name' => 'Chân váy bút chì dây rút', 'category' => 'chan-vay', 'brand' => 'vani-studio', 'price' => 620_000, 'weight' => 320, 'fabric' => 'silk', 'fit' => 'slim', 'occasions' => ['work'],
                'text' => 'Dây rút ở eo, túi hông cài khuy, dài qua bắp chân.', 'colors' => ['CRM' => ['vnq05143', 'vnq05184']], 'sizes' => $sizes],
            'VS-V02' => ['name' => 'Chân váy xoè viền chỉ', 'category' => 'chan-vay', 'brand' => 'vani-studio', 'price' => 780_000, 'weight' => 380, 'fabric' => 'organza', 'fit' => 'relaxed', 'occasions' => ['party', 'work'],
                'text' => 'Nhiều mảnh ghép viền chỉ đen, xoè tròn khi di chuyển.', 'colors' => ['CRM' => ['vnq07102', 'vnq07105', 'vnq06582']], 'sizes' => $sizes],
            'VS-V03' => ['name' => 'Chân váy jean dáng dài', 'category' => 'chan-vay', 'brand' => 'vani-basic', 'price' => 750_000, 'weight' => 520, 'fabric' => 'denim', 'fit' => 'regular', 'occasions' => ['casual', 'travel'],
                'text' => 'Jean trắng dày vừa, dáng chữ A dài, dễ phối áo len và áo thun.', 'colors' => ['WHT' => ['vnq09889', 'vnq09903', 'vnq09943']], 'sizes' => $sizes, 'sale' => 600_000],
            // Phụ kiện: một SKU, không có trục
            self::SINGLE_SKU => ['name' => 'Khăn lụa vuông kẻ xanh', 'category' => 'phu-kien', 'brand' => 'vani-studio', 'price' => 250_000, 'weight' => 60, 'fabric' => 'silk', 'fit' => '', 'occasions' => ['casual', 'travel'],
                'text' => 'Khăn 70 × 70 cm: thắt cổ, buộc cạp quần hoặc quai túi.', 'colors' => [], 'photos' => ['dtt9602', 'vnq09918'], 'sizes' => [], 'stock' => 80],
            // Vòng đời sản phẩm
            self::DRAFT => ['name' => 'Đầm dạ hội đuôi cá', 'category' => 'dam', 'brand' => 'vani-studio', 'price' => 2_290_000, 'weight' => 800, 'fabric' => 'crepe', 'fit' => 'slim', 'occasions' => ['party'],
                'text' => 'Bản nháp, đang chờ chụp ảnh và chốt giá.', 'colors' => ['BLK' => ['vnq06910']], 'sizes' => $sizes, 'status' => 'draft', 'stock' => 0],
            self::SCHEDULED => ['name' => 'Đầm hoa xuân tầng', 'category' => 'dam', 'brand' => 'vani-studio', 'price' => 1_290_000, 'weight' => 450, 'fabric' => 'chiffon', 'fit' => 'relaxed', 'occasions' => ['travel'],
                'text' => 'Mở bán theo lịch, tới ngày tự hiện trên cửa hàng.', 'colors' => ['FLR' => ['dtt9258']], 'sizes' => $sizes, 'status' => 'scheduled', 'stock' => 20],
            self::ARCHIVED => ['name' => 'Áo organza mùa trước', 'category' => 'ao', 'brand' => 'vani-studio', 'price' => 690_000, 'weight' => 190, 'fabric' => 'organza', 'fit' => 'regular', 'occasions' => ['party'],
                'text' => 'Đã ngừng bán, giữ lại để tra cứu đơn cũ.', 'colors' => ['CRM' => ['vnq06609']], 'sizes' => $sizes, 'status' => 'archived', 'stock' => 0],
        ];
    }

    /**
     * Set bán một SKU (ADR-059): khách mua một dòng, kho xuất từng món. `discount` null = giá nhập tay ở `price`.
     *
     * @return array<string, array{name: string, text: string, photos: list<string>, sizes: list<string>, items: array<string, int>, discount: int|null, price?: int}>
     *                                                                                                                                                                 `items`: SKU món không kèm size (`VS-K01` là SKU đủ) => số lượng trong một set
     */
    public static function sets(): array
    {
        $sizes = ['S', 'M', 'L'];

        return [
            'VS-S01' => ['name' => 'Set dạo biển 3 món', 'text' => 'Áo cổ tàu, quần short linen và khăn lụa. Mua cả set rẻ hơn 15% so với mua lẻ.', 'photos' => ['dtt9602', 'dtt9540', 'dtt9566', 'dtt9618'], 'sizes' => $sizes,
                'items' => ['VS-A01-SKY' => 1, 'VS-Q01-CRM' => 1, 'VS-K01' => 1], 'discount' => 15],
            'VS-S02' => ['name' => 'Set xuống phố 3 món', 'text' => 'Áo len sọc, chân váy jean trắng và khăn lụa buộc cạp.', 'photos' => ['vnq09903', 'vnq09889', 'vnq09918', 'vnq09943'], 'sizes' => $sizes,
                'items' => ['VS-A06-STR' => 1, 'VS-V03-WHT' => 1, 'VS-K01' => 1], 'discount' => 12],
            'VS-S03' => ['name' => 'Set polo và quần ống rộng', 'text' => 'Áo polo dệt kim nâu gạch phối quần ống rộng nâu espresso.', 'photos' => ['vnq00536', 'vnq00480', 'vnq00498'], 'sizes' => $sizes,
                'items' => ['VS-A02-BRK' => 1, 'VS-Q02-ESP' => 1], 'discount' => 10],
            'VS-S04' => ['name' => 'Set sơ mi lụa và chân váy', 'text' => 'Một bộ đi làm chỉn chu: sơ mi lụa hồng ngà, chân váy bút chì dây rút.', 'photos' => ['vnq05143', 'vnq05152', 'vnq05166'], 'sizes' => $sizes,
                'items' => ['VS-A04-NUD' => 1, 'VS-V01-CRM' => 1], 'discount' => 10],
            'VS-S05' => ['name' => 'Set organza dự tiệc', 'text' => 'Áo organza xếp vai và chân váy xoè viền chỉ, giá trọn bộ.', 'photos' => ['vnq06582', 'vnq06585', 'vnq06590'], 'sizes' => $sizes,
                'items' => ['VS-A05-CRM' => 1, 'VS-V02-CRM' => 1], 'discount' => null, 'price' => 1_290_000],
        ];
    }

    public static function slug(string $code, string $name): string
    {
        return str($name)->slug().'-'.strtolower(substr($code, 3));
    }
}
