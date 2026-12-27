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

/*
| scripts/ci/deploy-gate.sh: cặp Core + vanishop-plugins (ADR-063). Chạy script thật trong repo tạm, `curl` giả trả lời thay GitHub.
*/

const GATE_CORE = 'repos/ptdat97/vanishop/actions';
const GATE_PLUGIN = 'repos/ptdat97/vanishop-plugins/actions';
const GATE_CORE_REF = 'repos/ptdat97/vanishop-plugins/contents/CORE_REF';

function gateShell(array $command, string $directory): string
{
    return trim((new Process($command, $directory, ['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_AUTHOR_NAME' => 't', 'GIT_AUTHOR_EMAIL' => 't@t', 'GIT_COMMITTER_NAME' => 't', 'GIT_COMMITTER_EMAIL' => 't@t']))->mustRun()->getOutput());
}

function gateCommit(string $directory): string
{
    gateShell(['git', 'init', '-q'], $directory);
    gateShell(['git', 'add', '-A'], $directory);
    gateShell(['git', 'commit', '-q', '-m', 'x'], $directory);

    return gateShell(['git', 'rev-parse', 'HEAD'], $directory);
}

/** @return array{root: string, core: string, plugin: string} release tạm gồm Core và (tuỳ chọn) repo plugin */
function gateRelease(bool $plugins = true): array
{
    $root = sys_get_temp_dir().'/vani-gate-'.bin2hex(random_bytes(6));
    mkdir("{$root}/scripts/ci", 0755, true);
    foreach (['deploy-gate.sh', 'deploy-gate.php'] as $script) {
        copy(dirname(__DIR__, 2)."/scripts/ci/{$script}", "{$root}/scripts/ci/{$script}");
    }
    chmod("{$root}/scripts/ci/deploy-gate.sh", 0755);
    file_put_contents("{$root}/.gitignore", "/custom/plugin\n/fake\n");
    mkdir("{$root}/storage/logs", 0755, true);
    file_put_contents("{$root}/storage/logs/.gitignore", "*\n!.gitignore\n");
    $core = gateCommit($root);
    $plugin = '';
    if ($plugins) {
        mkdir("{$root}/custom/plugin", 0755, true);
        file_put_contents("{$root}/custom/plugin/CORE_REF", "{$core}\n");
        $plugin = gateCommit("{$root}/custom/plugin");
    }

    return ['root' => $root, 'core' => $core, 'plugin' => $plugin];
}

/**
 * @param  array<string, string>  $github  đoạn URL => nội dung GitHub trả về; URL không khớp thì curl báo lỗi
 * @param  list<string>  $arguments
 */
function gateScript(string $root, array $github, array $arguments = []): Process
{
    @mkdir("{$root}/fake");
    $cases = '';
    foreach (array_values($github) as $index => $body) {
        file_put_contents("{$root}/fake/{$index}", $body);
        $cases .= '*'.escapeshellarg(array_keys($github)[$index])."*) cat '{$root}/fake/{$index}';; ";
    }
    file_put_contents("{$root}/fake/curl", "#!/usr/bin/env bash\ncase \"\${@: -1}\" in {$cases}*) exit 22;; esac\n");
    chmod("{$root}/fake/curl", 0755);
    $process = new Process(["{$root}/scripts/ci/deploy-gate.sh", ...$arguments], $root, ['PATH' => "{$root}/fake:".dirname(PHP_BINARY).':'.getenv('PATH')]);
    $process->run();

    return $process;
}

function gateGreen(string $sha, string $conclusion = 'success'): string
{
    return (string) json_encode(['workflow_runs' => [gateRun(['head_sha' => $sha, 'conclusion' => $conclusion])]]);
}

afterEach(function () {
    if (isset($this->gateRoot)) {
        (new Process(['rm', '-rf', $this->gateRoot]))->run();
    }
});

