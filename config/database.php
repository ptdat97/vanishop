<?php

use Illuminate\Support\Str;
use Pdo\Mysql;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            // Read replica (db-refactor G3, mặc định tắt): DB_READ_HOST=host1,host2 → đọc từ replica, ghi vào DB_HOST; sticky:
            // request vừa ghi đọc lại từ primary (không thấy dữ liệu cũ của chính mình).
            ...(env('DB_READ_HOST') ? [
                'read' => ['host' => array_map('trim', explode(',', (string) env('DB_READ_HOST')))],
                'write' => ['host' => [env('DB_HOST', '127.0.0.1')]],
                'sticky' => true,
            ] : []),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            // ADR-016: READ COMMITTED — tránh gap lock gây deadlock khi giữ hàng song song.
            'isolation_level' => env('DB_ISOLATION_LEVEL', 'READ COMMITTED'),
            // Backup (spatie/laravel-backup): snapshot nhất quán InnoDB, KHÔNG LOCK TABLES — không chặn ghi đơn khi dump.
            // MySQL managed bật GTID: đặt OFF, không thì mysqldump đòi quyền RELOAD mà tài khoản ứng dụng không có.
            'dump' => ['use_single_transaction', 'dump_binary_path' => env('DB_DUMP_BINARY_PATH', ''), 'set_gtid_purged' => env('DB_DUMP_GTID_PURGED', 'AUTO')],
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                // Ghép tham số ở client: mỗi truy vấn một vòng đi–về tới MySQL thay vì hai (prepare + execute). Escape theo
                // `charset` của kết nối; số nguyên vẫn trả về kiểu int.
                PDO::ATTR_EMULATE_PREPARES => true,
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
                // db-refactor §4.1: chỉ mục FULLTEXT ngram của products.search_text không dùng stopword (danh sách mặc định có
                // "an", "la", "in"… là bigram của từ tiếng Việt). Thiết lập được chụp khi chỉ mục được dựng — cả khi InnoDB
                // dựng lại bảng (TRUNCATE, OPTIMIZE, ALTER kiểu COPY) — nên đặt cho mọi phiên.
                Mysql::ATTR_INIT_COMMAND => 'SET SESSION innodb_ft_enable_stopword = OFF',
            ]) : [],
        ],

        // Kết nối đọc cho báo cáo (vanishop.database.report_connection): như mysql, host = DB_REPORT_HOST (read replica).
        'mysql_report' => [
            'driver' => 'mysql',
            'host' => env('DB_REPORT_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('DB_REPORT_PORT', env('DB_PORT', '3306')),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_REPORT_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('DB_REPORT_PASSWORD', env('DB_PASSWORD', '')),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'isolation_level' => env('DB_ISOLATION_LEVEL', 'READ COMMITTED'),
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::ATTR_EMULATE_PREPARES => true, // như `mysql`
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
                Mysql::ATTR_INIT_COMMAND => 'SET SESSION innodb_ft_enable_stopword = OFF',
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            // Redis không trả lời thì báo lỗi sau vài giây thay vì treo request (không có dự phòng — ADR-056).
            'timeout' => (float) env('REDIS_TIMEOUT', 1),
            'read_timeout' => (float) env('REDIS_READ_TIMEOUT', 5),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        // Cache có thể ở instance riêng (maxmemory-policy allkeys-lru) — queue/session giữ noeviction (production.md §1).
        'cache' => [
            'url' => env('REDIS_CACHE_URL', env('REDIS_URL')),
            'host' => env('REDIS_CACHE_HOST', env('REDIS_HOST', '127.0.0.1')),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_CACHE_PASSWORD', env('REDIS_PASSWORD')),
            'port' => env('REDIS_CACHE_PORT', env('REDIS_PORT', '6379')),
            'database' => env('REDIS_CACHE_DB', '1'),
            // Redis không trả lời thì báo lỗi sau vài giây thay vì treo request (không có dự phòng — ADR-056).
            'timeout' => (float) env('REDIS_TIMEOUT', 1),
            'read_timeout' => (float) env('REDIS_READ_TIMEOUT', 5),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
