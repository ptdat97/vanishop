<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugin\ZaloZns\Messaging\WebhookEvents;

/** Zalo gọi về khi tin tới máy khách, mẫu tin đổi trạng thái, hạn mức thay đổi. Phải trả lời trong 2 giây. */
final class WebhookController
{
    public function __invoke(Request $request, WebhookEvents $events): JsonResponse
    {
        if (! $events->authentic($request->getContent(), (string) $request->header('X-ZEvent-Signature'))) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }
        $events->handle((array) json_decode($request->getContent(), true));

        return response()->json(['received' => true]);
    }
}
