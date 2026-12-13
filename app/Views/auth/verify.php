<?php
/** @var bool $verified */
/** @var bool $mailConfigured */
/** @var string|null $devUrl */
?>
<div class="auth-head">
    <h1><?= e(__('auth.verify_title')) ?></h1>
    <?php if ($verified): ?>
        <p><?= e(__('auth.verified_success')) ?></p>
    <?php else: ?>
        <p><?= e(__('auth.check_inbox')) ?></p>
    <?php endif; ?>
</div>

<?php if ($verified): ?>
    <div class="notice notice--success">
        <strong><span aria-hidden="true">✓</span> <?= e(__('auth.verified')) ?></strong>
    </div>
    <a class="btn btn--primary btn--block" href="<?= e(url('dashboard')) ?>"><?= e(__('nav.dashboard')) ?></a>
<?php else: ?>
    <?php if ($devUrl): ?>
        <div class="notice notice--warn">
            <strong><?= e(__('auth.dev_link_title')) ?></strong>
            <p><?= e(__('auth.dev_link_body')) ?></p>
            <a class="btn btn--sm btn--outline" href="<?= e($devUrl) ?>"><?= e(__('auth.verify_button')) ?></a>
        </div>
    <?php endif; ?>
    <?php if (!$mailConfigured): ?>
        <div class="notice notice--muted">
            <p><?= e(__('settings.mail_dev_notice')) ?></p>
        </div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('account/verify/resend')) ?>">
        <?= csrf_field() ?>
        <button class="btn btn--primary btn--block" type="submit"><?= e(__('auth.resend')) ?></button>
    </form>
    <p class="auth-switch"><a href="<?= e(url('dashboard')) ?>"><?= e(__('common.continue')) ?></a></p>
<?php endif; ?>
