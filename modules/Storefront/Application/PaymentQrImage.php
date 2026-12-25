<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Throwable;

/**
 * Ảnh của nội dung QR mà cổng thanh toán trả về, dùng thẳng cho `<img src>`. Vẽ tại máy chủ: số tài khoản và số tiền
 * không gửi ra dịch vụ tạo ảnh bên ngoài. PNG chứ không phải SVG vì khách mua trên điện thoại phải lưu ảnh rồi mở
 * trong ứng dụng ngân hàng.
 */
final class PaymentQrImage
{
    public function src(?string $payload): ?string
    {
        if ($payload === null || $payload === '') {
            return null;
        }
        // Cổng đưa sẵn link ảnh (vd. `vani.vietqr`).
        if (str_starts_with($payload, 'https://')) {
            return $payload;
        }

        try {
            return (new QRCode(new QROptions([
                'outputInterface' => QRGdImagePNG::class, 'outputBase64' => true, 'eccLevel' => EccLevel::M, 'scale' => 8,
            ])))->render($payload);
        } catch (Throwable $exception) {
            // Không vẽ được thì khách vẫn còn thông tin chuyển khoản bằng chữ.
            report($exception);

            return null;
        }
    }
}
