#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Syntax lint for every PHP file in the project.
 *
 *   php tools/lint.php
 *
 * Exits 1 when any file fails `php -l`.
 */

$root = dirname(__DIR__);
$skip = ['.git', 'vendor', 'storage'];
$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $file) use ($skip): bool {
            return !($file->isDir() && in_array($file->getFilename(), $skip, true));
        }
    )
);

$checked = 0;
$failed = 0;
foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $checked++;
    $output = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $output, $code);
    if ($code !== 0) {
        $failed++;
        fwrite(STDERR, $file->getPathname() . "\n  " . implode("\n  ", $output) . "\n");
    }
}

printf("Linted %d PHP files, %d failed.\n", $checked, $failed);
exit($failed === 0 ? 0 : 1);
