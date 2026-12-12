<?php

declare(strict_types=1);

namespace Plugin\Cms;

use Database\Seeders\Demo\DemoContent;
use Illuminate\Contracts\View\View as BladeView;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Modules\Catalog\Contracts\ImageSizeProvider;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\LinkType;
use Modules\Storefront\Contracts\SitemapProvider;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\Cms\Database\CmsDemoContent;
use Plugin\Cms\Infrastructure\ArticleCategoryLinkType;
use Plugin\Cms\Infrastructure\ArticleLinkType;
use Plugin\Cms\Infrastructure\CmsImageSizes;
use Plugin\Cms\Infrastructure\CmsSitemap;
use Plugin\Cms\Infrastructure\LatestPostsBlock;
use Plugin\Cms\Infrastructure\Markdown;
use Plugin\Cms\Infrastructure\Navigation;
use Plugin\Cms\Infrastructure\PageLinkType;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

/**
 * Plugin nội dung: trang (/trang/{slug}: giới thiệu, chính sách…) và tin tức (/tin-tuc), soạn bằng Markdown trong
 * Admin → Nội dung, hẹn giờ đăng, xem trước bản nháp, SEO; link ở header/footer, khối "Bài viết mới" cho trang chủ,
 * sitemap, Storefront API cho headless. Dữ liệu ở bảng plg_cms_* (ADR-027).
 */
final class CmsServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.cms';

    public const string TAG_CATEGORY = self::ID.':category:';

    public const string TAG_NAVIGATION = self::ID.':navigation';

    public const string TAG_PAGE = self::ID.':page:';

    public const string TAG_POST = self::ID.':post:';

    public const string TAG_POSTS = self::ID.':posts';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function register(): void
    {
        $this->app->singleton(Markdown::class);
        // Menu header/footer đọc nhiều lần mỗi trang — một lần đọc cache mỗi request.
        $this->app->scoped(Navigation::class);
    }

    public function boot(): void
    {
        // Dữ liệu hiện trên storefront: vô hiệu hoá theo thực thể và bộ sưu tập, không xoá toàn bộ cache (ADR-051).
        $this->pageCacheModels([Category::class], function (Category $category): array {
            $tags = [self::TAG_CATEGORY.$category->id];
            if (! $category->exists || $category->wasChanged(['slug', 'sort_order'])) {
                $tags[] = PageCacheTags::SITEMAP;
            }

            return $tags;
        });
        $this->pageCacheModels([Page::class], function (Page $page): array {
            $tags = [self::TAG_PAGE.$page->id];
            if (! $page->exists || $page->wasChanged(['title', 'slug', 'status', 'published_at', 'show_in_header', 'show_in_footer', 'sort_order'])) {
                $tags[] = self::TAG_NAVIGATION;
                DB::afterCommit(static fn () => Navigation::forget());
            }
            if (! $page->exists || $page->wasChanged(['slug', 'status', 'published_at'])) {
                $tags[] = PageCacheTags::SITEMAP;
            }

            return $tags;
        });
        $this->pageCacheModels([Post::class], function (Post $post): array {
            $tags = [
                self::TAG_POSTS,
                self::TAG_POST.$post->id,
                ...$this->postCategoryTags($post),
            ];
            if (! $post->exists || $post->wasChanged(['slug', 'status', 'published_at', 'category_id'])) {
                $tags[] = PageCacheTags::SITEMAP;
            }

            return $tags;
        });
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, CmsDemoContent::class);
        }
        // Chuỗi giao diện storefront của plugin theo ngôn ngữ (khoá = câu tiếng Việt, ADR-038); theme ghi đè được.
        $this->translations($this->pluginPath('Resources/lang'), 'vani-cms');
        $this->permissions(['cms.view' => 'vani-cms::texts.cms_service_provider.view_content_pages_posts', 'cms.manage' => 'vani-cms::texts.cms_service_provider.write_publish_delete_content'], [PermissionRegistry::PRESET_CONTENT]);

        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-cms');
        // URL chỉ view cần: không nằm trong dữ liệu khối (dữ liệu khối là Storefront API).
        View::composer('vani-cms::blocks.latest-posts', fn (BladeView $view): BladeView => $view->with('blogUrl', LocalizedUrls::route('storefront.p.vani-cms.blog')));
        $this->storefrontPages($this->pluginPath('Http/routes/pages.php'), prefix: ['vi' => 'trang', 'en' => 'pages'], cacheable: true);
        $this->storefrontPages($this->pluginPath('Http/routes/blog.php'), prefix: ['vi' => 'tin-tuc', 'en' => 'news'], cacheable: true);
        $this->storefrontRoutes($this->pluginPath('Http/routes/storefront-api.php'));

        $this->contribute(StorefrontBlock::TAG, LatestPostsBlock::class);
        $this->contribute(ImageSizeProvider::TAG, CmsImageSizes::class);
        $this->contribute(SitemapProvider::TAG, CmsSitemap::class);
        $this->contribute(LinkType::TAG, PageLinkType::class);
        $this->contribute(LinkType::TAG, ArticleLinkType::class);
        $this->contribute(LinkType::TAG, ArticleCategoryLinkType::class);
        $this->onSlot('vani.storefront.header.nav', fn (): ?SlotView => $this->links('header'));
        $this->onSlot('vani.storefront.footer.columns', fn (): ?SlotView => $this->links('footer'));

        $this->adminMenu('cms', 'vani-cms::texts.cms_service_provider.content', 'admin.plugins.vani-cms.pages.index', 'cms.view', 620, 'content');
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('Cms', $this->pluginPath('Resources/js/Pages'));
    }

    /**
     * @return list<string>
     */
    private function postCategoryTags(Post $post): array
    {
        $categoryIds = array_values(array_unique(array_filter([
            (int) $post->getRawOriginal('category_id'),
            (int) $post->category_id,
        ], static fn (int $categoryId): bool => $categoryId > 0)));

        return array_map(static fn (int $categoryId): string => self::TAG_CATEGORY.$categoryId, $categoryIds);
    }

    /**
     * @param  'header'|'footer'  $area
     */
    private function links(string $area): ?SlotView
    {
        $links = $this->app->make(Navigation::class)->links()[$area];

        return $links === [] ? null : new SlotView("vani-cms::{$area}-links", ['links' => $links]);
    }
}
