<?php
/** @var array $errors */
$nameError = $errors['name'] ?? null;
$emailError = $errors['email'] ?? null;
$passwordError = $errors['password'] ?? null;
$termsError = $errors['terms'] ?? null;
?>
<div class="auth-head">
    <h1><?= e(__('auth.register_title')) ?></h1>
    <p><?= e(__('auth.register_lead')) ?></p>
</div>

<form class="form" method="post" action="<?= e(url('register')) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="locale" value="<?= e(lang()) ?>">
    <div class="field">
        <label for="name"><?= e(__('common.name')) ?></label>
        <input id="name" name="name" type="text" autocomplete="name" required minlength="2" maxlength="120"
               value="<?= e(old('name')) ?>" <?= $nameError ? 'aria-invalid="true" aria-describedby="name-error"' : '' ?>>
        <?php if ($nameError): ?><p class="field__error" id="name-error"><?= e($nameError) ?></p><?php endif; ?>
    </div>
    <div class="field">
        <label for="email"><?= e(__('common.email')) ?></label>
        <input id="email" name="email" type="email" autocomplete="email" required maxlength="190"
               value="<?= e(old('email')) ?>" <?= $emailError ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
        <p class="field__hint"><?= e(__('auth.verify_email_hint')) ?></p>
        <?php if ($emailError): ?><p class="field__error" id="email-error"><?= e($emailError) ?></p><?php endif; ?>
    </div>
    <div class="field">
        <label for="password"><?= e(__('common.password')) ?></label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="10"
               <?= $passwordError ? 'aria-invalid="true" aria-describedby="password-error"' : '' ?>>
        <p class="field__hint"><?= e(__('auth.password_rules')) ?></p>
        <?php if ($passwordError): ?><p class="field__error" id="password-error"><?= e($passwordError) ?></p><?php endif; ?>
    </div>
    <div class="field">
        <label for="password_confirmation"><?= e(__('auth.confirm_password')) ?></label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
    </div>
    <div class="field field--check">
        <label class="checkbox">
            <input type="checkbox" name="terms" value="1" required <?= old('terms') ? 'checked' : '' ?>
                   <?= $termsError ? 'aria-invalid="true" aria-describedby="terms-error"' : '' ?>>
            <span><?= e(__('auth.terms_label')) ?></span>
        </label>
        <p class="field__hint">
            <a href="<?= e(url('terms')) ?>" target="_blank" rel="noopener"><?= e(__('nav.terms')) ?></a>
            ·
            <a href="<?= e(url('privacy')) ?>" target="_blank" rel="noopener"><?= e(__('nav.privacy')) ?></a>
        </p>
        <?php if ($termsError): ?><p class="field__error" id="terms-error"><?= e($termsError) ?></p><?php endif; ?>
    </div>
    <button class="btn btn--primary btn--block" type="submit"><?= e(__('auth.register_button')) ?></button>
</form>

<p class="auth-switch"><?= e(__('auth.have_account')) ?> <a href="<?= e(url('login')) ?>"><?= e(__('auth.login_link')) ?></a></p>
