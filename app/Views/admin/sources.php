<?php
/** @var array $sources */
/** @var array $tasks */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.sources')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.source_note')) ?></p>
    </div>
</div>

<div class="card card--flush">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= e(__('admin.sources')) ?></th>
                    <th scope="col"><?= e(__('admin.source_type')) ?></th>
                    <th scope="col"><?= e(__('admin.adapter')) ?></th>
                    <th scope="col"><?= e(__('admin.job_status')) ?></th>
                    <th scope="col"><?= e(__('admin.collected_total')) ?></th>
                    <th scope="col"><?= e(__('admin.last_run')) ?></th>
                    <th scope="col"><span class="sr-only"><?= e(__('admin.actions')) ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sources as $source): ?>
                    <tr>
                        <td>
                            <strong><?= e((string) $source['name']) ?></strong>
                            <br><small class="muted"><?= e((string) ($source['base_url'] ?? '')) ?></small>
                            <?php if (!empty($source['last_error'])): ?>
                                <br><small class="text-warn"><?= e(truncate((string) $source['last_error'], 90)) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="muted"><?= e((string) $source['type']) ?></td>
                        <td class="muted"><?= e((string) $source['adapter']) ?></td>
                        <td>
                            <span class="status-pill status-pill--<?= e((string) ($source['last_status'] ?? 'never')) ?>"><?= e(__('status.' . ($source['last_status'] ?? 'never'))) ?></span>
                            <br><span class="pill <?= !empty($source['enabled']) ? 'pill--on' : 'pill--off' ?>"><?= e(!empty($source['enabled']) ? __('misc.enabled') : __('misc.disabled')) ?></span>
                        </td>
                        <td><?= number_format((int) $source['jobs_collected']) ?></td>
                        <td class="muted"><?= !empty($source['last_run_at']) ? e(time_ago((string) $source['last_run_at'])) : e(__('status.never')) ?></td>
                        <td class="table__actions">
                            <div class="inline-actions">
                                <form method="post" action="<?= e(url('admin/sources/' . (int) $source['id'] . '/run')) ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn--xs btn--outline" type="submit"><?= e(__('admin.run_source')) ?></button>
                                </form>
                                <form method="post" action="<?= e(url('admin/sources/' . (int) $source['id'] . '/toggle')) ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn--xs btn--ghost" type="submit"><?= e(!empty($source['enabled']) ? __('admin.disable') : __('admin.enable')) ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="info-band">
    <p><?= e(__('admin.cron_note')) ?></p>
    <a class="btn btn--outline" href="<?= e(url('admin/cron')) ?>"><?= e(__('admin.cron')) ?></a>
</div>
