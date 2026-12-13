<?php
/** @var array $jobs */
/** @var array $pagination */
/** @var array $sources */
/** @var array $filters */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.jobs')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.showing', ['count' => count($jobs), 'total' => (int) ($pagination['total'] ?? 0)])) ?></p>
    </div>
</div>

<form class="filter-bar filter-bar--compact" method="get" action="<?= e(url('admin/jobs')) ?>">
    <div class="filter-grid">
        <div class="field field--grow">
            <label class="sr-only" for="q"><?= e(__('common.search')) ?></label>
            <input id="q" name="q" type="search" value="<?= e((string) $filters['q']) ?>" placeholder="<?= e(__('admin.search_jobs')) ?>">
        </div>
        <div class="field">
            <label for="status"><?= e(__('admin.job_status')) ?></label>
            <select id="status" name="status">
                <option value=""><?= e(__('admin.all_statuses')) ?></option>
                <?php foreach (['active', 'closed', 'expired', 'unknown'] as $status): ?>
                    <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(__('status.' . $status)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="source"><?= e(__('admin.job_source')) ?></label>
            <select id="source" name="source">
                <option value=""><?= e(__('admin.all_sources')) ?></option>
                <?php foreach ($sources as $source): ?>
                    <option value="<?= e((string) $source['slug']) ?>" <?= $filters['source'] === (string) $source['slug'] ? 'selected' : '' ?>><?= e((string) $source['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field field--actions">
            <button class="btn btn--outline" type="submit"><?= e(__('common.filter')) ?></button>
            <a class="btn btn--ghost" href="<?= e(url('admin/jobs')) ?>"><?= e(__('common.clear')) ?></a>
        </div>
    </div>
</form>

<div class="card card--flush">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= e(__('admin.job_title')) ?></th>
                    <th scope="col"><?= e(__('admin.job_company')) ?></th>
                    <th scope="col"><?= e(__('admin.job_source')) ?></th>
                    <th scope="col"><?= e(__('admin.job_status')) ?></th>
                    <th scope="col"><?= e(__('common.created')) ?></th>
                    <th scope="col"><span class="sr-only"><?= e(__('admin.actions')) ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jobs as $job): ?>
                    <tr>
                        <td><a href="<?= e(url('jobs/' . (int) $job['id'])) ?>"><?= e(truncate((string) $job['title'], 52)) ?></a><br><small class="muted"><?= e((string) ($job['location'] ?? '')) ?></small></td>
                        <td><?= e((string) $job['company']) ?></td>
                        <td class="muted"><?= e((string) ($job['source_name'] ?? '—')) ?></td>
                        <td><span class="status-pill status-pill--<?= e((string) $job['status']) ?>"><?= e(__('status.' . $job['status'])) ?></span></td>
                        <td class="muted"><?= e(time_ago((string) ($job['collected_at'] ?? $job['created_at']))) ?></td>
                        <td class="table__actions">
                            <div class="inline-actions">
                                <form method="post" action="<?= e(url('admin/jobs/' . (int) $job['id'] . '/status')) ?>">
                                    <?= csrf_field() ?>
                                    <select name="status" aria-label="<?= e(__('admin.job_status')) ?>">
                                        <?php foreach (['active', 'closed', 'expired', 'unknown'] as $status): ?>
                                            <option value="<?= e($status) ?>" <?= (string) $job['status'] === $status ? 'selected' : '' ?>><?= e(__('status.' . $status)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn--xs btn--ghost" type="submit"><?= e(__('common.save')) ?></button>
                                </form>
                                <form method="post" action="<?= e(url('admin/jobs/' . (int) $job['id'] . '/delete')) ?>" data-confirm="<?= e(__('admin.job_deleted')) ?>?">
                                    <?= csrf_field() ?>
                                    <button class="btn btn--xs btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include APP_PATH . '/Views/partials/pagination.php'; ?>
