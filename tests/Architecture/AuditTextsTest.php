<?php

use Modules\Returns\Domain\ReturnStatus;

require_once __DIR__.'/translations.php';

/*
| Màn Nhật ký thao tác (L155): mọi mã hành động và loại đối tượng ghi bằng `AuditLogger::record()` có tên trong nhóm dịch
| `<namespace>::audit` của module/plugin ghi nó, và không có tên thừa. Đủ vi/en: luật 3 của TranslationKeysTest.
*/

/** Mã ghép lúc chạy — không đọc được từ lời gọi. */
function auditDynamicActions(): array
{
    return [
        ...array_map(fn (ReturnStatus $status): string => "return.{$status->value}", array_filter(ReturnStatus::cases(), fn (ReturnStatus $status): bool => $status !== ReturnStatus::Requested)),
        'order.lines_added', 'order.line_replaced', 'order.shipping_fee_changed',
        'promotion.campaign_activated', 'promotion.campaign_stopped',
        'integration.outbox.replayed', 'integration.inbox.replayed',
    ];
}

/**
 * Hai tham số đầu của mọi lời gọi `->record(` trên AuditLogger.
 *
 * @return list<array{file: string, action: string, subject: string}>
 */
function auditCalls(): array
{
    $calls = [];
    foreach (translationSourceFiles() as $file) {
        if (! str_ends_with($file, '.php')) {
            continue;
        }
        $source = (string) file_get_contents(translationRoot().'/'.$file);
        preg_match_all('/(?:audit\w*(?:\(\))?|AuditLogger::class\))\s*->record\(/', $source, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$call, $offset]) {
            $arguments = [''];
            $depth = 0;
            foreach (array_slice(token_get_all('<?php '.substr($source, $offset + strlen($call), 1500)), 1) as $token) {
                $text = is_array($token) ? $token[1] : $token;
                $depth += in_array($text, ['(', '[', '{', '{$'], true) ? 1 : (in_array($text, [')', ']', '}'], true) ? -1 : 0);
                if ($depth < 0) {
                    break;
                }
                if ($text === ',' && $depth === 0) {
                    $arguments[] = '';
                } else {
                    $arguments[array_key_last($arguments)] .= $text;
                }
            }
            $calls[] = ['file' => $file, 'action' => trim($arguments[0]), 'subject' => trim($arguments[1] ?? '')];
        }
    }

    return $calls;
}

/**
 * @return array<string, string> mã => namespace khai
 */
function auditTexts(string $kind): array
{
    $texts = [];
    foreach (translationNamespaces() as $namespace => $dirs) {
        foreach ($dirs as $dir) {
            foreach (array_keys(translationGroup($dir, 'vi', 'audit')[$kind] ?? []) as $code) {
                expect($texts)->not->toHaveKey($code, "{$kind} {$code} khai ở cả {$namespace} và ".($texts[$code] ?? ''));
                $texts[$code] = $namespace;
            }
        }
    }

    return $texts;
}

/** Mã viết sẵn trong một tham số (kể cả hai nhánh của `? :`). */
function auditLiterals(string $argument): array
{
    preg_match_all("/'([a-z0-9_.]+)'/", $argument, $matches);

    return $matches[1];
}

it('mọi hành động và loại đối tượng ghi nhật ký có tên hiển thị', function () {
    $calls = auditCalls();
    expect(count($calls))->toBeGreaterThan(150);
    $actions = auditTexts('actions');
    $subjects = auditTexts('subjects');
    $missing = array_map(fn (string $action): string => "hành động {$action}", array_diff(auditDynamicActions(), array_keys($actions)));
    foreach ($calls as $call) {
        foreach (array_diff(auditLiterals($call['action']), array_keys($actions)) as $code) {
            $missing[] = "{$call['file']}: hành động {$code}";
        }
        foreach (array_diff(auditLiterals($call['subject']), array_keys($subjects)) as $code) {
            $missing[] = "{$call['file']}: đối tượng {$code}";
        }
    }

    expect(array_values(array_unique($missing)))->toBe([], 'Thêm tên vào resources/lang/{vi,en}/audit.php của module hoặc plugin ghi nhật ký');
});

it('không có chữ thừa trong nhóm audit', function () {
    $sources = implode("\n", array_map(fn (string $file): string => str_ends_with($file, '.php') ? (string) file_get_contents(translationRoot().'/'.$file) : '', translationSourceFiles()));
    $dynamic = [...auditDynamicActions(), 'integration_outbox', 'integration_inbox'];
    $unused = [];
    foreach (['actions', 'subjects', 'fields'] as $kind) {
        foreach (array_keys(auditTexts($kind)) as $code) {
            // `compact('created', …)` và khoá mảng đều là literal trong nháy đơn.
            if (! in_array($code, $dynamic, true) && ! str_contains($sources, "'{$code}'")) {
                $unused[] = "{$kind} {$code}";
            }
        }
    }

    expect($unused)->toBe([], 'Xoá chữ ở cả vi và en');
});
