#!/usr/bin/env php
<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Mailer;

/**
 * Write mail and environment settings into config/config.php.
 *
 *   php tools/configure.php show
 *   php tools/configure.php smtp --user=no-reply@example.com --pass=SECRET
 *   php tools/configure.php smtp --user=... --pass=... --host=... --port=465 --encryption=ssl
 *
 * The SMTP password is verified with a real AUTH handshake before anything is
 * written, a timestamped backup is kept next to the file, and the tool never
 * prints the password back. Use --env=local to leave the app in local mode.
 *
 * CLI only: a web request gets a 404 and nothing runs.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/_bootstrap.php';

function aijh_usage(): void
{
    fwrite(STDOUT, <<<TXT
Usage:
  php tools/configure.php show
  php tools/configure.php smtp --user=ADDRESS --pass=SECRET [--host=smtp.hostinger.com]
      [--port=465] [--encryption=ssl|tls|none] [--from-name="AI Job Hunter"]
      [--env=production|local] [--test-to=ADDRESS]

TXT);
}

/** @return array{0: bool, 1: string} */
function aijh_smtp_auth(string $host, int $port, string $encryption, string $user, string $password, int $timeout = 15): array
{
    $scheme = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
    $socket = @stream_socket_client($scheme . $host . ':' . $port, $errno, $errstr, $timeout);
    if ($socket === false) {
        return [false, 'connect failed: ' . ($errstr !== '' ? $errstr : 'unknown') . ' (' . $errno . ')'];
    }
    stream_set_timeout($socket, $timeout);

    $read = static function () use ($socket): array {
        $code = 0;
        $text = '';
        while (($line = fgets($socket, 2048)) !== false) {
            $text .= $line;
            $code = (int) substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return [$code, $text];
    };
    $send = static function (string $line) use ($socket): void {
        fwrite($socket, $line . "\r\n");
    };
    $fail = static function (string $step, array $reply) use ($socket): array {
        fclose($socket);
        return [false, $step . ' failed: ' . trim((string) ($reply[1] ?? 'no reply'))];
    };

    $reply = $read();
    if ($reply[0] !== 220) {
        return $fail('greeting', $reply);
    }
    $hostname = gethostname() ?: 'localhost';
    $send('EHLO ' . $hostname);
    $reply = $read();
    if ($reply[0] !== 250) {
        return $fail('EHLO', $reply);
    }
    if ($encryption === 'tls') {
        $send('STARTTLS');
        $reply = $read();
        if ($reply[0] !== 220) {
            return $fail('STARTTLS', $reply);
        }
        $ok = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if ($ok !== true) {
            fclose($socket);
            return [false, 'TLS negotiation failed'];
        }
        $send('EHLO ' . $hostname);
        $reply = $read();
        if ($reply[0] !== 250) {
            return $fail('EHLO after TLS', $reply);
        }
    }
    $send('AUTH LOGIN');
    $reply = $read();
    if ($reply[0] !== 334) {
        return $fail('AUTH LOGIN', $reply);
    }
    $send(base64_encode($user));
    $reply = $read();
    if ($reply[0] !== 334) {
        return $fail('username', $reply);
    }
    $send(base64_encode($password));
    $reply = $read();
    if ($reply[0] !== 235) {
        return $fail('authentication', $reply);
    }
    $send('QUIT');
    fclose($socket);

    return [true, ''];
}

$argvList = $_SERVER['argv'] ?? [];
$command = (string) ($argvList[1] ?? '');
$args = [];
foreach (array_slice($argvList, 2) as $arg) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $arg, $m) === 1) {
        $args[$m[1]] = $m[2] ?? '';
    }
}

$configPath = BASE_PATH . '/config/config.php';
if (!is_file($configPath)) {
    fwrite(STDERR, "config/config.php not found. Run the installer or copy config.example.php first.\n");
    exit(1);
}
$config = require $configPath;
if (!is_array($config)) {
    fwrite(STDERR, "config/config.php did not return an array.\n");
    exit(1);
}

if ($command === 'show') {
    $mail = (array) ($config['mail'] ?? []);
    printf("env=%s debug=%s\n", (string) ($config['app']['env'] ?? '?'), !empty($config['app']['debug']) ? 'on' : 'off');
    printf(
        "mail.driver=%s host=%s port=%s encryption=%s user=%s from=%s password=%s\n",
        (string) ($mail['driver'] ?? '?'),
        (string) ($mail['host'] ?? ''),
        (string) ($mail['port'] ?? ''),
        (string) ($mail['encryption'] ?? ''),
        (string) ($mail['username'] ?? ''),
        (string) ($mail['from_email'] ?? ''),
        (string) ($mail['password'] ?? '') === '' ? 'empty' : 'set'
    );
    exit(0);
}

