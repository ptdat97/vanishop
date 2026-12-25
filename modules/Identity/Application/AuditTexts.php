<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Contracts\Translation\Translator;

/**
 * Chữ của nhật ký thao tác. Module và plugin tự khai trong nhóm dịch `<namespace>::audit`: `actions` (mã hành động => tên),
 * `subjects` (loại đối tượng => tên), `fields` (khoá trong `changes` => tên). Identity gom theo namespace dịch nên không biết
 * module hay plugin nào; mã chưa có chữ (plugin đã tắt) hiện nguyên mã.
 */
final class AuditTexts
{
    /** @var array{actions: array<string, string>, subjects: array<string, string>, fields: array<string, string>}|null */
    private ?array $texts = null;

    public function __construct(private readonly Translator $translator) {}

    /**
     * @return array<string, string> mã => tên, xếp theo tên
     */
    public function actions(): array
    {
        return $this->texts()['actions'];
    }

    /**
     * @return array<string, string> mã => tên, xếp theo tên
     */
    public function subjects(): array
    {
        return $this->texts()['subjects'];
    }

    public function field(string $key): string
    {
        return $this->texts()['fields'][$key] ?? $key;
    }

    /**
     * @return array{actions: array<string, string>, subjects: array<string, string>, fields: array<string, string>}
     */
    private function texts(): array
    {
        if ($this->texts !== null) {
            return $this->texts;
        }
        $texts = ['actions' => [], 'subjects' => [], 'fields' => []];
        foreach (array_keys($this->translator->getLoader()->namespaces()) as $namespace) {
            $group = $this->translator->get("{$namespace}::audit");
            foreach (is_array($group) ? array_intersect_key($group, $texts) : [] as $kind => $lines) {
                $texts[$kind] += $lines;
            }
        }
        $collator = new \Collator($this->translator->getLocale());
        $collator->asort($texts['actions']);
        $collator->asort($texts['subjects']);

        return $this->texts = $texts;
    }
}
