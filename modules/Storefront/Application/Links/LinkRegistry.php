<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Links;

use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Application\PageCache\RequestPageTags;
use Modules\Storefront\Contracts\Data\LinkTarget;
use Modules\Storefront\Contracts\Data\ResolvedLink;
use Modules\Storefront\Contracts\LinkResolver;
use Modules\Storefront\Contracts\LinkType;
use Modules\Storefront\Contracts\PublicPageExpiry;

/**
 * `LinkResolver` qua các `LinkType` đang bật. Ghi nhớ kết quả trong request (binding `scoped`), không cache qua request.
 */
final class LinkRegistry implements LinkResolver
{
    /** @var array<string, array{url: string, label: string}|null> "locale|type|value" => kết quả */
    private array $memo = [];

    /** @var array<string, array{tags: list<string>, expires_at: ?int}> khoá như `$memo` => tag và hạn cache trang mà link kéo theo */
    private array $dependencies = [];

    /** @var array<string, LinkType>|null */
    private ?array $types = null;

    public function __construct(private readonly Extensions $extensions, private readonly RequestPageTags $pageTags) {}

    public function resolve(LinkTarget $target, string $locale): ResolvedLink
    {
        return $this->resolveMany([$target], $locale)[0];
    }

    public function resolveMany(array $targets, string $locale): array
    {
        $pending = [];
        foreach ($targets as $target) {
            $key = "{$locale}|{$target->type}|{$target->value}";
            if (! array_key_exists($key, $this->memo)) {
                $pending[$target->type][$target->value] = $key;
            }
        }

        foreach ($pending as $type => $values) {
            $linkType = $this->all()[$type] ?? null;
            [[$found, $expiresAt], $tags] = $this->pageTags->capture(fn (): array => PublicPageExpiry::capture(
                request(),
                fn (): array => $linkType === null ? [] : $linkType->resolve(array_map('strval', array_keys($values)), $locale),
            ));
            foreach ($values as $value => $key) {
                $this->dependencies[$key] = ['tags' => $tags, 'expires_at' => $expiresAt];
                $this->memo[$key] = $found[(string) $value] ?? null;
            }
        }

        $resolved = [];
        foreach ($targets as $index => $target) {
            $key = "{$locale}|{$target->type}|{$target->value}";
            $this->recordDependencies($this->dependencies[$key]);
            $hit = $this->memo[$key];
            $resolved[$index] = $hit === null ? ResolvedLink::missing() : new ResolvedLink($hit['url'], $target->labelFor($locale) ?? $hit['label'], true);
        }

        return $resolved;
    }

    /**
     * Ghi lại cả khi lấy từ bộ nhớ: nơi gọi có thể đang dựng dữ liệu lưu riêng (`SharedPageData`) với bộ tag của nó.
     *
     * @param  array{tags: list<string>, expires_at: ?int}  $dependencies
     */
    private function recordDependencies(array $dependencies): void
    {
        $this->pageTags->add(...$dependencies['tags']);
        if ($dependencies['expires_at'] !== null) {
            PublicPageExpiry::limit(request(), now()->setTimestamp($dependencies['expires_at']));
        }
    }

    public function accepts(LinkTarget $target): bool
    {
        $type = $this->all()[$target->type] ?? null;

        return $type !== null && $type->accepts($target->value);
    }

    public function types(): array
    {
        return array_values(array_map(fn (LinkType $type): array => [
            'type' => $type->type(),
            'label' => $type->label(),
            'searchable' => $type->searchable(),
            'options' => $type->options(),
        ], $this->all()));
    }

    public function search(string $type, string $query, string $locale, int $limit = 20): array
    {
        $linkType = $this->all()[$type] ?? null;

        return $linkType !== null && $linkType->searchable() ? $linkType->search($query, $locale, $limit) : [];
    }

    /**
     * @return array<string, LinkType>
     */
    private function all(): array
    {
        return $this->types ??= $this->extensions->implementations(LinkType::TAG, LinkType::class, fn (LinkType $type): string => $type->type());
    }
}
