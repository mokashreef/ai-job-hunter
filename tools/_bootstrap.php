<?php
declare(strict_types=1);

/**
 * Locate the application root from any tools directory and load the app.
 *
 * Tools normally live in <root>/tools; the walk-up keeps them working when an
 * operator has to place a copy somewhere writable, such as storage/tmp.
 */

$root = __DIR__;
while (!is_file($root . '/app/bootstrap.php')) {
    $parent = dirname($root);
    if ($parent === $root) {
        fwrite(STDERR, "Cannot locate app/bootstrap.php from " . __DIR__ . "\n");
        exit(1);
    }
    $root = $parent;
}

require $root . '/app/bootstrap.php';
