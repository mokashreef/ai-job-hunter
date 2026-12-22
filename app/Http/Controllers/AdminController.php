<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Queue;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ApplicationService;
use App\Services\CronRunner;
use App\Services\JobIngestionService;
use App\Services\SystemService;
use App\Support\AdminApplicationFilter;
use App\Support\Csv;

final class AdminController extends Controller
{
    public function dashboard(): void
    {
        $dayAgo = gmdate('Y-m-d H:i:s', time() - 86400);
        $stats = [
            'users' => Database::count('users'),
            'active_users' => Database::count('users', "status = 'active'"),
            'jobs' => Database::count('jobs', "status = 'active'"),
            'new_jobs' => Database::count('jobs', 'collected_at >= ?', [$dayAgo]),
            'applications' => Database::count('applications'),
            'submitted' => Database::count('applications', "status IN ('submitted','confirmed','interview','offer')"),
            'prepared' => Database::count('applications', "status IN ('prepared','saved','requires_action')"),
            'source_errors' => Database::count('job_sources', "last_status = 'error'"),
            'cron_failures' => Database::count('cron_logs', "status = 'failed' AND started_at >= ?", [$dayAgo]),
            'queue' => Queue::size(),
            'failed_jobs' => Database::count('failed_jobs'),
        ];
        $recentUsers = Database::select('SELECT id, name, email, role, status, created_at, last_login_at FROM users ORDER BY id DESC LIMIT 8');
        $recentApplications = Database::select(
            'SELECT a.*, u.name AS user_name, j.title, j.company FROM applications a'
            . ' JOIN users u ON u.id = a.user_id JOIN jobs j ON j.id = a.job_id'
            . ' ORDER BY a.id DESC LIMIT 8'
        );
        $sources = Database::select('SELECT * FROM job_sources ORDER BY enabled DESC, name ASC');
        $cron = Database::select('SELECT * FROM cron_logs ORDER BY id DESC LIMIT 12');
        $this->view('admin/dashboard', [
            'title' => __('admin.dashboard'),
            'stats' => $stats,
            'recentUsers' => $recentUsers,
            'recentApplications' => $recentApplications,
            'sources' => $sources,
            'cron' => $cron,
        ], 'layouts/admin');
    }

