<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Storefront\Contracts\Data\Badge;
use Modules\Storefront\Contracts\Data\Notice;
use Modules\Storefront\Contracts\StorefrontDisplay;
use Modules\Storefront\Contracts\StorefrontEnricher;

/**
 * Gắn phần của plugin vào tài nguyên storefront (ADR-065): dữ liệu thô dưới `extensions.<tính năng>` (StorefrontEnricher), rồi
 * nhãn và thông báo chung ở `badges`, `notices` (StorefrontDisplay).
 */
final class Enrichment
{
    public function __construct(private readonly Extensions $extensions, private readonly PluginDirectory $plugins) {}

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function apply(string $resource, array $items): array
    {
        if ($items === []) {
            return $items;
        }

        $ids = array_flip(array_map(fn (array $item): string => (string) $item['id'], $items));

        foreach ($this->extensions->tagged(StorefrontEnricher::TAG) as $enricher) {
            if (! $enricher instanceof StorefrontEnricher || $enricher->resource() !== $resource) {
                continue;
            }

            $owner = $this->extensions->ownerOf($enricher) ?? 'core';
            $feature = $this->plugins->featureOf($owner);
            $result = $this->extensions->call($enricher, fn (): array => $enricher->enrich($items, App::getLocale()), [], "storefront.enrich.{$resource}");

            foreach ($result as $id => $data) {
                // Plugin có thể trả sai kiểu khai báo.
                // @phpstan-ignore function.alreadyNarrowedType
                if (! isset($ids[(string) $id]) || ! is_array($data)) {
                    Log::warning('StorefrontEnricher trả dữ liệu cho phần tử không có trong danh sách, bỏ qua.', ['plugin' => $owner, 'resource' => $resource, 'id' => $id]);

                    continue;
                }
                $items[$ids[(string) $id]]['extensions'][$feature] = $data;
            }
        }

        return isset(StorefrontDisplay::RESOURCES[$resource]) ? $this->display($resource, $items, $ids) : $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, int>  $ids  id → vị trí trong `$items`
     * @return list<array<string, mixed>>
     */
    private function display(string $resource, array $items, array $ids): array
    {
        $allowed = StorefrontDisplay::RESOURCES[$resource];
        $entries = [];
        foreach ($this->extensions->tagged(StorefrontDisplay::TAG) as $display) {
            if (! $display instanceof StorefrontDisplay) {
                continue;
            }
            $owner = $this->extensions->ownerOf($display) ?? 'core';
            $feature = $this->plugins->featureOf($owner);
            $result = $this->extensions->call($display, fn (): array => in_array($resource, $display->resources(), true) ? $display->display($resource, $items, App::getLocale()) : [], [], "storefront.display.{$resource}");

            foreach ($result as $id => $list) {
                foreach ($list as $entry) {
                    // Plugin có thể trả sai kiểu khai báo.
                    // @phpstan-ignore function.alreadyNarrowedType
                    if (! isset($ids[(string) $id]) || ! is_object($entry) || ! in_array($entry::class, $allowed, true)) {
                        Log::warning('StorefrontDisplay trả phần tử không dùng được ở tài nguyên này, bỏ qua.', ['plugin' => $owner, 'resource' => $resource, 'id' => $id]);

                        continue;
                    }
                    $entries[$ids[(string) $id]][] = [$feature, $entry];
                }
            }
        }

        foreach ($items as $index => $item) {
            $found = $entries[$index] ?? [];
            usort($found, fn (array $a, array $b): int => $a[1]->order <=> $b[1]->order);
            $badges = $notices = [];
            foreach ($found as [$feature, $entry]) {
                if ($entry instanceof Badge) {
                    $badges[] = ['code' => "{$feature}.{$entry->code}", 'label' => $entry->label, 'suffix' => $entry->suffix, 'tone' => $entry->tone, 'color' => $entry->color];
                } else {
                    $notices[] = ['code' => "{$feature}.{$entry->code}", 'text' => $entry->text, 'tone' => $entry->tone, 'variant_ids' => $entry->variantIds];
                }
            }
            $items[$index] = [
                ...$item,
                ...(in_array(Badge::class, $allowed, true) ? ['badges' => $badges] : []),
                ...(in_array(Notice::class, $allowed, true) ? ['notices' => $notices] : []),
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function applyOne(string $resource, array $item): array
    {
        return $this->apply($resource, [$item])[0];
    }
}
