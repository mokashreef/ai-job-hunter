<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Request;
use App\Services\ApplicationService;
use App\Services\MatchService;
use App\Services\ProfileService;
use App\Support\Csv;
use App\Support\FollowUpFilter;
use App\Support\Ical;

final class ApplicationController extends Controller
{
    private const EXPORT_LIMIT = 5000;

    public function index(Request $request): void
    {
        $userId = $this->userId();
        [$whereSql, $params, $status, $q, $followUp] = $this->filterQuery($request, $userId);
        $total = (int) Database::value(
            'SELECT COUNT(*) FROM applications a JOIN jobs j ON j.id = a.job_id WHERE ' . $whereSql,
            $params,
            0
        );
        $pagination = $this->paginate($total, 15, max(1, (int) $request->input('page', 1)));
        $rows = Database::select(
            'SELECT a.*, j.title, j.company, j.location, j.is_remote, j.original_url, j.application_method,'
            . ' j.published_at, j.status AS job_status, s.name AS source_name, s.slug AS source_slug'
            . ' FROM applications a JOIN jobs j ON j.id = a.job_id'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . ' WHERE ' . $whereSql
            . ' ORDER BY COALESCE(a.updated_at, a.created_at) DESC, a.id DESC'
            . ' LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset'],
            $params
        );
        $counts = [];
        foreach (Database::select('SELECT status, COUNT(*) AS total FROM applications WHERE user_id = ? GROUP BY status', [$userId]) as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }
        $this->view('applications/index', [
            'title' => __('applications.title'),
            'applications' => $rows,
            'counts' => $counts,
            'total' => $total,
            'pagination' => $pagination,
            'filters' => ['status' => $status, 'q' => $q, 'follow_up' => $followUp],
            'statuses' => ApplicationService::statuses(),
        ], 'layouts/app');
    }

    /**
     * @return array{0:string,1:array<int,string>,2:string,3:string,4:string}
     */
    private function filterQuery(Request $request, int $userId): array
    {
        $status = (string) $request->input('status', '');
        $q = trim((string) $request->input('q', ''));
        $followUp = FollowUpFilter::normalize((string) $request->input('follow_up', ''));
        $where = ['a.user_id = ?'];
        $params = [$userId];
        if ($status !== '' && array_key_exists($status, ApplicationService::statuses())) {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 120), '%_\\') . '%';
            $where[] = '(LOWER(j.title) LIKE ? OR LOWER(j.company) LIKE ?)';
            array_push($params, mb_strtolower($like), mb_strtolower($like));
        }
        $followCondition = FollowUpFilter::condition($followUp, gmdate('Y-m-d'));
        if ($followCondition !== null) {
            $where[] = $followCondition[0];
            array_push($params, ...$followCondition[1]);
        }
        return [implode(' AND ', $where), $params, $status, $q, $followUp];
    }

    public function export(Request $request): never
    {
        $userId = $this->userId();
        [$whereSql, $params] = $this->filterQuery($request, $userId);
        $rows = Database::select(
            'SELECT a.*, j.title, j.company, j.location, j.is_remote, j.original_url, j.source_id,'
            . ' s.name AS source_name'
            . ' FROM applications a JOIN jobs j ON j.id = a.job_id'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . ' WHERE ' . $whereSql
            . ' ORDER BY COALESCE(a.updated_at, a.created_at) DESC, a.id DESC'
            . ' LIMIT ' . self::EXPORT_LIMIT,
            $params
        );

        $remoteKeys = ['remote', 'hybrid', 'onsite', 'unknown'];
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="applications-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');

        echo Csv::BOM;
        echo Csv::row([
            __('common.title'),
            __('common.company'),
            __('common.location'),
            __('applications.export_mode'),
            __('common.status'),
            __('applications.score'),
            __('applications.follow_up'),
            __('common.created'),
            __('common.updated'),
            __('applications.export_source'),
            __('applications.export_url'),
            __('common.notes'),
        ]);
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            $remote = (string) ($row['is_remote'] ?? 'unknown');
            $remote = in_array($remote, $remoteKeys, true) ? $remote : 'unknown';
            echo Csv::row([
                (string) ($row['title'] ?? ''),
                (string) ($row['company'] ?? ''),
                (string) ($row['location'] ?? ''),
                __('remote.' . $remote),
                $status !== '' ? __('status.' . $status) : '',
                $row['match_score'] !== null ? (int) $row['match_score'] : '',
                (string) ($row['follow_up_at'] ?? ''),
                (string) ($row['created_at'] ?? ''),
                (string) ($row['updated_at'] ?? ''),
                (string) ($row['source_name'] ?? ''),
                (string) ($row['original_url'] ?? ''),
                (string) ($row['notes'] ?? ''),
            ]);
        }
        Audit::log($userId, 'applications.exported', 'user', $userId, ['count' => count($rows)]);
        exit;
    }

    public function calendar(Request $request): never
    {
        $userId = $this->userId();
        $rows = Database::select(
            'SELECT a.id, a.follow_up_at, a.notes, j.title, j.company'
            . ' FROM applications a JOIN jobs j ON j.id = a.job_id'
            . " WHERE a.user_id = ? AND a.follow_up_at IS NOT NULL AND a.follow_up_at != ''"
            . ' ORDER BY a.follow_up_at ASC, a.id ASC LIMIT ' . self::EXPORT_LIMIT,
            [$userId]
        );
        $base = rtrim((string) config('app.url', 'https://aijob.code-elta6ur.net'), '/');
        $host = (string) (parse_url($base, PHP_URL_HOST) ?: 'aijob.local');
        $events = [];
        foreach ($rows as $row) {
            $url = $base . '/applications/' . (int) $row['id'];
            $notes = trim((string) ($row['notes'] ?? ''));
            $events[] = [
                'uid' => 'follow-up-' . (int) $row['id'] . '@' . $host,
                'date' => (string) $row['follow_up_at'],
                'summary' => __('applications.follow_up_summary', [
                    'title' => (string) ($row['title'] ?? ''),
                    'company' => (string) ($row['company'] ?? ''),
                ]),
                'description' => $notes !== '' ? $notes : __('applications.follow_up_description', ['url' => $url]),
                'url' => $url,
            ];
        }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="follow-ups.ics"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo Ical::build($events, __('applications.follow_up_calendar'));
        exit;
    }

    public function store(Request $request, string $id): never
    {
        $userId = $this->userId();
        $job = Database::first('SELECT * FROM jobs WHERE id = ? LIMIT 1', [(int) $id]);
        if ($job === null) {
            abort(404);
        }
        if (!in_array((string) ($job['status'] ?? ''), ['active', 'unknown'], true)) {
            $this->fail(__('applications.job_closed'), '/jobs/' . (int) $job['id']);
        }
        $existing = Database::first('SELECT * FROM applications WHERE user_id = ? AND job_id = ? LIMIT 1', [$userId, (int) $job['id']]);
        if ($existing !== null) {
            $this->success(__('applications.already_saved'), '/applications/' . (int) $existing['id']);
        }
        $match = MatchService::cachedFor($userId, (int) $job['id']);
        $application = ApplicationService::ensure($userId, (int) $job['id'], $match['score'] ?? null);
        Audit::log($userId, 'application.saved', 'application', (int) $application['id'], ['job_id' => (int) $job['id']]);

        $generated = ApplicationService::generatePackage((int) $application['id'], $userId);
        if (!$generated['ok']) {
            $messages = [
                'profile_incomplete' => __('applications.profile_incomplete'),
                'locked_status' => __('errors.generic'),
                'job_missing' => __('applications.job_missing'),
            ];
            $message = $messages[(string) ($generated['error'] ?? '')] ?? __('errors.generic_try_again');
            $this->fail($message, '/profile');
        }
        \App\Core\Session::flash('success', __('applications.package_ready'));
        foreach ((array) ($generated['warnings'] ?? []) as $warning) {
            if ($warning === 'cover_letter_fallback') {
                \App\Core\Session::flash('info', __('applications.ai_fallback_letter'));
            } elseif ($warning === 'resume_fallback') {
                \App\Core\Session::flash('info', __('applications.ai_fallback_resume'));
            } elseif ($warning === 'document_error') {
                \App\Core\Session::flash('error', __('applications.document_error'));
            }
        }
        redirect('/applications/' . (int) $application['id']);
    }

    public function show(Request $request, string $id): void
    {
        $userId = $this->userId();
        $application = ApplicationService::find((int) $id, $userId);
        if ($application === null) {
            abort(404);
        }
        $job = Database::first(
            'SELECT j.*, s.name AS source_name, s.slug AS source_slug FROM jobs j'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id WHERE j.id = ? LIMIT 1',
            [(int) $application['job_id']]
        );
        $match = $job !== null ? MatchService::cachedFor($userId, (int) $job['id']) : null;
        if ($match === null && $job !== null) {
            $match = MatchService::forJob($userId, $job);
        }
        $documents = ApplicationService::documents((int) $application['id']);
        $logs = Database::select('SELECT * FROM application_logs WHERE application_id = ? ORDER BY id DESC LIMIT 40', [(int) $application['id']]);
        $answers = json_decode((string) ($application['answers_json'] ?? '[]'), true);
        $evidence = json_decode((string) ($application['submission_evidence'] ?? '{}'), true);
        $this->view('applications/show', [
            'title' => __('applications.detail_title'),
            'application' => $application,
            'job' => $job,
            'match' => $match,
            'documents' => $documents,
            'logs' => $logs,
            'answers' => is_array($answers) ? $answers : [],
            'evidence' => is_array($evidence) ? $evidence : [],
            'statuses' => ApplicationService::statuses(),
            'mailConfigured' => \App\Core\Mailer::isConfigured() && \App\Core\Mailer::driver() !== 'log',
        ], 'layouts/app');
    }

    public function generate(Request $request, string $id): never
    {
        $userId = $this->userId();
        $result = ApplicationService::generatePackage((int) $id, $userId);
        if (!$result['ok']) {
            $message = match ((string) ($result['error'] ?? '')) {
                'profile_incomplete' => __('applications.profile_incomplete'),
                'job_missing' => __('applications.job_missing'),
                'locked_status' => __('applications.locked'),
                default => __('errors.generic_try_again'),
            };
            $this->fail($message, '/applications/' . (int) $id);
        }
        \App\Core\Session::flash('success', __('applications.regenerated'));
        redirect('/applications/' . (int) $id);
    }

    public function submit(Request $request, string $id): never
    {
        $userId = $this->userId();
        $result = ApplicationService::submit((int) $id, $userId);
        if (($result['ok'] ?? false) === true) {
            \App\Core\Session::flash('success', __('applications.submitted'));
            redirect('/applications/' . (int) $id);
        }
        $error = (string) ($result['error'] ?? 'unknown');
        $message = match ($error) {
            'already_submitted' => __('applications.already_submitted'),
            'job_closed' => __('applications.job_closed'),
            'api_not_supported' => __('applications.api_not_supported'),
            'manual_required' => __('applications.manual_required'),
            'missing_employer_email' => __('applications.missing_email'),
            'email_not_configured' => __('applications.email_not_configured'),
            'cv_missing' => __('applications.cv_missing'),
            'send_failed' => __('applications.send_failed'),
            default => __('applications.submit_blocked'),
        };
        \App\Core\Session::flash(($result['requires_action'] ?? false) ? 'info' : 'error', $message);
        redirect('/applications/' . (int) $id);
    }

    public function confirm(Request $request, string $id): never
    {
        $userId = $this->userId();
        if (!ApplicationService::markConfirmed((int) $id, $userId)) {
            abort(404);
        }
        $this->success(__('applications.confirmed'), '/applications/' . (int) $id);
    }

    public function updateStatus(Request $request, string $id): never
    {
        $userId = $this->userId();
        $status = (string) $request->input('status', '');
        if (!ApplicationService::updateStatus((int) $id, $userId, $status)) {
            $this->fail(__('errors.generic'), '/applications/' . (int) $id);
        }
        $this->success(__('applications.status_updated'), '/applications/' . (int) $id);
    }

    public function updateNotes(Request $request, string $id): never
    {
        $userId = $this->userId();
        $application = ApplicationService::find((int) $id, $userId);
        if ($application === null) {
            abort(404);
        }
        $notes = \App\Core\Validator::sanitizeMultiline((string) $request->input('notes', ''), 8000);
        $followUp = trim((string) $request->input('follow_up_at', ''));
        $followUpDate = $followUp !== '' && strtotime($followUp) !== false ? gmdate('Y-m-d', (int) strtotime($followUp)) : null;
        Database::update('applications', [
            'notes' => $notes !== '' ? $notes : null,
            'follow_up_at' => $followUpDate,
            'updated_at' => now(),
        ], 'id = ? AND user_id = ?', [(int) $application['id'], $userId]);
        $this->success(__('applications.notes_saved'), '/applications/' . (int) $application['id'] . '#notes');
    }

    public function delete(Request $request, string $id): never
    {
        $userId = $this->userId();
        $application = ApplicationService::find((int) $id, $userId);
        if ($application === null) {
            abort(404);
        }
        foreach (ApplicationService::documents((int) $application['id']) as $doc) {
            $path = ApplicationService::absolutePath((string) $doc['file_path']);
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
        Database::delete('applications', 'id = ? AND user_id = ?', [(int) $application['id'], $userId]);
        Audit::log($userId, 'application.deleted', 'application', (int) $application['id'], ['job_id' => (int) $application['job_id']]);
        $this->success(__('applications.deleted'), '/applications');
    }

    public function downloadDocument(Request $request, string $id, string $documentId): never
    {
        $userId = $this->userId();
        $application = ApplicationService::find((int) $id, $userId);
        $document = ApplicationService::documentForUser((int) $documentId, $userId);
        if ($application === null || $document === null || (int) $document['application_id'] !== (int) $application['id']) {
            abort(404);
        }
        $path = ApplicationService::absolutePath((string) $document['file_path']);
        if ($path === null || !is_file($path)) {
            abort(404);
        }
        $format = (string) $document['format'];
        $mime = match ($format) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            default => 'text/plain',
        };
        $name = 'application-' . (int) $application['id'] . '-' . (string) $document['type'] . '.' . $format;
        $this->streamFile($path, $name, $mime);
    }

    public function coverLetter(Request $request, string $id): never
    {
        $userId = $this->userId();
        $application = ApplicationService::find((int) $id, $userId);
        if ($application === null || trim((string) $application['cover_letter']) === '') {
            abort(404);
        }
        $content = (string) $application['cover_letter'];
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="cover-letter-' . (int) $application['id'] . '.txt"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        echo $content;
        exit;
    }
}
