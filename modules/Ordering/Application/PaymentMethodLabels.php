<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Modules\Extension\Facades\Hook;

/**
 * Nhãn cách thanh toán cho Admin: cổng đang cài (nhãn do Payment cung cấp qua slot `vani.admin.order.payment_methods` —
 * Ordering không biết cổng nào được cài) và các mã truyền vào (cổng đã gỡ hiện bằng mã).
 */
final class PaymentMethodLabels
{
    /**
     * @param  list<mixed>  $codes
     * @return array<string, string>
     */
    public static function for(array $codes): array
    {
        $labels = [];
        foreach (array_filter(array_map('strval', $codes)) as $code) {
            // Đơn đổi hàng không qua cổng thanh toán nào: `payment_method` = nguồn đơn `exchange`.
            $labels[$code] = $code === 'exchange' ? __('ordering::labels.source.exchange') : $code;
        }
        foreach (array_filter(Hook::slot('vani.admin.order.payment_methods'), 'is_array') as $contributed) {
            $labels = array_replace($labels, $contributed);
        }

        return $labels;
    }
}
