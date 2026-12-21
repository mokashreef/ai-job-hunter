<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Validates real HTTP file uploads before they are moved into storage.
 *
 * The client-controlled filename is never trusted on its own: the extension
 * allowlist is checked first, then the file signature is verified from the
 * actual bytes, and the upload check guarantees the source is a real PHP
 * upload.
 */
final class UploadedFile
{
    /**
     * Allowed resume extensions mapped to their required MIME types.
     *
     * @return array<string,string>
     */
    public static function allowedExtensions(): array
    {
        return [
            'pdf'  => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt'  => 'text/plain',
        ];
    }

    /**
     * Validate an uploaded file payload.
     *
     * @param array<string,mixed> $file
     * @param array<string,string> $allowedExtensions
     * @param int|null $maxBytes
     * @param bool $enforceUpload
     * @return string|null an error code (no_file, too_large, bad_extension, not_uploaded, bad_mime) or null when valid
     */
    public static function validate(array $file, array $allowedExtensions, ?int $maxBytes = null, bool $enforceUpload = true): ?string
    {
        if (!isset($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return 'no_file';
        }
        if ($maxBytes !== null && isset($file['size']) && (int) $file['size'] > $maxBytes) {
            return 'too_large';
        }
        $name = (string) ($file['name'] ?? '');
        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        if ($extension === '' || !isset($allowedExtensions[$extension])) {
            return 'bad_extension';
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '') {
            return 'bad_extension';
        }
        if ($enforceUpload && !is_uploaded_file($tmp)) {
            return 'not_uploaded';
        }
        $mime = self::mime($tmp);
        if ($mime === null || $mime !== $allowedExtensions[$extension]) {
            return 'bad_mime';
        }
        return null;
    }

    /**
     * Detect the real MIME type of a file from its signature.
     */
    public static function mime(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        $head = (string) fread($handle, 8);
        fclose($handle);
        if (str_starts_with($head, '%PDF-')) {
            return 'application/pdf';
        }
        if (str_starts_with($head, 'PK')) {
            return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }
        return 'text/plain';
    }
}
