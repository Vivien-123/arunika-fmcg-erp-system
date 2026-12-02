<?php

@ini_set('expose_php', '0');
@header_remove('X-Powered-By');

$readEnv = static function (string $key): string {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string) $val;
    }
    if (!empty($_ENV[$key])) {
        return (string) $_ENV[$key];
    }
    if (!empty($_SERVER[$key])) {
        return (string) $_SERVER[$key];
    }
    return '';
};

$dbConnection = $readEnv('DB_CONNECTION');
$dbHost = $readEnv('DB_HOST');
$databaseUrl = $readEnv('DATABASE_URL');

$hasExternalDb = ($dbHost !== '' || $databaseUrl !== '' || ($dbConnection !== '' && $dbConnection !== 'sqlite'));

if ($hasExternalDb) {
    if ($dbConnection === '') {
        $dbConnection = str_starts_with(strtolower($databaseUrl), 'postgres') ? 'pgsql' : 'mysql';
        putenv('DB_CONNECTION=' . $dbConnection);
        $_ENV['DB_CONNECTION'] = $dbConnection;
        $_SERVER['DB_CONNECTION'] = $dbConnection;
    }
} else {
    if (strtolower($readEnv('REQUIRE_EXTERNAL_DB')) === 'true') {
        error_log('[Arunika ERP Fatal] REQUIRE_EXTERNAL_DB=true tetapi konfigurasi basis data eksternal tidak ditemukan.');
        http_response_code(503);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'error' => 'Service Unavailable',
            'message' => 'Basis data persisten belum dikonfigurasi.',
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    error_log('[Arunika ERP Warning] Menggunakan fallback /tmp/database.sqlite yang bersifat sementara.');
    $sourceDatabase = __DIR__ . '/../database/database.sqlite';
    $serverlessDatabase = '/tmp/database.sqlite';

    if (!file_exists($serverlessDatabase)) {
        if (file_exists($sourceDatabase)) {
            copy($sourceDatabase, $serverlessDatabase);
        } else {
            @touch($serverlessDatabase);
        }
    }

    putenv('DB_CONNECTION=sqlite');
    putenv('DB_DATABASE=' . $serverlessDatabase);
    $_ENV['DB_CONNECTION'] = 'sqlite';
    $_ENV['DB_DATABASE'] = $serverlessDatabase;
    $_SERVER['DB_CONNECTION'] = 'sqlite';
    $_SERVER['DB_DATABASE'] = $serverlessDatabase;
}

$rawHost = $_SERVER['HTTP_X_FORWARDED_HOST']
    ?? $_SERVER['HTTP_HOST']
    ?? $readEnv('VERCEL_PROJECT_PRODUCTION_URL')
    ?? $readEnv('VERCEL_URL');
$host = trim(explode(',', (string) $rawHost)[0]);
$host = preg_replace('#^https?://#i', '', $host);
if ($host === '') {
    $host = 'arunika-fmcg-erp-system-seven.vercel.app';
}
$appUrl = $readEnv('APP_URL');
if ($appUrl === '') {
    $appUrl = 'https://' . $host;
}

putenv('APP_STORAGE=/tmp');
putenv('VIEW_COMPILED_PATH=/tmp');
putenv('APP_URL=' . $appUrl);
$_ENV['APP_STORAGE'] = '/tmp';
$_ENV['VIEW_COMPILED_PATH'] = '/tmp';
$_ENV['APP_URL'] = $appUrl;
$_SERVER['APP_URL'] = $appUrl;
$_SERVER['HTTPS'] = 'on';
$_SERVER['REQUEST_SCHEME'] = 'https';
$_SERVER['HTTP_HOST'] = $host;

foreach ([
    __DIR__ . '/../bootstrap/cache/packages.php',
    __DIR__ . '/../bootstrap/cache/services.php',
] as $cacheFile) {
    @unlink($cacheFile);
}

$storagePath = '/tmp/storage';
$bootstrapPath = '/tmp/bootstrap';
foreach ([
    $storagePath,
    $storagePath . '/framework',
    $storagePath . '/framework/cache',
    $storagePath . '/framework/sessions',
    $storagePath . '/framework/views',
    $storagePath . '/logs',
    $storagePath . '/app',
    $bootstrapPath,
    $bootstrapPath . '/cache',
] as $directory) {
    if (!is_dir($directory)) {
        @mkdir($directory, 0750, true);
    }
}

try {
    define('LARAVEL_START', microtime(true));
    require __DIR__ . '/../vendor/autoload.php';

    $app = require __DIR__ . '/../bootstrap/app.php';
    $app->useStoragePath($storagePath);
    $app->useBootstrapPath($bootstrapPath);

    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

    $markerKey = $hasExternalDb
        ? ($dbConnection . '|' . $dbHost . '|' . ($readEnv('DB_DATABASE') ?: $databaseUrl))
        : ('sqlite|' . $serverlessDatabase);
    $markerFile = '/tmp/.arunika_db_ready_' . md5($markerKey);
    if (!file_exists($markerFile)) {
        $kernel->bootstrap();
        if (!Illuminate\Support\Facades\Schema::hasTable('users')) {
            $lockAcquired = false;
            $driver = Illuminate\Support\Facades\DB::getDriverName();
            if ($driver === 'mysql') {
                try {
                    Illuminate\Support\Facades\DB::select("SELECT GET_LOCK('arunika_master_seed', 30)");
                    $lockAcquired = true;
                } catch (Throwable) {
                    // Ignore if distributed lock is unsupported
                }
            }
            try {
                if (!Illuminate\Support\Facades\Schema::hasTable('users')) {
                    Illuminate\Support\Facades\Artisan::call('db:master-seed', ['--if-empty' => true]);
                }
            } finally {
                if ($lockAcquired) {
                    try {
                        Illuminate\Support\Facades\DB::select("SELECT RELEASE_LOCK('arunika_master_seed')");
                    } catch (Throwable) {
                        // Ignore lock release failure
                    }
                }
            }
        }
        if (Illuminate\Support\Facades\Schema::hasTable('users') && !Illuminate\Support\Facades\Schema::hasTable('cache')) {
            Illuminate\Support\Facades\Schema::create('cache', function (Illuminate\Database\Schema\Blueprint $t) {
                $t->string('key')->primary();
                $t->mediumText('value');
                $t->integer('expiration');
            });
        }
        if (Illuminate\Support\Facades\Schema::hasTable('users')) {
            @file_put_contents($markerFile, (string) time());
        }
    }

    $response = $kernel->handle(
        $request = Illuminate\Http\Request::capture()
    );
    if (function_exists('header_remove')) {
        @header_remove('X-Powered-By');
    }
    $response->send();
    $kernel->terminate($request, $response);
} catch (Throwable $exception) {
    error_log('[Arunika ERP Fatal] ' . get_class($exception) . ': ' . $exception->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'error' => 'Internal Server Error',
        'message' => 'Terjadi kesalahan pada server. Silakan coba lagi.',
    ], JSON_UNESCAPED_SLASHES);
}
