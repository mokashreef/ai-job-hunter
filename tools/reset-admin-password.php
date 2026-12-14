#!/usr/bin/env php
<?php
declare(strict_types=1);

use App\Core\Database;

/**
 * Rotate an administrator password without a database client.
 *
 *   php tools/reset-admin-password.php                    every active admin
 *   php tools/reset-admin-password.php --email=a@b.test   one account only
 *   php tools/reset-admin-password.php --password=...     a chosen password
 *
 * A generated password is printed once on stdout; a password passed with
 * --password is never echoed. Every rotated account also gets its
 * sessions_version bumped, so existing logins are signed out.
 *
 * CLI only: a web request gets a 404 and nothing runs.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

function aijh_generate_password(): string
{
    do {
        $password = rtrim(strtr(base64_encode(random_bytes(18)), '+/', 'Aa'), '=');
    } while (strlen($password) < 20
        || !preg_match('/[A-Za-z]/', $password)
        || !preg_match('/\d/', $password));

    return $password;
}

$options = getopt('', ['email:', 'password:', 'help']);

if (isset($options['help'])) {
    fwrite(STDOUT, "Usage: php tools/reset-admin-password.php [--email=ADDRESS] [--password=VALUE]\n");
    exit(0);
}

$email = isset($options['email']) ? trim((string) $options['email']) : null;
$chosen = isset($options['password']) ? (string) $options['password'] : null;

if ($chosen !== null && strlen($chosen) < 10) {
    fwrite(STDERR, "Password policy: at least 10 characters with a letter and a digit.\n");
    exit(1);
}

$where = "role = 'admin' AND status = 'active'";
$params = [];
if ($email !== null && $email !== '') {
    $where .= ' AND email = ?';
    $params[] = $email;
}

$admins = Database::select('SELECT id, email FROM users WHERE ' . $where . ' ORDER BY id', $params);
if ($admins === []) {
    fwrite(STDERR, "No active admin matched.\n");
    exit(1);
}

$now = gmdate('Y-m-d H:i:s');
fwrite(STDOUT, 'Rotating ' . count($admins) . " admin account(s).\n");
foreach ($admins as $admin) {
    $password = $chosen ?? aijh_generate_password();
    Database::execute(
        'UPDATE users SET password_hash = ?, sessions_version = sessions_version + 1, updated_at = ? WHERE id = ?',
        [password_hash($password, PASSWORD_DEFAULT), $now, (int) $admin['id']]
    );
    Database::insert('audit_logs', [
        'user_id'    => (int) $admin['id'],
        'action'     => 'admin.password_rotated_cli',
        'entity'     => 'user',
        'entity_id'  => (string) $admin['id'],
        'ip'         => 'cli',
        'created_at' => $now,
    ]);

    if ($chosen === null) {
        printf("ROTATED %s %s\n", (string) $admin['email'], $password);
    } else {
        printf("ROTATED %s (password set from --password)\n", (string) $admin['email']);
    }
}

exit(0);
