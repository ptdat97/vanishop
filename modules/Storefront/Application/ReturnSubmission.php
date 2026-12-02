<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Returns\Contracts\Returns;
use Modules\Shared\Application\IdempotencyStore;
use Throwable;

/**
 * Khách gửi yêu cầu đổi/trả — một luồng cho mọi kênh (ADR-044): Storefront API (`Idempotency-Key` ở header) và form Blade
 * (khoá ở trường ẩn sinh khi hiện form) cùng đi qua đây. Gửi lại cùng khoá → trả yêu cầu đã tạo, không tạo thêm; cùng khoá
 * khác nội dung → `idempotency.conflict` (ADR-014).
 *
 * Bản ghi idempotency chỉ lưu yêu cầu đã tạo, lưu cùng transaction tạo yêu cầu; phản hồi (chi tiết đơn) dựng sau commit
 * vì hook của chi tiết đơn không chạy trong transaction được.
 */
final class ReturnSubmission
{
    public function __construct(
        private readonly Returns $returns,
        private readonly IdempotencyStore $idempotency,
    ) {}

    /**
     * @param  array{lines: array<int, int>, exchanges: array<int, int>, reason_code: string, note: string|null, photos: list<UploadedFile>}  $input
     * @return array{public_id: string, number: string, replayed: bool}
     */
    public function submit(int $orderId, array $input, string $idempotencyKey): array
    {
        $scope = 'storefront:return:'.$orderId;
        $stored = $this->idempotency->claim($scope, $idempotencyKey, $this->fingerprint($orderId, $input));
        if ($stored !== null) {
            return ['public_id' => (string) ($stored->body['public_id'] ?? ''), 'number' => (string) ($stored->body['number'] ?? ''), 'replayed' => true];
        }

        try {
            return DB::transaction(function () use ($orderId, $input, $scope, $idempotencyKey): array {
                $created = $this->returns->request($orderId, $input['lines'], $input['reason_code'], $input['note'], 'customer', $input['exchanges']);
                if ($input['photos'] !== []) {
                    $this->returns->attachPhotos($orderId, $created->publicId, $input['photos'], 'customer');
                }
                $body = ['public_id' => $created->publicId, 'number' => $created->number];
                $this->idempotency->complete($scope, $idempotencyKey, 201, $body);

                return [...$body, 'replayed' => false];
            });
        } catch (Throwable $exception) {
            $this->idempotency->release($scope, $idempotencyKey);

            throw $exception;
        }
    }

    /**
     * Dấu vân tay yêu cầu: đơn, dòng, hàng đổi, lý do, ghi chú và nội dung ảnh.
     *
     * @param  array{lines: array<int, int>, exchanges: array<int, int>, reason_code: string, note: string|null, photos: list<UploadedFile>}  $input
     */
    private function fingerprint(int $orderId, array $input): string
    {
        $photoHashes = [];
        foreach ($input['photos'] as $photo) {
            $path = $photo->getRealPath();
            $hash = $path === false ? false : hash_file('sha256', $path);
            if ($hash === false) {
                throw new \RuntimeException('Unable to fingerprint a return attachment.');
            }
            $photoHashes[] = $hash;
        }

        return hash('sha256', json_encode([
            $orderId, $input['lines'], $input['exchanges'], $input['reason_code'], $input['note'], $photoHashes,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
