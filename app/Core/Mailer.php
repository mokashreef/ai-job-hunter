<?php
declare(strict_types=1);

namespace App\Core;

final class Mailer
{
    /**
     * @param array<int,array{filename:string,mime:string,data:string}> $attachments
     * @return array{ok:bool,error:?string,response:string,message_id:string,driver:string}
     */
    public static function send(string $to, string $subject, string $html, ?string $text = null, array $attachments = [], ?string $replyTo = null): array
    {
        $to = trim(str_replace(["\r", "\n"], '', $to));
        $subject = trim(str_replace(["\r", "\n"], ' ', $subject));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return self::failure('Invalid recipient address');
        }

        $driver = (string) Config::get('mail.driver', 'log');
        $fromEmail = (string) Config::get('mail.from_email', 'no-reply@localhost');
        $fromName = (string) Config::get('mail.from_name', (string) Config::get('app.name', 'AI Job Hunter'));
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = 'no-reply@localhost';
        }

        $messageId = '<' . bin2hex(random_bytes(12)) . '@' . (parse_url((string) Config::get('app.url', 'localhost'), PHP_URL_HOST) ?: 'localhost') . '>';
        $text = $text ?? trim(strip_tags(str_replace(['<br>', '</p>'], "\n", $html)));

        if ($driver === 'log') {
            self::logMail($to, $subject, $html, $messageId);
            return [
                'ok'       => true,
                'error'    => null,
                'response' => 'Stored in storage/logs/mail.log (mail driver = log). No message was sent over the network.',
                'message_id' => $messageId,
                'driver'   => 'log',
            ];
        }

        if ($driver === 'mail') {
            $headers = [
                'From: ' . self::encodeName($fromName) . ' <' . $fromEmail . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Message-ID: ' . $messageId,
            ];
            $ok = @mail($to, self::encodeHeader($subject), $html, implode("\r\n", $headers));
            return [
                'ok' => $ok,
                'error' => $ok ? null : 'PHP mail() returned false',
                'response' => $ok ? 'Accepted by PHP mail()' : 'PHP mail() failed',
                'message_id' => $messageId,
                'driver' => 'mail',
            ];
        }

        $host = (string) Config::get('mail.host', '');
        $port = (int) Config::get('mail.port', 587);
        if ($host === '') {
            return self::failure('SMTP host is not configured');
        }

        try {
            [$headers, $body] = self::buildMessage($to, $fromEmail, $fromName, $subject, $html, $text, $messageId, $attachments, $replyTo);
            $result = self::smtpSend($host, $port, $fromEmail, $to, $headers . "\r\n\r\n" . $body);
            $result['message_id'] = $messageId;
            $result['driver'] = 'smtp';
            return $result;
        } catch (\Throwable $e) {
            Logger::warning('SMTP send failed', ['error' => $e->getMessage()]);
            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'response' => '',
                'message_id' => $messageId,
                'driver' => 'smtp',
            ];
        }
    }

    public static function isConfigured(): bool
    {
        $driver = (string) Config::get('mail.driver', 'log');
        if ($driver === 'mail') {
            return true;
        }
        if ($driver === 'smtp') {
            return (string) Config::get('mail.host', '') !== '' && (string) Config::get('mail.from_email', '') !== '';
        }
        return false;
    }

    public static function driver(): string
    {
        return strtolower((string) Config::get('mail.driver', 'log'));
    }

    /**
     * True only in the development log driver. The UI may then show
     * verification/reset links instead of sending them.
     */
    public static function devMode(): bool
    {
        return self::driver() === 'log' && (string) Config::get('app.env', 'production') !== 'production';
    }

    /** Queue a message for the cron worker. */
    public static function queue(string $to, string $subject, string $html, ?string $text = null): int
    {
        return Database::insert('email_queue', [
            'to_email'  => $to,
            'subject'   => $subject,
            'body_html' => $html,
            'body_text' => $text,
            'status'    => 'pending',
            'attempts'  => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private static function smtpSend(string $host, int $port, string $from, string $to, string $message): array
    {
        $encryption = strtolower((string) Config::get('mail.encryption', 'tls'));
        $timeout = (int) Config::get('mail.timeout', 20);
        $prefix = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($prefix . $host . ':' . $port, $errno, $errstr, $timeout);
        if (!is_resource($fp)) {
            throw new \RuntimeException('SMTP connection failed: ' . ($errstr ?: ('error ' . $errno)));
        }
        stream_set_timeout($fp, $timeout);

        $transcript = [];
        $read = static function () use ($fp, &$transcript): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (strlen($line) < 4 || $line[3] !== '-') {
                    break;
                }
            }
            $transcript[] = trim($data);
            return $data;
        };
        $expect = static function (string $response, array $codes, string $stage): void {
            $code = (int) substr(trim($response), 0, 3);
            if (!in_array($code, $codes, true)) {
                throw new \RuntimeException('SMTP ' . $stage . ' rejected: ' . trim($response));
            }
        };
        $write = static function (string $command) use ($fp, &$transcript): void {
            $transcript[] = '> ' . preg_replace('/^AUTH LOGIN.*/i', 'AUTH LOGIN [hidden]', $command);
            fwrite($fp, $command . "\r\n");
        };
        $command = static function (string $cmd, array $codes, string $stage) use ($write, $read, $expect): string {
            $write($cmd);
            $resp = $read();
            $expect($resp, $codes, $stage);
            return $resp;
        };

        $expect($read(), [220], 'greeting');
        $hostname = parse_url((string) Config::get('app.url', 'localhost'), PHP_URL_HOST) ?: 'localhost';
        $ehlo = trim((string) substr($command('EHLO ' . $hostname, [250], 'EHLO'), 4));

        if ($encryption === 'tls') {
            $command('STARTTLS', [220], 'STARTTLS');
            $crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) {
                throw new \RuntimeException('Could not negotiate TLS with the SMTP server');
            }
            $command('EHLO ' . $hostname, [250], 'EHLO after TLS');
        }

        $username = (string) Config::get('mail.username', '');
        $password = (string) Config::get('mail.password', '');
        if ($username !== '') {
            $authLogin = static function () use ($command, $read, $write, $username, $password): bool {
                $write('AUTH LOGIN');
                $r = $read();
                if ((int) substr(trim($r), 0, 3) !== 334) {
                    return false;
                }
                $write(base64_encode($username));
                $r = $read();
                if ((int) substr(trim($r), 0, 3) !== 334) {
                    return false;
                }
                $write(base64_encode($password));
                $r = $read();
                return (int) substr(trim($r), 0, 3) === 235;
            };
            if (!$authLogin()) {
                // Fallback to PLAIN.
                $command('AUTH PLAIN ' . base64_encode("\0" . $username . "\0" . $password), [235], 'AUTH');
            }
        }

        $command('MAIL FROM:<' . $from . '>', [250], 'MAIL FROM');
        $command('RCPT TO:<' . $to . '>', [250, 251], 'RCPT TO');
        $command('DATA', [354], 'DATA');

        $stuffed = preg_replace('/^\./m', '..', $message) ?? $message;
        fwrite($fp, $stuffed . "\r\n.\r\n");
        $response = $read();
        $expect($response, [250], 'message body');
        $accepted = trim($response);

        try {
            $write('QUIT');
            $read();
        } catch (\Throwable) {
            // The message was already accepted; a failed QUIT is not fatal.
        }
        fclose($fp);

        return [
            'ok' => true,
            'error' => null,
            'response' => $accepted,
            'message_id' => '',
            'driver' => 'smtp',
        ];
    }

    private static function buildMessage(string $to, string $fromEmail, string $fromName, string $subject, string $html, string $text, string $messageId, array $attachments, ?string $replyTo = null): array
    {
        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encodeName($fromName) . ' <' . $fromEmail . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: ' . $messageId,
            'MIME-Version: 1.0',
            'X-Mailer: AI-Job-Hunter/' . APP_VERSION,
            'X-Origin: AI Job Hunter by Code Elta6ur',
        ];
        if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: <' . str_replace(["\r", "\n"], '', $replyTo) . '>';
        }

        $altBoundary = 'alt-' . bin2hex(random_bytes(10));
        $mixedBoundary = 'mix-' . bin2hex(random_bytes(10));

        $alt = "--{$altBoundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text), 76, "\r\n")
            . "--{$altBoundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html), 76, "\r\n")
            . "--{$altBoundary}--\r\n";

        if ($attachments === []) {
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"';
            return [implode("\r\n", $headers), $alt];
        }

        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $mixedBoundary . '"';
        $body = "--{$mixedBoundary}\r\nContent-Type: multipart/alternative; boundary=\"{$altBoundary}\"\r\n\r\n" . $alt;
        foreach ($attachments as $attachment) {
            $filename = str_replace(["\r", "\n", '"'], '', (string) ($attachment['filename'] ?? 'attachment.bin'));
            $mime = preg_match('#^[\w.+-]+/[\w.+-]+$#', (string) ($attachment['mime'] ?? '')) ? (string) $attachment['mime'] : 'application/octet-stream';
            $data = (string) ($attachment['data'] ?? '');
            $body .= "--{$mixedBoundary}\r\nContent-Type: {$mime}; name=\"{$filename}\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"{$filename}\"\r\n\r\n"
                . chunk_split(base64_encode($data), 76, "\r\n");
        }
        $body .= "--{$mixedBoundary}--\r\n";
        return [implode("\r\n", $headers), $body];
    }

    private static function encodeHeader(string $value): string
    {
        if (preg_match('/[^\x20-\x7E]/', $value)) {
            return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n");
        }
        return $value;
    }

    private static function encodeName(string $name): string
    {
        $name = str_replace(["\r", "\n", '"'], '', $name);
        if (preg_match('/[^\x20-\x7E]/', $name)) {
            return mb_encode_mimeheader($name, 'UTF-8', 'B');
        }
        return '"' . $name . '"';
    }

    private static function logMail(string $to, string $subject, string $html, string $messageId): void
    {
        $dir = STORAGE_PATH . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $entry = str_repeat('=', 78) . "\n"
            . 'Date: ' . gmdate('c') . "\n"
            . 'To: ' . $to . "\n"
            . 'Subject: ' . $subject . "\n"
            . 'Message-ID: ' . $messageId . "\n"
            . str_repeat('-', 78) . "\n"
            . $html . "\n\n";
        @file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX);
    }

    private static function failure(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'response' => '', 'message_id' => '', 'driver' => 'none'];
    }
}
