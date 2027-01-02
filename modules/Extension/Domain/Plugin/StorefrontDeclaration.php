<?php

declare(strict_types=1);

namespace Modules\Extension\Domain\Plugin;

/**
 * Manifest `storefront` (ADR-065): plugin có mặt trên Storefront API dưới một **tên tính năng trung tính**, client không thấy
 * id plugin.
 *
 *   "storefront": {"feature": "back_in_stock", "refreshes": ["products"]}
 *
 * - `feature`: khoá trong `extensions`, `store.features`, `extra`…; đoạn đầu đường dẫn là tên đổi `_` thành `-`
 *   (`/back-in-stock/…`). Hai plugin cùng hoạt động không được trùng tên.
 * - `refreshes`: tài nguyên của Core hiện dữ liệu của plugin, để webhook báo storefront ngoài làm mới khi dữ liệu đổi. Không khai
 *   = làm mới tất cả (an toàn); `[]` = chỉ tài nguyên của chính tính năng.
 */
final readonly class StorefrontDeclaration
{
    /** Đoạn đầu đường dẫn Storefront API của Core; tính năng không được trùng (`StorefrontFeatureNamesTest` giữ khớp với route). */
    public const array CORE_RESOURCES = [
        'address', 'auth', 'brands', 'carts', 'categories', 'checkout', 'collections', 'me', 'menus', 'orders', 'pages',
        'payments', 'products', 'robots', 'search', 'sitemap', 'store',
    ];

    /** Đoạn chứa route của plugin chưa khai tên tính năng: `/x/<plugin>/…`. */
    public const string UNNAMED = 'x';

    /**
     * @param  list<string>|null  $refreshes
     */
    private function __construct(public string $feature, public ?array $refreshes) {}

    /**
     * @throws InvalidManifest
     */
    public static function fromManifest(mixed $data, string $path): ?self
    {
        if ($data === null) {
            return null;
        }
        $feature = is_array($data) ? ($data['feature'] ?? null) : null;
        if (! is_string($feature) || preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $feature) !== 1) {
            throw InvalidManifest::because($path, 'storefront.feature phải là tên chữ thường, nối bằng gạch dưới (vd. back_in_stock)');
        }
        if (in_array(self::segmentOf($feature), [...self::CORE_RESOURCES, self::UNNAMED], true)) {
            throw InvalidManifest::because($path, "storefront.feature [{$feature}] trùng đường dẫn Storefront API của Core");
        }
        $refreshes = $data['refreshes'] ?? null;
        if ($refreshes !== null && (! is_array($refreshes) || array_diff($refreshes, self::CORE_RESOURCES) !== [])) {
            throw InvalidManifest::because($path, 'storefront.refreshes chỉ nhận: '.implode(', ', self::CORE_RESOURCES));
        }

        return new self($feature, $refreshes === null ? null : array_values($refreshes));
    }

    /** Đoạn đầu đường dẫn của tính năng: `back_in_stock` → `back-in-stock`. */
    public static function segmentOf(string $feature): string
    {
        return str_replace('_', '-', $feature);
    }

    public function segment(): string
    {
        return self::segmentOf($this->feature);
    }
}
