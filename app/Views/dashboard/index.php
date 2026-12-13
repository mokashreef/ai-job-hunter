<?php
/** @var array $bundle */
/** @var bool $complete */
/** @var array $appCounts */
/** @var int $totalApplications */
/** @var int $inProgress */
/** @var int $saved */
/** @var int $requiresAction */
/** @var array $recentApplications */
/** @var array $followUps */
/** @var array $topMatches */
/** @var array $matchSummary */
/** @var array $notifications */
/** @var int $unread */
/** @var bool $aiEnabled */
/** @var array $autoApply */
$user = auth();
$profile = $bundle['profile'] ?? [];
$completeness = (int) ($bundle['completeness'] ?? 0);
$firstName = trim((string) ($profile['full_name'] ?? ($user['name'] ?? '')));
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('dashboard.hello', ['name' => $firstName])) ?></h2>
        <p class="page-head__lead"><?= e(__('dashboard.lead')) ?></p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost btn--sm" href="<?= e(url('onboarding')) ?>"><?= e(__('onboarding.title')) ?></a>
        <a class="btn btn--primary btn--sm" href="<?= e(url('matches')) ?>"><?= e(__('dashboard.review_matches')) ?></a>
    </div>
</div>

<?php if (!$complete): ?>
    <div class="promo-banner">
        <div class="promo-banner__body">
            <h3><?= e(__('dashboard.welcome_title')) ?></h3>
            <p><?= e(__('dashboard.welcome_body')) ?></p>
        </div>
        <div class="promo-banner__actions">
            <a class="btn btn--primary btn--sm" href="<?= e(url('profile')) ?>"><?= e(__('dashboard.complete_profile')) ?></a>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('profile/import')) ?>"><?= e(__('dashboard.import_cv')) ?></a>
        </div>
    </div>
<?php endif; ?>

<div class="stat-grid stat-grid--dashboard">
    <a class="stat stat--link" href="<?= e(url('matches')) ?>">
        <span class="stat__label"><?= e(__('dashboard.total_matches')) ?></span>
        <strong><?= number_format((int) ($matchSummary['total'] ?? 0)) ?></strong>
        <small><?= e(__('dashboard.strong_matches')) ?>: <?= number_format((int) ($matchSummary['strong'] ?? 0)) ?></small>
    </a>
    <a class="stat stat--link" href="<?= e(url('applications')) ?>">
        <span class="stat__label"><?= e(__('dashboard.applications')) ?></span>
        <strong><?= number_format($totalApplications) ?></strong>
        <small><?= e(__('dashboard.in_progress')) ?>: <?= number_format($inProgress) ?></small>
    </a>
    <a class="stat stat--link" href="<?= e(url('applications?status=saved')) ?>">
        <span class="stat__label"><?= e(__('dashboard.saved_jobs')) ?></span>
        <strong><?= number_format($saved) ?></strong>
        <small><?= e(__('common.view_all')) ?></small>
    </a>
    <a class="stat stat--link" href="<?= e(url('applications?status=requires_action')) ?>">
        <span class="stat__label"><?= e(__('dashboard.action_needed')) ?></span>
        <strong class="<?= $requiresAction > 0 ? 'text-warn' : '' ?>"><?= number_format($requiresAction) ?></strong>
        <small><?= e(__('common.view_all')) ?></small>
    </a>
</div>

<div class="dash-grid">
    <section class="card card--span2">
        <div class="card__head">
            <h2><?= e(__('dashboard.top_matches')) ?></h2>
            <a href="<?= e(url('matches')) ?>"><?= e(__('common.view_all')) ?></a>
        </div>
        <?php if ($topMatches === []): ?>
            <div class="empty-state empty-state--sm">
                <p class="empty-state__icon" aria-hidden="true">◎</p>
                <p><?= $complete ? e(__('jobs.no_results_hint')) : e(__('jobs.complete_profile_for_matches')) ?></p>
                <a class="btn btn--sm btn--outline" href="<?= e(url($complete ? 'matches' : 'profile')) ?>"><?= e($complete ? __('jobs.refresh_matches') : __('dashboard.complete_profile')) ?></a>
            </div>
        <?php else: ?>
            <div class="job-grid job-grid--compact">
                <?php foreach ($topMatches as $job): ?>
                    <?php include APP_PATH . '/Views/partials/job-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <aside class="dash-side">
        <section class="card">
            <div class="card__head"><h2><?= e(__('dashboard.profile_strength')) ?></h2></div>
            <div class="meter" role="img" aria-label="<?= e(__('dashboard.profile_strength')) ?>: <?= $completeness ?>%">
                <span class="meter__bar" style="--value:<?= $completeness ?>%"></span>
            </div>
            <p class="meter__label"><strong><?= $completeness ?>%</strong> · <?= e(__('profile.completeness')) ?></p>
            <p class="muted"><?= e(__('dashboard.complete_profile_hint')) ?></p>
            <a class="btn btn--sm btn--outline btn--block" href="<?= e(url('profile')) ?>"><?= e(__('dashboard.edit_profile')) ?></a>
        </section>

        <section class="card">
            <div class="card__head"><h2><?= e(__('dashboard.quick_actions')) ?></h2></div>
            <ul class="action-list">
                <li><a href="<?= e(url('jobs')) ?>"><span aria-hidden="true">▤</span><?= e(__('dashboard.browse_jobs')) ?></a></li>
                <li><a href="<?= e(url('profile/import')) ?>"><span aria-hidden="true">↥</span><?= e(__('dashboard.import_cv')) ?></a></li>
                <li><a href="<?= e(url('resumes')) ?>"><span aria-hidden="true">▣</span><?= e(__('dashboard.generate_cv')) ?></a></li>
                <li><a href="<?= e(url('applications')) ?>"><span aria-hidden="true">✓</span><?= e(__('dashboard.view_tracker')) ?></a></li>
            </ul>
            <div class="status-row">
                <span class="pill <?= $aiEnabled ? 'pill--on' : 'pill--off' ?>"><?= e($aiEnabled ? __('dashboard.ai_on') : __('dashboard.ai_off')) ?></span>
                <span class="pill <?= !empty($autoApply['enabled']) ? 'pill--on' : 'pill--off' ?>"><?= e(!empty($autoApply['enabled']) ? __('dashboard.autoapply_on') : __('dashboard.autoapply_off')) ?></span>
            </div>
        </section>
    </aside>
