<?php
/** @var array $filters */
/** @var array<string,string> $sourceNames */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('jobs.saved_searches')) ?></h2>
        <p class="page-head__lead"><?= e(__('jobs.saved_searches_lead')) ?></p>
    </div>
    <a class="btn btn--primary btn--sm" href="<?= e(url('jobs')) ?>"><?= e(__('dashboard.browse_jobs')) ?></a>
</div>

<?php if ($filters === []): ?>
    <div class="empty-state">
        <p class="empty-state__icon" aria-hidden="true">◔</p>
        <h3><?= e(__('jobs.no_saved_searches')) ?></h3>
        <p class="muted"><?= e(__('jobs.no_saved_searches_hint')) ?></p>
        <a class="btn btn--outline" href="<?= e(url('jobs')) ?>"><?= e(__('dashboard.browse_jobs')) ?></a>
    </div>
<?php else: ?>
    <div class="card card--table">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= e(__('jobs.search_name')) ?></th>
                    <th scope="col"><?= e(__('jobs.filters')) ?></th>
                    <th scope="col"><?= e(__('common.created')) ?></th>
                    <th scope="col" class="text-right"><?= e(__('common.actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($filters as $filter): ?>
                    <?php
                    $params = json_decode((string) ($filter['filters_json'] ?? ''), true);
                    if (!is_array($params)) {
                        $params = [];
                    }
                    $labels = [];
                    foreach ($params as $key => $val) {
                        $val = (string) $val;
                        if ($val === '') {
                            continue;
                        }
                        if ($key === 'q') {
                            $labels[] = '"' . $val . '"';
                        } elseif ($key === 'remote' || $key === 'type' || $key === 'level') {
                            $prefix = $key === 'remote' ? 'remote.' : ($key === 'type' ? 'jobtype.' : 'level.');
                            $translated = __($prefix . $val);
                            $labels[] = $translated === $prefix . $val ? $val : $translated;
                        } elseif ($key === 'country') {
                            $labels[] = country_name($val);
                        } elseif ($key === 'source') {
                            $labels[] = $sourceNames[$val] ?? $val;
                        } elseif ($key === 'salary_min') {
                            $labels[] = __('jobs.salary_min_value', ['amount' => number_format((int) $val)]);
                        } elseif ($key === 'since') {
                            $labels[] = in_array((int) $val, [1, 7, 30], true) ? __('jobs.since_' . (int) $val) : $val;
                        } else {
                            $labels[] = $val;
                        }
                    }
                    ?>
                    <tr>
                        <td>
                            <strong><a href="<?= e(url('jobs?' . http_build_query($params))) ?>"><?= e((string) $filter['name']) ?></a></strong>
                            <form method="post" action="<?= e(url('saved-searches/' . (int) $filter['id'] . '/rename')) ?>" class="form--inline">
                                <?= csrf_field() ?>
                                <label class="sr-only" for="search-name-<?= (int) $filter['id'] ?>"><?= e(__('jobs.search_name')) ?></label>
                                <input id="search-name-<?= (int) $filter['id'] ?>" type="text" name="name" value="<?= e((string) $filter['name']) ?>" maxlength="120" class="input--sm" required>
                                <button type="submit" class="btn btn--ghost btn--sm"><?= e(__('common.save')) ?></button>
                            </form>
                        </td>
                        <td>
                            <div class="tags">
                                <?php foreach ($labels as $label): ?>
                                    <span class="tag"><?= e($label) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td class="muted"><?= e(format_date((string) $filter['created_at'])) ?></td>
                        <td class="text-right">
                            <form method="post" action="<?= e(url('saved-searches/' . (int) $filter['id'] . '/delete')) ?>" data-confirm="<?= e(__('jobs.delete_search_confirm')) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn--ghost btn--sm text-danger"><?= e(__('common.delete')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
