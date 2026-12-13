<?php
declare(strict_types=1);

/**
 * Application bootstrap. Shared by the web front controller, the cron
 * entry points, the installer, CLI tools and the test runner.
 */

if (defined('AIJH_BOOTSTRAPPED')) {
    return;
}
define('AIJH_BOOTSTRAPPED', true);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('PUBLIC_PATH', BASE_PATH . '/public');
define('STORAGE_PATH', BASE_PATH . '/storage');
define('APP_VERSION', '1.0.0');

require_once APP_PATH . '/helpers.php';

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, 4));
    $path = APP_PATH . '/' . $relative . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

use App\Core\Config;
use App\Core\Lang;
use App\Core\Logger;
use App\Core\Session;

Config::load(BASE_PATH . '/config/config.php', BASE_PATH . '/config/config.example.php');

date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));

$debug = (bool) Config::get('app.debug', false);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('display_startup_errors', $debug ? '1' : '0');
error_reporting($debug ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_NOTICE);

set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

if (PHP_SAPI !== 'cli') {
    Session::start();
    Lang::boot();
    // Harden default headers for every dynamic response.
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    if (Config::get('app.env') === 'production' && is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
} else {
    Lang::boot();
}

Logger::boot();
