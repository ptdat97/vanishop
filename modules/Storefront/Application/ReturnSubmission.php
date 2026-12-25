<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Payment\Contracts\Data\RefundAccountData;
use Modules\Payment\Contracts\RefundAccounts;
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
        private readonly RefundAccounts $refundAccounts,
    ) {}

    /**
     * @param  array{lines: array<int, int>, exchanges: array<int, int>, reason_code: string, note: string|null, photos: list<UploadedFile>, refund_account: RefundAccountData|null}  $input
     * @return array{public_id: string, number: string, replayed: bool}
     */
    public function submit(int $orderId, array $input, string $idempotencyKey): array
    {
        $scope = 'storefront:return:'.$orderId;
        $claim = $this->idempotency->claim($scope, $idempotencyKey, $this->fingerprint($orderId, $input));
        if ($claim->replay !== null) {
            return ['public_id' => (string) ($claim->replay->body['public_id'] ?? ''), 'number' => (string) ($claim->replay->body['number'] ?? ''), 'replayed' => true];
        }

        try {
            return DB::transaction(function () use ($orderId, $input, $claim): array {
                $created = $this->returns->request($orderId, $input['lines'], $input['reason_code'], $input['note'], 'customer', $input['exchanges']);
                if ($input['photos'] !== []) {
                    $this->returns->attachPhotos($orderId, $created->publicId, $input['photos'], 'customer');
                }
                // Cổng tự hoàn được thì không giữ số tài khoản khách gửi thừa.
                if ($input['refund_account'] !== null && $this->refundAccounts->neededFor($orderId)) {
                    $this->refundAccounts->save($orderId, $input['refund_account'], RefundAccounts::SOURCE_CUSTOMER);
                }
                $body = ['public_id' => $created->publicId, 'number' => $created->number];
                $this->idempotency->complete($claim, 201, $body);

                return [...$body, 'replayed' => false];
            });
        } catch (Throwable $exception) {
            $this->idempotency->release($claim);

            throw $exception;
        }
    }

    /**
     * Dấu vân tay yêu cầu: đơn, dòng, hàng đổi, lý do, ghi chú, nội dung ảnh và tài khoản nhận tiền hoàn.
     *
     * @param  array{lines: array<int, int>, exchanges: array<int, int>, reason_code: string, note: string|null, photos: list<UploadedFile>, refund_account: RefundAccountData|null}  $input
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
            $orderId, $input['lines'], $input['exchanges'], $input['reason_code'], $input['note'], $photoHashes, $input['refund_account'],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
