<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Setup;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use SensitiveParameter;

/** Thông tin người cài nhập, đã kiểm tra. */
final readonly class SetupInput
{
    private function __construct(
        public string $url,
        public string $storeName,
        public string $ownerEmail,
        public string $ownerName,
        #[SensitiveParameter] public string $ownerPassword,
        public string $adminPath,
        public string $dbHost,
        public string $dbPort,
        public string $dbSocket,
        public string $dbName,
        public string $dbUser,
        #[SensitiveParameter] public string $dbPassword,
    ) {}

    /**
     * @param  array<string, mixed>  $data  khoá: url, store_name, owner_email, owner_name, owner_password, admin_path, db_host, db_port, db_socket, db_name, db_user, db_password
     */
    public static function from(#[SensitiveParameter] array $data): self
    {
        $data = array_map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $data);
        $data['url'] = self::origin($data['url'] ?? '');
        $data['admin_path'] = strtolower(trim($data['admin_path'] ?? '', ' /'));
        $data['db_host'] = ($data['db_host'] ?? '') ?: 'localhost';
        $data['owner_name'] = ($data['owner_name'] ?? '') ?: ($data['store_name'] ?? '');
        $data['db_port'] = ($data['db_port'] ?? '') ?: '3306';

        $validator = Validator::make($data, [
            'url' => ['required', 'url:http,https'],
            'store_name' => ['required', 'max:100', 'not_regex:/[\r\n]/'],
            'owner_email' => ['required', 'email', 'max:190'],
            'owner_name' => ['required', 'max:100'],
            'owner_password' => ['required', Password::defaults()],
            'admin_path' => ['required', 'max:64', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(['admin', ...(array) config('vanishop.reserved_paths', [])])],
            'db_host' => ['required', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'db_port' => ['required', 'integer', 'between:1,65535'],
            'db_name' => ['required', 'max:64', 'regex:/^[A-Za-z0-9_$-]+$/'],
            'db_user' => ['required', 'max:80', 'not_regex:/[\r\n]/'],
            'db_password' => ['nullable', 'not_regex:/[\r\n]/'],
        ], [], (array) trans('extension::install.fields'));
        if ($validator->fails()) {
            throw new SetupProblem(implode(' ', $validator->errors()->all()));
        }

        return new self(
            $data['url'], trim($data['store_name']), trim($data['owner_email']), trim($data['owner_name']), $data['owner_password'],
            $data['admin_path'],
            $data['db_host'], $data['db_port'], $data['db_socket'] ?? '', $data['db_name'], $data['db_user'], $data['db_password'] ?? '',
        );
    }

    /** Cookie đăng nhập chỉ gửi qua HTTPS nên tên miền thật luôn dùng https; máy cá nhân được dùng http. */
    private static function origin(string $url): string
    {
        $url = trim($url);
        $parts = parse_url(preg_match('#^https?://#i', $url) === 1 ? $url : "https://{$url}");
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return '';
        }
        $local = in_array($host, ['localhost', '127.0.0.1'], true) || str_ends_with($host, '.test') || str_ends_with($host, '.localhost');
        $scheme = $local ? strtolower((string) ($parts['scheme'] ?? 'https')) : 'https';

        return "{$scheme}://{$host}".(isset($parts['port']) ? ":{$parts['port']}" : '');
    }
}
