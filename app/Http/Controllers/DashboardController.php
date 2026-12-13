<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Services\MatchService;
use App\Services\NotificationService;
use App\Services\ProfileService;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $userId = $this->userId();
        $bundle = ProfileService::load($userId);
        $complete = ProfileService::hasMinimumProfile($bundle);

        $appCounts = [];
        foreach (Database::select('SELECT status, COUNT(*) AS total FROM applications WHERE user_id = ? GROUP BY status', [$userId]) as $row) {
            $appCounts[(string) $row['status']] = (int) $row['total'];
        }
        $totalApplications = array_sum($appCounts);
        $inProgress = 0;
        foreach (['submitted', 'confirmed', 'interview', 'offer'] as $status) {
            $inProgress += $appCounts[$status] ?? 0;
        }

        $recentApplications = Database::select(
            'SELECT a.*, j.title, j.company, j.is_remote, j.location, j.original_url, s.slug AS source_slug'
            . ' FROM applications a JOIN jobs j ON j.id = a.job_id'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . ' WHERE a.user_id = ? ORDER BY COALESCE(a.updated_at, a.created_at) DESC LIMIT 6',
            [$userId]
        );
        $followUps = Database::select(
            'SELECT a.*, j.title, j.company FROM applications a JOIN jobs j ON j.id = a.job_id'
            . ' WHERE a.user_id = ? AND a.follow_up_at IS NOT NULL AND a.follow_up_at <= ?'
            . " AND a.status NOT IN ('rejected','withdrawn') ORDER BY a.follow_up_at ASC LIMIT 5",
            [$userId, gmdate('Y-m-d')]
        );
        $top = $complete ? MatchService::top($userId, 5) : [];
        $summary = MatchService::summary($userId);
        $notifications = NotificationService::recent($userId, 5);

        $this->view('dashboard/index', [
            'title' => __('dashboard.title'),
            'bundle' => $bundle,
            'complete' => $complete,
            'appCounts' => $appCounts,
            'totalApplications' => $totalApplications,
            'inProgress' => $inProgress,
            'saved' => $appCounts['saved'] ?? 0,
            'requiresAction' => $appCounts['requires_action'] ?? 0,
            'recentApplications' => $recentApplications,
            'followUps' => $followUps,
            'topMatches' => $top,
            'matchSummary' => $summary,
            'notifications' => $notifications,
            'unread' => NotificationService::unreadCount($userId),
            'aiEnabled' => \App\Services\AI\AiManager::isCloudEnabled($userId),
            'autoApply' => \App\Services\AccountService::autoApplySettings($userId),
        ], 'layouts/app');
    }

    public function onboarding(): void
    {
        $userId = $this->userId();
        $bundle = ProfileService::load($userId);
        $this->view('dashboard/onboarding', [
            'title' => __('onboarding.title'),
            'bundle' => $bundle,
            'steps' => [
                ['key' => 'profile', 'done' => ProfileService::hasMinimumProfile($bundle), 'url' => '/profile', 'label' => __('onboarding.step_profile'), 'hint' => __('onboarding.step_profile_hint')],
                ['key' => 'skills', 'done' => count($bundle['skills'] ?? []) >= 3, 'url' => '/profile#skills', 'label' => __('onboarding.step_skills'), 'hint' => __('onboarding.step_skills_hint')],
                ['key' => 'matches', 'done' => MatchService::summary($userId)['total'] > 0, 'url' => '/matches', 'label' => __('onboarding.step_matches'), 'hint' => __('onboarding.step_matches_hint')],
                ['key' => 'ai', 'done' => \App\Services\AI\AiManager::isCloudEnabled($userId), 'url' => '/settings#ai', 'label' => __('onboarding.step_ai'), 'hint' => __('onboarding.step_ai_hint')],
                ['key' => 'apply', 'done' => Database::count('applications', 'user_id = ?', [$userId]) > 0, 'url' => '/matches', 'label' => __('onboarding.step_apply'), 'hint' => __('onboarding.step_apply_hint')],
            ],
        ], 'layouts/app');
    }
}
