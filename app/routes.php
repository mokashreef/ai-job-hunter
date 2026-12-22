<?php
declare(strict_types=1);

use App\Http\Controllers\AdminController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\JobFilterController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResumeController;
use App\Http\Controllers\SettingsController;
use App\Core\Router;

/** @var Router $router */

// ---------------------------------------------------------------- installer
$router->get('/install', [InstallController::class, 'index']);
$router->post('/install/database', [InstallController::class, 'database']);
$router->post('/install/run', [InstallController::class, 'run']);
$router->get('/install/finish', [InstallController::class, 'finish']);

// Health check is always available, even before or during installation.
$router->get('/health', static function (): void {
    json_response([
        'ok' => true,
        'app' => 'AI Job Hunter',
        'version' => APP_VERSION,
        'installed' => \App\Core\Config::isInstalled(),
    ]);
});

// ------------------------------------------------------------------- public
$router->group(['middleware' => ['installed']], static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/about', [PageController::class, 'about']);
    $router->get('/faq', [PageController::class, 'faq']);
    $router->get('/privacy', [PageController::class, 'privacy']);
    $router->get('/terms', [PageController::class, 'terms']);
    $router->get('/jobs', [JobController::class, 'index']);
    $router->get('/jobs.rss', [JobController::class, 'feed']);
    $router->get('/jobs/{id}', [JobController::class, 'show']);
    $router->get('/sitemap.xml', static function (): void {
        $base = rtrim((string) config('app.url', 'https://aijob.code-elta6ur.net'), '/');
        $urls = [['/', null], ['/jobs', null], ['/about', null], ['/faq', null], ['/privacy', null], ['/terms', null]];
        try {
            $rows = \App\Core\Database::select("SELECT id, COALESCE(published_at, collected_at) AS lm FROM jobs WHERE status = 'active' ORDER BY id DESC LIMIT 45000");
            foreach ($rows as $row) {
                $urls[] = ['/jobs/' . (int) $row['id'], $row['lm'] ?? null];
            }
        } catch (\Throwable $e) {
            // Sitemap should still serve static pages when DB is unavailable.
        }
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$path, $lm]) {
            echo '  <url><loc>' . htmlspecialchars($base . $path, ENT_XML1) . '</loc>';
            if ($lm) {
                echo '<lastmod>' . date('Y-m-d', strtotime((string) $lm)) . '</lastmod>';
            }
            echo '</url>' . "\n";
        }
        echo '</urlset>' . "\n";
    });

    $router->get('/locale/{locale}', [LocaleController::class, 'switch'], ['installed']);
});

// --------------------------------------------------------------------- auth
$router->group(['middleware' => ['installed', 'guest']], static function (Router $router): void {
    $router->get('/login', [AuthController::class, 'showLogin']);
    $router->post('/login', [AuthController::class, 'login'], ['throttle:login,10,900']);
    $router->get('/register', [AuthController::class, 'showRegister']);
    $router->post('/register', [AuthController::class, 'register'], ['throttle:register,6,3600']);
    $router->get('/password/request', [PasswordController::class, 'showRequest']);
    $router->post('/password/request', [PasswordController::class, 'send'], ['throttle:password,6,3600']);
    $router->get('/password/reset/{token}', [PasswordController::class, 'showReset']);
    $router->post('/password/reset', [PasswordController::class, 'reset'], ['throttle:password-reset,10,3600']);
});

$router->group(['middleware' => ['installed']], static function (Router $router): void {
    $router->get('/account/verify/{token}', [AuthController::class, 'verify']);
});

