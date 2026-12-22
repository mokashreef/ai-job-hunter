<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Support\JobSearchFilters;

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
        $name = JobSearchFilters::cleanName(
            $request->input('name', ''),
            __('jobs.my_search') . ' ' . date('Y-m-d H:i')
        );

        $params = JobSearchFilters::saveable($request->all());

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

    public function rename(Request $request, string $id): never
    {
        $userId = $this->userId();
        $name = JobSearchFilters::cleanName($request->input('name', ''));
        if ($name === '') {
            $this->fail(__('jobs.search_name_required'), '/saved-searches');
        }
        $filter = Database::first(
            'SELECT id FROM job_filters WHERE id = ? AND user_id = ? LIMIT 1',
            [(int) $id, $userId]
        );
        if ($filter === null) {
            $this->fail(__('errors.generic'), '/saved-searches');
        }
        Database::update(
            'job_filters',
            ['name' => $name],
            'id = ? AND user_id = ?',
            [(int) $id, $userId]
        );
        $this->success(__('jobs.search_renamed'), '/saved-searches');
    }

    public function delete(Request $request, string $id): never
    {
        $userId = $this->userId();
        Database::delete('job_filters', 'id = ? AND user_id = ?', [(int) $id, $userId]);
        $this->success(__('jobs.search_deleted'), '/saved-searches');
    }
}
