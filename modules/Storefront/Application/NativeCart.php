<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Request;
use Modules\Cart\Contracts\CartRejected;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartSettings;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Contracts\CurrentCart;

/**
 * Giỏ của native storefront. Khách vãng lai: khoá giỏ (id công khai + token) giữ trong phiên web thay cho header
 * X-Vani-Cart-Token; kèm cookie mã hoá sống bằng thời gian giữ giỏ (`CartSettings::TTL_DAYS`) vì phiên hết hạn sau vài giờ. Khách đã đăng nhập: giỏ của khách (`Carts::forCustomer`, truy cập theo actor, không cần token).
 * Giỏ theo tiền tệ của thị trường đang xem: khách đổi "Giao đến" thì tính lại giá ở lần đọc kế tiếp (ADR-061 §4).
 * Cùng contract `Carts` nên hành vi giống hệt Storefront API.
 */
final class NativeCart implements CurrentCart
{
    private const string SESSION_KEY = 'vani.cart';

    public const string COOKIE = 'vani_cart';

    public function __construct(
        private readonly Carts $carts,
        private readonly Session $session,
        private readonly CurrentContext $context,
        private readonly Settings $settings,
    ) {}

    public function key(): ?CartKey
    {
        $customerId = $this->customerId();
        if ($customerId !== null) {
            return $this->carts->customerCartKey($customerId, $this->currency());
        }

        return $this->guestKey();
    }

    /** Khoá giỏ khách vãng lai: trong phiên; phiên đã hết hạn thì lấy lại từ cookie. */
    private function guestKey(): ?CartKey
    {
        $stored = $this->session->get(self::SESSION_KEY);
        if (is_array($stored) && isset($stored['id'], $stored['token'])) {
            return new CartKey((string) $stored['id'], (string) $stored['token']);
        }

        $cookie = Request::cookie(self::COOKIE);
        if (! is_string($cookie) || preg_match('/^([A-Za-z0-9]{1,64})\.([A-Za-z0-9]{1,128})$/', $cookie, $parts) !== 1) {
            return null;
        }
        $key = new CartKey($parts[1], $parts[2]);
        $this->remember($key);

        return $key;
    }

    private function remember(CartKey $key): void
    {
        $this->session->put(self::SESSION_KEY, ['id' => $key->publicId, 'token' => $key->token]);
        Cookie::queue(Cookie::make(
            self::COOKIE, "{$key->publicId}.{$key->token}", max(1, (int) $this->settings->get('core', CartSettings::TTL_DAYS)) * 1440, httpOnly: true, sameSite: 'lax',
        ));
    }

    public function currentKey(): ?CartKey
    {
        return $this->current() === null ? null : $this->key();
    }

    /**
     * Giỏ hiện tại (null nếu chưa có hoặc giỏ cũ không dùng được nữa — đã đặt hàng, hết hạn).
     */
    /**
     * Có giỏ dùng được — như `current() !== null` nhưng không dựng giỏ (một truy vấn, §6b L95): khách hàng luôn có giỏ;
     * khách vãng lai: giỏ trong phiên còn mở (không thì quên khoá).
     */
    public function exists(): bool
    {
        if ($this->customerId() !== null) {
            return true;
        }
        $key = $this->key();
        if ($key !== null && $this->carts->revision($key, $this->currency()) === null) {
            $this->forget();

            return false;
        }

        return $key !== null;
    }

    /** Phiên bản giỏ hiện tại, tăng mỗi lần giỏ đổi; null khi chưa có giỏ mở. */
    public function version(): ?int
    {
        $key = $this->key();

        return $key === null ? null : $this->carts->revision($key, $this->currency());
    }

    public function current(): ?CartView
    {
        $customerId = $this->customerId();
        if ($customerId !== null) {
            return $this->carts->forCustomer($customerId, $this->currency());
        }

        $key = $this->key();
        if ($key === null) {
            return null;
        }

        try {
            $view = $this->carts->useCurrency($key, $this->currency());
        } catch (CartRejected) {
            $this->forget();

            return null;
        }

        if ($view->status !== 'active') {
            $this->forget();

            return null;
        }

        return $view;
    }

    /**
     * Khoá giỏ để sửa (thêm vào giỏ): chỉ kiểm giỏ còn mở, không dựng giỏ — thao tác sửa tự dựng giỏ sau khi đổi.
     */
    public function keyOrCreate(): CartKey
    {
        $key = $this->key();
        if ($key !== null && $this->customerId() !== null) {
            return $key;
        }
        if ($key !== null && $this->carts->revision($key, $this->currency()) !== null) {
            $this->remember($key); // khách còn dùng giỏ: gia hạn cookie

            return $key;
        }

        $created = $this->carts->create($this->currency());
        $this->remember($created->key);

        return $created->key;
    }

    /**
     * Sau khi đăng nhập: gộp giỏ vãng lai trong phiên vào giỏ của khách.
     */
    public function attachGuestCartTo(int $customerId): void
    {
        $key = $this->guestKey();
        if ($key !== null) {
            try {
                $this->carts->attachToCustomer($key, $customerId);
            } catch (CartRejected) {
                // Giỏ cũ đã đóng/hết hạn: bỏ qua.
            }
        }
        $this->forget();
    }

    public function forget(): void
    {
        $this->session->forget(self::SESSION_KEY);
        if (Request::hasCookie(self::COOKIE)) {
            Request::instance()->cookies->remove(self::COOKIE); // cùng request không đọc lại khoá vừa bỏ
            Cookie::expire(self::COOKIE);
        }
    }

    public function customerId(): ?int
    {
        if (! $this->context->has()) {
            return null;
        }
        $actor = $this->context->actor();

        return $actor->type === ActorType::Customer ? $actor->id : null;
    }

    private function currency(): string
    {
        return $this->context->currencyCode();
    }
}
