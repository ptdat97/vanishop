<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Illuminate\Session\DatabaseSessionHandler as LaravelDatabaseSessionHandler;

/**
 * Reuses the existence check for the current session ID instead of querying it again during write.
 */
final class DatabaseSessionHandler extends LaravelDatabaseSessionHandler
{
    private bool $hasRead = false;

    private ?string $readSessionId = null;

    public function read($sessionId): string|false
    {
        $this->exists = false;
        $this->hasRead = true;
        $this->readSessionId = (string) $sessionId;

        return parent::read($sessionId);
    }

    public function write($sessionId, $data): bool
    {
        if (! $this->hasRead || $this->readSessionId !== (string) $sessionId) {
            return parent::write($sessionId, $data);
        }

        $payload = $this->getDefaultPayload($data);
        if ($this->exists) {
            $this->performUpdate($sessionId, $payload);
        } else {
            $this->performInsert($sessionId, $payload);
        }

        $this->hasRead = false;

        return $this->exists = true;
    }
}
