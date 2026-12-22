<?php
/** @var array $applications */
/** @var array $counts */
/** @var int $total */
/** @var array $pagination */
/** @var array $filters */
/** @var array $statuses */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('applications.title')) ?></h2>
        <p class="page-head__lead"><?= e(__('applications.lead')) ?></p>
    </div>
    <div class="page-head__actions">
        <?php
        $exportQuery = http_build_query(array_filter([
            'status' => (string) ($filters['status'] ?? ''),
            'q' => (string) ($filters['q'] ?? ''),
            'follow_up' => (string) ($filters['follow_up'] ?? ''),
        ], static fn (string $value): bool => $value !== ''));
        ?>
        <a class="btn btn--outline btn--sm" href="<?= e(url('applications/export' . ($exportQuery !== '' ? '?' . $exportQuery : ''))) ?>"><?= e(__('applications.export')) ?></a>
        <a class="btn btn--outline btn--sm" href="<?= e(url('applications/calendar.ics')) ?>"><?= e(__('applications.follow_up_calendar_action')) ?></a>
        <a class="btn btn--primary btn--sm" href="<?= e(url('jobs')) ?>"><?= e(__('dashboard.browse_jobs')) ?></a>
    </div>
</div>

<div class="tab-scroll" role="tablist" aria-label="<?= e(__('applications.filter_status')) ?>">
    <a class="tab <?= $filters['status'] === '' ? 'is-active' : '' ?>" href="<?= e(url('applications')) ?>">
        <?= e(__('common.all')) ?> <span class="badge"><?= number_format((int) $total) ?></span>
    </a>
    <?php foreach ($statuses as $value => $langKey): ?>
        <?php $count = (int) ($counts[$value] ?? 0); if ($count === 0 && $filters['status'] !== $value) { continue; } ?>
        <a class="tab <?= $filters['status'] === $value ? 'is-active' : '' ?>" href="<?= e(url('applications?status=' . $value)) ?>">
            <?= e(__($langKey)) ?> <span class="badge"><?= $count ?></span>
        </a>
    <?php endforeach; ?>
</div>

<form class="filter-bar filter-bar--compact" method="get" action="<?= e(url('applications')) ?>">
    <div class="filter-grid">
        <div class="field field--grow">
            <label class="sr-only" for="q"><?= e(__('common.search')) ?></label>
            <input id="q" name="q" type="search" value="<?= e((string) $filters['q']) ?>" placeholder="<?= e(__('applications.search_placeholder')) ?>">
        </div>
        <div class="field">
            <label class="sr-only" for="follow_up"><?= e(__('applications.filter_follow_up')) ?></label>
            <select id="follow_up" name="follow_up">
                <option value=""><?= e(__('applications.follow_up_filter_all')) ?></option>
                <option value="due" <?= ($filters['follow_up'] ?? '') === 'due' ? 'selected' : '' ?>><?= e(__('applications.follow_up_filter_due')) ?></option>
                <option value="upcoming" <?= ($filters['follow_up'] ?? '') === 'upcoming' ? 'selected' : '' ?>><?= e(__('applications.follow_up_filter_upcoming')) ?></option>
                <option value="none" <?= ($filters['follow_up'] ?? '') === 'none' ? 'selected' : '' ?>><?= e(__('applications.follow_up_filter_none')) ?></option>
            </select>
        </div>
        <?php if ($filters['status'] !== ''): ?><input type="hidden" name="status" value="<?= e((string) $filters['status']) ?>"><?php endif; ?>
        <div class="field field--actions">
            <button class="btn btn--outline" type="submit"><?= e(__('common.search')) ?></button>
            <a class="btn btn--ghost" href="<?= e(url('applications')) ?>"><?= e(__('common.clear')) ?></a>
        </div>
    </div>
</form>

<?php if ($applications === []): ?>
    <div class="empty-state">
        <p class="empty-state__icon" aria-hidden="true">✓</p>
        <h3><?= e(__('applications.empty')) ?></h3>
        <p class="muted"><?= e(__('applications.empty_hint')) ?></p>
        <a class="btn btn--outline" href="<?= e(url('jobs')) ?>"><?= e(__('dashboard.browse_jobs')) ?></a>
    </div>
<?php else: ?>
    <div class="card card--flush">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(__('common.title')) ?></th>
                        <th scope="col"><?= e(__('common.status')) ?></th>
                        <th scope="col"><?= e(__('applications.score')) ?></th>
                        <th scope="col"><?= e(__('applications.follow_up')) ?></th>
                        <th scope="col"><?= e(__('common.updated')) ?></th>
                        <th scope="col"><span class="sr-only"><?= e(__('common.actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td>
                                <div class="table__title">
                                    <strong><a href="<?= e(url('applications/' . (int) $app['id'])) ?>"><?= e(truncate((string) $app['title'], 60)) ?></a></strong>
                                    <small class="muted"><?= e($app['company']) ?><?= !empty($app['location']) ? ' · ' . e((string) $app['location']) : '' ?></small>
                                </div>
                            </td>
                            <td><span class="status-pill status-pill--<?= e((string) $app['status']) ?>"><?= e(__('status.' . $app['status'])) ?></span></td>
                            <td>
                                <?php if ($app['match_score'] !== null): ?>
                                    <span class="match-badge <?= e(score_class((int) $app['match_score'])) ?>"><strong><?= (int) $app['match_score'] ?></strong><small>%</small></span>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="muted"><?= !empty($app['follow_up_at']) ? e(format_date((string) $app['follow_up_at'])) : e(__('applications.follow_up_none')) ?></td>
                            <td class="muted"><?= e(time_ago((string) ($app['updated_at'] ?? $app['created_at']))) ?></td>
                            <td class="table__actions">
                                <a class="btn btn--xs btn--ghost" href="<?= e(url('applications/' . (int) $app['id'])) ?>"><?= e(__('common.open')) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php include APP_PATH . '/Views/partials/pagination.php'; ?>
<?php endif; ?>
