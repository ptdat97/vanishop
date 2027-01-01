<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Cart\Contracts\Carts;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\PageCache\ContentSchedule;
use Modules\Storefront\Application\PageCache\PageCacheStore;
use Modules\Storefront\Contracts\PublicPageExpiry;
use Modules\Storefront\Contracts\SharedPageData;

/**
 * Phần riêng của khách trên trang (đăng nhập, giỏ mini) — một nguồn cho cả hai chế độ (storefront §5):
 * không CDN thì layout render sẵn + nhúng cho JS; có CDN thì JS lấy qua `GET /_vani/phien`. Hai chế độ hiển thị như nhau.
 */
final class CustomerSessionState
{
    public function __construct(
        private readonly NativeCart $cart,
        private readonly CartPresenter $carts,
        private readonly Carts $cartStore,
        private readonly CurrentContext $context,
        private readonly SharedPageData $shared,
        private readonly ContentSchedule $schedule,
        private readonly PageCacheTags $pageTags,
    ) {}

    /**
     * `csrf_token` (0.3.76): JS của theme/plugin gửi POST từ trang cache CDN (HTML không có token).
     *
     * @return array{signed_in: bool, account: array{label: string, url: string}, cart: array{count: int, subtotal: array<string, mixed>|null, lines: list<array<string, mixed>>}, prices_url: string, csrf_token: string|null}
     */
    public function for(Request $request, string $locale): array
    {
        $customer = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);

        return [
            'signed_in' => $customer !== null,
            'account' => [
                'label' => $customer !== null ? __('storefront::labels.account') : __('storefront::labels.sign_in'),
                'url' => LocalizedUrls::route($customer !== null ? 'storefront.account' : 'storefront.account.login', [], $locale),
            ],
            'cart' => $this->miniCart($request, $locale),
            // Giá riêng của khách: Storefront API (gọi bằng phiên cùng nguồn, ADR-044).
            'prices_url' => route('api.storefront.v1.me.prices'),
            'csrf_token' => $request->hasSession() ? $request->session()->token() : null,
        ];
    }

    /**
     * Giỏ mini nhớ theo phiên bản giỏ (§6b L92): mỗi trang khách mở gọi `/_vani/phien` — giỏ không đổi thì không dựng lại
     * (catalog, giá, tồn). Bản nhớ hết hiệu lực khi giỏ đổi, khi có lượt xoá cache trang (đổi giá/sản phẩm), tới mốc bảng giá
     * kế tiếp hoặc hạn cache trang. Giỏ không mở/không hợp lệ: dựng như cũ (quên giỏ hỏng).
     *
     * @return array{count: int, subtotal: array<string, mixed>|null, lines: list<array<string, mixed>>}
     */
    private function miniCart(Request $request, string $locale): array
    {
        $key = $this->cart->key();
        $revision = $key === null ? null : $this->cartStore->revision($key, $this->context->currencyCode());
        if ($key === null || $revision === null) {
            return $this->buildMiniCart();
        }

        $customerId = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE)?->id;

        return $this->shared->remember("storefront:mini-cart:{$key->publicId}:{$revision}:".($customerId ?? 'guest').":{$locale}", function () use ($request): array {
            // Dòng giỏ phụ thuộc giá, tồn và khuyến mãi của mọi sản phẩm trong giỏ: lượt xoá nào cũng dựng lại.
            $this->pageTags->add(PageCacheStore::ANY_CHANGE);
            $next = $this->schedule->nextChange(now()->getTimestamp());
            if ($next !== null) {
                PublicPageExpiry::limit($request, Carbon::createFromTimestamp($next));
            }

            return $this->buildMiniCart();
        });
    }

    /**
     * @return array{count: int, subtotal: array<string, mixed>|null, lines: list<array<string, mixed>>}
     */
    private function buildMiniCart(): array
    {
        $current = $this->cart->current();

        return $current === null ? ['count' => 0, 'subtotal' => null, 'lines' => []] : $this->carts->mini($current);
    }
}
