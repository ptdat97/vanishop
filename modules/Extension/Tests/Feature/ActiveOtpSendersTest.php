<?php

use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\OtpSender;
use Modules\Shared\Contracts\OtpSenders;

/*
| `vanishop.live_delivery` tắt: mã xác thực không đi qua kênh của plugin; kênh của Core giữ nguyên.
*/
it('không gửi thật thì bỏ kênh gửi mã của plugin, giữ kênh của Core', function (bool $live, bool $pluginActive) {
    $core = Mockery::mock(OtpSender::class);
    $plugin = Mockery::mock(OtpSender::class);
    $extensions = Mockery::mock(Extensions::class);
    $extensions->shouldReceive('tagged')->with(OtpSender::TAG)->andReturn([$core, $plugin]);
    $extensions->shouldReceive('ownerOf')->andReturnUsing(fn (object $sender): ?string => $sender === $plugin ? 'fixture.otp' : null);
    app()->instance(Extensions::class, $extensions);
    config(['vanishop.live_delivery' => $live]);

    expect(app(OtpSenders::class)->active())->toBe($pluginActive ? [$core, $plugin] : [$core]);
})->with(['bản thử' => [false, false], 'gửi thật' => [true, true]]);