    public function users(Request $request): void
    {
        $q = trim((string) $request->input('q', ''));
        $status = (string) $request->input('status', '');
        $role = (string) $request->input('role', '');
        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 120), '%_\\') . '%';
            $where[] = '(LOWER(u.name) LIKE ? OR LOWER(u.email) LIKE ?)';
            array_push($params, mb_strtolower($like), mb_strtolower($like));
        }
        if (in_array($status, ['active', 'suspended'], true)) {
            $where[] = 'u.status = ?';
            $params[] = $status;
        }
        if (in_array($role, ['user', 'admin'], true)) {
            $where[] = 'u.role = ?';
            $params[] = $role;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*) FROM users u WHERE ' . $whereSql, $params, 0);
        $pagination = $this->paginate($total, 25, max(1, (int) $request->input('page', 1)));
        $users = Database::select(
            'SELECT u.*, (SELECT COUNT(*) FROM applications a WHERE a.user_id = u.id) AS app_count,'
            . ' (SELECT COUNT(*) FROM job_match_results m WHERE m.user_id = u.id) AS match_count,'
            . ' p.headline FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id'
            . ' WHERE ' . $whereSql . ' ORDER BY u.id DESC LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset'],
            $params
        );
        $this->view('admin/users', [
            'title' => __('admin.users'),
            'users' => $users,
            'pagination' => $pagination,
            'filters' => ['q' => $q, 'status' => $status, 'role' => $role],
        ], 'layouts/admin');
    }

    public function userStatus(Request $request, string $id): never
    {
        $target = Database::first('SELECT * FROM users WHERE id = ?', [(int) $id]);
        if ($target === null) {
            abort(404);
        }
        $status = (string) $request->input('status', '');
        if (!in_array($status, ['active', 'suspended'], true)) {
            $this->fail(__('errors.generic'), '/admin/users');
        }
        if ((int) $target['id'] === $this->userId() && $status !== 'active') {
            $this->fail(__('admin.cannot_suspend_self'), '/admin/users');
        }
        Database::update('users', [
            'status' => $status,
            'sessions_version' => (int) $target['sessions_version'] + 1,
            'updated_at' => now(),
        ], 'id = ?', [(int) $target['id']]);
        if ($status !== 'active') {
            Database::delete('user_sessions', 'user_id = ?', [(int) $target['id']]);
        }
        Audit::log($this->userId(), 'admin.user_status', 'user', (int) $target['id'], ['status' => $status]);
        $this->success(__('admin.user_updated'), '/admin/users');
    }

    public function userRole(Request $request, string $id): never
    {
        $target = Database::first('SELECT * FROM users WHERE id = ?', [(int) $id]);
        if ($target === null) {
            abort(404);
        }
        $role = (string) $request->input('role', '');
        if (!in_array($role, ['user', 'admin'], true)) {
            $this->fail(__('errors.generic'), '/admin/users');
        }
        if ($role === 'user' && (string) $target['role'] === 'admin') {
            $admins = Database::count('users', "role = 'admin' AND status = 'active'");
            if ($admins <= 1) {
                $this->fail(__('admin.last_admin'), '/admin/users');
            }
            if ((int) $target['id'] === $this->userId()) {
                $this->fail(__('admin.cannot_demote_self'), '/admin/users');
            }
        }
        Database::update('users', ['role' => $role, 'updated_at' => now()], 'id = ?', [(int) $target['id']]);
        Audit::log($this->userId(), 'admin.user_role', 'user', (int) $target['id'], ['role' => $role]);
        $this->success(__('admin.user_updated'), '/admin/users');
    }

    public function revokeUserSessions(Request $request, string $id): never
    {
        $target = Database::first('SELECT * FROM users WHERE id = ?', [(int) $id]);
        if ($target === null) {
            abort(404);
        }
        Database::update('users', [
            'sessions_version' => (int) $target['sessions_version'] + 1,
            'updated_at' => now(),
        ], 'id = ?', [(int) $target['id']]);
        Database::delete('user_sessions', 'user_id = ?', [(int) $target['id']]);
        Audit::log($this->userId(), 'admin.user_sessions_revoked', 'user', (int) $target['id']);
        if ((int) $target['id'] === $this->userId()) {
            Auth::logout();
            redirect('/login');
        }
        $this->success(__('admin.sessions_revoked'), '/admin/users');
    }

    public function jobs(Request $request): void
    {
        $q = trim((string) $request->input('q', ''));
        $status = (string) $request->input('status', '');
        $source = (string) $request->input('source', '');
        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 120), '%_\\') . '%';
            $where[] = '(LOWER(j.title) LIKE ? OR LOWER(j.company) LIKE ?)';
            array_push($params, mb_strtolower($like), mb_strtolower($like));
        }
        if (in_array($status, ['active', 'closed', 'expired', 'unknown'], true)) {
            $where[] = 'j.status = ?';
            $params[] = $status;
        }
        if ($source !== '') {
            $where[] = 's.slug = ?';
            $params[] = $source;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*) FROM jobs j LEFT JOIN job_sources s ON s.id = j.source_id WHERE ' . $whereSql, $params, 0);
        $pagination = $this->paginate($total, 30, max(1, (int) $request->input('page', 1)));
        $jobs = Database::select(
            'SELECT j.*, s.name AS source_name, s.slug AS source_slug FROM jobs j'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . ' WHERE ' . $whereSql . ' ORDER BY j.id DESC LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset'],
            $params
        );
        $sources = Database::select('SELECT slug, name FROM job_sources ORDER BY name ASC');
        $this->view('admin/jobs', [
            'title' => __('admin.jobs'),
            'jobs' => $jobs,
            'pagination' => $pagination,
            'sources' => $sources,
            'filters' => ['q' => $q, 'status' => $status, 'source' => $source],
        ], 'layouts/admin');
    }

    public function jobStatus(Request $request, string $id): never
    {
        $job = Database::first('SELECT * FROM jobs WHERE id = ?', [(int) $id]);
        if ($job === null) {
            abort(404);
        }
        $status = (string) $request->input('status', '');
        if (!in_array($status, ['active', 'closed', 'expired', 'unknown'], true)) {
            $this->fail(__('errors.generic'), '/admin/jobs');
        }
        Database::update('jobs', ['status' => $status, 'updated_at' => now()], 'id = ?', [(int) $job['id']]);
        Audit::log($this->userId(), 'admin.job_status', 'job', (int) $job['id'], ['status' => $status]);
        $this->success(__('admin.job_updated'), '/admin/jobs');
    }

    public function deleteJob(Request $request, string $id): never
    {
        $job = Database::first('SELECT id FROM jobs WHERE id = ?', [(int) $id]);
        if ($job === null) {
            abort(404);
        }
        Database::delete('jobs', 'id = ?', [(int) $job['id']]);
        Audit::log($this->userId(), 'admin.job_deleted', 'job', (int) $job['id']);
        $this->success(__('admin.job_deleted'), '/admin/jobs');
    }

    public function sources(): void
    {
        $sources = Database::select('SELECT * FROM job_sources ORDER BY enabled DESC, name ASC');
        $this->view('admin/sources', [
            'title' => __('admin.sources'),
            'sources' => $sources,
            'tasks' => CronRunner::tasks(),
        ], 'layouts/admin');
    }

    public function runSource(Request $request, string $id): never
    {
        $source = Database::first('SELECT * FROM job_sources WHERE id = ?', [(int) $id]);
        if ($source === null) {
            abort(404);
        }
        @set_time_limit(120);
        $result = JobIngestionService::run((int) $source['id']);
        $message = sprintf(
            '%s: %s | +%d / ~%d / %d skipped%s',
            (string) $source['name'],
            $result['ok'] ? __('admin.source_ok') : __('admin.source_failed'),
            (int) $result['inserted'],
            (int) $result['updated'],
            (int) $result['skipped'],
            $result['error'] !== null ? ' — ' . $result['error'] : ''
        );
        $_SESSION['_flash_new'][$result['ok'] ? 'success' : 'error'] = $message;
        redirect('/admin/sources');
    }

    public function toggleSource(Request $request, string $id): never
    {
        $source = Database::first('SELECT * FROM job_sources WHERE id = ?', [(int) $id]);
        if ($source === null) {
            abort(404);
        }
        $enabled = (int) ($source['enabled'] ?? 1) === 1 ? 0 : 1;
        Database::update('job_sources', ['enabled' => $enabled, 'updated_at' => now()], 'id = ?', [(int) $source['id']]);
        Audit::log($this->userId(), 'admin.source_toggle', 'job_source', (int) $source['id'], ['enabled' => $enabled]);
        $this->success($enabled === 1 ? __('admin.source_enabled') : __('admin.source_disabled'), '/admin/sources');
    }

    public function applications(Request $request): void
    {
        $q = AdminApplicationFilter::normalizeQuery((string) $request->input('q', ''));
        $status = AdminApplicationFilter::normalizeStatus((string) $request->input('status', ''));
        [$whereSql, $params] = AdminApplicationFilter::where($q, $status);
        $from = ' FROM applications a JOIN users u ON u.id = a.user_id JOIN jobs j ON j.id = a.job_id WHERE ' . $whereSql;
        $total = (int) Database::value('SELECT COUNT(*)' . $from, $params, 0);
        $pagination = $this->paginate($total, 40, max(1, (int) $request->input('page', 1)));
        $rows = Database::select(
            'SELECT a.*, u.name AS user_name, u.email, j.title, j.company' . $from
            . ' ORDER BY a.id DESC LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset'],
            $params
        );
        $this->view('admin/applications', [
            'title' => __('admin.applications'),
            'applications' => $rows,
            'pagination' => $pagination,
            'filters' => ['q' => $q, 'status' => $status],
            'statuses' => ApplicationService::statuses(),
        ], 'layouts/admin');
    }

    public function cron(): void
    {
        $logs = Database::select('SELECT * FROM cron_logs ORDER BY id DESC LIMIT 60');
        $this->view('admin/cron', [
            'title' => __('admin.cron'),
            'logs' => $logs,
            'tasks' => CronRunner::tasks(),
            // The secret itself is never rendered: it stays in config/config.php (cron.secret).
            'cronUrl' => url('cron.php') . '?secret=' . str_repeat('•', 16),
        ], 'layouts/admin');
    }

    public function runCron(Request $request): never
    {
        $task = (string) $request->input('task', 'all');
        if ($task !== 'all' && !in_array($task, CronRunner::tasks(), true)) {
            $this->fail(__('admin.unknown_task'), '/admin/cron');
        }
        @set_time_limit(300);
        $results = CronRunner::run($task);
        $parts = [];
        foreach ($results as $name => $result) {
            $parts[] = $name . ': ' . (($result['ok'] ?? false) ? 'ok' : 'failed') . ' (' . (int) ($result['processed'] ?? 0) . ') ' . (string) ($result['message'] ?? '');
        }
        $_SESSION['_flash_new'][array_reduce($results, static fn (bool $ok, array $r): bool => $ok && ($r['ok'] ?? false), true) ? 'success' : 'error'] = implode(' · ', $parts);
        redirect('/admin/cron');
    }

    public function settings(): void
    {
        $rows = Database::select('SELECT * FROM system_settings ORDER BY setting_key ASC');
        $settings = [];
        foreach ($rows as $row) {
            $settings[(string) $row['setting_key']] = (string) ($row['value'] ?? '');
        }
        $this->view('admin/settings', [
            'title' => __('admin.settings'),
            'settings' => $settings,
            'mailDev' => \App\Core\Mailer::devMode(),
        ], 'layouts/admin');
    }

    public function updateSettings(Request $request): never
    {
        $siteName = Validator::sanitizeString((string) $request->input('site_name', 'AI Job Hunter'), 120);
        $retention = max(0, min(3650, (int) $request->input('job_retention_days', 60)));
        $maxApps = max(1, min(50, (int) $request->input('max_applications_per_day', 5)));
        SystemService::set('site_name', $siteName !== '' ? $siteName : 'AI Job Hunter');
        SystemService::set('job_retention_days', $retention);
        SystemService::set('max_applications_per_day', $maxApps);
        SystemService::set('registration_open', $request->boolean('registration_open') ? '1' : '0');
        SystemService::set('email_verification_required', $request->boolean('email_verification_required') ? '1' : '0');
        SystemService::set('maintenance_mode', $request->boolean('maintenance_mode') ? '1' : '0');
        Audit::log($this->userId(), 'admin.settings_updated');
        $this->success(__('admin.settings_saved'), '/admin/settings');
    }

    public function auditLog(Request $request): void
    {
        [$whereSql, $params, $q] = $this->auditFilters($request);
        $total = (int) Database::value('SELECT COUNT(*) FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE ' . $whereSql, $params, 0);
        $pagination = $this->paginate($total, 40, max(1, (int) $request->input('page', 1)));
        $logs = Database::select(
            'SELECT a.*, u.email FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id'
            . ' WHERE ' . $whereSql . ' ORDER BY a.id DESC LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset'],
            $params
        );
        $this->view('admin/audit', [
            'title' => __('admin.audit'),
            'logs' => $logs,
            'pagination' => $pagination,
            'q' => $q,
        ], 'layouts/admin');
    }

    /** @return array{0:string,1:array<int,string>,2:string} */
    private function auditFilters(Request $request): array
    {
        $q = trim((string) $request->input('q', ''));
        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 120), '%_\\') . '%';
            $where[] = '(LOWER(a.action) LIKE ? OR LOWER(a.entity) LIKE ? OR LOWER(u.email) LIKE ?)';
            array_push($params, mb_strtolower($like), mb_strtolower($like), mb_strtolower($like));
        }
        return [implode(' AND ', $where), $params, $q];
    }

    public function exportAudit(Request $request): never
    {
        $limit = 5000;
        [$whereSql, $params, $q] = $this->auditFilters($request);
        $logs = Database::select(
            'SELECT a.*, u.email FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id'
            . ' WHERE ' . $whereSql . ' ORDER BY a.id DESC LIMIT ' . $limit,
            $params
        );

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="audit-log-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');

        echo Csv::BOM;
        echo Csv::row([
            __('admin.when'),
            __('admin.action'),
            __('admin.entity'),
            __('admin.entity_id'),
            __('common.email'),
            __('admin.ip'),
            __('admin.meta'),
        ]);
        foreach ($logs as $log) {
            echo Csv::row([
                (string) ($log['created_at'] ?? ''),
                (string) ($log['action'] ?? ''),
                (string) ($log['entity'] ?? ''),
                (string) ($log['entity_id'] ?? ''),
                (string) ($log['email'] ?? ''),
                (string) ($log['ip'] ?? ''),
                (string) ($log['meta_json'] ?? ''),
            ]);
        }
        Audit::log($this->userId(), 'admin.audit_exported', 'audit_log', null, [
            'count' => count($logs),
            'query' => mb_substr($q, 0, 120),
        ]);
        exit;
    }

    public function ai(): void
    {
        $providers = Database::select('SELECT * FROM ai_providers ORDER BY id ASC');
        $usage = Database::select('SELECT provider_slug, COUNT(*) AS total FROM user_ai_settings WHERE enabled = 1 GROUP BY provider_slug');
        $byProvider = [];
        foreach ($usage as $row) {
            $byProvider[(string) $row['provider_slug']] = (int) $row['total'];
        }
        $this->view('admin/ai', [
            'title' => __('admin.ai'),
            'providers' => $providers,
            'usage' => $byProvider,
        ], 'layouts/admin');
    }

    public function toggleProvider(Request $request, string $id): never
    {
        $provider = Database::first('SELECT * FROM ai_providers WHERE id = ?', [(int) $id]);
        if ($provider === null) {
            abort(404);
        }
        if ((string) $provider['slug'] === 'local') {
            $this->fail(__('admin.local_provider_locked'), '/admin/ai');
        }
        $enabled = (int) ($provider['enabled'] ?? 1) === 1 ? 0 : 1;
        Database::update('ai_providers', ['enabled' => $enabled], 'id = ?', [(int) $provider['id']]);
        Audit::log($this->userId(), 'admin.ai_provider_toggle', 'ai_provider', (int) $provider['id'], ['enabled' => $enabled]);
        $this->success(__('admin.settings_saved'), '/admin/ai');
    }

    public function queue(): void
    {
        $jobs = Database::select('SELECT * FROM queue_jobs ORDER BY id ASC LIMIT 50');
        $failed = Database::select('SELECT * FROM failed_jobs ORDER BY id DESC LIMIT 50');
        $this->view('admin/queue', [
            'title' => __('admin.queue'),
            'jobs' => $jobs,
            'failed' => $failed,
            'size' => Queue::size(),
        ], 'layouts/admin');
    }

    public function retryFailed(Request $request, string $id): never
    {
        $row = Database::first('SELECT * FROM failed_jobs WHERE id = ?', [(int) $id]);
        if ($row === null) {
            abort(404);
        }
        $payload = json_decode((string) ($row['payload'] ?? '{}'), true);
        Queue::push((string) $row['type'], is_array($payload) ? $payload : [], 0, (string) $row['queue']);
        Database::delete('failed_jobs', 'id = ?', [(int) $row['id']]);
        Audit::log($this->userId(), 'admin.queue_retry', 'failed_job', (int) $row['id']);
        $this->success(__('admin.queue_retried'), '/admin/queue');
    }

    public function retryAllFailed(Request $request): never
    {
        $count = Queue::retryFailed();
        Audit::log($this->userId(), 'admin.queue_retry_all', 'failed_job', null, ['count' => $count]);
        $this->success(__('admin.queue_retried_all', ['count' => $count]), '/admin/queue');
    }
}
