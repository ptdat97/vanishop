<?php

declare(strict_types=1);

namespace Plugin\Cms\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Bản chụp các trang khách phải đồng ý. Chỉ insert: nội dung khách đã đồng ý phải mở lại được nguyên văn.
 *
 * @property int $id
 * @property int $number
 * @property array<string, list<array{label: string, url: string, html: string}>> $documents theo ngôn ngữ, cùng thứ tự trang ở mọi ngôn ngữ
 * @property string $content_hash
 * @property string|null $note
 * @property CarbonImmutable $published_at
 */
final class PolicyVersion extends Model
{
    public $timestamps = false;

    protected $table = 'plg_cms_policy_versions';

    protected $fillable = ['number', 'documents', 'content_hash', 'note', 'published_at'];

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Phiên bản chính sách đã công bố không sửa được.'));
        self::deleting(fn (): never => throw new LogicException('Phiên bản chính sách đã công bố không xoá được.'));
    }

    protected function casts(): array
    {
        return ['number' => 'integer', 'documents' => 'array', 'published_at' => 'immutable_datetime'];
    }
}
