<?php
/** @var array $notifications */
/** @var array $pagination */
/** @var int $unread */
/** @var int $readCount */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('notifications.title')) ?></h2>
        <p class="page-head__lead"><?= e(__('notifications.lead')) ?></p>
    </div>
    <div class="page-head__actions">
        <?php if ($unread > 0): ?>
            <form method="post" action="<?= e(url('notifications/read-all')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn--ghost btn--sm" type="submit"><?= e(__('notifications.mark_all_read')) ?></button>
            </form>
        <?php endif; ?>
        <?php if (($readCount ?? 0) > 0): ?>
            <form method="post" action="<?= e(url('notifications/clear-read')) ?>" data-confirm="<?= e(__('notifications.clear_read_confirm')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn--ghost btn--sm text-danger" type="submit"><?= e(__('notifications.clear_read')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($notifications === []): ?>
    <div class="empty-state">
        <p class="empty-state__icon" aria-hidden="true">◔</p>
        <h3><?= e(__('notifications.empty')) ?></h3>
        <a class="btn btn--outline" href="<?= e(url('dashboard')) ?>"><?= e(__('nav.dashboard')) ?></a>
    </div>
<?php else: ?>
    <section class="card card--flush">
        <div class="notif-feed">
            <?php foreach ($notifications as $n): ?>
                <?php $isUnread = empty($n['read_at']); ?>
                <article class="notif-row <?= $isUnread ? 'is-unread' : '' ?>">
                    <span class="notif-row__type notif-row__type--<?= e((string) $n['type']) ?>">
                        <?= e(__('notifications.type_' . ((string) $n['type']))) ?>
                    </span>
                    <div class="notif-row__body">
                        <h3><?= e((string) $n['title']) ?></h3>
                        <?php if (trim((string) ($n['body'] ?? '')) !== ''): ?><p><?= e((string) $n['body']) ?></p><?php endif; ?>
                        <small class="muted"><?= e(time_ago((string) $n['created_at'])) ?></small>
                    </div>
                    <div class="notif-row__actions">
                        <?php if (!empty($n['link'])): ?>
                            <form method="post" action="<?= e(url('notifications/' . (int) $n['id'] . '/read')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn--xs btn--outline" type="submit"><?= e(__('notifications.open')) ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if ($isUnread): ?>
                            <form method="post" action="<?= e(url('notifications/' . (int) $n['id'] . '/read')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn--xs btn--ghost" type="submit"><?= e(__('notifications.mark_read')) ?></button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('notifications/' . (int) $n['id'] . '/delete')) ?>" data-confirm="<?= e(__('notifications.delete_confirm')) ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn--xs btn--ghost text-danger" type="submit"><?= e(__('common.delete')) ?></button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php include APP_PATH . '/Views/partials/pagination.php'; ?>
<?php endif; ?>
