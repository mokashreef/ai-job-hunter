<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Support\JobTypes;

final class JobFilterController extends Controller
{
    private const MAX_PER_USER = 50;

    public function index(): void
    {
        $userId = $this->userId();
        $filters = Database::select(
            'SELECT * FROM job_filters WHERE user_id = ? ORDER BY created_at DESC, id DESC',
            [$userId]
        );
        $sources = Database::select('SELECT slug, name FROM job_sources ORDER BY name ASC');
        $sourceNames = [];
        foreach ($sources as $source) {
            $sourceNames[(string) $source['slug']] = (string) $source['name'];
        }

        $this->view('jobs/saved-searches', [
            'title' => __('jobs.saved_searches'),
            'filters' => $filters,
            'sourceNames' => $sourceNames,
        ], 'layouts/app');
    }

    public function store(Request $request): never
    {
        $userId = $this->userId();
        $name = Validator::sanitizeString((string) $request->input('name', ''), 120);
        if ($name === '') {
            $name = __('jobs.my_search') . ' ' . date('Y-m-d H:i');
        }

        $params = [];
        $q = Validator::sanitizeString((string) $request->input('q', ''), 120);
        if ($q !== '') {
            $params['q'] = $q;
        }

        $remote = (string) $request->input('remote', '');
        if (in_array($remote, ['remote', 'hybrid', 'onsite'], true)) {
            $params['remote'] = $remote;
        }

        $type = (string) $request->input('type', '');
        if ($type !== '' && array_key_exists($type, JobTypes::options())) {
            $params['type'] = $type;
        }

        $level = (string) $request->input('level', '');
        if ($level !== '' && array_key_exists($level, JobTypes::levels())) {
            $params['level'] = $level;
        }

        $country = strtoupper(trim((string) $request->input('country', '')));
        if (preg_match('/^[A-Z]{2}$/', $country) === 1) {
            $params['country'] = $country;
        }

        $source = Validator::sanitizeString((string) $request->input('source', ''), 60);
        if ($source !== '' && preg_match('/^[a-z0-9][a-z0-9_-]{0,59}$/i', $source) === 1) {
            $params['source'] = $source;
        }

        if ($params === []) {
            $this->fail(__('jobs.no_filters_to_save'), '/jobs');
        }

        $json = json_encode($params, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $this->fail(__('jobs.no_filters_to_save'), '/jobs');
        }

        $existing = null;
        $rows = Database::select('SELECT id, name, filters_json FROM job_filters WHERE user_id = ?', [$userId]);
        foreach ($rows as $row) {
            $stored = json_decode((string) ($row['filters_json'] ?? ''), true);
            if (is_array($stored) && $stored == $params) {
                $existing = $row;
                break;
            }
        }
        if ($existing !== null) {
            if ((string) $existing['name'] !== $name) {
                Database::update(
                    'job_filters',
                    ['name' => $name],
                    'id = ? AND user_id = ?',
                    [(int) $existing['id'], $userId]
                );
            }
            $this->success(__('jobs.search_saved'), '/saved-searches');
        }

        if (count($rows) >= self::MAX_PER_USER) {
            $this->fail(__('jobs.too_many_searches'), '/saved-searches');
        }

        Database::insert('job_filters', [
            'user_id' => $userId,
            'name' => $name,
            'filters_json' => $json,
            'is_default' => 0,
            'created_at' => now(),
        ]);

        $this->success(__('jobs.search_saved'), '/saved-searches');
    }

    public function delete(Request $request, string $id): never
    {
        $userId = $this->userId();
        Database::delete('job_filters', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->success(__('jobs.search_deleted'), '/saved-searches');
    }
}
