<?php
declare(strict_types=1);

/**
 * AI Job Hunter — front controller.
 * Part of the Code Elta6ur ecosystem. Developed by Mohammad Abu Khashreef.
 */

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Services\SystemService;

$path = Request::resolvePath();

try {
    // The installer is the only entry point before configuration exists.
    if (!Config::isInstalled()) {
        if (!str_starts_with($path, '/install') && $path !== '/health') {
            redirect('/install');
        }
    } elseif (str_starts_with($path, '/install') && $path !== '/install/finish') {
        redirect('/login');
    }

    if (Config::isInstalled() && !str_starts_with($path, '/install')) {
        $user = auth();
        $isAdmin = $user !== null && ($user['role'] ?? '') === 'admin';
        if (!$isAdmin && SystemService::maintenanceMode() && !str_starts_with($path, '/login')) {
            http_response_code(503);
            \App\Core\View::render('maintenance', [
                'title' => __('maintenance.title'),
                'message' => __('maintenance.body'),
            ], 'layouts/public');
            exit;
        }
    }

    $request = Request::capture();
    $router = new Router();
    require APP_PATH . '/routes.php';
    $router->dispatch($request->method(), $path);
} catch (\Throwable $e) {
    Logger::error('Unhandled request error', [
        'path' => $path,
        'type' => get_class($e),
        'error' => $e->getMessage(),
        'file' => $e->getFile() . ':' . $e->getLine(),
    ]);
    if (wants_json()) {
        json_response(['ok' => false, 'error' => __('errors.500')], 500);
    }
    $debug = (bool) Config::get('app.debug', false);
    \App\Core\View::renderError(500, $debug ? $e->getMessage() : __('errors.500'));
}
