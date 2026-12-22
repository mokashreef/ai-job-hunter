<?php
/** @var array $applications */
/** @var array $pagination */
/** @var array $filters */
/** @var array<string,string> $statuses */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.applications')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.showing', ['count' => count($applications), 'total' => (int) ($pagination['total'] ?? count($applications))])) ?></p>
    </div>
</div>

<form class="filter-bar filter-bar--compact" method="get" action="<?= e(url('admin/applications')) ?>">
    <div class="filter-grid">
        <div class="field field--grow">
            <label class="sr-only" for="q"><?= e(__('common.search')) ?></label>
            <input id="q" name="q" type="search" value="<?= e((string) ($filters['q'] ?? '')) ?>" placeholder="<?= e(__('admin.search_applications')) ?>">
        </div>
        <div class="field">
            <label for="status"><?= e(__('admin.app_status')) ?></label>
            <select id="status" name="status">
                <option value=""><?= e(__('admin.all_statuses')) ?></option>
                <?php foreach ($statuses ?? [] as $value => $langKey): ?>
                    <option value="<?= e((string) $value) ?>" <?= ($filters['status'] ?? '') === $value ? 'selected' : '' ?>><?= e(__((string) $langKey)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field field--actions">
            <button class="btn btn--outline" type="submit"><?= e(__('common.filter')) ?></button>
            <a class="btn btn--ghost" href="<?= e(url('admin/applications')) ?>"><?= e(__('common.clear')) ?></a>
        </div>
    </div>
</form>

<div class="card card--flush">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= e(__('admin.applicant')) ?></th>
                    <th scope="col"><?= e(__('admin.job_title')) ?></th>
                    <th scope="col"><?= e(__('admin.app_status')) ?></th>
                    <th scope="col"><?= e(__('admin.app_method')) ?></th>
                    <th scope="col"><?= e(__('admin.app_submitted')) ?></th>
                    <th scope="col"><?= e(__('common.updated')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($applications === []): ?>
                    <tr><td colspan="6" class="muted"><?= e(__('applications.empty')) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($applications as $a): ?>
                        <tr>
                            <td><strong><?= e((string) $a['user_name']) ?></strong><br><small class="muted"><?= e((string) $a['email']) ?></small></td>
                            <td><?= e(truncate((string) $a['title'], 44)) ?><br><small class="muted"><?= e((string) $a['company']) ?></small></td>
                            <td><span class="status-pill status-pill--<?= e((string) $a['status']) ?>"><?= e(__('status.' . $a['status'])) ?></span></td>
                            <td class="muted"><?= e((string) ($a['method'] ?? '—')) ?></td>
                            <td class="muted"><?= !empty($a['submitted_at']) ? e(format_date((string) $a['submitted_at'])) : '—' ?></td>
                            <td class="muted"><?= e(time_ago((string) ($a['updated_at'] ?? $a['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include APP_PATH . '/Views/partials/pagination.php'; ?>
