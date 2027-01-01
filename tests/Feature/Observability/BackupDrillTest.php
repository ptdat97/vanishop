<?php

use App\Observability\AlertRules;
use App\Observability\BackupRestoreDrill;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Backup\Events\BackupManifestWasCreated;

/*
| Go-live gate: diễn tập khôi phục backup — nạp bản mới nhất vào DB tạm, đối chiếu, xoá DB tạm, ghi bằng chứng; cảnh báo
| khi quá hạn diễn tập. Cần MySQL thật (mysqldump/mysql) — bỏ qua trên SQLite.
*/

beforeEach(function () {
    Storage::fake('local');
    config(['backup.backup.destination.disks' => ['local'], 'backup.backup.password' => null]);
});

$drillDatabases = fn (): array => array_map(fn ($row): string => (string) array_values((array) $row)[0], DB::select("SHOW DATABASES LIKE '%\\_drill\\_%'"));

it('backup mới → diễn tập đạt, có số dòng đối chiếu, DB tạm bị xoá, kết quả được ghi', function () use ($drillDatabases) {
    $this->artisan('vani:backup:drill', ['--fresh' => true])->expectsOutputToContain('Diễn tập khôi phục đạt.')->assertSuccessful();

    $drill = DB::table('backup_drills')->sole();
    $details = json_decode($drill->details, true);
    expect($drill->status)->toBe('ok')
        ->and($drill->backup_path)->toEndWith('.zip')
        ->and($details['tables'])->toHaveKeys(['orders', 'payments', 'stock_levels'])
        ->and($details['migrations'])->toBeGreaterThan(0)
        ->and($details['dropped'])->toBeTrue()
        ->and($drillDatabases())->not->toContain($details['drill_database']);
})->skip(fn () => DB::getDriverName() !== 'mysql', 'Cần MySQL');

it('--with-files: backup đầy đủ → giải nén và đếm được phần file storage/app; bản chỉ DB → cảnh báo chưa diễn tập file', function () {
    $this->freezeSecond();
    $fixture = storage_path('app/backup-fixture-'.Str::uuid().'.txt');
    File::ensureDirectoryExists(dirname($fixture));
    File::put($fixture, 'Nội dung kiểm thử khôi phục file');

    try {
        $this->artisan('vani:backup:drill', ['--fresh' => true])->expectsOutputToContain('chưa được diễn tập')->assertSuccessful();
        $databaseOnlyDrill = DB::table('backup_drills')->sole();
        touch(Storage::disk('local')->path($databaseOnlyDrill->backup_path), time() + 300);

        $this->artisan('vani:backup:drill', ['--fresh' => true, '--with-files' => true])->expectsOutputToContain('Diễn tập khôi phục đạt.')->assertSuccessful();
        $drill = DB::table('backup_drills')->orderByDesc('id')->first();
        $details = json_decode((string) $drill->details, true);
        $previousDetails = json_decode((string) $databaseOnlyDrill->details, true);
        $files = $details['files'];
        expect($drill->backup_path)->not->toBe($databaseOnlyDrill->backup_path)
            ->and($details['drill_database'])->not->toBe($previousDetails['drill_database'])
            ->and($files['archived'])->toBeGreaterThan(0)
            ->and($files['restored'])->toBe($files['archived']);
    } finally {
        File::delete($fixture);
    }
})->skip(fn () => DB::getDriverName() !== 'mysql', 'Cần MySQL');

it('backup:run chạy xen giữa lúc diễn tập đang backup → cả hai đều xong, không để lại thư mục tạm', function () {
    $other = null;
    $default = config('backup.backup.temporary_directory');
    Event::listen(BackupManifestWasCreated::class, function () use (&$other, $default): void {
        if ($other === null) {
            $other = -1; // chỉ chen một lần, không lặp với chính lượt backup này
            config(['backup.backup.temporary_directory' => $default]); // ngoài thực tế là tiến trình khác, dùng cấu hình gốc
            $other = Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true, '--filename' => 'other.zip']);
        }
    });

    $this->artisan('vani:backup:drill', ['--fresh' => true])->expectsOutputToContain('Diễn tập khôi phục đạt.')->assertSuccessful();

    expect($other)->toBe(0)
        ->and(Storage::disk('local')->exists(config('backup.backup.name').'/other.zip'))->toBeTrue()
        ->and(File::glob(storage_path('framework/backup-drill-*')))->toBe([]);
})->skip(fn () => DB::getDriverName() !== 'mysql', 'Cần MySQL');