</div>

<div class="dash-grid">
    <section class="card card--span2">
        <div class="card__head">
            <h2><?= e(__('dashboard.recent_applications')) ?></h2>
            <a href="<?= e(url('applications')) ?>"><?= e(__('common.view_all')) ?></a>
        </div>
        <?php if ($recentApplications === []): ?>
            <div class="empty-state empty-state--sm">
                <p><?= e(__('applications.empty')) ?></p>
                <a class="btn btn--sm btn--outline" href="<?= e(url('jobs')) ?>"><?= e(__('dashboard.browse_jobs')) ?></a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(__('common.title')) ?></th>
                            <th scope="col"><?= e(__('common.company')) ?></th>
                            <th scope="col"><?= e(__('common.status')) ?></th>
                            <th scope="col"><?= e(__('common.updated')) ?></th>
                            <th scope="col"><span class="sr-only"><?= e(__('common.actions')) ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentApplications as $app): ?>
                            <tr>
                                <td><a href="<?= e(url('applications/' . (int) $app['id'])) ?>"><?= e(truncate((string) $app['title'], 48)) ?></a></td>
                                <td><?= e($app['company']) ?></td>
                                <td><span class="status-pill status-pill--<?= e((string) $app['status']) ?>"><?= e(__('status.' . $app['status'])) ?></span></td>
                                <td class="muted"><?= e(time_ago((string) ($app['updated_at'] ?? $app['created_at']))) ?></td>
                                <td class="table__actions"><a class="btn btn--xs btn--ghost" href="<?= e(url('applications/' . (int) $app['id'])) ?>"><?= e(__('common.open')) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <aside class="dash-side">
        <section class="card">
            <div class="card__head"><h2><?= e(__('dashboard.follow_ups')) ?></h2></div>
            <?php if ($followUps === []): ?>
                <p class="muted"><?= e(__('dashboard.no_follow_ups')) ?></p>
            <?php else: ?>
                <ul class="timeline">
                    <?php foreach ($followUps as $app): ?>
                        <li class="timeline__item">
                            <span class="timeline__dot" aria-hidden="true"></span>
                            <div>
                                <a href="<?= e(url('applications/' . (int) $app['id'])) ?>"><?= e(truncate((string) $app['title'], 40)) ?></a>
                                <small><?= e($app['company']) ?> · <?= e(format_date((string) $app['follow_up_at'])) ?></small>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card__head">
                <h2><?= e(__('dashboard.notifications')) ?></h2>
                <?php if ($unread > 0): ?><span class="badge"><?= (int) $unread ?></span><?php endif; ?>
            </div>
            <?php if ($notifications === []): ?>
                <p class="muted"><?= e(__('dashboard.no_notifications')) ?></p>
            <?php else: ?>
                <ul class="notif-list">
                    <?php foreach ($notifications as $n): ?>
                        <li class="notif-list__item <?= empty($n['read_at']) ? 'is-unread' : '' ?>">
                            <strong><?= e($n['title']) ?></strong>
                            <p><?= e(truncate((string) ($n['body'] ?? ''), 90)) ?></p>
                            <small><?= e(time_ago((string) $n['created_at'])) ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <a class="btn btn--sm btn--ghost btn--block" href="<?= e(url('notifications')) ?>"><?= e(__('common.view_all')) ?></a>
        </section>
    </aside>
</div>
