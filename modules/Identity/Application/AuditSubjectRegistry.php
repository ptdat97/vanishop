<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Contracts\AuditSubjects;
use Modules\Identity\Contracts\Data\AuditSubject;

final class AuditSubjectRegistry implements AuditSubjects
{
    /** @var array<string, AuditSubject> */
    private array $subjects = [];

    public function define(AuditSubject $subject): void
    {
        $this->subjects[$subject->type] = $subject;
    }

    /**
     * Mã và link của các bản ghi còn tồn tại (bản ghi đã xoá, loại không khai báo thì vắng). Mỗi loại một truy vấn.
     *
     * @param  array<string, list<string>>  $ids  loại => subject_id
     * @return array<string, array<string, array{code: string, url: string|null}>> loại => id => mã, link
     */
    public function describe(array $ids): array
    {
        $found = [];
        foreach (array_intersect_key($this->subjects, $ids) as $type => $subject) {
            $linked = Gate::allows($subject->permission) && Route::has($subject->route);
            foreach (($subject->records)()->whereKey(array_values(array_unique($ids[$type])))->get() as $record) {
                /** @var Model $record */
                $key = (string) $record->getKey();
                $found[$type][$key] = [
                    'code' => $subject->code === null ? "#{$key}" : (string) $record->getAttribute($subject->code),
                    'url' => $linked ? route($subject->route, [$subject->routeKey === null ? $key : $record->getAttribute($subject->routeKey)]) : null,
                ];
            }
        }

        return $found;
    }

    /**
     * Id của các bản ghi có đúng mã này, theo loại — tìm nhật ký bằng số đơn, mã sản phẩm…
     *
     * @return array<string, list<string>> loại => id
     */
    public function find(string $code, ?string $type = null): array
    {
        $found = [];
        foreach ($this->subjects as $subject) {
            if ($subject->code === null || ($type !== null && $subject->type !== $type)) {
                continue;
            }
            $query = ($subject->records)();
            $ids = $query->where($subject->code, $code)->limit(100)->pluck($query->getModel()->getKeyName())->all();
            if ($ids !== []) {
                $found[$subject->type] = array_map(strval(...), array_values($ids));
            }
        }

        return $found;
    }
}
