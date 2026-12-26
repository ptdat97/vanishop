<?php

declare(strict_types=1);

namespace Modules\Extension\Testing;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Hợp đồng `DemoContent`: seed được với dữ liệu demo đưa vào, chạy lại không thêm dòng nào, `links()` dùng khoá quy ước,
 * `homeBlocks()` đủ loại khối, cấu hình, vị trí (seed trang chủ bỏ loại
 * khối chưa đăng ký).
 *
 *   DemoContentContract::define('vani.x', fn () => app(XDemoContent::class), fn () => new FakeDemoStore(products: [...]));
 */
final class DemoContentContract
{
    public const array LINK_KEYS = ['news', 'lookbook', 'about', 'returns', 'size_guide', 'privacy', 'terms', 'payment', 'shipping', 'complaints'];

    /**
     * @param  Closure(): DemoContent  $content
     * @param  Closure(): DemoStore  $store  gọi trong test (sau beforeEach) để tạo dữ liệu cần
     */
    public static function define(string $label, Closure $content, Closure $store): void
    {
        describe("DemoContent contract: {$label}", function () use ($content, $store): void {
            it('seed được và chạy lại không thêm dòng nào', function () use ($content, $store): void {
                $demo = $content();
                $data = $store();
                $seed = fn () => app(CurrentContext::class)->runAs(ContextScope::system('demo content contract'), fn () => $demo->seed($data));
                $seed();
                $rows = DemoContentContract::rowCounts();
                $seed();

                expect(DemoContentContract::rowCounts())->toBe($rows);
            });

            it('links() chỉ dùng khoá quy ước, mỗi link có type và value', function () use ($content, $store): void {
                $demo = $content();
                app(CurrentContext::class)->runAs(ContextScope::system('demo content contract'), fn () => $demo->seed($store()));

                expect($demo->links())->toBeArray();
                foreach ($demo->links() as $key => $link) {
                    expect(DemoContentContract::LINK_KEYS)->toContain($key);
                    expect(trim($link['type']))->not->toBeEmpty();
                    expect(trim($link['value']))->not->toBeEmpty();
                }
            });

            it('homeBlocks() có loại khối, cấu hình và vị trí', function () use ($content, $store): void {
                $blocks = $content()->homeBlocks($store());

                expect($blocks)->toBeArray();
                foreach ($blocks as $block) {
                    expect(trim($block['type']))->not->toBeEmpty();
                    expect($block['config'])->toBeArray();
                    expect($block['position'])->toBeInt();
                }
            });
        });
    }

    /** @return array<string, int> */
    public static function rowCounts(): array
    {
        $counts = [];
        $schema = DB::connection()->getSchemaBuilder();
        // MySQL liệt kê bảng của mọi database trên máy chủ nếu không nêu database đang dùng.
        foreach ($schema->getTableListing($schema->getCurrentSchemaListing(), schemaQualified: false) as $table) {
            // Sổ ghi thao tác không phải dữ liệu demo.
            if (! in_array($table, ['audit_logs', 'cache', 'cache_locks', 'jobs', 'outbox_messages'], true)) {
                $counts[$table] = DB::table($table)->count();
            }
        }

        return $counts;
    }
}
