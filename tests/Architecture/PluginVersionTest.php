<?php

require_once __DIR__.'/../plugins.php';
require_once __DIR__.'/plugin-api.php';

/*
| Đổi code plugin phải tăng `version` trong vanishop.json (rà soát kiến trúc 2026-11-20 — 17 plugin từng quên tăng mà không
| ai phát hiện). Mỗi plugin giữ version + dấu vân tay code (mọi file trừ Tests/ và *.md) của lần phát hành trước trong
| Tests/version.snapshot; code đổi mà version giữ nguyên → đỏ. Cập nhật sau khi tăng version: VANI_UPDATE_API_SNAPSHOT=1.
| Chỉ chạy khi vanishop.contract_stage = stable (ADR-055).
*/

function pluginFingerprint(string $directory): string
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        $relative = substr((string) $file->getPathname(), strlen($directory) + 1);
        if ($file->isFile() && ! str_starts_with($relative, 'Tests/') && ! str_ends_with($relative, '.md') && $relative !== 'vanishop.json') {
            $files[] = $relative;
        }
    }
    sort($files);
    $hash = hash_init('sha256');
    foreach ($files as $relative) {
        hash_update($hash, $relative."\0".str_replace("\r\n", "\n", (string) file_get_contents($directory.'/'.$relative))."\0");
    }

    return substr(hash_final($hash), 0, 16);
}

it('plugin đổi code thì phải tăng version (Tests/version.snapshot của plugin)', function () {
    if (contractStageIsDev()) {
        // ADR-055: giai đoạn dev không bắt tăng version plugin. Khi phát hành (contract_stage = stable), plugin đổi code so
        // với snapshot lần phát hành trước phải tăng version.
        $this->markTestSkipped('vanishop.contract_stage = dev');
    }
    $forgotten = [];
    $current = [];
    $recorded = [];
    foreach (pluginPaths() as $plugin => $directory) {
        $version = (string) json_decode((string) file_get_contents("{$directory}/vanishop.json"), true, flags: JSON_THROW_ON_ERROR)['version'];
        $snapshot = "{$directory}/Tests/version.snapshot";
        $current[$plugin] = $version.' '.pluginFingerprint($directory);
        $recorded[$plugin] = is_file($snapshot) ? trim((string) file_get_contents($snapshot)) : '';
        if ($recorded[$plugin] === '' || $recorded[$plugin] === $current[$plugin]) {
            continue;
        }
        [$recordedVersion, $recordedHash] = explode(' ', $recorded[$plugin]);
        if (! str_ends_with($current[$plugin], " {$recordedHash}") && version_compare($version, $recordedVersion, '<=')) {
            $forgotten[] = "{$plugin} (vẫn {$version})";
        }
    }
    // Kiểm trước khi ghi: chế độ cập nhật snapshot không được che việc quên tăng version.
    expect($forgotten)->toBe([], 'Plugin đổi code nhưng chưa tăng version trong vanishop.json: '.implode(', ', $forgotten));

    if (getenv('VANI_UPDATE_API_SNAPSHOT') === '1') {
        foreach (pluginPaths() as $plugin => $directory) {
            file_put_contents("{$directory}/Tests/version.snapshot", $current[$plugin]."\n");
        }
        $recorded = $current;
    }
    expect($current)->toBe($recorded, 'Plugin mới hoặc vừa tăng version — cập nhật snapshot: VANI_UPDATE_API_SNAPSHOT=1');
});
