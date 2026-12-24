<?php

declare(strict_types=1);

namespace Modules\Payment\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Payment\Domain\AuthorizationAction;
use Modules\Payment\Domain\AuthorizationCommandStatus;

/**
 * @property int $id
 * @property int $payment_id
 * @property AuthorizationAction $action
 * @property AuthorizationCommandStatus $status
 * @property string $reason
 * @property int $attempts
 * @property CarbonImmutable $next_attempt_at
 * @property string|null $last_error
 */
final class AuthorizationCommand extends Model
{
    protected $table = 'payment_authorization_commands';

    protected $fillable = ['payment_id', 'action', 'status', 'reason', 'attempts', 'next_attempt_at', 'last_error'];

    protected function casts(): array
    {
        return [
            'payment_id' => 'integer', 'action' => AuthorizationAction::class, 'status' => AuthorizationCommandStatus::class,
            'attempts' => 'integer', 'next_attempt_at' => 'immutable_datetime',
        ];
    }
}
