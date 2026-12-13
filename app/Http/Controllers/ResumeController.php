<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Services\ProfileService;
use App\Services\ResumeDocumentService;

final class ResumeController extends Controller
{
    public function index(): void
    {
        $userId = $this->userId();
        $resumes = Database::select('SELECT * FROM user_resumes WHERE user_id = ? ORDER BY is_default DESC, id DESC', [$userId]);
        $bundle = ProfileService::load($userId);
        $this->view('resumes/index', [
            'title' => __('resumes.title'),
            'resumes' => $resumes,
            'bundle' => $bundle,
            'minimum' => ProfileService::hasMinimumProfile($bundle),
        ], 'layouts/app');
    }

    public function generate(Request $request): never
    {
        $userId = $this->userId();
        $bundle = ProfileService::load($userId);
        if (!ProfileService::hasMinimumProfile($bundle)) {
            $this->fail(__('resumes.profile_incomplete'), '/profile');
        }
        $format = (string) $request->input('format', 'pdf') === 'docx' ? 'docx' : 'pdf';
        $content = ResumeDocumentService::build($bundle);
        if ($format === 'pdf' && ResumeDocumentService::hasNonLatin($content)) {
            $format = 'docx';
            \App\Core\Session::flash('info', __('resumes.arabic_docx'));
        }
        try {
            $binary = $format === 'pdf' ? ResumeDocumentService::toPdf($content) : ResumeDocumentService::toDocx($content);
        } catch (\Throwable $e) {
            $this->fail(__('resumes.generate_failed') . ' ' . $e->getMessage(), '/resumes');
        }
        $dir = STORAGE_PATH . '/private/resumes/' . $userId;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            $this->fail(__('errors.generic'), '/resumes');
        }
        $filename = 'cv-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $format;
        if (@file_put_contents($dir . '/' . $filename, $binary, LOCK_EX) === false) {
            $this->fail(__('resumes.generate_failed'), '/resumes');
        }
        @chmod($dir . '/' . $filename, 0640);
        $hasDefault = Database::count('user_resumes', 'user_id = ? AND is_default = 1', [$userId]) > 0;
        Database::insert('user_resumes', [
            'user_id' => $userId,
            'title' => mb_substr(__('resumes.generated_title') . ' — ' . gmdate('Y-m-d H:i'), 0, 190),
            'is_default' => $hasDefault ? 0 : 1,
            'source' => 'generated',
            'file_path' => 'resumes/' . $userId . '/' . $filename,
            'content_json' => json_encode(['content' => $content, 'format' => $format, 'generated_at' => now()], JSON_UNESCAPED_UNICODE),
            'template' => 'classic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \App\Core\Audit::log($userId, 'resume.generated', 'user', $userId, ['format' => $format]);
        $this->success(__('resumes.generated', ['format' => strtoupper($format)]), '/resumes');
    }

    public function download(Request $request, string $id, string $format): never
    {
        $userId = $this->userId();
        $resume = Database::first('SELECT * FROM user_resumes WHERE id = ? AND user_id = ? LIMIT 1', [(int) $id, $userId]);
        if ($resume === null) {
            abort(404);
        }
        $format = $format === 'docx' ? 'docx' : 'pdf';
        $nameBase = preg_replace('/[^A-Za-z0-9\-_ ]+/u', '', (string) (ProfileService::load($userId)['profile']['full_name'] ?? 'Candidate')) ?: 'Candidate';
        $nameBase = trim(preg_replace('/\s+/', '-', $nameBase) ?: 'Candidate');

        $storedPath = $this->absolute((string) ($resume['file_path'] ?? ''));
        $payload = json_decode((string) ($resume['content_json'] ?? '{}'), true) ?: [];

        if (($resume['source'] ?? '') === 'imported' && $storedPath !== null && is_file($storedPath)) {
            $extension = strtolower((string) pathinfo($storedPath, PATHINFO_EXTENSION));
            $mime = match ($extension) {
                'pdf' => 'application/pdf',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                default => 'text/plain',
            };
            $this->streamFile($storedPath, $nameBase . '-CV.' . $extension, $mime);
        }

        $content = $payload['content'] ?? null;
        if (!is_array($content)) {
            $content = ResumeDocumentService::build(ProfileService::load($userId));
        }
        if ($format === 'pdf' && ResumeDocumentService::hasNonLatin($content)) {
            $format = 'docx';
        }
        try {
            if ($format === 'pdf') {
                $this->streamFileFromString(
                    ResumeDocumentService::toPdf($content),
                    $nameBase . '-CV.pdf',
                    'application/pdf'
                );
            }
            $this->streamFileFromString(
                ResumeDocumentService::toDocx($content),
                $nameBase . '-CV.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
            );
        } catch (\Throwable) {
            $this->fail(__('resumes.download_failed'), '/resumes');
        }
    }

    public function makeDefault(Request $request, string $id): never
    {
        $userId = $this->userId();
        $resume = Database::first('SELECT id FROM user_resumes WHERE id = ? AND user_id = ? LIMIT 1', [(int) $id, $userId]);
        if ($resume === null) {
            abort(404);
        }
        Database::update('user_resumes', ['is_default' => 0], 'user_id = ?', [$userId]);
        Database::update('user_resumes', ['is_default' => 1, 'updated_at' => now()], 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->success(__('resumes.default_set'), '/resumes');
    }

    public function delete(Request $request, string $id): never
    {
        $userId = $this->userId();
        $resume = Database::first('SELECT * FROM user_resumes WHERE id = ? AND user_id = ? LIMIT 1', [(int) $id, $userId]);
        if ($resume === null) {
            abort(404);
        }
        $path = $this->absolute((string) ($resume['file_path'] ?? ''));
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
        Database::delete('user_resumes', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        if ((int) ($resume['is_default'] ?? 0) === 1) {
            $next = Database::first('SELECT id FROM user_resumes WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$userId]);
            if ($next !== null) {
                Database::update('user_resumes', ['is_default' => 1], 'id = ?', [(int) $next['id']]);
            }
        }
        $this->success(__('resumes.deleted'), '/resumes');
    }

    private function absolute(string $relative): ?string
    {
        $relative = str_replace('\\', '/', $relative);
        if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '/')) {
            return null;
        }
        $root = realpath(STORAGE_PATH . '/private');
        $path = STORAGE_PATH . '/private/' . $relative;
        $real = realpath($path);
        if ($real !== false && $root !== false && str_starts_with($real, $root)) {
            return $real;
        }
        return null;
    }

    private function streamFileFromString(string $content, string $name, string $mime): never
    {
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._\-]/', '_', $name) . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        echo $content;
        exit;
    }
}