it('thư mục tạm của backup và diễn tập nằm ngoài vùng được backup', function () {
    foreach ([config('backup.backup.temporary_directory'), BackupRestoreDrill::temporaryDirectory()] as $directory) {
        foreach (config('backup.backup.source.files.include') as $included) {
            expect($directory)->not->toStartWith($included.'/');
        }
    }
});

it('backup hỏng hoặc không có backup → không đạt, mã thoát 1, vẫn ghi kết quả', function () {
    $this->artisan('vani:backup:drill')->expectsOutputToContain('Không có bản backup')->assertFailed();

    Storage::disk('local')->put('VaniShop/2026-10-08-01-00-00.zip', 'không phải zip');
    $this->artisan('vani:backup:drill')->expectsOutputToContain('zip hỏng')->assertFailed();

    expect(DB::table('backup_drills')->pluck('status')->all())->toBe(['failed', 'failed']);
})->skip(fn () => DB::getDriverName() !== 'mysql', 'Cần MySQL');

it('ghi lỗi mysql và xoá DB tạm khi quá trình nạp dump thất bại', function () use ($drillDatabases) {
    $archive = Storage::disk('local')->path(config('backup.backup.name').'/fixture.zip');
    File::ensureDirectoryExists(dirname($archive));
    $zip = new ZipArchive;
    expect($zip->open($archive, ZipArchive::CREATE))->toBeTrue();
    $zip->addFromString('db-dumps/fixture.sql', 'SELECT 1;');
    $zip->close();
    Process::fake(['*mysql*--host=*' => Process::result(errorOutput: 'fixture import error', exitCode: 1)])
        ->preventStrayProcesses();

    $this->artisan('vani:backup:drill')->expectsOutputToContain('Nạp dump lỗi: fixture import error')->assertFailed();

    $drill = DB::table('backup_drills')->sole();
    $details = json_decode($drill->details, true, flags: JSON_THROW_ON_ERROR);
    expect($drill->status)->toBe('failed')
        ->and($details['dropped'])->toBeTrue()
        ->and($drillDatabases())->not->toContain($details['drill_database']);
    Process::assertRanTimes(fn ($process): bool => is_array($process->command)
        && basename($process->command[0]) === 'mysql'
        && end($process->command) === $details['drill_database']);
})->skip(fn () => DB::getDriverName() !== 'mysql', 'Cần MySQL');

it('cảnh báo: production chưa diễn tập / quá hạn → backup.drill_stale; diễn tập gần đây → ổn', function () {
    $this->freezeTime();
    $rule = fn () => app(AlertRules::class)->evaluate()['backup.drill_stale'];
    expect($rule())->toBeNull(); // không phải production

    app()->detectEnvironment(fn () => 'production');
    expect($rule())->toMatchArray(['severity' => 'normal'])->and($rule()['title'])->toContain('diễn tập');

    $record = ['disk' => 'local', 'backup_path' => 'VaniShop/x.zip', 'duration_ms' => 1, 'details' => '{}'];
    DB::table('backup_drills')->insert([...$record, 'status' => 'ok', 'created_at' => now()->subDays(101)]);
    DB::table('backup_drills')->insert([...$record, 'status' => 'failed', 'created_at' => now()->subDay()]);
    expect($rule())->not->toBeNull();

    DB::table('backup_drills')->insert([...$record, 'status' => 'ok', 'created_at' => now()->subDays(10)]);
    expect($rule())->toBeNull();
});
