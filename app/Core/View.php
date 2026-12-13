<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    private static array $shared = [];

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    public static function render(string $view, array $data = [], ?string $layout = 'layouts/public'): void
    {
        $data = array_merge(self::$shared, $data);
        $data['errors'] = $data['errors'] ?? Session::errors();
        $content = self::capture($view, $data);

        if ($layout === null) {
            echo $content;
            return;
        }

        $layoutFile = APP_PATH . '/Views/' . $layout . '.php';
        if (!is_file($layoutFile)) {
            echo $content;
            return;
        }
        $data['content'] = $content;
        echo self::captureFile($layoutFile, $data);
    }

    public static function capture(string $view, array $data = []): string
    {
        $file = APP_PATH . '/Views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $view);
        }
        return self::captureFile($file, array_merge(self::$shared, $data));
    }

    private static function captureFile(string $file, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    public static function renderError(int $code, string $message): void
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        $data = ['code' => $code, 'message' => $message, 'title' => (string) $code];
        try {
            echo self::captureFile(APP_PATH . '/Views/errors/error.php', $data);
        } catch (\Throwable) {
            echo '<!doctype html><html><head><meta charset="utf-8"><title>' . $code . '</title></head><body style="font-family:system-ui;padding:48px"><h1>' . $code . '</h1><p>' . e($message) . '</p></body></html>';
        }
    }
}
