<?php
/** @var string $token */
/** @var array $errors */
$passwordError = $errors['password'] ?? null;
?>
<div class="auth-head">
    <h1><?= e(__('auth.reset_title')) ?></h1>
    <p><?= e(__('auth.reset_lead')) ?></p>
</div>

<form class="form" method="post" action="<?= e(url('password/reset')) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div class="field">
        <label for="password"><?= e(__('auth.new_password')) ?></label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="10"
               <?= $passwordError ? 'aria-invalid="true" aria-describedby="password-error"' : '' ?>>
        <p class="field__hint"><?= e(__('auth.password_rules')) ?></p>
        <?php if ($passwordError): ?><p class="field__error" id="password-error"><?= e($passwordError) ?></p><?php endif; ?>
    </div>
    <div class="field">
        <label for="password_confirmation"><?= e(__('auth.confirm_password')) ?></label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
    </div>
    <button class="btn btn--primary btn--block" type="submit"><?= e(__('auth.reset_button')) ?></button>
</form>
