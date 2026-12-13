<?php
/** @var array $logs */
/** @var array $tasks */
/** @var string $cronUrl */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.cron')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.cron_note')) ?></p>
    </div>
</div>

<div class="split">
    <section class="card">
        <div class="card__head"><h2><?= e(__('admin.cron')) ?></h2></div>
        <form method="post" action="<?= e(url('admin/cron/run')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="task" value="all">
            <button class="btn btn--primary" type="submit"><?= e(__('admin.run_all')) ?></button>
        </form>
        <ul class="action-list">
            <?php foreach ($tasks as $task): ?>
                <li>
                    <form class="inline-form" method="post" action="<?= e(url('admin/cron/run')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="task" value="<?= e($task) ?>">
                        <code><?= e($task) ?></code>
                        <button class="btn btn--xs btn--outline" type="submit"><?= e(__('admin.run_task')) ?></button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <aside class="card card--muted">
        <div class="card__head"><h2><?= e(__('admin.cron_url')) ?></h2></div>
        <p class="mono break-all"><?= e($cronUrl) ?></p>
        <p class="muted"><?= e(__('admin.cron_copy_hint')) ?></p>
        <p class="mono break-all"><?= e(__('admin.cron_command')) ?></p>
        <p class="muted"><?= e(__('admin.cron_note')) ?></p>
    </aside>
</div>

<section class="card card--flush">
    <div class="card__head"><h2><?= e(__('admin.recent_cron')) ?></h2></div>
    <?php if ($logs === []): ?>
        <p class="empty-inline"><?= e(__('admin.no_logs')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(__('admin.task')) ?></th>
                        <th scope="col"><?= e(__('admin.status')) ?></th>
                        <th scope="col"><?= e(__('admin.processed')) ?></th>
                        <th scope="col"><?= e(__('admin.message')) ?></th>
                        <th scope="col"><?= e(__('admin.started')) ?></th>
                        <th scope="col"><?= e(__('admin.finished')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><code><?= e((string) $log['task']) ?></code></td>
                            <td><span class="status-pill status-pill--<?= e((string) $log['status']) ?>"><?= e(__('status.' . $log['status'])) ?></span></td>
                            <td><?= (int) $log['processed'] ?></td>
                            <td class="muted"><?= e(truncate((string) ($log['message'] ?? ''), 100)) ?></td>
                            <td class="muted"><?= e(time_ago((string) $log['started_at'])) ?></td>
                            <td class="muted"><?= !empty($log['finished_at']) ? e(time_ago((string) $log['finished_at'])) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
