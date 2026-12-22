<?php

use Illuminate\Support\Env;
use Spatie\Backup\Tasks\Backup\DbDumperFactory;

/** Đọc lại file config với biến môi trường cho trước, rồi trả môi trường như cũ. */
function configWithEnv(string $file, array $variables): array
{
    $repository = Env::getRepository();
    foreach ($variables as $name => $value) {
        $repository->set($name, $value);
    }
    try {
        return require config_path("{$file}.php");
    } finally {
        array_map($repository->clear(...), array_keys($variables));
    }
}

it('kho backup dùng endpoint riêng khi khác nhà cung cấp với kho ảnh, không đặt thì dùng AWS_*', function () {
    $shared = ['AWS_ENDPOINT' => 'https://media.example.vn', 'AWS_DEFAULT_REGION' => 'hn'];
    $own = ['VANI_BACKUP_S3_ENDPOINT' => 'https://backup.example.vn', 'VANI_BACKUP_S3_REGION' => 'hcm'];

    expect(configWithEnv('filesystems', $shared)['disks']['s3_backup'])->toMatchArray(['endpoint' => 'https://media.example.vn', 'region' => 'hn'])
        ->and(configWithEnv('filesystems', $shared + $own)['disks']['s3_backup'])->toMatchArray(['endpoint' => 'https://backup.example.vn', 'region' => 'hcm'])
        ->and(configWithEnv('filesystems', $shared + $own)['disks']['s3']['endpoint'])->toBe('https://media.example.vn');
});

it('MySQL bật GTID: DB_DUMP_GTID_PURGED=OFF tới được lệnh mysqldump, mặc định không thêm tham số', function () {
    $command = function (array $variables): string {
        config(['database.connections.gtid' => [...configWithEnv('database', $variables)['connections']['mysql'], 'database' => 'shop', 'username' => 'shop']]);

        return DbDumperFactory::createFromConnection('gtid')->getDumpCommand('dump.sql', 'credentials');
    };

    expect($command(['DB_DUMP_GTID_PURGED' => 'OFF']))->toContain('--set-gtid-purged=OFF')
        ->and($command([]))->not->toContain('gtid');
});
