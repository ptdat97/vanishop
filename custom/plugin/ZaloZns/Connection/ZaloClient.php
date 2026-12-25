<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Connection;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Gọi API tin theo mẫu của Zalo. Token bị từ chối giữa chừng thì làm mới và gọi lại đúng một lần.
 */
final class ZaloClient
{
    private const string API = 'https://business.openapi.zalo.me';

    /** Token sai hoặc hết hạn (bảng mã lỗi ZBS). */
    private const int TOKEN_INVALID = -124;

    public function __construct(private readonly ZaloAccount $account, private readonly ZaloSettings $settings) {}

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function send(string $e164, string $templateId, array $params, string $trackingId): ZaloReply
    {
        return $this->call(fn (PendingRequest $http): Response => $http->post(self::API.'/message/template', [
            'phone' => ltrim($e164, '+'),
            'template_id' => $templateId,
            'template_data' => (object) array_map(fn (mixed $value): string => (string) $value, $params),
            'tracking_id' => $trackingId,
            ...($this->settings->developmentMode() ? ['mode' => 'development'] : []),
        ]));
    }

    /**
     * @param  array<string, scalar>  $query
     */
    public function get(string $path, array $query = []): ZaloReply
    {
        return $this->call(fn (PendingRequest $http): Response => $http->get(self::API.$path, $query));
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     */
    private function call(callable $request): ZaloReply
    {
        $rejected = null;
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $token = $this->account->accessToken($rejected);
            if ($token === null) {
                return $this->account->connected() ? ZaloReply::temporary('zns.token_refresh_failed') : ZaloReply::rejected('zns.not_connected');
            }

            try {
                $response = $request(Http::connectTimeout(3)->timeout(10)->acceptJson()->withHeaders(['access_token' => $token]));
            } catch (ConnectionException) {
                return ZaloReply::temporary('zns.connection');
            }

            $reply = ZaloReply::fromResponse($response);
            if ($reply->code !== self::TOKEN_INVALID) {
                return $reply;
            }
            $rejected = $token;
        }

        return ZaloReply::temporary('zns.token_invalid');
    }
}
