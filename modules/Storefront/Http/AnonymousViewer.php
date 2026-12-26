<?php

declare(strict_types=1);

namespace Modules\Storefront\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Định danh ẩn danh để beacon (lượt xem, từ khoá) không đếm trùng: mã ngẫu nhiên của trình duyệt (`viewer_id`), phiên, hoặc
 * IP + trình duyệt. `viewer_id` chỉ được tin khi gửi cùng nguồn (có phiên) hoặc qua proxy dành riêng cho BFF có trong cả hai
 * danh sách proxy tin cậy.
 */
final class AnonymousViewer
{
    public static function of(Request $request): string
    {
        $viewerId = $request->input('viewer_id');
        $trustedSender = $request->hasSession() || ($request->isFromTrustedProxy()
            && IpUtils::checkIp((string) $request->server('REMOTE_ADDR'), (array) config('vanishop.storefront.viewer_proxies', [])));

        return match (true) {
            $trustedSender && is_string($viewerId) && preg_match('/\A[a-f0-9]{32}\z/', $viewerId) === 1 => 'browser:'.$viewerId,
            $request->hasSession() && $request->cookies->has((string) config('session.cookie')) => 'session:'.$request->session()->getId(),
            default => (string) $request->ip().'|'.$request->userAgent(),
        };
    }
}
