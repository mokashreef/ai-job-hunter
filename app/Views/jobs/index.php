<?php
/** @var array $jobs */
/** @var array $filters */
/** @var array $pagination */
/** @var array $sources */
/** @var array $countries */
/** @var array|null $user */
use App\Support\JobTypes;

$jobTypes = JobTypes::options();
$levels = JobTypes::levels();
$q = static fn (string $key): string => e((string) ($filters[$key] ?? ''));
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('jobs.title')) ?></h2>
        <p class="page-head__lead"><?= e(__('jobs.meta_description')) ?></p>
    </div>
    <?php if ($user !== null): ?>
        <div class="page-head__actions">
            <a class="btn btn--outline btn--sm" href="<?= e(url('saved-searches')) ?>"><?= e(__('jobs.saved_searches')) ?></a>
            <a class="btn btn--primary btn--sm" href="<?= e(url('matches')) ?>"><?= e(__('nav.matches')) ?></a>
        </div>
    <?php endif; ?>
</div>

<form class="filter-bar" method="get" action="<?= e(url('jobs')) ?>" role="search">
    <div class="filter-bar__search">
        <label class="sr-only" for="q"><?= e(__('common.search')) ?></label>
        <input id="q" name="q" type="search" value="<?= $q('q') ?>" placeholder="<?= e(__('jobs.search_placeholder')) ?>">
        <button class="btn btn--primary" type="submit"><?= e(__('common.search')) ?></button>
    </div>
    <details class="filter-bar__more" <?= array_filter([$filters['remote'], $filters['type'], $filters['level'], $filters['country'], $filters['source']]) ? 'open' : '' ?>>
        <summary><?= e(__('jobs.filters')) ?></summary>
        <div class="filter-grid">
            <div class="field">
                <label for="remote"><?= e(__('jobs.remote_only')) ?></label>
                <select id="remote" name="remote">
                    <option value=""><?= e(__('jobs.remote_any')) ?></option>
                    <?php foreach (['remote' => __('remote.remote'), 'hybrid' => __('remote.hybrid'), 'onsite' => __('remote.onsite')] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $filters['remote'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="type"><?= e(__('jobtype.full_time')) ?></label>
                <select id="type" name="type">
                    <option value=""><?= e(__('jobs.type_any')) ?></option>
                    <?php foreach ($jobTypes as $value => $langKey): ?>
                        <option value="<?= e($value) ?>" <?= $filters['type'] === $value ? 'selected' : '' ?>><?= e(__($langKey)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="level"><?= e(__('profile.skill_level')) ?></label>
                <select id="level" name="level">
                    <option value=""><?= e(__('jobs.level_any')) ?></option>
                    <?php foreach ($levels as $value => $langKey): ?>
                        <option value="<?= e($value) ?>" <?= $filters['level'] === $value ? 'selected' : '' ?>><?= e(__($langKey)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="country"><?= e(__('profile.country')) ?></label>
                <select id="country" name="country">
                    <option value=""><?= e(__('jobs.country_any')) ?></option>
                    <?php foreach ($countries as $row): ?>
                        <option value="<?= e((string) $row['country']) ?>" <?= $filters['country'] === (string) $row['country'] ? 'selected' : '' ?>>
                            <?= e(country_name((string) $row['country'])) ?> (<?= (int) $row['total'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="source"><?= e(__('jobs.original_source')) ?></label>
                <select id="source" name="source">
                    <option value=""><?= e(__('jobs.source_any')) ?></option>
                    <?php foreach ($sources as $source): ?>
                        <option value="<?= e((string) $source['slug']) ?>" <?= $filters['source'] === (string) $source['slug'] ? 'selected' : '' ?>><?= e((string) $source['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="sort"><?= e(__('jobs.sort')) ?></label>
                <select id="sort" name="sort">
                    <option value="latest" <?= $filters['sort'] === 'latest' ? 'selected' : '' ?>><?= e(__('jobs.sort_latest')) ?></option>
                    <option value="salary" <?= $filters['sort'] === 'salary' ? 'selected' : '' ?>><?= e(__('jobs.sort_salary')) ?></option>
                </select>
            </div>
            <div class="field field--actions">
                <button class="btn btn--outline" type="submit"><?= e(__('jobs.apply_filters')) ?></button>
                <a class="btn btn--ghost" href="<?= e(url('jobs')) ?>"><?= e(__('common.clear')) ?></a>
            </div>
        </div>
    </details>
</form>

<?php
$savedFilterKeys = ['q', 'remote', 'type', 'level', 'country', 'source'];
$hasActiveFilters = false;
foreach ($savedFilterKeys as $savedFilterKey) {
    if ((string) ($filters[$savedFilterKey] ?? '') !== '') {
        $hasActiveFilters = true;
        break;
    }
}
?>
<?php if ($user !== null && $hasActiveFilters): ?>
    <div class="save-search-bar">
        <form method="post" action="<?= e(url('saved-searches')) ?>" class="form--inline">
            <?= csrf_field() ?>
            <?php foreach ($savedFilterKeys as $savedFilterKey): ?>
                <?php if ((string) ($filters[$savedFilterKey] ?? '') !== ''): ?>
                    <input type="hidden" name="<?= e($savedFilterKey) ?>" value="<?= e((string) $filters[$savedFilterKey]) ?>">
                <?php endif; ?>
            <?php endforeach; ?>
            <input type="text" name="name" placeholder="<?= e(__('jobs.search_name_placeholder')) ?>" maxlength="120" class="input--sm">
            <button type="submit" class="btn btn--primary btn--sm"><?= e(__('jobs.save_search')) ?></button>
        </form>
    </div>
<?php endif; ?>

<div class="results-head">
    <p class="muted"><?= e(__('jobs.results', ['count' => number_format((int) ($pagination['total'] ?? 0))])) ?></p>
</div>

<?php if ($jobs === []): ?>
    <div class="empty-state">
        <p class="empty-state__icon" aria-hidden="true">▤</p>
        <h3><?= e(__('jobs.no_results')) ?></h3>
        <p class="muted"><?= e(__('jobs.no_results_hint')) ?></p>
        <a class="btn btn--outline" href="<?= e(url('jobs')) ?>"><?= e(__('common.clear')) ?></a>
    </div>
<?php else: ?>
    <div class="job-grid">
        <?php foreach ($jobs as $job): ?>
            <?php include APP_PATH . '/Views/partials/job-card.php'; ?>
        <?php endforeach; ?>
    </div>
    <?php include APP_PATH . '/Views/partials/pagination.php'; ?>
    <p class="source-note"><?= e(__('jobs.source_note')) ?></p>
<?php endif; ?>
