<?php

declare(strict_types=1);

namespace Plugin\Cms\Application;

use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\Data\LinkTarget;
use Modules\Storefront\Contracts\MenuLinks;
use Plugin\Cms\Persistence\Page;

/**
 * Khách gặp trang chính sách ở ba nơi, mỗi nơi khai báo một chỗ: chân trang (ô ở form trang, hoặc menu chân trang), form mở tài
 * khoản (ô ở form trang), trang thanh toán (menu). Lớp này gom lại để thấy trang nào bị quên một nơi.
 */
final class PolicyPlacements
{
    private const string CHECKOUT = 'checkout';

    private const array FOOTERS = ['footer_1', 'footer_2', 'footer_3', 'footer_4'];

    public function __construct(private readonly MenuLinks $menus) {}

    /**
     * Trang đang công khai có mặt ở ít nhất một nơi. `incomplete`: trang khách phải đồng ý, hoặc có ở trang thanh toán, mà thiếu
     * một nơi khác. Trang chỉ có ở chân trang (giới thiệu, hướng dẫn…) thì không coi là thiếu.
     *
     * @return list<array{id: int, title: string, footer: bool, registration: bool, checkout: bool, incomplete: bool}> trang thiếu đứng trước
     */
    public function all(): array
    {
        $footer = $this->pageIds(...self::FOOTERS);
        $checkout = $this->pageIds(self::CHECKOUT);
        $placements = [];
        foreach (Page::query()->published()->orderBy('sort_order')->orderBy('id')->get(['id', 'title', 'show_in_footer', 'requires_consent']) as $page) {
            $placement = [
                'footer' => $page->show_in_footer || in_array($page->id, $footer, true),
                'registration' => $page->requires_consent,
                'checkout' => in_array($page->id, $checkout, true),
            ];
            if (in_array(true, $placement, true)) {
                $placements[] = [
                    'id' => $page->id, 'title' => (string) $page->text('title', StoreLocale::default()), ...$placement,
                    'incomplete' => ($placement['registration'] || $placement['checkout']) && in_array(false, $placement, true),
                ];
            }
        }
        usort($placements, fn (array $a, array $b): int => $b['incomplete'] <=> $a['incomplete']);

        return $placements;
    }

    /**
     * @return list<int>
     */
    private function pageIds(string ...$locations): array
    {
        $links = array_merge(...array_map($this->menus->shownAt(...), array_values($locations)));

        return array_values(array_map(fn (LinkTarget $link): int => (int) $link->value, array_filter($links, fn (LinkTarget $link): bool => $link->type === 'page')));
    }
}
