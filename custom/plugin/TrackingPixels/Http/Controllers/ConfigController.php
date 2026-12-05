<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use Plugin\TrackingPixels\Infrastructure\ClientConfig;

/**
 * `GET /x/vani-tracking-pixels/config` (G41): storefront ngoài in `config` vào `<script type="application/json"
 * id="vani-tracking-config">`, nạp `script_url` (cùng `tracking.js` với Blade) và dựng thanh đồng ý `[data-vani-consent]`
 * với `consent_text` khi `config.consent` là `banner`. `config` null khi chưa cấu hình mã nào — không nạp script.
 */
final class ConfigController
{
    public function __invoke(ClientConfig $client): JsonResponse
    {
        $config = $client->config();

        return response()->json(['data' => [
            'config' => $config,
            'script_url' => $config === null ? null : $client->scriptUrl(),
            'consent_text' => $client->consentText(App::getLocale()),
        ]]);
    }
}
