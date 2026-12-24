<?php

declare(strict_types=1);

namespace Modules\Cart\Contracts;

use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Cart\Contracts\Data\NewCart;

/**
 * Service contract giỏ hàng. Kênh lấy từ CurrentContext; giỏ của kênh khác coi như không tồn tại.
 * Giỏ KHÔNG giữ hàng — chỉ kiểm tra số có thể bán; giữ hàng xảy ra trong PlaceOrder.
 *
 * Mọi phương thức ném CartRejected cho lỗi nghiệp vụ.
 */
interface Carts
{
    public const int MAX_VOUCHER_CODES = 5;

    public function create(string $currencyCode): NewCart;

    public function view(CartKey $key): CartView;

    /**
     * Thêm variant; đã có dòng cùng variant + cùng tuỳ chọn thì cộng dồn số lượng.
     *
     * @param  array<string, array<string, mixed>>  $options  tuỳ chọn theo plugin id (CartLineOption)
     */
    public function addLine(CartKey $key, int $variantId, int $quantity, array $options = []): CartView;

    /**
     * Thêm nhiều variant trong một lần khoá giỏ (vd. cả bộ combo): một món không thêm được (hết hàng, ngừng bán, vượt
     * giới hạn dòng) → ném CartRejected và giỏ giữ nguyên, không món nào được thêm.
     *
     * @param  list<array{variant_id: int, quantity: int, options?: array<string, array<string, mixed>>}>  $items
     */
    public function addLines(CartKey $key, array $items): CartView;

    /**
     * Đặt số lượng tuyệt đối; 0 = xoá dòng.
     */
    public function updateLine(CartKey $key, int $lineId, int $quantity): CartView;

    public function removeLine(CartKey $key, int $lineId): CartView;

    /**
     * Mua ngay (0.3.64): thêm như addLine rồi chỉ chọn riêng dòng đó để thanh toán, trong cùng một lần khoá giỏ.
     * Các dòng khác ở lại giỏ, bỏ chọn.
     *
     * @param  array<string, array<string, mixed>>  $options
     */
    public function buyNow(CartKey $key, int $variantId, int $quantity, array $options = []): CartView;

    /**
     * Chọn thêm các dòng để thanh toán (0.3.64). Dòng đang `unavailable` vẫn được ghi nhận nhưng không tính là đã chọn
     * cho tới khi bán lại. Id không thuộc giỏ → CartRejected::lineNotFound.
     *
     * @param  list<int>  $lineIds
     */
    public function select(CartKey $key, array $lineIds): CartView;

    /**
     * @param  list<int>  $lineIds
     */
    public function deselect(CartKey $key, array $lineIds): CartView;

    /**
     * Chỉ chọn đúng các dòng này, bỏ chọn mọi dòng khác. Mảng rỗng = bỏ chọn tất cả.
     *
     * @param  list<int>  $lineIds
     */
    public function selectOnly(CartKey $key, array $lineIds): CartView;

    /**
     * Đặt danh sách mã giảm giá của giỏ (0.4.8, ADR-044): thay toàn bộ danh sách cũ, rỗng = bỏ mọi mã. Mã được cắt khoảng
     * trắng, bỏ trùng (không phân biệt hoa/thường), tối đa {@see self::MAX_VOUCHER_CODES}. Giỏ không kiểm mã có dùng được
     * không — đó là việc của Checkout/Promotion; Storefront chỉ lưu mã đang dùng được.
     *
     * @param  list<string>  $codes
     */
    public function setVoucherCodes(CartKey $key, array $codes): CartView;

    /**
     * Gộp giỏ nguồn vào giỏ đích (khi khách đăng nhập): cộng dồn, kẹp theo giới hạn và số có thể bán,
     * bỏ dòng không còn bán; giỏ nguồn chuyển sang "merged".
     */
    public function merge(CartKey $source, CartKey $target): CartView;

    /**
     * Chuyển giỏ sang tiền tệ khác (khách đổi nơi giao, ADR-061 §4): tính lại giá mọi dòng theo bảng giá của tiền tệ đó. Dòng
     * chưa có giá thì ở lại giỏ với `CartLineView::ISSUE_NOT_IN_MARKET`, không được chọn thanh toán. Cùng tiền tệ → không ghi.
     */
    public function useCurrency(CartKey $key, string $currencyCode): CartView;

    /**
     * Giỏ đang mở của khách hàng trên kênh hiện tại (tạo mới nếu chưa có), chuyển sang `$currencyCode` nếu đang ở tiền tệ khác
     * ({@see self::useCurrency()}). Giỏ của khách truy cập bằng phiên đăng nhập (CurrentContext là actor customer), không cần
     * token giỏ.
     */
    public function forCustomer(int $customerId, string $currencyCode): CartView;

    /**
     * Khoá giỏ đang mở của khách hàng (tạo mới nếu chưa có) — như `forCustomer()` nhưng không dựng giỏ (0.5.127): nơi chỉ
     * cần khoá để sửa giỏ (thêm vào giỏ) không phải tra catalog/giá/tồn của mọi dòng.
     */
    public function customerCartKey(int $customerId, string $currencyCode): CartKey;

    /**
     * Phiên bản của giỏ còn dùng được (tồn tại, đúng token hoặc của khách đang đăng nhập, đang mở), null nếu không: mọi thay
     * đổi giỏ tăng phiên bản. Một truy vấn, không dựng giỏ (0.5.128; thay `isOpen()` của 0.5.127) — dùng để biết giỏ còn
     * mở, hoặc làm khoá nhớ dữ liệu dựng từ giỏ (giỏ mini). `$currencyCode`: giỏ ở tiền tệ khác thì chuyển trước.
     */
    public function revision(CartKey $key, ?string $currencyCode = null): ?int;

    /**
     * Mã giảm giá đang gắn với giỏ — như `view()->voucherCodes` nhưng không dựng giỏ (0.5.132): một truy vấn.
     *
     * @return list<string>
     *
     * @throws CartRejected giỏ không tồn tại hoặc sai token
     */
    public function voucherCodes(CartKey $key): array;

    /**
     * Khi khách đăng nhập: gắn giỏ vãng lai (xác thực bằng token) vào khách. Khách đã có giỏ mở trên kênh →
     * gộp vào giỏ đó; chưa có → giỏ vãng lai thành giỏ của khách và token cũ bị vô hiệu.
     */
    public function attachToCustomer(CartKey $guestCart, int $customerId): CartView;

    /**
     * Khoá giỏ (FOR UPDATE) cho PlaceOrder và trả trạng thái hiện tại. Giỏ đã đóng → CartRejected::closed.
     * Phải gọi TRONG transaction đặt hàng: hai request đặt cùng một giỏ được xếp hàng, request sau thấy giỏ đã đóng.
     */
    public function lockForCheckout(CartKey $key): CartView;

    /**
     * Đánh dấu cả giỏ đã đặt hàng (trong cùng transaction với lockForCheckout).
     */
    public function markConverted(CartKey $key, string $orderPublicId): void;

    /**
     * Sau khi đặt đơn từ các dòng đã chọn (0.3.64, trong cùng transaction với lockForCheckout): xoá các dòng đó khỏi giỏ.
     * Không còn dòng nào → giỏ chuyển "converted" như markConverted; còn dòng → giỏ vẫn mở, dòng còn lại được chọn lại
     * (0.5.26 — trước đó giữ trạng thái bỏ chọn).
     *
     * @param  list<int>  $lineIds
     */
    public function markOrdered(CartKey $key, string $orderPublicId, array $lineIds): void;
}
