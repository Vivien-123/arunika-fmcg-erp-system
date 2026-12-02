<?php

$mysqlHost = (string) env('DB_HOST', '127.0.0.1');
$isRemoteMysqlHost = !in_array(strtolower(trim($mysqlHost)), ['', '127.0.0.1', 'localhost', '::1'], true);
$useMysqlSsl = filter_var(env('DB_SSL', $isRemoteMysqlHost), FILTER_VALIDATE_BOOLEAN);

$sslCaCandidates = array_filter([
    env('MYSQL_ATTR_SSL_CA'),
    database_path('cacert.pem'),
    '/etc/ssl/certs/ca-bundle.crt',
    '/etc/ssl/certs/ca-certificates.crt',
], static fn ($path) => is_string($path) && $path !== '');

$sslCaPath = null;
foreach ($sslCaCandidates as $candidate) {
    if (file_exists($candidate)) {
        $sslCaPath = $candidate;
        break;
    }
}

$mysqlOptions = [];
if (extension_loaded('pdo_mysql')) {
    if ($useMysqlSsl && $sslCaPath !== null) {
        $mysqlOptions[PDO::MYSQL_ATTR_SSL_CA] = $sslCaPath;
    }
    if (env('DB_SSL_VERIFY_SERVER_CERT') !== null) {
        $mysqlOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = filter_var(
            env('DB_SSL_VERIFY_SERVER_CERT'),
            FILTER_VALIDATE_BOOLEAN
        );
    }
}

return [
    'default' => env('DB_CONNECTION', 'sqlite'),
    'connections' => [
        'sqlite' => ['driver'=>'sqlite','url'=>env('DATABASE_URL'),'database'=>env('DB_DATABASE',database_path('database.sqlite')),'prefix'=>'','foreign_key_constraints'=>env('DB_FOREIGN_KEYS',true)],
        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => $mysqlOptions,
        ],
    ],
    'migrations' => 'migrations',
    'redis' => [
        'client' => env('REDIS_CLIENT', 'phpredis'),
        'default' => ['url'=>env('REDIS_URL'),'host'=>env('REDIS_HOST','127.0.0.1'),'username'=>env('REDIS_USERNAME'),'password'=>env('REDIS_PASSWORD'),'port'=>env('REDIS_PORT','6379'),'database'=>env('REDIS_DB','0')],
        'cache' => ['url'=>env('REDIS_URL'),'host'=>env('REDIS_HOST','127.0.0.1'),'username'=>env('REDIS_USERNAME'),'password'=>env('REDIS_PASSWORD'),'port'=>env('REDIS_PORT','6379'),'database'=>env('REDIS_CACHE_DB','1')],
    ],
];
