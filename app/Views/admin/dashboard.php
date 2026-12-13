<?php
/** @var array $stats */
/** @var array $recentUsers */
/** @var array $recentApplications */
/** @var array $sources */
/** @var array $cron */
$cards = [
    ['label' => __('admin.stat_users'), 'value' => (int) $stats['users'], 'sub' => __('admin.stat_active_users') . ': ' . (int) $stats['active_users'], 'href' => '/admin/users'],
    ['label' => __('admin.stat_jobs'), 'value' => (int) $stats['jobs'], 'sub' => __('admin.stat_new_jobs') . ': ' . (int) $stats['new_jobs'], 'href' => '/admin/jobs'],
    ['label' => __('admin.stat_applications'), 'value' => (int) $stats['applications'], 'sub' => __('admin.stat_submitted') . ': ' . (int) $stats['submitted'], 'href' => '/admin/applications'],
    ['label' => __('admin.stat_prepared'), 'value' => (int) $stats['prepared'], 'sub' => __('admin.stat_source_errors') . ': ' . (int) $stats['source_errors'], 'href' => '/admin/sources'],
    ['label' => __('admin.stat_queue'), 'value' => (int) $stats['queue'], 'sub' => __('admin.stat_failed_jobs') . ': ' . (int) $stats['failed_jobs'], 'href' => '/admin/queue'],
    ['label' => __('admin.stat_cron_failures'), 'value' => (int) $stats['cron_failures'], 'sub' => __('admin.cron'), 'href' => '/admin/cron'],
];
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.dashboard')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.lead')) ?></p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/sources')) ?>"><?= e(__('admin.sources')) ?></a>
        <a class="btn btn--primary btn--sm" href="<?= e(url('admin/cron')) ?>"><?= e(__('admin.run_all')) ?></a>
    </div>
</div>

<div class="stat-grid stat-grid--3">
    <?php foreach ($cards as $card): ?>
        <a class="stat stat--link" href="<?= e(url($card['href'])) ?>">
            <span class="stat__label"><?= e($card['label']) ?></span>
            <strong><?= number_format($card['value']) ?></strong>
            <small><?= e($card['sub']) ?></small>
        </a>
    <?php endforeach; ?>
</div>

<div class="dash-grid">
    <section class="card card--span2">
        <div class="card__head">
            <h2><?= e(__('admin.recent_users')) ?></h2>
            <a href="<?= e(url('admin/users')) ?>"><?= e(__('common.view_all')) ?></a>
        </div>
        <?php if ($recentUsers === []): ?>
            <p class="empty-inline"><?= e(__('common.none')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col"><?= e(__('common.name')) ?></th><th scope="col"><?= e(__('admin.role')) ?></th><th scope="col"><?= e(__('admin.status')) ?></th><th scope="col"><?= e(__('admin.last_login')) ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($recentUsers as $u): ?>
                            <tr>
                                <td><strong><?= e((string) $u['name']) ?></strong><br><small class="muted"><?= e((string) $u['email']) ?></small></td>
                                <td><span class="pill <?= (string) $u['role'] === 'admin' ? 'pill--on' : 'pill--off' ?>"><?= e((string) $u['role'] === 'admin' ? __('admin.admin_badge') : __('admin.user_badge')) ?></span></td>
                                <td><span class="status-pill status-pill--<?= e((string) $u['status']) ?>"><?= e(__('status.' . $u['status'])) ?></span></td>
                                <td class="muted"><?= !empty($u['last_login_at']) ? e(time_ago((string) $u['last_login_at'])) : e(__('admin.never_logged_in')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <aside class="dash-side">
        <section class="card">
            <div class="card__head"><h2><?= e(__('admin.source_health')) ?></h2></div>
            <ul class="health-list">
                <?php foreach ($sources as $source): ?>
                    <li class="health-list__item health-list__item--<?= e((string) ($source['last_status'] ?? 'never')) ?>">
                        <div><strong><?= e((string) $source['name']) ?></strong><small class="muted"><?= e((string) ($source['adapter'] ?? '')) ?></small></div>
                        <span class="status-pill status-pill--<?= e((string) ($source['last_status'] ?? 'never')) ?>"><?= e(__('status.' . ($source['last_status'] ?? 'never'))) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="btn btn--sm btn--ghost btn--block" href="<?= e(url('admin/sources')) ?>"><?= e(__('admin.sources')) ?></a>
        </section>
    </aside>
</div>

<div class="dash-grid">
    <section class="card card--span2">
        <div class="card__head">
            <h2><?= e(__('admin.recent_applications')) ?></h2>
            <a href="<?= e(url('admin/applications')) ?>"><?= e(__('common.view_all')) ?></a>
        </div>
        <?php if ($recentApplications === []): ?>
            <p class="empty-inline"><?= e(__('applications.empty')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col"><?= e(__('admin.applicant')) ?></th><th scope="col"><?= e(__('admin.job_title')) ?></th><th scope="col"><?= e(__('admin.app_status')) ?></th><th scope="col"><?= e(__('admin.when')) ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($recentApplications as $a): ?>
                            <tr>
                                <td><?= e((string) $a['user_name']) ?></td>
                                <td><strong><?= e(truncate((string) $a['title'], 42)) ?></strong><br><small class="muted"><?= e((string) $a['company']) ?></small></td>
                                <td><span class="status-pill status-pill--<?= e((string) $a['status']) ?>"><?= e(__('status.' . $a['status'])) ?></span></td>
                                <td class="muted"><?= e(time_ago((string) ($a['updated_at'] ?? $a['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <aside class="dash-side">
        <section class="card">
            <div class="card__head"><h2><?= e(__('admin.recent_cron')) ?></h2></div>
            <?php if ($cron === []): ?>
                <p class="muted"><?= e(__('admin.no_logs')) ?></p>
            <?php else: ?>
                <ul class="timeline">
                    <?php foreach ($cron as $log): ?>
                        <li class="timeline__item timeline__item--<?= e((string) $log['status']) ?>">
                            <span class="timeline__dot" aria-hidden="true"></span>
                            <div>
                                <strong><?= e((string) $log['task']) ?></strong>
                                <small class="muted"><?= e(time_ago((string) $log['started_at'])) ?> · <?= e(__('status.' . (string) $log['status'])) ?></small>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </aside>
</div>
