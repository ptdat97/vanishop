<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Identity\Contracts\StaffNames;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Support\StoreClock;

/**
 * Màn Nhật ký thao tác (L155): đọc `audit_logs` (phần chưa lưu trữ) kèm tên người làm, tên hành động, mã và link đối tượng.
 */
final class AuditTrail
{
    public function __construct(
        private readonly AdminQueries $queries,
        private readonly AuditSubjectRegistry $subjects,
        private readonly AuditTexts $texts,
        private readonly AuditChanges $changes,
        private readonly StaffNames $staff,
    ) {}

    /**
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function page(AuditFilter $filter, int $perPage): LengthAwarePaginator
    {
        $subjectIds = $filter->subject === '' ? [] : $this->subjects->find($filter->subject, $filter->subjectType ?: null);

        return $this->queries->auditLogs($filter, $subjectIds, $perPage);
    }

    /**
     * @param  list<AuditLog>  $logs
     * @return list<array<string, mixed>>
     */
    public function rows(array $logs): array
    {
        $staffIds = $subjectIds = [];
        foreach ($logs as $log) {
            if ($log->actor_type === ActorType::Staff->value && $log->actor_id !== null) {
                $staffIds[] = (int) $log->actor_id;
            }
            if ($log->subject_type !== null && $log->subject_id !== null) {
                $subjectIds[$log->subject_type][] = (string) $log->subject_id;
            }
        }
        $names = $this->staff->names($staffIds);
        $known = $this->subjects->describe($subjectIds);
        $actions = $this->texts->actions();

        return array_map(fn (AuditLog $log): array => [
            'id' => $log->id,
            'at' => StoreClock::format($log->created_at, 'datetime_seconds'),
            'actor' => $this->actor($log, $names),
            'action' => $actions[$log->action] ?? $log->action,
            'action_code' => $log->action,
            'subject' => $this->subject($log, $known),
            'changes' => $this->changes->rows($log->getAttribute('changes')),
            'ip' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'correlation_id' => $log->correlation_id,
        ], $logs);
    }

    /**
     * @param  array<int, string>  $names
     */
    private function actor(AuditLog $log, array $names): string
    {
        $label = __("identity::audit.actors.{$log->actor_type}");

        return match (true) {
            in_array($log->action, RecordStaffLogin::FAILURES, true) => __('identity::audit.actors.signed_out'),
            $log->actor_id === null => $label,
            $log->actor_type === ActorType::Staff->value && isset($names[(int) $log->actor_id]) => $names[(int) $log->actor_id],
            default => "{$label} #{$log->actor_id}",
        };
    }

    /**
     * @param  array<string, array<string, array{code: string, url: string|null}>>  $known
     * @return array{type: string, code: string|null, url: string|null}|null
     */
    private function subject(AuditLog $log, array $known): ?array
    {
        if ($log->subject_type === null) {
            return null;
        }
        $id = $log->subject_id === null ? null : (string) $log->subject_id;

        return [
            'type' => $this->texts->subjects()[$log->subject_type] ?? $log->subject_type,
            ...($known[$log->subject_type][$id ?? ''] ?? ['code' => $id !== null && ctype_digit($id) ? "#{$id}" : $id, 'url' => null]),
        ];
    }
}
