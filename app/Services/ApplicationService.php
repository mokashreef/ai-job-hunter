<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Mailer;

/**
 * Builds application packages and handles submission honestly.
 *
 * - email: really sends through the configured SMTP/mail driver and records
 *   the server response as evidence. It is marked "submitted" (accepted by the
 *   mail server) and only becomes "confirmed" when a human confirms it.
 * - api:   only official, permitted endpoints. None are bundled, so the app
 *   never pretends to submit through an API that does not exist.
 * - external/manual: never auto-submitted. The user gets the employer link and
 *   clear instructions.
 *
 * The (user_id, job_id) unique key guarantees the same job is never applied to
 * twice from this platform.
 */
final class ApplicationService
{
    private const OPEN_STATUSES = ['saved', 'prepared', 'failed', 'requires_action'];

    /** @return array<string,string> */
    public static function statuses(): array
    {
        return [
            'saved' => 'application.status_saved',
            'prepared' => 'application.status_prepared',
            'submitted' => 'application.status_submitted',
            'confirmed' => 'application.status_confirmed',
            'requires_action' => 'application.status_requires_action',
            'failed' => 'application.status_failed',
            'interview' => 'application.status_interview',
            'offer' => 'application.status_offer',
            'rejected' => 'application.status_rejected',
            'withdrawn' => 'application.status_withdrawn',
        ];
    }

    public static function find(int $applicationId, int $userId): ?array
    {
        return Database::first('SELECT * FROM applications WHERE id = ? AND user_id = ? LIMIT 1', [$applicationId, $userId]);
    }

