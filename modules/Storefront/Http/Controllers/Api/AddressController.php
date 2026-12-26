<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Modules\Shared\Contracts\AddressDirectory;
use Modules\Storefront\Application\AddressOptions;

/**
 * Danh mục địa giới của một nước cho form địa chỉ (AddressDirectory của plugin, vd. vani.provinces-vn). Không có danh mục →
 * `data: []`, `meta.directory: null` (client cho nhập tự do).
 */
final class AddressController
{
    public function regions(string $country, AddressOptions $addresses): JsonResponse
    {
        $directory = $addresses->directory($country);

        return $this->divisions($directory?->regions() ?? [], $directory);
    }

    public function cities(string $country, string $region, AddressOptions $addresses): JsonResponse
    {
        $directory = $addresses->directory($country);
        abort_if($directory === null || $directory->region($region) === null, 404);

        return $this->divisions($directory->cities($region), $directory);
    }

    /**
     * @param  list<array{code: string, name: string}>  $items
     */
    private function divisions(array $items, ?AddressDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $items, 'meta' => ['directory' => $directory?->code(), 'labels' => $directory?->labels()]])
            ->setPublic()->setMaxAge(3600);
    }
}
