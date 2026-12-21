<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Audit;
use App\Core\Config;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

abstract class Controller
{
    protected function view(string $view, array $data = [], string $layout = 'layouts/public'): void
    {
        View::render($view, $data, $layout);
    }

    /** @return array<string,mixed> */
    protected function user(): array
    {
        $user = auth();
        if ($user === null) {
            abort(401);
        }
        return $user;
    }

    protected function userId(): int
    {
        return (int) $this->user()['id'];
    }

    protected function back(string $fallback = '/dashboard'): never
    {
        redirect($this->safeBack($fallback));
    }

    protected function safeBack(string $fallback = '/dashboard'): string
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        if ($referer === '') {
            return $fallback;
        }
        $parts = parse_url($referer);
        if (!is_array($parts) || empty($parts['path'])) {
            return $fallback;
        }
        $path = (string) $parts['path'];
        $base = (string) (parse_url((string) Config::get('app.url', ''), PHP_URL_PATH) ?: '');
        if ($base !== '' && $base !== '/' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if ($path === '' || $path === false) {
            return $fallback;
        }
        return \App\Support\Url::safeLocalPath('/' . ltrim($path, '/'), $fallback);
    }

    /**
     * Validate and return input, or redirect back with errors + old input.
     * @return array<string,mixed>
     */
    protected function validate(Request $request, array $rules, string $fallback = '/dashboard'): array
    {
        $data = $request->all();
        $errors = Validator::validate($data, $rules);
        if ($errors !== []) {
            Session::withErrors($errors, $data);
            $this->back($fallback);
        }
        return $data;
    }

    protected function fail(string $message, string $fallback = '/dashboard'): never
    {
        Session::flash('error', $message);
        redirect($fallback);
    }

    protected function success(string $message, string $fallback = '/dashboard'): never
    {
        Session::flash('success', $message);
        redirect($fallback);
    }

    /** @return array{total:int,per_page:int,page:int,pages:int,offset:int} */
    protected function paginate(int $total, int $perPage = 20, ?int $page = null): array
    {
        $perPage = max(1, min(100, $perPage));
        $pages = max(1, (int) ceil($total / $perPage));
        if ($page === null) {
            $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        }
        $page = max(1, min($pages, $page));
        return [
            'total' => $total,
            'per_page' => $perPage,
            'page' => $page,
            'pages' => $pages,
            'offset' => ($page - 1) * $perPage,
        ];
    }

    protected function audit(string $action, ?string $entity = null, mixed $entityId = null, array $meta = []): void
    {
        Audit::log($this->userId(), $action, $entity, $entityId, $meta);
    }

    /**
     * @param string[] $values
     * @return string[]
     */
    protected function cleanList(array $values, int $maxItems = 50, int $maxLength = 80): array
    {
        $out = [];
        foreach ($values as $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $value = Validator::sanitizeString((string) $value, $maxLength);
            if ($value !== '' && !in_array($value, $out, true)) {
                $out[] = $value;
            }
            if (count($out) >= $maxItems) {
                break;
            }
        }
        return $out;
    }

    protected function streamFile(string $absolutePath, string $downloadName, string $mime = 'application/octet-stream'): never
    {
        if (!is_file($absolutePath)) {
            abort(404);
        }
        $size = (int) filesize($absolutePath);
        $safe = preg_replace('/[^A-Za-z0-9._\- ]+/u', '_', $downloadName) ?: 'download';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . $size);
        header('Content-Disposition: attachment; filename="' . $safe . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($absolutePath);
        exit;
    }
}
