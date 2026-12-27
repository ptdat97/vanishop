<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\Cms\Persistence\Post;

/**
 * Khối page builder: bài viết mới nhất.
 */
final class LatestPostsBlock implements StorefrontBlock
{
    public function __construct(private readonly ContentPresenter $presenter, private readonly PublishSchedule $schedule) {}

    public function type(): string
    {
        return 'cms_latest_posts';
    }

    public function label(): string
    {
        return __('vani-cms::texts.latest_posts_block.latest_posts');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('title', __('vani-cms::texts.latest_posts_block.title'), max: 120),
            FieldDefinition::int('limit', __('vani-cms::texts.latest_posts_block.number_posts_1_12'), required: true),
        ];
    }

    public function resolve(array $config, string $locale): array
    {
        $limit = max(1, min(12, (int) ($config['limit'] ?? 3)));
        $this->schedule->limitPageCache(Post::class);
        $posts = Post::query()->published()->withTexts($locale)->orderByDesc('published_at')->limit($limit)->get();

        return [
            'title' => (string) ($config['title'] ?? ''),
            'posts' => $this->presenter->postSummaries($posts->all(), $locale),
        ];
    }

    public function view(): string
    {
        return 'vani-cms::blocks.latest-posts';
    }
}
