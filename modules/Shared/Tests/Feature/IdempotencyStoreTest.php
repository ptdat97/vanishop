<?php

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\IdempotencyStore;

/*
 * ADR-014: mỗi lần nhận khoá có mã sở hữu riêng (`owner`). Request chạy quá hạn bị request khác chiếm lại không thể
 * xoá/ghi đè bản ghi của request kia.
 */

it('claim trả token riêng; khi đã hoàn thành thì trả replay', function () {
    $store = app(IdempotencyStore::class);

    $first = $store->claim('scope', 'key-1', 'hash-1');
    expect($first->replay)->toBeNull()->and($first->token)->not->toBe('');

    $store->complete($first, 201, ['ok' => true]);

    $replay = $store->claim('scope', 'key-1', 'hash-1');
    expect($replay->replay)->not->toBeNull()
        ->and($replay->replay->status)->toBe(201)
        ->and($replay->replay->body)->toBe(['ok' => true]);
});

it('release của request cũ không xoá bản ghi đã bị request mới chiếm lại', function () {
    $store = app(IdempotencyStore::class);

    $a = $store->claim('scope', 'key-2', 'hash-2');

    // A chạy quá hạn (quá 5 phút) → B chiếm lại cùng khoá với token mới.
    DB::table('idempotency_keys')->where('scope', 'scope')->where('key', 'key-2')->update(['updated_at' => now()->subMinutes(6)]);
    $b = $store->claim('scope', 'key-2', 'hash-2');
    expect($b->replay)->toBeNull()->and($b->token)->not->toBe($a->token);

    // A quay về trễ và gọi release() → không được xoá bản ghi B đang giữ.
    $store->release($a);
    expect(DB::table('idempotency_keys')->where('scope', 'scope')->where('key', 'key-2')->exists())->toBeTrue();

    // B vẫn hoàn tất bình thường.
    $store->complete($b, 200, ['done' => true]);
    expect(DB::table('idempotency_keys')->where('scope', 'scope')->where('key', 'key-2')->value('status'))->toBe('completed');
});

it('complete của request cũ không ghi đè kết quả của request mới', function () {
    $store = app(IdempotencyStore::class);

    $a = $store->claim('scope', 'key-3', 'hash-3');
    DB::table('idempotency_keys')->where('scope', 'scope')->where('key', 'key-3')->update(['updated_at' => now()->subMinutes(6)]);
    $b = $store->claim('scope', 'key-3', 'hash-3');

    // B hoàn tất trước.
    $store->complete($b, 201, ['by' => 'b']);

    // A hoàn tất muộn — không được ghi đè phản hồi của B.
    $store->complete($a, 201, ['by' => 'a']);

    $row = DB::table('idempotency_keys')->where('scope', 'scope')->where('key', 'key-3')->first();
    expect($row->status)->toBe('completed')
        ->and(json_decode((string) $row->response_body, true))->toBe(['by' => 'b']);
});

it('model:prune xoá key hết hạn, giữ key còn hạn', function () {
    $store = app(IdempotencyStore::class);
    $store->complete($store->claim('scope', 'cu', 'hash'), 201, []);
    $this->travel(25)->hours();
    $store->complete($store->claim('scope', 'moi', 'hash'), 201, []);

    $this->artisan('model:prune')->assertSuccessful();

    expect(DB::table('idempotency_keys')->pluck('key')->all())->toBe(['moi']);
});
