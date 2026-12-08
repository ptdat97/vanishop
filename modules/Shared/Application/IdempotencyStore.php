<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ADR-014. Dùng:
 *   $claim = $store->claim($scope, $key, $hash);   // ngoài transaction nghiệp vụ
 *   if ($claim->replay) return $claim->replay;
 *   try { DB::transaction(function () { …; $store->complete($claim, 201, $body); }); }
 *   catch (Throwable $e) { $store->release($claim); throw $e; }
 *
 * `complete` chạy TRONG transaction nghiệp vụ → kết quả và phản hồi lưu nguyên tử.
 * Mỗi lần nhận khoá có mã sở hữu (`owner`); `complete`/`release` chỉ chấp nhận đúng mã của lần nhận hiện tại, nên request
 * chạy quá hạn bị chiếm lại không thể xoá/ghi đè bản ghi của request khác.
 */
final class IdempotencyStore
{
    /** Bản ghi "processing" quá thời gian này coi như tiến trình trước đã chết → cho chạy lại. */
    private const int STALE_SECONDS = 300;

    public function claim(string $scope, string $key, string $requestHash, int $ttlHours = 24): IdempotencyClaim
    {
        $token = (string) Str::uuid();

        try {
            DB::table('idempotency_keys')->insert([
                'scope' => $scope, 'key' => $key, 'request_hash' => $requestHash, 'status' => 'processing',
                'owner' => $token,
                'expires_at' => now()->addHours($ttlHours), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return new IdempotencyClaim($scope, $key, $token, null);
        } catch (UniqueConstraintViolationException) {
            // Đã có: xử lý bên dưới.
        }

        $row = DB::table('idempotency_keys')->where('scope', $scope)->where('key', $key)->first();
        if ($row === null) {
            return $this->claim($scope, $key, $requestHash, $ttlHours);
        }

        if (! hash_equals((string) $row->request_hash, $requestHash)) {
            throw IdempotencyConflict::differentRequest();
        }

        if ($row->status === 'completed') {
            return new IdempotencyClaim($scope, $key, $token, new StoredResponse((int) $row->response_status, (array) json_decode((string) $row->response_body, true)));
        }

        // Cố chiếm bản ghi `processing` quá hạn: chỉ đổi chủ (owner) khi chưa bị request khác chiếm lại.
        $taken = DB::table('idempotency_keys')->where('id', $row->id)->where('status', 'processing')
            ->where('updated_at', '<', now()->subSeconds(self::STALE_SECONDS))
            ->update(['owner' => $token, 'updated_at' => now()]);
        if ($taken === 0) {
            throw IdempotencyConflict::inProgress();
        }

        return new IdempotencyClaim($scope, $key, $token, null);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function complete(IdempotencyClaim $claim, int $status, array $body): void
    {
        DB::table('idempotency_keys')
            ->where('scope', $claim->scope)->where('key', $claim->key)
            ->where('owner', $claim->token)
            ->update([
                'status' => 'completed', 'response_status' => $status, 'response_body' => json_encode($body, JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
            ]);
    }

    /**
     * Nghiệp vụ thất bại → xoá để client thử lại được với cùng key. Chỉ xoá nếu vẫn đang giữ đúng mã sở hữu.
     */
    public function release(IdempotencyClaim $claim): void
    {
        DB::table('idempotency_keys')
            ->where('scope', $claim->scope)->where('key', $claim->key)
            ->where('owner', $claim->token)->where('status', 'processing')
            ->delete();
    }

    public function pruneExpired(): int
    {
        return DB::table('idempotency_keys')->where('expires_at', '<', now())->delete();
    }
}
