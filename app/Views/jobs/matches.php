<?php
/** @var array $jobs */
/** @var array $pagination */
/** @var array $summary */
/** @var array $filters */
/** @var array|null $user */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('jobs.matches_title')) ?></h2>
        <p class="page-head__lead"><?= e(__('jobs.matches_lead')) ?></p>
    </div>
    <div class="page-head__actions">
        <form method="get" action="<?= e(url('matches')) ?>">
            <input type="hidden" name="refresh" value="1">
            <?php foreach ($filters as $name => $value): if ($value !== '' && $name !== 'refresh'): ?>
                <input type="hidden" name="<?= e($name) ?>" value="<?= e((string) $value) ?>">
            <?php endif; endforeach; ?>
            <button class="btn btn--primary btn--sm" type="submit"><?= e(__('jobs.refresh_matches')) ?></button>
        </form>
    </div>
</div>

<div class="stat-grid stat-grid--4">
    <div class="stat"><span class="stat__label"><?= e(__('jobs.matches_title')) ?></span><strong><?= number_format((int) $summary['total']) ?></strong></div>
    <div class="stat"><span class="stat__label"><?= e(__('dashboard.strong_matches')) ?></span><strong><?= number_format((int) $summary['strong']) ?></strong></div>
    <div class="stat"><span class="stat__label"><?= e(__('eligibility.eligible')) ?></span><strong><?= number_format((int) $summary['eligible']) ?></strong></div>
    <div class="stat"><span class="stat__label"><?= e(__('jobs.results', ['count' => (int) ($pagination['total'] ?? 0)])) ?></span><strong><?= number_format((int) ($pagination['total'] ?? 0)) ?></strong></div>
</div>

<form class="filter-bar filter-bar--compact" method="get" action="<?= e(url('matches')) ?>">
    <div class="filter-grid">
        <div class="field">
            <label for="q"><?= e(__('common.search')) ?></label>
            <input id="q" name="q" type="search" value="<?= e((string) $filters['q']) ?>" placeholder="<?= e(__('jobs.search_placeholder')) ?>">
        </div>
        <div class="field">
            <label for="min_score"><?= e(__('jobs.min_score')) ?></label>
            <input id="min_score" name="min_score" type="number" min="0" max="100" step="5" value="<?= (int) $filters['min_score'] ?>">
        </div>
        <div class="field">
            <label for="eligibility"><?= e(__('jobs.eligibility_filter')) ?></label>
            <select id="eligibility" name="eligibility">
                <option value=""><?= e(__('common.any')) ?></option>
                <?php foreach (['eligible', 'unknown', 'ineligible'] as $value): ?>
                    <option value="<?= e($value) ?>" <?= $filters['eligibility'] === $value ? 'selected' : '' ?>><?= e(__('eligibility.' . $value)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field field--actions">
            <button class="btn btn--outline" type="submit"><?= e(__('jobs.apply_filters')) ?></button>
            <a class="btn btn--ghost" href="<?= e(url('matches')) ?>"><?= e(__('common.clear')) ?></a>
        </div>
    </div>
</form>

<?php if ($jobs === []): ?>
    <div class="empty-state">
        <p class="empty-state__icon" aria-hidden="true">◎</p>
        <h3><?= e(__('jobs.no_results')) ?></h3>
        <p class="muted"><?= e(__('jobs.no_results_hint')) ?></p>
        <a class="btn btn--outline" href="<?= e(url('matches?refresh=1&min_score=0')) ?>"><?= e(__('jobs.refresh_matches')) ?></a>
    </div>
<?php else: ?>
    <div class="job-grid">
        <?php foreach ($jobs as $job): ?>
            <?php include APP_PATH . '/Views/partials/job-card.php'; ?>
            <form class="job-hide" method="post" action="<?= e(url('jobs/' . (int) $job['id'] . '/hide')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn--xs btn--ghost" type="submit" title="<?= e(__('jobs.hide_hint')) ?>"><?= e(__('jobs.hide')) ?></button>
            </form>
        <?php endforeach; ?>
    </div>
    <?php include APP_PATH . '/Views/partials/pagination.php'; ?>
    <p class="source-note"><?= e(__('jobs.hide_hint')) ?></p>
<?php endif; ?>

<?php if (!empty($hiddenJobs)): ?>
    <details class="card hidden-jobs">
        <summary class="hidden-jobs__summary"><?= e(__('jobs.hidden_list', ['count' => count($hiddenJobs)])) ?></summary>
        <ul class="hidden-jobs__list">
            <?php foreach ($hiddenJobs as $hiddenJob): ?>
                <li class="hidden-jobs__item">
                    <div>
                        <strong><a href="<?= e(url('jobs/' . (int) $hiddenJob['id'])) ?>"><?= e((string) $hiddenJob['title']) ?></a></strong>
                        <small class="muted"><?= e((string) $hiddenJob['company']) ?><?= !empty($hiddenJob['location']) ? ' · ' . e((string) $hiddenJob['location']) : '' ?></small>
                    </div>
                    <form method="post" action="<?= e(url('jobs/' . (int) $hiddenJob['id'] . '/unhide')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--xs btn--outline" type="submit"><?= e(__('jobs.unhide')) ?></button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($hiddenJobs) > 1): ?>
            <form method="post" action="<?= e(url('matches/hidden/clear')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn--xs btn--ghost" type="submit" data-confirm="<?= e(__('jobs.unhidden_all_confirm')) ?>"><?= e(__('jobs.unhide_all')) ?></button>
            </form>
        <?php endif; ?>
    </details>
<?php endif; ?>
