<?php

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Shared\Contracts\InTransactionEvent;

require_once __DIR__.'/../plugins.php';

/*
| Ranh giới transaction (stabilization C3):
| 1. Domain event chỉ phát khi transaction đã commit — listener (hoàn tiền, nhả hàng, tích hợp…) không thấy dữ liệu sẽ bị
|    rollback. Ngoại lệ có chủ đích: event InTransactionEvent (ADR-055) là một phần của thao tác, listener lỗi thì rollback.
| 2. Lời gọi ra dịch vụ ngoài của Core đi sau ExternalCalls::guard() — guard ném lỗi khi lời gọi nằm trong transaction
|    chưa commit (dev/test), nên cả bộ test kiểm quy tắc này trên luồng thật.
| 3. Giao dịch khoá dòng ở module giữ hàng/tiền chạy lại khi deadlock (docs/02-architecture/consistency.md §4). Closure phải
|    nạp lại model bên trong: model nạp từ ngoài vẫn giữ thay đổi của lần đã rollback.
| 4. Listener không mở transaction (§1): phần ghi ở service. Controller: ModuleBoundaryTest R9.
*/

/** Event được phép phát ngay (kèm lý do). */
const EVENTS_DISPATCHED_IMMEDIATELY = [
    'Modules\\Catalog\\Events\\ProductViewed' => 'phát ngoài transaction (beacon lượt xem), không có dữ liệu để rollback',
    'Modules\\Catalog\\Events\\ProductsSearched' => 'phát ngoài transaction (beacon từ khoá), không có dữ liệu để rollback',
];

/** Lời gọi ra ngoài được phép nằm trong transaction (kèm lý do, có backlog). */
const EXTERNAL_CALLS_IN_TRANSACTION = [];

it('mọi domain event của Core phát sau khi transaction commit', function () {
    $immediate = [];
    foreach (glob(base_path('modules/*/Events/*.php')) as $file) {
        $class = 'Modules\\'.basename(dirname($file, 2)).'\\Events\\'.basename($file, '.php');
        if (class_exists($class) && ! is_subclass_of($class, ShouldDispatchAfterCommit::class) && ! is_subclass_of($class, InTransactionEvent::class) && ! array_key_exists($class, EVENTS_DISPATCHED_IMMEDIATELY)) {
            $immediate[] = $class;
        }
    }

    expect($immediate)->toBe([], 'Implement ShouldDispatchAfterCommit (hoặc InTransactionEvent nếu là một phần của thao tác), hoặc ghi lý do vào EVENTS_DISPATCHED_IMMEDIATELY');
});

it('lời gọi cổng thanh toán, hãng vận chuyển, kênh OTP trong Core đi sau ExternalCalls::guard()', function () {
    $unguarded = [];
    $found = 0;
    foreach (glob(base_path('modules/*/Application/{,*/}*.php'), GLOB_BRACE) as $file) {
        $lines = file($file);
        foreach ($lines as $index => $line) {
            if (preg_match('/\$(gateway|carrier|sender)\??->(initiate|capture|void|refund|cancel|send|createShipment)\(/', $line, $match) !== 1) {
                continue;
            }
            $found++;
            $relative = str_replace(base_path().'/', '', $file);
            $context = implode('', array_slice($lines, max(0, $index - 3), 4));
            if (! str_contains($context, 'ExternalCalls::guard(') && ! array_key_exists("{$relative}:{$match[2]}", EXTERNAL_CALLS_IN_TRANSACTION)) {
                $unguarded[] = "{$relative}:".($index + 1)." {$match[1]}->{$match[2]}";
            }
        }
    }

    expect($found)->toBeGreaterThanOrEqual(7, 'Không thấy lời gọi ra ngoài nào — mẫu tìm kiếm đã lỗi thời?')
        ->and($unguarded)->toBe([], 'Gọi ExternalCalls::guard() ngay trước lời gọi ra ngoài');
});

/** Module giữ hàng/tiền: deadlock ở đây là đơn, tồn hoặc thanh toán không được ghi. */
const DEADLOCK_RETRY_MODULES = ['Inventory', 'Ordering', 'Payment', 'Fulfillment', 'Returns'];

it('giao dịch có khoá dòng ở module giữ hàng/tiền khai attempts để chạy lại khi deadlock', function () {
    $missing = [];
    $found = 0;
    foreach (DEADLOCK_RETRY_MODULES as $module) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path("modules/{$module}"), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || str_contains((string) $file, '/Tests/') || str_contains((string) $file, '/migrations/')) {
                continue;
            }
            $tokens = PhpToken::tokenize((string) file_get_contents((string) $file));
            foreach ($tokens as $index => $token) {
                if ($token->text !== 'transaction' || $tokens[$index - 1]->text !== '::' || $tokens[$index - 2]->text !== 'DB') {
                    continue;
                }
                // Gom lời gọi tới dấu ngoặc đóng tương ứng.
                $call = '';
                $depth = 0;
                for ($cursor = $index + 1; isset($tokens[$cursor]); $cursor++) {
                    $call .= $tokens[$cursor]->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $tokens[$cursor]->text;
                    $depth += match ($tokens[$cursor]->text) {
                        '(' => 1, ')' => -1, default => 0,
                    };
                    if ($depth === 0) {
                        break;
                    }
                }
                if (preg_match('/lockForUpdate\(|->lock\w*\(/', $call) !== 1) {
                    continue;
                }
                $found++;
                if (preg_match('/,\s*attempts:\s*\d+\s*\)$/', $call) !== 1) {
                    $missing[] = str_replace(base_path().'/', '', (string) $file).":{$token->line}";
                }
            }
        }
    }

    expect($found)->toBeGreaterThanOrEqual(36, 'Không thấy giao dịch có khoá dòng — mẫu tìm kiếm đã lỗi thời?')
        ->and($missing)->toBe([], 'Thêm `attempts: 3` và nạp lại model trong closure');
});

it('listener không mở transaction, gọi service làm việc đó', function () {
    $files = [...(glob(base_path('modules/*/Application/Listeners/*.php')) ?: []), ...pluginGlob('Application/Listeners/*.php'), ...pluginGlob('Application/*Listener*.php')];
    $offenders = array_filter($files, fn (string $file): bool => str_contains((string) file_get_contents($file), 'DB::transaction('));

    expect($files)->not->toBeEmpty()->and(array_values($offenders))->toBe([]);
});
