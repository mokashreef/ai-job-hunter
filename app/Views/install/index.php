<?php
/** @var int $step */
/** @var array $checks */
/** @var bool $passed */
/** @var array $data */
/** @var string $defaultUrl */
/** @var bool $allowSqlite */
$errors = \App\Core\Session::errors();
$old = old_inputs();
$val = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $data[$key] ?? $default);
$steps = [1 => __('install.step1'), 2 => __('install.step2'), 3 => __('install.step3')];
?>
<section class="install-card">
    <header class="install-card__head">
        <p class="eyebrow"><?= e(__('install.step', ['step' => (string) $step])) ?></p>
        <h1><?= e(__('install.welcome')) ?></h1>
        <p><?= e(__('install.welcome_body')) ?></p>
    </header>

    <ol class="wizard-steps">
        <?php foreach ($steps as $number => $label): ?>
            <li class="wizard-steps__item <?= $number === $step ? 'is-active' : '' ?> <?= $number < $step ? 'is-done' : '' ?>">
                <span class="wizard-steps__num" aria-hidden="true"><?= $number < $step ? '✓' : $number ?></span>
                <span><?= e($label) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>

    <?php if ($step === 1): ?>
        <h2><?= e(__('install.requirements')) ?></h2>
        <?php if (!$passed): ?>
            <div class="notice notice--error"><p><?= e(__('install.required_fail')) ?></p></div>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="table table--checks">
                <thead>
                    <tr>
                        <th scope="col"><?= e(__('install.requirement')) ?></th>
                        <th scope="col"><?= e(__('install.result')) ?></th>
                        <th scope="col"><?= e(__('install.detail')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($checks as $check): ?>
                        <tr class="<?= $check['ok'] ? 'is-ok' : ($check['required'] ? 'is-fail' : 'is-warn') ?>">
                            <td><?= e((string) $check['label']) ?><?= $check['required'] ? '' : ' <small class="muted">(' . e(__('install.optional')) . ')</small>' ?></td>
                            <td>
                                <span class="pill <?= $check['ok'] ? 'pill--on' : ($check['required'] ? 'pill--warn' : 'pill--off') ?>">
                                    <?= e($check['ok'] ? __('install.ok') : __('install.missing')) ?>
                                </span>
                            </td>
                            <td class="muted"><?= e((string) $check['detail']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="form__actions">
            <?php if ($passed): ?>
                <a class="btn btn--primary" href="<?= e(url('install?step=2')) ?>"><?= e(__('common.continue')) ?></a>
            <?php else: ?>
                <a class="btn btn--outline" href="<?= e(url('install?step=1')) ?>"><?= e(__('common.refresh')) ?></a>
            <?php endif; ?>
        </div>
    <?php elseif ($step === 2): ?>
        <form class="form form--grid" method="post" action="<?= e(url('install/database')) ?>">
            <?= csrf_field() ?>
            <h2 class="form__section-title"><?= e(__('install.site_section')) ?></h2>
            <div class="field">
                <label for="site_name"><?= e(__('install.site_name')) ?></label>
                <input id="site_name" name="site_name" type="text" maxlength="120" value="<?= e($val('site_name', 'AI Job Hunter')) ?>">
            </div>
            <div class="field">
                <label for="locale"><?= e(__('install.locale')) ?></label>
                <select id="locale" name="locale">
                    <option value="en" <?= $val('locale', 'en') === 'en' ? 'selected' : '' ?>>English</option>
                    <option value="ar" <?= $val('locale', 'en') === 'ar' ? 'selected' : '' ?>>العربية</option>
                </select>
            </div>
            <div class="field field--span2">
                <label for="site_url"><?= e(__('install.site_url')) ?></label>
                <input id="site_url" name="site_url" type="url" required value="<?= e($val('site_url', $defaultUrl)) ?>">
                <p class="field__hint"><?= e(__('install.site_url_hint')) ?></p>
                <?php if (isset($errors['site_url'])): ?><p class="field__error"><?= e($errors['site_url']) ?></p><?php endif; ?>
            </div>

            <h2 class="form__section-title"><?= e(__('install.database_section')) ?></h2>
            <div class="field field--span2">
                <label for="db_driver"><?= e(__('install.db_driver')) ?></label>
                <select id="db_driver" name="db_driver" data-db-driver>
                    <option value="mysql" <?= $val('db_driver', 'mysql') === 'mysql' ? 'selected' : '' ?>><?= e(__('install.db_mysql')) ?></option>
                    <?php if ($allowSqlite): ?>
                        <option value="sqlite" <?= $val('db_driver', 'mysql') === 'sqlite' ? 'selected' : '' ?>><?= e(__('install.db_sqlite')) ?></option>
                    <?php endif; ?>
                </select>
                <p class="field__hint"><?= e(__('install.db_hint')) ?></p>
            </div>
            <div class="field">
                <label for="db_host"><?= e(__('install.db_host')) ?></label>
                <input id="db_host" name="db_host" type="text" value="<?= e($val('db_host', 'localhost')) ?>" data-db-mysql>
                <?php if (isset($errors['db_host'])): ?><p class="field__error"><?= e($errors['db_host']) ?></p><?php endif; ?>
            </div>
            <div class="field">
                <label for="db_port"><?= e(__('install.db_port')) ?></label>
                <input id="db_port" name="db_port" type="number" min="1" max="65535" value="<?= e($val('db_port', '3306')) ?>" data-db-mysql>
            </div>
            <div class="field">
                <label for="db_name"><?= e(__('install.db_name')) ?></label>
                <input id="db_name" name="db_name" type="text" value="<?= e($val('db_name')) ?>" data-db-mysql>
                <?php if (isset($errors['db_name'])): ?><p class="field__error"><?= e($errors['db_name']) ?></p><?php endif; ?>
            </div>
            <div class="field">
                <label for="db_user"><?= e(__('install.db_user')) ?></label>
                <input id="db_user" name="db_user" type="text" value="<?= e($val('db_user')) ?>" data-db-mysql>
                <?php if (isset($errors['db_user'])): ?><p class="field__error"><?= e($errors['db_user']) ?></p><?php endif; ?>
            </div>
            <div class="field field--span2">
                <label for="db_pass"><?= e(__('install.db_pass')) ?></label>
                <input id="db_pass" name="db_pass" type="password" autocomplete="off" value="<?= e($val('db_pass')) ?>" data-db-mysql>
            </div>
            <?php if ($allowSqlite): ?>
                <div class="notice notice--muted field--span2" data-db-sqlite hidden><p><?= e(__('install.sqlite_hint')) ?></p></div>
            <?php endif; ?>

            <div class="form__actions field--span2">
                <button class="btn btn--primary" type="submit"><?= e(__('install.test_connection')) ?></button>
            </div>
        </form>
    <?php else: ?>
        <form class="form form--grid" method="post" action="<?= e(url('install/run')) ?>">
            <?= csrf_field() ?>
            <h2 class="form__section-title"><?= e(__('install.admin_section')) ?></h2>
            <div class="field">
                <label for="admin_name"><?= e(__('install.admin_name')) ?></label>
                <input id="admin_name" name="admin_name" type="text" required maxlength="120" value="<?= e($val('admin_name')) ?>">
                <?php if (isset($errors['admin_name'])): ?><p class="field__error"><?= e($errors['admin_name']) ?></p><?php endif; ?>
            </div>
            <div class="field">
                <label for="admin_email"><?= e(__('install.admin_email')) ?></label>
                <input id="admin_email" name="admin_email" type="email" required maxlength="190" value="<?= e($val('admin_email')) ?>">
                <?php if (isset($errors['admin_email'])): ?><p class="field__error"><?= e($errors['admin_email']) ?></p><?php endif; ?>
            </div>
            <div class="field">
                <label for="admin_password"><?= e(__('install.admin_password')) ?></label>
                <input id="admin_password" name="admin_password" type="password" required minlength="10" autocomplete="new-password">
                <?php if (isset($errors['admin_password'])): ?><p class="field__error"><?= e($errors['admin_password']) ?></p><?php endif; ?>
            </div>
            <div class="field">
                <label for="admin_password_confirmation"><?= e(__('install.admin_password_confirm')) ?></label>
                <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" required autocomplete="new-password">
            </div>

            <h2 class="form__section-title"><?= e(__('install.mail_section')) ?></h2>
            <div class="field field--span2">
                <label for="mail_driver"><?= e(__('install.mail_driver')) ?></label>
                <select id="mail_driver" name="mail_driver" data-mail-driver>
                    <option value="log" <?= $val('mail_driver', 'log') === 'log' ? 'selected' : '' ?>><?= e(__('install.mail_log')) ?></option>
                    <option value="smtp" <?= $val('mail_driver', 'log') === 'smtp' ? 'selected' : '' ?>><?= e(__('install.mail_smtp')) ?></option>
                    <option value="mail" <?= $val('mail_driver', 'log') === 'mail' ? 'selected' : '' ?>><?= e(__('install.mail_php')) ?></option>
                </select>
                <p class="field__hint"><?= e(__('install.mail_hint')) ?></p>
            </div>
            <div class="field" data-mail-smtp>
                <label for="mail_host"><?= e(__('install.mail_host')) ?></label>
                <input id="mail_host" name="mail_host" type="text" value="<?= e($val('mail_host')) ?>">
            </div>
            <div class="field" data-mail-smtp>
                <label for="mail_port"><?= e(__('install.mail_port')) ?></label>
                <input id="mail_port" name="mail_port" type="number" min="1" max="65535" value="<?= e($val('mail_port', '587')) ?>">
            </div>
            <div class="field" data-mail-smtp>
                <label for="mail_username"><?= e(__('install.mail_username')) ?></label>
                <input id="mail_username" name="mail_username" type="text" value="<?= e($val('mail_username')) ?>">
            </div>
            <div class="field" data-mail-smtp>
                <label for="mail_password"><?= e(__('install.mail_password')) ?></label>
                <input id="mail_password" name="mail_password" type="password" autocomplete="off">
            </div>
            <div class="field" data-mail-smtp>
                <label for="mail_encryption"><?= e(__('install.mail_encryption')) ?></label>
                <select id="mail_encryption" name="mail_encryption">
                    <?php foreach (['tls', 'ssl', 'none'] as $enc): ?>
                        <option value="<?= e($enc) ?>" <?= $val('mail_encryption', 'tls') === $enc ? 'selected' : '' ?>><?= e(strtoupper($enc)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" data-mail-smtp>
                <label for="mail_from_email"><?= e(__('install.mail_from_email')) ?></label>
                <input id="mail_from_email" name="mail_from_email" type="email" value="<?= e($val('mail_from_email')) ?>">
            </div>

            <div class="form__actions field--span2">
                <button class="btn btn--primary" type="submit"><?= e(__('install.run')) ?></button>
            </div>
        </form>
        <p class="muted"><?= e(__('install.security_note')) ?></p>
    <?php endif; ?>
</section>
