<?php
/** @var array $errors */
$emailError = $errors['email'] ?? null;
$devReset = flash('dev_reset_url');
?>
<div class="auth-head">
    <h1><?= e(__('auth.forgot_title')) ?></h1>
    <p><?= e(__('auth.forgot_lead')) ?></p>
</div>

<form class="form" method="post" action="<?= e(url('password/request')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field">
        <label for="email"><?= e(__('common.email')) ?></label>
        <input id="email" name="email" type="email" autocomplete="email" required
               value="<?= e(old('email')) ?>" <?= $emailError ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
        <?php if ($emailError): ?><p class="field__error" id="email-error"><?= e($emailError) ?></p><?php endif; ?>
    </div>
    <button class="btn btn--primary btn--block" type="submit"><?= e(__('auth.send_reset')) ?></button>
</form>

<?php if ($devReset): ?>
    <div class="notice notice--warn">
        <strong><?= e(__('auth.dev_link_title')) ?></strong>
        <p><?= e(__('auth.dev_link_body')) ?></p>
        <a class="btn btn--sm btn--outline" href="<?= e((string) $devReset) ?>"><?= e(__('auth.reset_button')) ?></a>
    </div>
<?php endif; ?>

<p class="auth-switch"><a href="<?= e(url('login')) ?>"><?= e(__('auth.login_link')) ?></a></p>
