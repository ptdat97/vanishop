<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

/**
 * Service contract: nguồn ngoài mà plugin khai cho CSP của storefront (`PluginServiceProvider::contentSources()`). Chỉ nhận
 * origin HTTPS; không khai được `unsafe-inline`, `unsafe-eval` hay ký tự đại diện cho mọi nguồn.
 */
interface ContentSources
{
    /**
     * @param  list<string>  $script  origin được nạp script, vd. `https://*.googletagmanager.com`
     * @param  list<string>  $connect  origin mà script gửi dữ liệu tới (fetch, XHR, sendBeacon)
     */
    public function add(string $plugin, array $script, array $connect = []): void;

    /**
     * Nguồn của plugin đang bật, không trùng.
     *
     * @return array{script: list<string>, connect: list<string>}
     */
    public function active(): array;
}
