<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\PageCache;

use Illuminate\Http\Request;
use Modules\Shared\Contracts\PageCacheTags;

/**
 * Loại trang công khai: mỗi trang đã cache mang tag loại của nó, để nhân viên làm mới riêng một loại (Admin → Bộ nhớ đệm).
 */
enum PageKind: string
{
    case Home = 'home';
    case Product = 'product';
    case Listing = 'listing';
    case Content = 'content';
    case Api = 'api';

    public static function of(Request $request, bool $api): self
    {
        if ($api) {
            return self::Api;
        }
        $name = (string) $request->route()?->getName();

        return match (true) {
            str_contains($name, '.p.') => self::Content,
            str_ends_with($name, '.home') => self::Home,
            str_ends_with($name, '.product') => self::Product,
            default => self::Listing,
        };
    }

    public function tag(): string
    {
        return 'pages:'.$this->value;
    }

    /**
     * Tag cần xoá khi làm mới loại trang này: kèm tag dữ liệu tương ứng vì storefront ngoài chỉ biết tag dữ liệu.
     *
     * @return list<string>
     */
    public function invalidates(): array
    {
        return [$this->tag(), ...match ($this) {
            self::Home => ['builder:home'],
            self::Product => [PageCacheTags::CATALOG_PRODUCTS],
            self::Listing => [PageCacheTags::CATALOG_LISTING],
            self::Content, self::Api => [],
        }];
    }
}
