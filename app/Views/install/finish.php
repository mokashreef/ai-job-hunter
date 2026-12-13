<?php
/** @var array $completed */
?>
<section class="install-card install-card--done">
    <div class="done-mark" aria-hidden="true">✓</div>
    <h1><?= e(__('install.done_title')) ?></h1>
    <p><?= e(__('install.done_body')) ?></p>

    <ul class="detail-list">
        <li><span><?= e(__('install.done_admin')) ?></span><strong><?= e((string) ($completed['admin_email'] ?? '')) ?></strong></li>
        <?php if (!empty($completed['cron_secret'])): ?>
            <li><span><?= e(__('install.done_cron')) ?></span><strong class="mono"><?= e((string) $completed['cron_secret']) ?></strong></li>
        <?php endif; ?>
        <?php if (!empty($completed['site_url'])): ?>
            <li><span><?= e(__('install.site_url')) ?></span><strong><?= e((string) $completed['site_url']) ?></strong></li>
        <?php endif; ?>
    </ul>
    <?php if (!empty($completed['cron_secret'])): ?>
        <p class="muted"><?= e(__('install.done_cron_hint')) ?></p>
    <?php endif; ?>

    <div class="notice notice--warn"><p><?= e(__('install.done_lock')) ?></p></div>
    <p class="muted"><?= e(__('install.done_next')) ?></p>

    <a class="btn btn--primary btn--block" href="<?= e(url('login')) ?>"><?= e(__('install.go_login')) ?></a>
</section>
