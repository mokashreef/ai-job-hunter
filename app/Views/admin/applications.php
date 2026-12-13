<?php
/** @var array $applications */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.applications')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.showing', ['count' => count($applications), 'total' => count($applications)])) ?></p>
    </div>
</div>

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
