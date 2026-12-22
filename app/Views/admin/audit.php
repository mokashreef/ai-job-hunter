<?php
/** @var array $logs */
/** @var array $pagination */
/** @var string $q */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.audit')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.audit_note')) ?></p>
    </div>
    <div class="page-head__actions">
        <?php $exportQs = $q !== '' ? '?q=' . rawurlencode($q) : ''; ?>
        <a class="btn btn--outline btn--sm" href="<?= e(url('admin/audit/export') . $exportQs) ?>"><?= e(__('admin.export_csv')) ?></a>
    </div>
</div>

<form class="filter-bar filter-bar--compact" method="get" action="<?= e(url('admin/audit')) ?>">
    <div class="filter-grid">
        <div class="field field--grow">
            <label class="sr-only" for="q"><?= e(__('common.search')) ?></label>
            <input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="<?= e(__('admin.search_audit')) ?>">
        </div>
        <div class="field field--actions">
            <button class="btn btn--outline" type="submit"><?= e(__('common.search')) ?></button>
            <a class="btn btn--ghost" href="<?= e(url('admin/audit')) ?>"><?= e(__('common.clear')) ?></a>
        </div>
    </div>
</form>

<div class="card card--flush">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= e(__('admin.action')) ?></th>
                    <th scope="col"><?= e(__('admin.entity')) ?></th>
                    <th scope="col"><?= e(__('common.email')) ?></th>
                    <th scope="col"><?= e(__('admin.ip')) ?></th>
                    <th scope="col"><?= e(__('admin.meta')) ?></th>
                    <th scope="col"><?= e(__('admin.when')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($logs === []): ?>
                    <tr><td colspan="6" class="muted"><?= e(__('common.none')) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><code><?= e((string) $log['action']) ?></code></td>
                            <td class="muted">
                                <?= e((string) ($log['entity'] ?? '—')) ?>
                                <?php if (!empty($log['entity_id'])): ?><br><small>#<?= e((string) $log['entity_id']) ?></small><?php endif; ?>
                            </td>
                            <td class="muted"><?= e((string) ($log['email'] ?? '—')) ?></td>
                            <td class="muted mono"><?= e((string) ($log['ip'] ?? '—')) ?></td>
                            <td class="muted">
                                <?php if (!empty($log['meta_json'])): ?>
                                    <code class="break-all"><?= e(truncate((string) $log['meta_json'], 90)) ?></code>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td class="muted"><?= e(time_ago((string) $log['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include APP_PATH . '/Views/partials/pagination.php'; ?>
