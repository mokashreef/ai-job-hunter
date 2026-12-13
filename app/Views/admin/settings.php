<?php
/** @var array $settings */
/** @var bool $mailDev */
$get = static fn (string $key, string $default = '0'): string => array_key_exists($key, $settings) ? (string) $settings[$key] : $default;
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.settings')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.console')) ?></p>
    </div>
</div>

<?php if ($mailDev): ?>
    <div class="notice notice--warn"><p><?= e(__('admin.mail_log_notice')) ?></p></div>
<?php endif; ?>

<form class="card form form--grid" method="post" action="<?= e(url('admin/settings')) ?>">
    <?= csrf_field() ?>

    <h2 class="form__section-title"><?= e(__('admin.settings')) ?></h2>
    <div class="field">
        <label for="site_name"><?= e(__('admin.site_name')) ?></label>
        <input id="site_name" name="site_name" type="text" maxlength="120" value="<?= e($get('site_name', 'AI Job Hunter')) ?>">
    </div>
    <div class="field">
        <label for="job_retention_days"><?= e(__('admin.job_retention')) ?></label>
        <input id="job_retention_days" name="job_retention_days" type="number" min="0" max="3650" value="<?= e($get('job_retention_days', '60')) ?>">
        <p class="field__hint"><?= e(__('admin.job_retention_hint')) ?></p>
    </div>
    <div class="field">
        <label for="max_applications_per_day"><?= e(__('admin.max_applications')) ?></label>
        <input id="max_applications_per_day" name="max_applications_per_day" type="number" min="1" max="50" value="<?= e($get('max_applications_per_day', '5')) ?>">
    </div>

    <fieldset class="fieldset field--span2">
        <legend><?= e(__('admin.settings')) ?></legend>
        <label class="checkbox"><input type="checkbox" name="registration_open" value="1" <?= $get('registration_open', '1') === '1' ? 'checked' : '' ?>><span><?= e(__('admin.registration_open')) ?></span></label>
        <label class="checkbox"><input type="checkbox" name="email_verification_required" value="1" <?= $get('email_verification_required', '1') === '1' ? 'checked' : '' ?>><span><?= e(__('admin.email_verification')) ?></span></label>
        <label class="checkbox"><input type="checkbox" name="maintenance_mode" value="1" <?= $get('maintenance_mode') === '1' ? 'checked' : '' ?>><span><?= e(__('admin.maintenance_mode')) ?></span></label>
        <p class="field__hint"><?= e(__('admin.maintenance_hint')) ?></p>
    </fieldset>

    <div class="field field--span2">
        <span class="field__hint"><?= e(__('admin.mail_status')) ?>: <strong><?= e($mailDev ? __('install.mail_log') : __('install.mail_smtp')) ?></strong></span>
    </div>

    <div class="field field--actions field--span2">
        <button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button>
    </div>
</form>
