<?php
declare(strict_types=1);

/**
 * Temporary one-shot sync script for shared hosting deployment.
 * Copies the cloned repository into the live _app tree while preserving
 * production config/config.php and storage/, copies public/assets to the
 * document root assets/, cleans up deployment directories, and prints JSON.
 */

$srcRoot = __DIR__;
$docRoot = dirname($srcRoot);
$dstRoot = $docRoot . '/_app';

/** @param string[] $errors */
function sync_tree(string $src, string $dst, callable $shouldSkip, array &$errors, int &$copied, int &$skipped): void
{
    if (!is_dir($src)) {
        $errors[] = 'missing_src:' . $src;
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($items as $item) {
        $source = $item->getPathname();
        $rel = ltrim(str_replace('\\', '/', substr($source, strlen($src))), '/');
        if ($shouldSkip($rel)) {
            $skipped++;
            continue;
        }
        $target = $dst . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if ($item->isDir()) {
            if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
                $errors[] = 'mkdir:' . $rel;
            }
            continue;
        }
        $parent = dirname($target);
        if (!is_dir($parent) && !@mkdir($parent, 0775, true) && !is_dir($parent)) {
            $errors[] = 'mkdir_parent:' . $rel;
            continue;
        }
        if (!@copy($source, $target)) {
            $errors[] = 'copy:' . $rel;
            continue;
        }
        $copied++;
    }
}

function remove_dir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $path = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

$errors = [];
$copied = 0;
$skipped = 0;

if (!is_dir($dstRoot)) {
    echo json_encode(['ok' => false, 'error' => 'destination_missing', 'dst' => $dstRoot]) . PHP_EOL;
    exit(1);
}

sync_tree($srcRoot, $dstRoot, static function (string $rel): bool {
    if ($rel === '' || $rel === '.' || $rel === '..') {
        return true;
    }
    if ($rel === '_sync_once.php') {
        return true;
    }
    if ($rel === '.git' || str_starts_with($rel, '.git/')) {
        return true;
    }
    if ($rel === 'config/config.php') {
        return true;
    }
    if ($rel === 'storage' || str_starts_with($rel, 'storage/')) {
        return true;
    }
    return false;
}, $errors, $copied, $skipped);

$assetsCopied = 0;
$assetsSkipped = 0;
$assetsErrors = [];
sync_tree(
    $srcRoot . '/public/assets',
    $docRoot . '/assets',
    static fn (string $rel): bool => false,
    $assetsErrors,
    $assetsCopied,
    $assetsSkipped
);

$allErrors = array_merge($errors, $assetsErrors);
$ok = $allErrors === [];

// Clean up this deployment checkout and any earlier staging checkout.
$realDocRoot = realpath($docRoot);
foreach ([$srcRoot, $docRoot . '/__staging__'] as $cleanup) {
    $real = realpath($cleanup);
    if ($real !== false && $realDocRoot !== false && dirname($real) === $realDocRoot && str_starts_with(basename($real), '__')) {
        remove_dir($real);
    }
}

echo json_encode([
    'ok' => $ok,
    'copied' => $copied,
    'skipped' => $skipped,
    'assets_copied' => $assetsCopied,
    'errors' => array_slice($allErrors, 0, 30),
    'staging_removed' => !is_dir($srcRoot) && !is_dir($docRoot . '/__staging__'),
], JSON_UNESCAPED_SLASHES) . PHP_EOL;

exit($ok ? 0 : 1);
