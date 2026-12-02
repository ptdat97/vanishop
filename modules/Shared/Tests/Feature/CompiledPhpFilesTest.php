<?php

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\Facades\File;
use Modules\Shared\Support\CompiledPhpFiles;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/*
| Lệnh CLI ghi lại file cache PHP (plugin, route) không loại được opcache của PHP-FPM: để lại dấu cho request web kế tiếp
| tự loại bản biên dịch cũ (CompiledPhpFiles::refresh, chỉ chạy trong PHP-FPM — kiểm bằng stack production).
*/

beforeEach(function () {
    $this->directory = (string) config('vanishop.opcache_stamp_path');
    File::deleteDirectory($this->directory);
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

function opcacheStamp(string $directory): array
{
    return json_decode((string) file_get_contents("{$directory}/opcache-stamp.json"), true);
}

it('mỗi lần ghi để lại dấu mới gồm mọi file đã đổi và đúng một file thăm dò mang mã dấu', function () {
    CompiledPhpFiles::changed('/srv/release/bootstrap/cache/vanishop-plugins.php');
    $first = opcacheStamp($this->directory)['id'];
    CompiledPhpFiles::changed('/srv/release/bootstrap/cache/routes-v7.php');
    $stamp = opcacheStamp($this->directory);

    expect($stamp['id'])->not->toBe($first)->toMatch('/^[0-9a-z]{26}$/')
        ->and($stamp['paths'])->toBe(['/srv/release/bootstrap/cache/vanishop-plugins.php', '/srv/release/bootstrap/cache/routes-v7.php'])
        ->and(array_map('basename', glob("{$this->directory}/opcache-probe-*.php")))->toBe(["opcache-probe-{$stamp['id']}.php"]);
});

it('route:cache chạy tay từ CLI để lại dấu cho route cache; lệnh lỗi thì không', function () {
    event(new CommandFinished('route:cache', new ArrayInput([]), new NullOutput, 1));
    expect(is_file("{$this->directory}/opcache-stamp.json"))->toBeFalse();

    event(new CommandFinished('route:cache', new ArrayInput([]), new NullOutput, 0));
    expect(opcacheStamp($this->directory)['paths'])->toBe([app()->getCachedRoutesPath()]);
});
