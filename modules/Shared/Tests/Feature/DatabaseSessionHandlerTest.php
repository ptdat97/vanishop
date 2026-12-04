<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Tests\Support\QueryLog;

it('updates an existing database session after one read', function () {
    config(['session.driver' => 'database']);
    $id = str_repeat('a', 40);
    DB::table('sessions')->insert([
        'id' => $id,
        'payload' => base64_encode(serialize(['value' => 'before'])),
        'last_activity' => now()->getTimestamp(),
    ]);
    $handler = Session::driver('database')->getHandler();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $data = $handler->read($id);
    $handler->write($id, serialize(['value' => 'after']));
    $sessionReads = count(array_filter(QueryLog::entries(), fn (array $query): bool => (bool) preg_match('/^select .* from "sessions"/', $query['query'])));

    expect($data)->toBe(serialize(['value' => 'before']))
        ->and($sessionReads)->toBe(1)
        ->and(unserialize((string) base64_decode(DB::table('sessions')->where('id', $id)->value('payload'))))->toBe(['value' => 'after']);

    $handler->setExists(false);
    $newId = str_repeat('b', 40);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $handler->write($newId, serialize(['value' => 'new']));
    $newSessionReads = count(array_filter(QueryLog::entries(), fn (array $query): bool => (bool) preg_match('/^select .* from "sessions"/', $query['query'])));

    expect($newSessionReads)->toBe(1)
        ->and(DB::table('sessions')->where('id', $newId)->exists())->toBeTrue();
});