it('cặp Core + plugin: CI xanh cả hai và CORE_REF khớp → được deploy, kể cả khi truyền SHA', function () {
    ['root' => $root, 'core' => $core, 'plugin' => $plugin] = gateRelease();
    $this->gateRoot = $root;
    $github = [GATE_CORE => gateGreen($core), GATE_PLUGIN => gateGreen($plugin), GATE_CORE_REF => "{$core}\n"];

    foreach ([[], [$core, $plugin]] as $arguments) {
        $gate = gateScript($root, $github, $arguments);
        expect($gate->getExitCode())->toBe(0, $gate->getErrorOutput())->and($gate->getOutput())->toContain("Được deploy: Core {$core} + plugin {$plugin}");
    }
});

it('storage đã thay bằng link tới shared/ (§4.6) không phải thay đổi mã nguồn', function () {
    ['root' => $root, 'core' => $core, 'plugin' => $plugin] = gateRelease();
    $this->gateRoot = $root;
    gateShell(['rm', '-rf', 'storage'], $root);
    symlink(sys_get_temp_dir(), "{$root}/storage");

    $gate = gateScript($root, [GATE_CORE => gateGreen($core), GATE_PLUGIN => gateGreen($plugin), GATE_CORE_REF => $core]);

    expect($gate->getExitCode())->toBe(0, $gate->getErrorOutput());
});

it('từ chối cặp Core + plugin', function (Closure $case, string $reason) {
    $release = gateRelease();
    $this->gateRoot = $release['root'];
    ['root' => $root, 'core' => $core, 'plugin' => $plugin] = $release;
    $green = [GATE_CORE => gateGreen($core), GATE_PLUGIN => gateGreen($plugin), GATE_CORE_REF => $core];
    [$github, $arguments] = $case($release, $green) + [[], []];

    $gate = gateScript($root, $github, $arguments);

    expect($gate->getExitCode())->toBe(1)->and($gate->getErrorOutput())->toContain($reason)
        ->and($gate->getOutput())->not->toContain('Được deploy');
})->with([
    'CI plugin đỏ' => [fn (array $r, array $green) => [[...$green, GATE_PLUGIN => gateGreen($r['plugin'], 'failure')]], 'CI không đạt (failure)'],
    'CI Core đỏ' => [fn (array $r, array $green) => [[...$green, GATE_CORE => gateGreen($r['core'], 'failure')]], 'CI không đạt (failure)'],
    'plugin kiểm với Core khác' => [fn (array $r, array $green) => [[...$green, GATE_CORE_REF => str_repeat('b', 40)]], 'được kiểm với Core bbbb'],
    'không đọc được CORE_REF' => [fn (array $r, array $green) => [array_diff_key($green, [GATE_CORE_REF => 1])], 'không đọc được CORE_REF'],
    'Core sửa chưa commit' => [function (array $r, array $green) {
        file_put_contents("{$r['root']}/.gitignore", "/khac\n", FILE_APPEND);

        return [$green];
    }, 'Core có thay đổi chưa commit'],
    'plugin sửa chưa commit' => [function (array $r, array $green) {
        file_put_contents("{$r['root']}/custom/plugin/moi.php", '<?php');

        return [$green];
    }, 'custom/plugin có thay đổi chưa commit'],
    'custom/plugin không phải repo riêng' => [function (array $r, array $green) {
        rename("{$r['root']}/custom/plugin/.git", "{$r['root']}/fake-git");

        return [$green];
    }, 'thiếu repo vanishop-plugins'],
    'quên SHA của plugin' => [fn (array $r, array $green) => [$green, [$r['core']]], 'thiếu SHA của vanishop-plugins'],
    '--core-only khi vẫn có plugin' => [fn (array $r, array $green) => [$green, ['--core-only']], '--core-only nhưng có custom/plugin'],
]);

it('Core một mình: phải nói rõ bằng --core-only', function () {
    ['root' => $root, 'core' => $core] = gateRelease(plugins: false);
    $this->gateRoot = $root;

    $implicit = gateScript($root, [GATE_CORE => gateGreen($core)]);
    expect($implicit->getExitCode())->toBe(1)->and($implicit->getErrorOutput())->toContain('thiếu repo vanishop-plugins');

    $explicit = gateScript($root, [GATE_CORE => gateGreen($core)], ['--core-only']);
    expect($explicit->getExitCode())->toBe(0, $explicit->getErrorOutput())->and($explicit->getOutput())->toContain("Được deploy: Core {$core}")->not->toContain('+ plugin');
});