// -------------------------------------------------------------- authenticated
$router->group(['middleware' => ['installed', 'auth']], static function (Router $router): void {
    $router->post('/logout', [AuthController::class, 'logout']);
    $router->get('/account/verify', [AuthController::class, 'verifyNotice']);
    $router->post('/account/verify/resend', [AuthController::class, 'resendVerification'], ['throttle:verify-resend,4,3600']);

    $router->get('/dashboard', [DashboardController::class, 'index']);
    $router->get('/onboarding', [DashboardController::class, 'onboarding']);

    // Profile
    $router->get('/profile', [ProfileController::class, 'edit']);
    $router->post('/profile', [ProfileController::class, 'update']);
    $router->get('/profile/import', [ProfileController::class, 'importForm']);
    $router->post('/profile/import', [ProfileController::class, 'import'], ['throttle:resume-import,8,3600']);
    $router->get('/profile/export', [ProfileController::class, 'export']);

    $router->post('/profile/experience', [ProfileController::class, 'storeExperience']);
    $router->post('/profile/experience/{id}', [ProfileController::class, 'updateExperience']);
    $router->post('/profile/experience/{id}/delete', [ProfileController::class, 'deleteExperience']);
    $router->post('/profile/education', [ProfileController::class, 'storeEducation']);
    $router->post('/profile/education/{id}', [ProfileController::class, 'updateEducation']);
    $router->post('/profile/education/{id}/delete', [ProfileController::class, 'deleteEducation']);
    $router->post('/profile/skill', [ProfileController::class, 'storeSkill']);
    $router->post('/profile/skill/{id}', [ProfileController::class, 'updateSkill']);
    $router->post('/profile/skill/{id}/delete', [ProfileController::class, 'deleteSkill']);
    $router->post('/profile/language', [ProfileController::class, 'storeLanguage']);
    $router->post('/profile/language/{id}', [ProfileController::class, 'updateLanguage']);
    $router->post('/profile/language/{id}/delete', [ProfileController::class, 'deleteLanguage']);
    $router->post('/profile/project', [ProfileController::class, 'storeProject']);
    $router->post('/profile/project/{id}', [ProfileController::class, 'updateProject']);
    $router->post('/profile/project/{id}/delete', [ProfileController::class, 'deleteProject']);
    $router->post('/profile/certification', [ProfileController::class, 'storeCertification']);
    $router->post('/profile/certification/{id}', [ProfileController::class, 'updateCertification']);
    $router->post('/profile/certification/{id}/delete', [ProfileController::class, 'deleteCertification']);

    // Resumes
    $router->get('/resumes', [ResumeController::class, 'index']);
    $router->post('/resumes/generate', [ResumeController::class, 'generate']);
    $router->get('/resumes/{id}/download/{format}', [ResumeController::class, 'download']);
    $router->post('/resumes/{id}/default', [ResumeController::class, 'makeDefault']);
    $router->post('/resumes/{id}/delete', [ResumeController::class, 'delete']);

    // Jobs & matching
    $router->get('/matches', [JobController::class, 'matches']);
    $router->post('/matches/hidden/clear', [JobController::class, 'unhideAll']);
    $router->post('/jobs/{id}/save', [ApplicationController::class, 'store']);
    $router->post('/jobs/{id}/hide', [JobController::class, 'hide']);
    $router->post('/jobs/{id}/unhide', [JobController::class, 'unhide']);

    // Saved searches
    $router->get('/saved-searches', [JobFilterController::class, 'index']);
    $router->post('/saved-searches', [JobFilterController::class, 'store']);
    $router->post('/saved-searches/{id}/rename', [JobFilterController::class, 'rename']);
    $router->post('/saved-searches/{id}/delete', [JobFilterController::class, 'delete']);

    // Applications
    $router->get('/applications', [ApplicationController::class, 'index']);
    $router->get('/applications/export', [ApplicationController::class, 'export']);
    $router->get('/applications/calendar.ics', [ApplicationController::class, 'calendar']);
    $router->get('/applications/{id}', [ApplicationController::class, 'show']);
    $router->post('/applications/{id}/generate', [ApplicationController::class, 'generate']);
    $router->post('/applications/{id}/submit', [ApplicationController::class, 'submit']);
    $router->post('/applications/{id}/confirm', [ApplicationController::class, 'confirm']);
    $router->post('/applications/{id}/status', [ApplicationController::class, 'updateStatus']);
    $router->post('/applications/{id}/notes', [ApplicationController::class, 'updateNotes']);
    $router->post('/applications/{id}/delete', [ApplicationController::class, 'delete']);
    $router->get('/applications/{id}/documents/{documentId}', [ApplicationController::class, 'downloadDocument']);
    $router->get('/applications/{id}/cover-letter', [ApplicationController::class, 'coverLetter']);

    // Notifications
    $router->get('/notifications', [NotificationController::class, 'index']);
    $router->get('/notifications/recent', [NotificationController::class, 'recent']);
    $router->post('/notifications/{id}/read', [NotificationController::class, 'read']);
    $router->post('/notifications/{id}/delete', [NotificationController::class, 'delete']);
    $router->post('/notifications/read-all', [NotificationController::class, 'readAll']);
    $router->post('/notifications/clear-read', [NotificationController::class, 'clearRead']);

    // Settings
    $router->get('/settings', [SettingsController::class, 'index']);
    $router->post('/settings/account', [SettingsController::class, 'updateAccount']);
    $router->post('/settings/password', [SettingsController::class, 'updatePassword']);
    $router->post('/settings/preferences', [SettingsController::class, 'updatePreferences']);
    $router->post('/settings/ai', [SettingsController::class, 'updateAi']);
    $router->post('/settings/ai/test', [SettingsController::class, 'testAi'], ['throttle:ai-test,6,3600']);
    $router->post('/settings/autoapply', [SettingsController::class, 'updateAutoApply']);
    $router->post('/settings/sessions/revoke', [SettingsController::class, 'revokeSessions']);
    $router->post('/settings/sessions/{id}/revoke', [SettingsController::class, 'revokeSession']);
    $router->get('/settings/export', [SettingsController::class, 'export']);
    $router->post('/settings/delete', [SettingsController::class, 'deleteAccount']);
});

