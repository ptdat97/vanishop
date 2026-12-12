<?php

use Modules\Identity\Contracts\CurrentStaff;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

it('CurrentStaff chỉ trả id của nhân viên: không có ngữ cảnh, khách vãng lai, khách đăng nhập, hệ thống → null', function () {
    $context = app(CurrentContext::class);
    $context->clear();
    expect(app(CurrentStaff::class)->id())->toBeNull();

    foreach ([Actor::guest(), new Actor(ActorType::Customer, 7), Actor::system('test')] as $actor) {
        $context->set(new ContextScope($actor, 'vi'));
        expect(app(CurrentStaff::class)->id())->toBeNull();
    }

    $context->set(new ContextScope(Actor::staff(7), 'vi'));
    expect(app(CurrentStaff::class)->id())->toBe(7);
});
