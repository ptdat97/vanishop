<?php

use Symfony\Component\Process\Process;

/*
| scripts/ci/deploy-gate.php: chỉ cho deploy commit có CI xanh do push lên main. Mọi trường hợp không chắc chắn → từ chối.
*/

const GATE_SHA = '3c06d305aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

/** @param array<string, mixed> $override */
function gateRun(array $override = []): array
{
    return [...['id' => 1, 'head_sha' => GATE_SHA, 'event' => 'push', 'head_branch' => 'main', 'status' => 'completed', 'conclusion' => 'success', 'html_url' => 'https://ci.example/1'], ...$override];
}

function deployGate(string $response, string $sha = GATE_SHA): Process
{
    $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/scripts/ci/deploy-gate.php', $sha]);
    $process->setInput($response)->run();

    return $process;
}

it('commit có CI xanh trên main → được deploy', function () {
    $gate = deployGate(json_encode(['workflow_runs' => [gateRun()]]));

    expect($gate->getExitCode())->toBe(0)->and($gate->getOutput())->toContain('CI đạt');
});

it('từ chối deploy', function (string $response, string $reason, string $sha = GATE_SHA) {
    $gate = deployGate($response, $sha);

    expect($gate->getExitCode())->toBe(1)->and($gate->getErrorOutput())->toContain($reason);
})->with([
    'CI đỏ' => [fn () => json_encode(['workflow_runs' => [gateRun(['conclusion' => 'failure'])]]), 'CI không đạt (failure)'],
    'CI bị huỷ' => [fn () => json_encode(['workflow_runs' => [gateRun(['conclusion' => 'cancelled'])]]), 'CI không đạt (cancelled)'],
    'CI đang chạy' => [fn () => json_encode(['workflow_runs' => [gateRun(['status' => 'in_progress', 'conclusion' => null])]]), 'chưa chạy xong'],
    'chưa có lượt CI' => [fn () => json_encode(['workflow_runs' => []]), 'chưa có lượt CI'],
    'lượt xanh của pull request' => [fn () => json_encode(['workflow_runs' => [gateRun(['event' => 'pull_request'])]]), 'chưa có lượt CI'],
    'lượt xanh của nhánh khác' => [fn () => json_encode(['workflow_runs' => [gateRun(['head_branch' => 'thu-nghiem'])]]), 'chưa có lượt CI'],
    'lượt xanh của commit khác' => [fn () => json_encode(['workflow_runs' => [gateRun(['head_sha' => str_repeat('b', 40)])]]), 'chưa có lượt CI'],
    'lượt mới nhất đỏ, lượt cũ xanh' => [fn () => json_encode(['workflow_runs' => [gateRun(), gateRun(['id' => 2, 'conclusion' => 'failure'])]]), 'CI không đạt (failure)'],
    'GitHub không trả lời' => ['', 'không đọc được kết quả CI'],
    'GitHub trả lỗi' => ['{"message":"API rate limit exceeded"}', 'không đọc được kết quả CI'],
    'SHA rút gọn' => [fn () => json_encode(['workflow_runs' => [gateRun()]]), '40 ký tự', '3c06d305'],
]);