// --------------------------------------------------------------------- admin
$router->group(['prefix' => '/admin', 'middleware' => ['installed', 'admin']], static function (Router $router): void {
    $router->get('', [AdminController::class, 'dashboard']);
    $router->get('/users', [AdminController::class, 'users']);
    $router->post('/users/{id}/status', [AdminController::class, 'userStatus']);
    $router->post('/users/{id}/role', [AdminController::class, 'userRole']);
    $router->post('/users/{id}/sessions', [AdminController::class, 'revokeUserSessions']);
    $router->get('/jobs', [AdminController::class, 'jobs']);
    $router->post('/jobs/{id}/status', [AdminController::class, 'jobStatus']);
    $router->post('/jobs/{id}/delete', [AdminController::class, 'deleteJob']);
    $router->get('/sources', [AdminController::class, 'sources']);
    $router->post('/sources/{id}/run', [AdminController::class, 'runSource']);
    $router->post('/sources/{id}/toggle', [AdminController::class, 'toggleSource']);
    $router->get('/applications', [AdminController::class, 'applications']);
    $router->get('/cron', [AdminController::class, 'cron']);
    $router->post('/cron/run', [AdminController::class, 'runCron']);
    $router->get('/settings', [AdminController::class, 'settings']);
    $router->post('/settings', [AdminController::class, 'updateSettings']);
    $router->get('/audit', [AdminController::class, 'auditLog']);
    $router->get('/audit/export', [AdminController::class, 'exportAudit']);
    $router->get('/ai', [AdminController::class, 'ai']);
    $router->post('/ai/{id}/toggle', [AdminController::class, 'toggleProvider']);
    $router->get('/queue', [AdminController::class, 'queue']);
    $router->post('/queue/retry-failed/{id}', [AdminController::class, 'retryFailed']);
    $router->post('/queue/retry-all', [AdminController::class, 'retryAllFailed']);
});