    public static function ensure(int $userId, int $jobId, ?int $matchScore = null): array
    {
        $existing = Database::first('SELECT * FROM applications WHERE user_id = ? AND job_id = ? LIMIT 1', [$userId, $jobId]);
        if ($existing) {
            return $existing;
        }
        $job = Database::first('SELECT * FROM jobs WHERE id = ? LIMIT 1', [$jobId]);
        if (!$job) {
            throw new \RuntimeException('Job not found');
        }
        $method = (string) ($job['application_method'] ?? 'external');
        if (!in_array($method, ['email', 'api', 'external'], true)) {
            $method = 'external';
        }
        try {
            $id = Database::insert('applications', [
                'user_id' => $userId,
                'job_id' => $jobId,
                'status' => 'saved',
                'match_score' => $matchScore,
                'method' => $method,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $existing = Database::first('SELECT * FROM applications WHERE user_id = ? AND job_id = ? LIMIT 1', [$userId, $jobId]);
            if ($existing) {
                return $existing;
            }
            throw $e;
        }
        Audit::log($userId, 'application.created', 'application', $id, ['job_id' => $jobId]);
        return (array) Database::first('SELECT * FROM applications WHERE id = ?', [$id]);
    }

    /**
     * @return array{ok:bool,error:?string,application?:array,warnings?:string[],engines?:array}
     */
    public static function generatePackage(int $applicationId, int $userId, array $options = []): array
    {
        $application = self::find($applicationId, $userId);
        if (!$application) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (!in_array((string) $application['status'], self::OPEN_STATUSES, true) && ($application['status'] ?? '') !== 'submitted') {
            return ['ok' => false, 'error' => 'locked_status'];
        }
        $job = Database::first('SELECT * FROM jobs WHERE id = ? LIMIT 1', [(int) $application['job_id']]);
        if (!$job) {
            return ['ok' => false, 'error' => 'job_missing'];
        }
        $bundle = ProfileService::load($userId);
        if (!ProfileService::hasMinimumProfile($bundle)) {
            return ['ok' => false, 'error' => 'profile_incomplete'];
        }

        $match = MatchService::forJob($userId, $job);
        $warnings = [];

        $cover = AiContentService::coverLetter($userId, $bundle, $job, $match);
        if ($cover['engine'] !== 'ai' || $cover['error'] !== null) {
            if ($cover['error'] !== null && $cover['error'] !== 'ai.not_configured') {
                $warnings[] = 'cover_letter_fallback';
            }
        }

        $tailored = AiContentService::tailorResume($userId, $bundle, $job, $match);
        $resumeContent = $tailored['content'];
        if ($tailored['engine'] !== 'ai' && $tailored['error'] !== null && $tailored['error'] !== 'ai.not_configured') {
            $warnings[] = 'resume_fallback';
        }

        $answers = AiContentService::answers($userId, $bundle, $job);

        $resumeId = self::saveTailoredResume($userId, (int) $application['id'], $job, $resumeContent, $tailored);
        self::clearDocuments($applicationId);

        $storage = self::storageDir($userId, $applicationId);
        $format = ResumeDocumentService::preferredFormat($resumeContent);
        $documents = [];
        try {
            if ($format === 'pdf') {
                $pdf = ResumeDocumentService::toPdf($resumeContent);
                $path = $storage . '/cv.pdf';
                self::writeFile($path, $pdf);
                $documents[] = ['type' => 'cv', 'format' => 'pdf', 'path' => self::relativePath($userId, $applicationId) . '/cv.pdf'];
            }
            // DOCX is always produced as well: it is the only Unicode-safe format
            // and lets the candidate edit the file before sending.
            $docx = ResumeDocumentService::toDocx($resumeContent);
            $path = $storage . '/cv.docx';
            self::writeFile($path, $docx);
            $documents[] = ['type' => 'cv', 'format' => 'docx', 'path' => self::relativePath($userId, $applicationId) . '/cv.docx'];

            $letterPath = $storage . '/cover-letter.txt';
            self::writeFile($letterPath, (string) $cover['content']);
            $documents[] = ['type' => 'cover_letter', 'format' => 'txt', 'path' => self::relativePath($userId, $applicationId) . '/cover-letter.txt'];
        } catch (\Throwable $e) {
            $warnings[] = 'document_error';
        }

        foreach ($documents as $doc) {
            try {
                Database::insert('application_documents', [
                    'application_id' => $applicationId,
                    'type' => $doc['type'],
                    'format' => $doc['format'],
                    'file_path' => $doc['path'],
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
                // A missing document row is not fatal; the file still exists.
            }
        }

        $status = in_array((string) $application['status'], ['submitted'], true) ? (string) $application['status'] : 'prepared';
        Database::update('applications', [
            'status' => $status,
            'match_score' => (int) $match['score'],
            'resume_id' => $resumeId,
            'cover_letter' => (string) $cover['content'],
            'answers_json' => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'failure_reason' => null,
            'updated_at' => now(),
        ], 'id = ? AND user_id = ?', [$applicationId, $userId]);

        self::log($applicationId, $userId, 'generate', 'success', 'Package generated', json_encode([
            'cover_letter_engine' => $cover['engine'],
            'resume_engine' => $tailored['engine'],
            'match_score' => $match['score'],
        ], JSON_UNESCAPED_UNICODE) ?: '');
        Audit::log($userId, 'application.package_generated', 'application', $applicationId, ['job_id' => $job['id']]);

        return [
            'ok' => true,
            'error' => null,
            'application' => (array) self::find($applicationId, $userId),
            'warnings' => $warnings,
            'engines' => [
                'cover_letter' => $cover['engine'],
                'resume' => $tailored['engine'],
                'match' => 'local',
            ],
        ];
    }

    /**
     * @return array{ok:bool,error:?string,status?:string,requires_action?:bool,application?:array,evidence?:array}
     */
    public static function submit(int $applicationId, int $userId, bool $automatic = false): array
    {
        $application = self::find($applicationId, $userId);
        if (!$application) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $status = (string) $application['status'];
        if (in_array($status, ['submitted', 'confirmed', 'interview', 'offer', 'rejected', 'withdrawn'], true)) {
            // Never submit the same application twice.
            return ['ok' => false, 'error' => 'already_submitted', 'application' => $application];
        }
        $job = Database::first('SELECT * FROM jobs WHERE id = ? LIMIT 1', [(int) $application['job_id']]);
        if (!$job) {
            return ['ok' => false, 'error' => 'job_missing'];
        }
        if (($job['status'] ?? 'active') === 'closed' || ($job['status'] ?? '') === 'expired') {
            self::requiresAction($applicationId, $userId, 'job_closed');
            return ['ok' => false, 'error' => 'job_closed', 'requires_action' => true];
        }

        $method = (string) ($application['method'] ?? $job['application_method'] ?? 'external');
        if ($method === 'api') {
            self::requiresAction($applicationId, $userId, 'api_not_supported');
            return ['ok' => false, 'error' => 'api_not_supported', 'requires_action' => true];
        }
        if ($method !== 'email') {
            self::requiresAction($applicationId, $userId, 'manual_required');
            return ['ok' => false, 'error' => 'manual_required', 'requires_action' => true];
        }

        $email = trim((string) ($job['application_email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::requiresAction($applicationId, $userId, 'missing_employer_email');
            return ['ok' => false, 'error' => 'missing_employer_email', 'requires_action' => true];
        }
        if (!Mailer::isConfigured() || Mailer::driver() === 'log') {
            self::requiresAction($applicationId, $userId, 'email_not_configured');
            return ['ok' => false, 'error' => 'email_not_configured', 'requires_action' => true];
        }

        if (trim((string) ($application['cover_letter'] ?? '')) === '' || self::documents($applicationId) === []) {
            $generated = self::generatePackage($applicationId, $userId);
            if (!$generated['ok']) {
                self::requiresAction($applicationId, $userId, (string) $generated['error']);
                return ['ok' => false, 'error' => $generated['error'], 'requires_action' => true];
            }
            $application = self::find($applicationId, $userId) ?? $application;
        }

        $bundle = ProfileService::load($userId);
        $profile = $bundle['profile'] ?? [];
        $candidateName = trim((string) ($profile['full_name'] ?? '')) ?: (string) Database::value('SELECT name FROM users WHERE id = ?', [$userId], 'Candidate');
        $replyTo = trim((string) ($profile['email'] ?? '')) ?: (string) Database::value('SELECT email FROM users WHERE id = ?', [$userId], '');
        $jobTitle = (string) ($job['title'] ?? 'the role');
        $company = (string) ($job['company'] ?? 'the company');
        $coverLetter = (string) $application['cover_letter'];

        $attachments = [];
        $cv = self::bestCvDocument($applicationId);
        if ($cv !== null) {
            $absolute = self::absolutePath((string) $cv['file_path']);
            if ($absolute !== null && is_file($absolute)) {
                $attachments[] = [
                    'filename' => self::safeName($candidateName) . '-CV.' . (string) $cv['format'],
                    'mime' => $cv['format'] === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'data' => (string) file_get_contents($absolute),
                ];
            }
        }
        if ($attachments === []) {
            self::requiresAction($applicationId, $userId, 'cv_missing');
            return ['ok' => false, 'error' => 'cv_missing', 'requires_action' => true];
        }

        $subject = mb_substr('Application: ' . $jobTitle . ' — ' . $candidateName, 0, 180);
        $html = self::letterHtml($coverLetter)
            . '<p style="margin-top:18px;color:#5b6f6b;font-size:13px">'
            . e(__('application.email_sent_via')) . ' — ' . e((string) Database::value('SELECT name FROM users WHERE id = ?', [$userId], ''))
            . (!empty($replyTo) ? ' &lt;' . e($replyTo) . '&gt;' : '')
            . '</p>';

        $result = Mailer::send($email, $subject, $html, $coverLetter, $attachments, $replyTo !== '' ? $replyTo : null);

        $evidence = [
            'channel' => 'email',
            'driver' => $result['driver'],
            'smtp_response' => mb_substr($result['response'], 0, 1000),
            'message_id' => $result['message_id'],
            'to' => $email,
            'subject' => $subject,
            'sent_at' => now(),
            'confirmation' => $result['ok'] ? 'mail_server_accepted' : 'not_sent',
            'note' => $result['ok']
                ? 'The mail server accepted the message. This proves delivery to the server, not that the employer opened or processed it.'
                : (string) $result['error'],
        ];

        if (!$result['ok']) {
            Database::update('applications', [
                'status' => 'failed',
                'failure_reason' => mb_substr((string) $result['error'], 0, 2000),
                'submission_evidence' => json_encode($evidence, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ], 'id = ? AND user_id = ?', [$applicationId, $userId]);
            self::log($applicationId, $userId, 'submit', 'failed', (string) $result['error'], mb_substr($result['response'], 0, 1000));
            Audit::log($userId, 'application.submit_failed', 'application', $applicationId, ['error' => $result['error']]);
            return ['ok' => false, 'error' => 'send_failed', 'evidence' => $evidence];
        }

        Database::update('applications', [
            'status' => 'submitted',
            'method' => 'email',
            'submitted_at' => now(),
            'failure_reason' => null,
            'external_reference' => mb_substr($result['message_id'], 0, 190),
            'submission_evidence' => json_encode($evidence, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => now(),
        ], 'id = ? AND user_id = ?', [$applicationId, $userId]);

        self::log($applicationId, $userId, 'submit', 'success', 'Application emailed to employer', mb_substr($result['response'], 0, 1000));
        Audit::log($userId, 'application.submitted', 'application', $applicationId, ['job_id' => $job['id'], 'channel' => 'email']);
        NotificationService::notify(
            $userId,
            'application',
            __('application.notify_sent_title', ['title' => $jobTitle, 'company' => $company]),
            __('application.notify_sent_body'),
            '/applications/' . $applicationId,
            true
        );

        return [
            'ok' => true,
            'error' => null,
            'status' => 'submitted',
            'application' => (array) self::find($applicationId, $userId),
            'evidence' => $evidence,
        ];
    }

    public static function markConfirmed(int $applicationId, int $userId): bool
    {
        $application = self::find($applicationId, $userId);
        if (!$application) {
            return false;
        }
        Database::update('applications', [
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'updated_at' => now(),
        ], 'id = ? AND user_id = ?', [$applicationId, $userId]);
        self::log($applicationId, $userId, 'confirm', 'success', 'Candidate confirmed the employer received the application');
        Audit::log($userId, 'application.confirmed', 'application', $applicationId);
        return true;
    }

    public static function updateStatus(int $applicationId, int $userId, string $status): bool
    {
        if (!array_key_exists($status, self::statuses())) {
            return false;
        }
        $application = self::find($applicationId, $userId);
        if (!$application) {
            return false;
        }
        $update = ['status' => $status, 'updated_at' => now()];
        if ($status === 'confirmed' && empty($application['confirmed_at'])) {
            $update['confirmed_at'] = now();
        }
        Database::update('applications', $update, 'id = ? AND user_id = ?', [$applicationId, $userId]);
        self::log($applicationId, $userId, 'status', $status, 'Status changed to ' . $status);
        Audit::log($userId, 'application.status_changed', 'application', $applicationId, ['status' => $status]);
        return true;
    }

    public static function log(int $applicationId, int $userId, string $action, string $status, string $message = '', string $snippet = ''): void
    {
        try {
            Database::insert('application_logs', [
                'application_id' => $applicationId,
                'user_id' => $userId,
                'action' => mb_substr($action, 0, 40),
                'status' => mb_substr($status, 0, 30),
                'message' => $message !== '' ? mb_substr($message, 0, 2000) : null,
                'response_snippet' => $snippet !== '' ? mb_substr($snippet, 0, 2000) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Logging must not break the application flow.
        }
    }

    /** @return array<int,array<string,mixed>> */
    public static function documents(int $applicationId): array
    {
        return Database::select('SELECT * FROM application_documents WHERE application_id = ? ORDER BY id ASC', [$applicationId]);
    }

    public static function documentForUser(int $documentId, int $userId): ?array
    {
        return Database::first(
            'SELECT d.*, a.user_id FROM application_documents d JOIN applications a ON a.id = d.application_id WHERE d.id = ? AND a.user_id = ? LIMIT 1',
            [$documentId, $userId]
        );
    }

    public static function absolutePath(string $relative): ?string
    {
        $relative = str_replace('\\', '/', $relative);
        if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '/')) {
            return null;
        }
        $path = STORAGE_PATH . '/private/' . ltrim($relative, '/');
        $real = realpath($path);
        $root = realpath(STORAGE_PATH . '/private');
        if ($real === false || $root === false || !str_starts_with($real, $root)) {
            // Allow a not-yet-created file only when its directory is inside the root.
            $dir = realpath(dirname($path));
            if ($dir === false || !str_starts_with($dir, $root)) {
                return null;
            }
            return $path;
        }
        return $real;
    }

    public static function bestCvDocument(int $applicationId): ?array
    {
        $docs = Database::select(
            "SELECT * FROM application_documents WHERE application_id = ? AND type = 'cv' ORDER BY CASE format WHEN 'pdf' THEN 0 ELSE 1 END, id ASC",
            [$applicationId]
        );
        foreach ($docs as $doc) {
            $absolute = self::absolutePath((string) $doc['file_path']);
            if ($absolute !== null && is_file($absolute)) {
                return $doc;
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ helpers

    private static function saveTailoredResume(int $userId, int $applicationId, array $job, array $content, array $tailored): int
    {
        $payload = json_encode([
            'content' => $content,
            'notes' => $tailored['notes'] ?? [],
            'engine' => $tailored['engine'] ?? 'local',
            'job_id' => (int) ($job['id'] ?? 0),
            'application_id' => $applicationId,
            'generated_at' => now(),
        ], JSON_UNESCAPED_UNICODE);
        $title = mb_substr('CV — ' . (string) ($job['title'] ?? '') . ' — ' . (string) ($job['company'] ?? ''), 0, 190);
        $application = self::find($applicationId, $userId);
        $existingId = (int) ($application['resume_id'] ?? 0);
        if ($existingId > 0) {
            $existing = Database::first('SELECT * FROM user_resumes WHERE id = ? AND user_id = ? LIMIT 1', [$existingId, $userId]);
            if ($existing && ($existing['source'] ?? '') === 'generated') {
                Database::update('user_resumes', [
                    'title' => $title,
                    'content_json' => $payload,
                    'updated_at' => now(),
                ], 'id = ?', [$existingId]);
                return $existingId;
            }
        }
        return Database::insert('user_resumes', [
            'user_id' => $userId,
            'title' => $title,
            'is_default' => 0,
            'source' => 'generated',
            'content_json' => $payload,
            'template' => 'classic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private static function requiresAction(int $applicationId, int $userId, string $reason): void
    {
        Database::update('applications', [
            'status' => 'requires_action',
            'failure_reason' => $reason,
            'updated_at' => now(),
        ], 'id = ? AND user_id = ?', [$applicationId, $userId]);
        self::log($applicationId, $userId, 'submit', 'requires_action', $reason);
    }

    private static function clearDocuments(int $applicationId): void
    {
        foreach (self::documents($applicationId) as $doc) {
            $absolute = self::absolutePath((string) $doc['file_path']);
            if ($absolute !== null && is_file($absolute)) {
                @unlink($absolute);
            }
        }
        Database::delete('application_documents', 'application_id = ?', [$applicationId]);
    }

    private static function storageDir(int $userId, int $applicationId): string
    {
        $dir = STORAGE_PATH . '/private/applications/' . $userId . '/' . $applicationId;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create the private storage directory');
        }
        return $dir;
    }

    private static function relativePath(int $userId, int $applicationId): string
    {
        return 'applications/' . $userId . '/' . $applicationId;
    }

    private static function writeFile(string $path, string $data): void
    {
        if (@file_put_contents($path, $data, LOCK_EX) === false) {
            throw new \RuntimeException('Could not write ' . basename($path));
        }
        @chmod($path, 0640);
    }

    private static function safeName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9\-_ ]+/u', '', $name) ?? 'Candidate';
        $name = trim(preg_replace('/\s+/', '-', $name) ?? 'Candidate');
        return $name !== '' ? mb_substr($name, 0, 60) : 'Candidate';
    }

    private static function letterHtml(string $text): string
    {
        $paragraphs = preg_split('/\n{2,}/', trim($text)) ?: [];
        $html = '';
        foreach ($paragraphs as $paragraph) {
            $html .= '<p style="margin:0 0 14px">' . nl2br(e($paragraph)) . '</p>';
        }
        return $html !== '' ? $html : '<p>' . e($text) . '</p>';
    }
}
