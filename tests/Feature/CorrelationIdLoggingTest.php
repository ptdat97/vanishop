<?php

use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;

function correlationLogChannel(): Logger
{
    config(['logging.channels.correlation-test' => [
        ...config('logging.channels.stderr'),
        'handler' => TestHandler::class,
        'handler_with' => [],
    ]]);

    return Log::channel('correlation-test');
}

function recordedCorrelationLog(Logger $logger): LogRecord
{
    return $logger->getLogger()->getHandlers()[0]->getRecords()[0];
}

/**
 * Correlation id phải xuất hiện trong log, không chỉ nằm trong bộ nhớ Context —
 * nếu không thì không truy vết được một flow end-to-end (go-live gate: observability).
 */
it('đưa correlation_id từ Context vào extra của dòng log', function () {
    Context::add('correlation_id', 'trace-test-123');

    $logger = correlationLogChannel();
    $logger->info('xin chao');

    expect(recordedCorrelationLog($logger)->extra)->toHaveKey('correlation_id', 'trace-test-123');
});

it('dùng correlation_id hiện tại khi một processor khác điền trước extra', function () {
    Context::add('correlation_id', 'tu-context');
    $logger = correlationLogChannel();
    $logger->pushProcessor(fn (LogRecord $record): LogRecord => $record->with(extra: ['correlation_id' => 'tu-extra']));

    $logger->info('xin chao');

    expect(recordedCorrelationLog($logger)->extra['correlation_id'])->toBe('tu-context');
});

it('bỏ qua khi Context chỉ có correlation_id ẩn', function () {
    Context::addHidden('correlation_id', 'trace-khong-ghi-log');
    $logger = correlationLogChannel();

    $logger->info('xin chao');

    expect(recordedCorrelationLog($logger)->extra)->not->toHaveKey('correlation_id');
});

it('giữ nguyên phần còn lại của record', function () {
    Context::add('correlation_id', 'trace-keep');
    $logger = correlationLogChannel();
    $logger->pushProcessor(fn (LogRecord $record): LogRecord => $record->with(extra: ['khac' => 1]));

    $logger->warning('giữ message', ['foo' => 'bar']);

    $record = recordedCorrelationLog($logger);
    expect($record->message)->toBe('giữ message')
        ->and($record->context)->toBe(['foo' => 'bar'])
        ->and($record->extra['khac'])->toBe(1);
});

it('chạy được trong pipeline Monolog thật', function () {
    Context::add('correlation_id', 'trace-pipeline-789');
    $channel = correlationLogChannel();

    Log::stack(['correlation-test'])->error('qua pipeline');

    expect(recordedCorrelationLog($channel)->extra)->toHaveKey('correlation_id', 'trace-pipeline-789');
});

it('channel single/daily cấu hình trong config/logging.php ghi được log kèm correlation_id', function (string $channel) {
    $path = storage_path('framework/testing/log-'.uniqid().'.log');
    config(["logging.channels.{$channel}.path" => $path]);
    Context::add('correlation_id', 'trace-channel-456');

    Log::channel($channel)->warning('ghi thật');

    $files = glob(dirname($path).'/'.pathinfo($path, PATHINFO_FILENAME).'*.log') ?: [];
    expect($files)->not->toBeEmpty()
        ->and(file_get_contents($files[0]))->toContain('ghi thật')->toContain('trace-channel-456');
    array_map('unlink', $files);
})->with(['single', 'daily']);

it('kênh json (production): mỗi dòng là JSON có correlation_id', function () {
    $path = storage_path('framework/testing/test-json-'.uniqid().'.log');
    config(['logging.channels.json.path' => $path]);
    Context::add('correlation_id', 'trace-json-1');

    Log::stack(['json'])->warning('Đặt hàng lỗi', ['order' => 'VN1']);

    $files = glob(dirname($path).'/'.pathinfo($path, PATHINFO_FILENAME).'*.log') ?: [];
    expect($files)->toHaveCount(1);
    $line = json_decode(trim((string) file_get_contents($files[0])), true, flags: JSON_THROW_ON_ERROR);
    unlink($files[0]);
    expect($line['message'])->toBe('Đặt hàng lỗi')
        ->and($line['context']['order'])->toBe('VN1')
        ->and($line['extra']['correlation_id'])->toBe('trace-json-1');
});