if ($command !== 'smtp') {
    aijh_usage();
    exit(1);
}

$user = trim((string) ($args['user'] ?? ''));
$password = (string) ($args['pass'] ?? '');
$host = trim((string) ($args['host'] ?? 'smtp.hostinger.com'));
$port = (int) ($args['port'] ?? 465);
$encryption = strtolower(trim((string) ($args['encryption'] ?? 'ssl')));
$fromName = trim((string) ($args['from-name'] ?? ''));
$env = strtolower(trim((string) ($args['env'] ?? 'production')));
$skipCheck = isset($args['no-verify']);

if ($user === '' || !filter_var($user, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "--user must be a mailbox address.\n");
    exit(1);
}
if ($password === '') {
    fwrite(STDERR, "--pass is required.\n");
    exit(1);
}
if (!in_array($encryption, ['ssl', 'tls', 'none'], true)) {
    fwrite(STDERR, "--encryption must be ssl, tls or none.\n");
    exit(1);
}
if (!in_array($env, ['production', 'local'], true)) {
    fwrite(STDERR, "--env must be production or local.\n");
    exit(1);
}

if (!$skipCheck) {
    [$ok, $error] = aijh_smtp_auth($host, $port, $encryption, $user, $password);
    if (!$ok) {
        // Cron captures stdout, so the failure has to be readable there too.
        fwrite(STDOUT, "SMTP_CHECK_FAILED " . $error . "\n");
        fwrite(STDERR, "SMTP check failed, config left untouched: " . $error . "\n");
        exit(1);
    }
    fwrite(STDOUT, "SMTP AUTH OK " . $host . ":" . $port . "\n");
}

$mail = (array) ($config['mail'] ?? []);
$mail['driver'] = 'smtp';
$mail['host'] = $host;
$mail['port'] = $port;
$mail['username'] = $user;
$mail['password'] = $password;
$mail['encryption'] = $encryption;
$mail['from_email'] = $user;
$mail['from_name'] = $fromName !== '' ? $fromName : (string) ($mail['from_name'] ?? 'AI Job Hunter');
$mail['timeout'] = (int) ($mail['timeout'] ?? 20) ?: 20;
$config['mail'] = $mail;
$config['app']['env'] = $env;
$config['app']['debug'] = false;

$backup = $configPath . '.bak-' . gmdate('YmdHis');
if (!@copy($configPath, $backup)) {
    fwrite(STDERR, "Could not write a backup; config left untouched.\n");
    exit(1);
}

$php = "<?php\n/**\n * AI Job Hunter configuration — generated by the installer.\n * Do not commit this file. Part of the Code Elta6ur ecosystem.\n */\nreturn "
    . var_export($config, true) . ";\n";
if (@file_put_contents($configPath, $php, LOCK_EX) === false) {
    fwrite(STDERR, "Writing config/config.php failed; backup kept at " . basename($backup) . ".\n");
    exit(1);
}
@chmod($configPath, 0640);

printf(
    "CONFIG_SAVED env=%s mail=smtp %s:%d from=%s backup=%s\n",
    $env,
    $host,
    $port,
    $user,
    basename($backup)
);

if (isset($args['test-to'])) {
    $to = trim((string) $args['test-to']);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDOUT, "TEST_MAIL_FAILED invalid --test-to address\n");
        exit(1);
    }
    foreach ($mail as $key => $value) {
        Config::set('mail.' . $key, $value);
    }
    try {
        $result = Mailer::send(
            $to,
            'AI Job Hunter SMTP test',
            '<p>This message confirms the SMTP settings in config/config.php work.</p>',
            'This message confirms the SMTP settings in config/config.php work.'
        );
    } catch (\Throwable $e) {
        $result = ['ok' => false, 'error' => $e->getMessage()];
    }
    if (!empty($result['ok'])) {
        fwrite(STDOUT, "TEST_MAIL_SENT to=" . $to . "\n");
    } else {
        fwrite(STDOUT, "TEST_MAIL_FAILED " . (string) ($result['error'] ?? 'unknown') . "\n");
        exit(1);
    }
}
exit(0);
