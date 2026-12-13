<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;

final class HomeController extends Controller
{
    public function index(): void
    {
        $stats = [
            'jobs' => Database::count('jobs', "status = 'active'"),
            'companies' => (int) Database::value("SELECT COUNT(DISTINCT company) FROM jobs WHERE status = 'active'", [], 0),
            'sources' => Database::count('job_sources', 'enabled = 1'),
            'remote' => Database::count('jobs', "status = 'active' AND is_remote = 'remote'"),
        ];
        $latest = Database::select(
            "SELECT j.*, s.name AS source_name, s.slug AS source_slug FROM jobs j"
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . " WHERE j.status = 'active' ORDER BY COALESCE(j.published_at, j.collected_at) DESC LIMIT 6"
        );
        $sources = Database::select(
            "SELECT slug, name, last_status, jobs_collected FROM job_sources WHERE enabled = 1 ORDER BY name ASC"
        );
        $user = auth();
        $matches = [];
        if ($user !== null) {
            $bundle = \App\Services\ProfileService::load((int) $user['id']);
            if (\App\Services\ProfileService::hasMinimumProfile($bundle)) {
                $matches = \App\Services\MatchService::top((int) $user['id'], 3);
            }
        }
        $this->view('home', [
            'title' => __('home.title'),
            'meta_description' => __('home.meta_description'),
            'stats' => $stats,
            'latest' => $latest,
            'sources' => $sources,
            'matches' => $matches,
        ]);
    }
}
