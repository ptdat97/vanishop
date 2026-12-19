<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Media;

use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\Data\MediaData;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;

final class ContentImageSources implements ContentImages
{
    public function __construct(private readonly MediaDirectory $media, private readonly MediaUrls $urls) {}

    public function resolve(array $pairs, array $presets = []): array
    {
        $ids = [];
        foreach ($pairs as $pair) {
            $ids[] = $pair['desktop'];
            $ids[] = $pair['mobile'] ?? 0;
        }
        $media = $this->media->find(array_values(array_unique(array_filter($ids))));
        $images = array_filter($media, fn (MediaData $item): bool => str_starts_with($item->mimeType, 'image/'));
        $resized = $presets === [] ? [] : $this->urls->resized(array_map(fn (MediaData $item): int => $item->id, $images), $presets);
        $sources = $presets !== [] ? $resized : array_map(fn (MediaData $item): array => [
            'url' => $item->url, 'srcset' => $item->srcset(), 'width' => $item->width, 'height' => $item->height,
        ], $images);

        $result = [];
        foreach ($pairs as $key => $pair) {
            $desktop = $pair['desktop'];
            $mobile = $pair['mobile'] ?? 0;
            if (! isset($sources[$desktop])) {
                continue;
            }
            $result[$key] = ['desktop' => $sources[$desktop]];
            if ($mobile !== $desktop && isset($sources[$mobile])) {
                $result[$key]['mobile'] = $sources[$mobile];
            }
        }

        return $result;
    }
}
