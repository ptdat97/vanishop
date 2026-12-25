<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Connection;

use Illuminate\Http\Client\Response;

/** Câu trả lời của Zalo: thành công, lỗi tạm (gửi lại được) hoặc bị từ chối. */
final readonly class ZaloReply
{
    /** -100: lỗi chưa rõ, Zalo khuyên thử lại; -133: ngoài giờ được gửi (22 giờ–7 giờ). Mã khác là lỗi dữ liệu, quyền, số dư hoặc hạn mức ngày. */
    private const array TEMPORARY = [-100, -133];

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function __construct(
        public bool $ok,
        public bool $temporary,
        public ?int $code,
        public ?string $error,
        public array $data,
        public ?int $total = null,
    ) {}

    public static function fromResponse(Response $response): self
    {
        if ($response->serverError() || $response->status() === 429) {
            return self::temporary("zns.http_{$response->status()}");
        }
        $code = $response->json('error');
        if (! is_numeric($code)) {
            return self::rejected('zns.unexpected_response');
        }
        if ((int) $code === 0) {
            $data = $response->json('data');
            $total = $response->json('metadata.total');

            return new self(true, false, 0, null, is_array($data) ? $data : [], is_numeric($total) ? (int) $total : null);
        }

        return new self(false, in_array((int) $code, self::TEMPORARY, true), (int) $code, mb_substr("zns.{$code}: ".$response->json('message'), 0, 255), []);
    }

    public static function temporary(string $error): self
    {
        return new self(false, true, null, $error, []);
    }

    public static function rejected(string $error): self
    {
        return new self(false, false, null, $error, []);
    }

    public function text(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
