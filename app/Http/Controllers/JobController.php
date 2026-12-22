<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Services\MatchService;
use App\Services\ProfileService;
use App\Support\HiddenJobs;
use App\Support\JobFeed;
use App\Support\JobPostingSchema;
use App\Support\JobRelated;
use App\Support\JobSearchFilters;
use App\Support\Salary;

final class JobController extends Controller
{
    public function index(Request $request): void
    {
        $filters = JobSearchFilters::normalize([
            'q' => $request->input('q', ''),
            'remote' => $request->input('remote', ''),
            'type' => $request->input('type', ''),
            'level' => $request->input('level', ''),
            'country' => $request->input('country', ''),
            'source' => $request->input('source', ''),
            'sort' => $request->input('sort', 'latest'),
            'salary_min' => $request->input('salary_min', ''),
            'since' => $request->input('since', ''),
        ]);
        $user = auth();
        $where = ["j.status = 'active'"];
        $params = [];
        foreach (JobSearchFilters::where($filters, $params) as $condition) {
            $where[] = $condition;
        }
        $whereSql = implode(' AND ', $where);

        $sort = $filters['sort'];
        $joinSql = '';
        $joinParams = [];
        if ($sort === 'match') {
            if ($user === null) {
                $sort = 'latest';
            } else {
                $bundle = ProfileService::load((int) $user['id']);
                if (ProfileService::hasMinimumProfile($bundle)) {
                    MatchService::recomputeForUser((int) $user['id'], 300, false);
                    $joinSql = ' LEFT JOIN job_match_results m ON m.job_id = j.id AND m.user_id = ?';
                    $joinParams[] = (int) $user['id'];
                } else {
                    $sort = 'latest';
                }
            }
        }
        $filters['sort'] = $sort;

        $total = (int) Database::value(
            'SELECT COUNT(*) FROM jobs j LEFT JOIN job_sources s ON s.id = j.source_id' . $joinSql . ' WHERE ' . $whereSql,
            array_merge($joinParams, $params),
            0
        );
        $page = max(1, (int) $request->input('page', 1));
        $pagination = $this->paginate($total, 15, $page);
        $order = match ($sort) {
            'salary' => Salary::annualSql('COALESCE(j.salary_max, j.salary_min)', 'j.salary_period') . ' DESC, j.id DESC',
            'match' => '(m.score IS NULL) ASC, m.score DESC, COALESCE(j.published_at, j.collected_at) DESC, j.id DESC',
            default => 'COALESCE(j.published_at, j.collected_at) DESC, j.id DESC',
        };
        $jobs = Database::select(
            'SELECT j.*, s.name AS source_name, s.slug AS source_slug FROM jobs j'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . $joinSql
            . ' WHERE ' . $whereSql
            . ' ORDER BY ' . $order
            . ' LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset'],
            array_merge($joinParams, $params)
        );
        [$jobs, $savedIds, $appStatuses] = $this->decorate($jobs, $user);

        $sources = Database::select('SELECT slug, name FROM job_sources WHERE enabled = 1 ORDER BY name ASC');
        $countries = Database::select(
            "SELECT country, COUNT(*) AS total FROM jobs WHERE status = 'active' AND country IS NOT NULL GROUP BY country ORDER BY total DESC LIMIT 40"
        );

