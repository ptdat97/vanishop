<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\Data\PolicyVersionData;
use Modules\Customer\Contracts\PolicyVersions;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreClock;

/**
 * Bảng `customer_policy_versions` chỉ insert: nội dung khách đã đồng ý phải mở lại được nguyên văn.
 */
final class PolicyVersionService implements PolicyVersions
{
    public function current(): ?PolicyVersionData
    {
        return self::toData($this->query()->orderByDesc('number')->first());
    }

    public function find(int $number): ?PolicyVersionData
    {
        return self::toData($this->query()->where('number', $number)->first());
    }

    public function currentNumber(): ?int
    {
        return self::number($this->query()->max('number'));
    }

    /** Phiên bản quan trọng gần nhất: khách đồng ý bản cũ hơn phải đồng ý lại. */
    public function latestImportantNumber(): ?int
    {
        return self::number($this->query()->where('important', true)->max('number'));
    }

    public function isCurrent(array $documents): bool
    {
        return $this->query()->orderByDesc('number')->value('content_hash') === self::hash(self::clean($documents));
    }

    public function publish(array $documents, bool $important, ?string $note = null): PolicyVersionData
    {
        $documents = self::clean($documents);
        if (collect($documents)->flatten(1)->whereNotNull('html')->isEmpty()) {
            throw CustomerRejected::policyEmpty();
        }

        return DB::transaction(function () use ($documents, $important, $note): PolicyVersionData {
            $latest = $this->query()->orderByDesc('number')->lockForUpdate()->first(['number', 'important', 'content_hash']);
            $hash = self::hash($documents);
            if ($latest !== null && $latest->content_hash === $hash && (! $important || $latest->important)) {
                throw CustomerRejected::policyUnchanged();
            }

            $number = (int) ($latest->number ?? 0) + 1;
            $this->query()->insert([
                'number' => $number, 'documents' => json_encode($documents, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'content_hash' => $hash, 'important' => $important, 'note' => $note, 'published_at' => now(),
            ]);

            return $this->find($number) ?? throw CustomerRejected::notFound();
        });
    }

    public function history(int $page, int $perPage): array
    {
        $rows = $this->query()->orderByDesc('number')->forPage(max(1, $page), $perPage)->get(['number', 'important', 'note', 'published_at']);

        return [
            'data' => $rows->map(fn (object $row): array => [
                'number' => (int) $row->number, 'important' => (bool) $row->important, 'note' => $row->note, 'published_at' => (string) StoreClock::iso($row->published_at),
            ])->values()->all(),
            'total' => $this->query()->count(),
        ];
    }

    private function query(): Builder
    {
        return DB::table('customer_policy_versions');
    }

    private static function number(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private static function toData(?object $row): ?PolicyVersionData
    {
        return $row === null ? null : new PolicyVersionData(
            (int) $row->number, (bool) $row->important, $row->note, (string) StoreClock::iso($row->published_at),
            (array) json_decode((string) $row->documents, true, 512, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * Nội dung được in lại ở Admin và storefront nên lọc HTML ngay lúc chụp.
     *
     * @param  array<string, list<array{label: string, url: string, html: ?string}>>  $documents
     * @return array<string, list<array{label: string, url: string, html: ?string}>>
     */
    private static function clean(array $documents): array
    {
        ksort($documents);

        return array_map(fn (array $items): array => array_map(function (array $item): array {
            $html = $item['html'] === null ? '' : trim(RichText::render($item['html']));

            return ['label' => $item['label'], 'url' => $item['url'], 'html' => $html === '' ? null : $html];
        }, array_values($items)), $documents);
    }

    /**
     * Đổi đường dẫn trang không phải là đổi chính sách, trừ tài liệu chỉ có link.
     *
     * @param  array<string, list<array{label: string, url: string, html: ?string}>>  $documents
     */
    private static function hash(array $documents): string
    {
        $content = array_map(fn (array $items): array => array_map(fn (array $item): array => [$item['label'], $item['html'] ?? $item['url']], $items), $documents);

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
