<?php
declare(strict_types=1);

function load_environment(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        if (getenv('LANAY_ENV_FILE') !== false && getenv('LANAY_ENV_FILE') !== '') {
            $GLOBALS['lanay_config_error'] = 'The configured private environment file is missing or unreadable.';
            error_log('Lanay private environment file is missing or unreadable.');
        }
        return;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . trim($value, "\"'"));
        }
    }
}

$environmentFile = getenv('LANAY_ENV_FILE');
load_environment(
    is_string($environmentFile) && $environmentFile !== ''
        ? $environmentFile
        : __DIR__ . DIRECTORY_SEPARATOR . '.env'
);

function app_config(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

function app_base_path(): string
{
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/'));
    $directory = str_replace('\\', '/', dirname($scriptName));
    if ($directory === '.' || $directory === '/') {
        return '/';
    }
    return rtrim($directory, '/') . '/';
}

function request_uses_https(): bool
{
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    if ($https !== '' && $https !== 'off' && $https !== '0') {
        return true;
    }
    return strtolower((string)($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https';
}

function database(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (isset($GLOBALS['lanay_config_error'])) {
        throw new RuntimeException($GLOBALS['lanay_config_error']);
    }

    $environment = strtolower((string)app_config('LANAY_ENVIRONMENT', 'production'));
    if (!in_array($environment, ['development', 'testing', 'production'], true)) {
        throw new RuntimeException('LANAY_ENVIRONMENT must be development, testing, or production.');
    }
    $production = $environment === 'production';
    $configuredDsn = app_config('LANAY_DSN');
    $configuredUser = app_config('LANAY_DB_USER');
    $configuredPassword = app_config('LANAY_DB_PASSWORD');
    if ($production && (!$configuredDsn || !$configuredUser || !$configuredPassword)) {
        throw new RuntimeException('Production requires LANAY_DSN, LANAY_DB_USER, and LANAY_DB_PASSWORD.');
    }

    $dsn = $configuredDsn ?? 'mysql:host=127.0.0.1;dbname=lanay;charset=utf8mb4';
    $user = $configuredUser ?? 'root';
    $password = $configuredPassword ?? '';
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