        $this->view('jobs/index', [
            'title' => __('jobs.title'),
            'meta_description' => __('jobs.meta_description'),
            'canonical' => url('jobs'),
            'robots' => (JobSearchFilters::saveable($filters) !== [] || $filters['sort'] !== 'latest')
                ? 'noindex,follow'
                : 'index,follow',
            'jobs' => $jobs,
            'filters' => $filters,
            'pagination' => $pagination,
            'sources' => $sources,
            'countries' => $countries,
            'savedIds' => $savedIds,
            'appStatuses' => $appStatuses,
            'user' => $user,
        ]);
    }

    public function feed(Request $request): void
    {
        $filters = JobSearchFilters::normalize([
            'q' => $request->input('q', ''),
            'remote' => $request->input('remote', ''),
            'type' => $request->input('type', ''),
            'level' => $request->input('level', ''),
            'country' => $request->input('country', ''),
            'source' => $request->input('source', ''),
            'salary_min' => $request->input('salary_min', ''),
            'since' => $request->input('since', ''),
        ]);
        $where = ["j.status = 'active'"];
        $params = [];
        foreach (JobSearchFilters::where($filters, $params) as $condition) {
            $where[] = $condition;
        }
        $jobs = Database::select(
            'SELECT j.*, s.name AS source_name FROM jobs j'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY COALESCE(j.published_at, j.collected_at) DESC, j.id DESC LIMIT 50',
            $params
        );
        $siteName = lang() === 'ar'
            ? (string) config('app.name_ar', config('app.name', 'AI Job Hunter'))
            : (string) config('app.name', 'AI Job Hunter');
        $title = $siteName . ' — ' . __('jobs.rss_title');
        header('Content-Type: application/rss+xml; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo JobFeed::rss($jobs, url(''), $title, __('jobs.rss_description'), lang());
    }

    public function show(Request $request, string $id): void
    {
        $job = Database::first(
            'SELECT j.*, s.name AS source_name, s.slug AS source_slug FROM jobs j'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id WHERE j.id = ? LIMIT 1',
            [(int) $id]
        );
        if ($job === null) {
            abort(404);
        }
        $job['skills'] = json_list($job['required_skills'] ?? null);
        $job['tag_list'] = json_list($job['tags'] ?? null);
        $user = auth();
        $match = null;
        $application = null;
        $saved = false;
        if ($user !== null) {
            $userId = (int) $user['id'];
            $bundle = ProfileService::load($userId);
            if (ProfileService::hasMinimumProfile($bundle)) {
                $match = MatchService::forJob($userId, $job);
            }
            $application = Database::first('SELECT * FROM applications WHERE user_id = ? AND job_id = ? LIMIT 1', [$userId, (int) $job['id']]);
            $saved = $application !== null;
        }
        $relatedCandidates = Database::select(
            "SELECT j.*, s.name AS source_name FROM jobs j LEFT JOIN job_sources s ON s.id = j.source_id"
            . " WHERE j.status = 'active' AND j.id != ?"
            . ' ORDER BY COALESCE(j.published_at, j.collected_at) DESC LIMIT 60',
            [(int) $job['id']]
        );
        $related = JobRelated::pick($job, $relatedCandidates);
        $canonical = url('jobs/' . (int) $job['id']);
        $this->view('jobs/show', [
            'title' => (string) $job['title'] . ' — ' . (string) $job['company'],
            'meta_description' => truncate(strip_tags((string) ($job['description'] ?? '')), 158),
            'canonical' => $canonical,
            'robots' => ($job['status'] ?? '') === 'active' ? 'index,follow' : 'noindex,follow',
            'ogType' => 'article',
            'jsonLd' => [JobPostingSchema::forJob($job, $canonical)],
            'job' => $job,
            'match' => $match,
            'application' => $application,
            'saved' => $saved,
            'related' => $related,
            'user' => $user,
        ]);
    }

    public function matches(Request $request): void
    {
        $user = $this->user();
        $userId = (int) $user['id'];
        $bundle = ProfileService::load($userId);
        if (!ProfileService::hasMinimumProfile($bundle)) {
            Session::flash('info', __('jobs.complete_profile_for_matches'));
            redirect('/profile');
        }
        $refresh = $request->input('refresh') === '1';
        $summary = MatchService::summary($userId);
        if ($refresh || $summary['total'] === 0) {
            MatchService::recomputeForUser($userId, 300, $refresh);
        }

        $minScore = max(0, min(100, (int) $request->input('min_score', 0)));
        $eligibility = (string) $request->input('eligibility', '');
        $q = trim((string) $request->input('q', ''));
        $hidden = HiddenJobs::clean(Session::get('hidden_jobs', []));
        $where = ["j.status = 'active'", 'm.user_id = ?', 'm.score >= ?'];
        $params = [$userId, $minScore];
        if (in_array($eligibility, ['eligible', 'unknown', 'ineligible'], true)) {
            $like = '%"status":"' . $eligibility . '"%';
            $where[] = 'm.breakdown_json LIKE ?';
            $params[] = $like;
        }
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 120), '%_\\') . '%';
            $where[] = '(LOWER(j.title) LIKE ? OR LOWER(j.company) LIKE ?)';
            array_push($params, mb_strtolower($like), mb_strtolower($like));
        }
        if ($hidden !== []) {
            $where[] = 'j.id NOT IN (' . implode(',', array_map('intval', $hidden)) . ')';
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value(
            'SELECT COUNT(*) FROM job_match_results m JOIN jobs j ON j.id = m.job_id WHERE ' . $whereSql,
            $params,
            0
        );
        $pagination = $this->paginate($total, 12, max(1, (int) $request->input('page', 1)));
        $rows = Database::select(
            'SELECT j.*, m.score, m.breakdown_json, m.matched_skills, m.missing_skills, m.disqualifiers, m.engine, m.computed_at,'
            . ' s.name AS source_name, s.slug AS source_slug'
            . ' FROM job_match_results m JOIN jobs j ON j.id = m.job_id'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . ' WHERE ' . $whereSql
            . ' ORDER BY m.score DESC, COALESCE(j.published_at, j.collected_at) DESC'
            . ' LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset'],
            $params
        );
        $statuses = [];
        if ($rows !== []) {
            $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            foreach (Database::select(
                'SELECT job_id, status FROM applications WHERE user_id = ? AND job_id IN (' . $placeholders . ')',
                [$userId, ...$ids]
            ) as $appRow) {
                $statuses[(int) $appRow['job_id']] = (string) $appRow['status'];
            }
        }
        $jobs = [];
        foreach ($rows as $row) {
            $row['match'] = MatchService::decode($row);
            $row['skills'] = json_list($row['required_skills'] ?? null);
            $row['tag_list'] = json_list($row['tags'] ?? null);
            $row['application_status'] = $statuses[(int) $row['id']] ?? null;
            $jobs[] = $row;
        }

        $hiddenJobs = [];
        if ($hidden !== []) {
            $placeholders = implode(',', array_fill(0, count($hidden), '?'));
            $hiddenJobs = Database::select(
                'SELECT j.id, j.title, j.company, j.location, j.is_remote, s.name AS source_name'
                . ' FROM jobs j LEFT JOIN job_sources s ON s.id = j.source_id'
                . ' WHERE j.id IN (' . $placeholders . ')'
                . ' ORDER BY COALESCE(j.published_at, j.collected_at) DESC, j.id DESC',
                $hidden
            );
        }

        $this->view('jobs/matches', [
            'title' => __('jobs.matches_title'),
            'jobs' => $jobs,
            'pagination' => $pagination,
            'summary' => MatchService::summary($userId),
            'filters' => ['min_score' => $minScore, 'eligibility' => $eligibility, 'q' => $q],
            'hiddenJobs' => $hiddenJobs,
            'user' => $user,
        ], 'layouts/app');
    }

    public function hide(Request $request, string $id): never
    {
        $jobId = (int) $id;
        $hidden = HiddenJobs::add((array) Session::get('hidden_jobs', []), $jobId);
        Session::set('hidden_jobs', $hidden);
        \App\Core\Audit::log($this->userId(), 'job.hidden', 'job', $jobId);
        if ($request->expectsJson() || $request->input('ajax') === '1') {
            json_response(['ok' => true]);
        }
        $this->success(__('jobs.hidden'), $this->safeBack('/matches'));
    }

    public function unhide(Request $request, string $id): never
    {
        $jobId = (int) $id;
        $hidden = HiddenJobs::remove((array) Session::get('hidden_jobs', []), $jobId);
        Session::set('hidden_jobs', $hidden);
        \App\Core\Audit::log($this->userId(), 'job.unhidden', 'job', $jobId);
        if ($request->expectsJson() || $request->input('ajax') === '1') {
            json_response(['ok' => true, 'hidden' => count($hidden)]);
        }
        $this->success(__('jobs.unhidden'), $this->safeBack('/matches'));
    }

    public function unhideAll(Request $request): never
    {
        Session::set('hidden_jobs', []);
        \App\Core\Audit::log($this->userId(), 'job.unhidden_all');
        if ($request->expectsJson() || $request->input('ajax') === '1') {
            json_response(['ok' => true]);
        }
        $this->success(__('jobs.unhidden_all'), '/matches');
    }

    /**
     * @param array<int,array<string,mixed>> $jobs
     * @return array{0:array,1:array<int,bool>,2:array<int,string>}
     */
    private function decorate(array $jobs, ?array $user): array
    {
        $savedIds = [];
        $statuses = [];
        foreach ($jobs as &$job) {
            $job['skills'] = json_list($job['required_skills'] ?? null);
            $job['tag_list'] = json_list($job['tags'] ?? null);
        }
        unset($job);
        if ($user === null || $jobs === []) {
            return [$jobs, $savedIds, $statuses];
        }
        $userId = (int) $user['id'];
        $ids = array_map(static fn (array $j): int => (int) $j['id'], $jobs);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        foreach (Database::select('SELECT job_id, status FROM applications WHERE user_id = ? AND job_id IN (' . $placeholders . ')', [$userId, ...$ids]) as $row) {
            $savedIds[(int) $row['job_id']] = true;
            $statuses[(int) $row['job_id']] = (string) $row['status'];
        }
        $matches = [];
        foreach (Database::select('SELECT * FROM job_match_results WHERE user_id = ? AND job_id IN (' . $placeholders . ')', [$userId, ...$ids]) as $row) {
            $matches[(int) $row['job_id']] = MatchService::decode($row);
        }
        foreach ($jobs as &$job) {
            if (isset($matches[(int) $job['id']])) {
                $job['match'] = $matches[(int) $job['id']];
            }
            $job['application_status'] = $statuses[(int) $job['id']] ?? null;
            $job['saved'] = isset($savedIds[(int) $job['id']]);
        }
        unset($job);
        return [$jobs, $savedIds, $statuses];
    }
}
