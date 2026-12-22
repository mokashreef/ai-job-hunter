<?php
/** @var array $jobs */
/** @var array $failed */
/** @var int $size */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.queue')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.stat_queue')) ?>: <?= number_format($size) ?></p>
    </div>
</div>

<div class="split">
    <section class="card card--flush">
        <div class="card__head"><h2><?= e(__('admin.queue')) ?></h2></div>
        <?php if ($jobs === []): ?>
            <p class="empty-inline"><?= e(__('admin.queue_empty')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col"><?= e(__('admin.type')) ?></th>
                            <th scope="col"><?= e(__('admin.status')) ?></th>
                            <th scope="col"><?= e(__('admin.attempts')) ?></th>
                            <th scope="col"><?= e(__('admin.available_at')) ?></th>
                            <th scope="col"><?= e(__('admin.last_error_col')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td class="muted"><?= (int) $job['id'] ?></td>
                                <td><code><?= e((string) $job['type']) ?></code><br><small class="muted"><?= e((string) $job['queue']) ?></small></td>
                                <td>
                                    <?php if (empty($job['reserved_at'])): ?>
                                        <span class="pill pill--off"><?= e(__('admin.queued')) ?></span>
                                    <?php else: ?>
                                        <span class="pill pill--warn"><?= e(__('admin.reserved')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= (int) $job['attempts'] ?> / <?= (int) $job['max_attempts'] ?></td>
                                <td class="muted"><?= e(time_ago((string) $job['available_at'])) ?></td>
                                <td class="muted"><?= e(truncate((string) ($job['last_error'] ?? '—'), 60)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card card--flush">
        <div class="card__head">
            <h2><?= e(__('admin.stat_failed_jobs')) ?></h2>
            <?php if ($failed !== []): ?>
                <form method="post" action="<?= e(url('admin/queue/retry-all')) ?>" data-confirm="<?= e(__('admin.retry_all_confirm')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn--xs btn--outline" type="submit"><?= e(__('admin.retry_all')) ?></button>
                </form>
            <?php endif; ?>
        </div>
        <?php if ($failed === []): ?>
            <p class="empty-inline"><?= e(__('admin.failed_empty')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(__('admin.type')) ?></th>
                            <th scope="col"><?= e(__('admin.attempts')) ?></th>
                            <th scope="col"><?= e(__('admin.last_error_col')) ?></th>
                            <th scope="col"><span class="sr-only"><?= e(__('admin.actions')) ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($failed as $row): ?>
                            <tr>
                                <td><code><?= e((string) $row['type']) ?></code><br><small class="muted"><?= e((string) $row['queue']) ?></small></td>
                                <td><?= (int) $row['attempts'] ?></td>
                                <td class="muted"><?= e(truncate((string) ($row['error'] ?? '—'), 80)) ?></td>
                                <td class="table__actions">
                                    <form method="post" action="<?= e(url('admin/queue/' . (int) $row['id'] . '/retry')) ?>">
                                        <?= csrf_field() ?>
                                        <button class="btn btn--xs btn--outline" type="submit"><?= e(__('admin.retry')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
