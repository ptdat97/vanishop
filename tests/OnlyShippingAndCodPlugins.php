<?php

namespace Tests;

/**
 * Chỉ cài và nạp hai plugin tối thiểu để bán hàng; không nạp provider của plugin nào khác (như máy chủ đã tắt chúng).
 */
trait OnlyShippingAndCodPlugins
{
    protected function bundledPlugins(): array
    {
        return ['vani.cod', 'vani.shipping-flat-rate'];
    }
}
