<?php
/** @var array $errors */
$emailError = $errors['email'] ?? null;
?>
<div class="auth-head">
    <h1><?= e(__('auth.login_title')) ?></h1>
    <p><?= e(__('auth.login_lead')) ?></p>
</div>

<form class="form" method="post" action="<?= e(url('login')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field">
        <label for="email"><?= e(__('common.email')) ?></label>
        <input id="email" name="email" type="email" autocomplete="email" required
               value="<?= e(old('email')) ?>" <?= $emailError ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
        <?php if ($emailError): ?><p class="field__error" id="email-error"><?= e($emailError) ?></p><?php endif; ?>
    </div>
    <div class="field">
        <div class="field__label-row">
            <label for="password"><?= e(__('common.password')) ?></label>
            <a class="field__link" href="<?= e(url('password/request')) ?>"><?= e(__('auth.forgot_password')) ?></a>
        </div>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn--primary btn--block" type="submit"><?= e(__('auth.login_button')) ?></button>
</form>

<p class="auth-switch"><?= e(__('auth.no_account')) ?> <a href="<?= e(url('register')) ?>"><?= e(__('auth.create_account')) ?></a></p>
