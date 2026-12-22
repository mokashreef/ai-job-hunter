<?php
/** @var array $user */
/** @var array $settings */
/** @var array $ai */
/** @var array $providers */
/** @var array $autoApply */
/** @var array $sessions */
/** @var string $currentSessionHash */
/** @var array $timezones */
/** @var bool $mailDev */
/** @var bool $aiCloud */
/** @var int $maxApplications */
$sections = [
    ['id' => 'account', 'label' => __('settings.account')],
    ['id' => 'security', 'label' => __('settings.security')],
    ['id' => 'preferences', 'label' => __('settings.preferences')],
    ['id' => 'ai', 'label' => __('settings.ai')],
    ['id' => 'autoapply', 'label' => __('settings.autoapply')],
    ['id' => 'sessions', 'label' => __('settings.sessions')],
    ['id' => 'data', 'label' => __('settings.data')],
    ['id' => 'danger', 'label' => __('settings.danger')],
];
$list = static fn (mixed $value): string => implode(', ', array_map('strval', json_list($value)));
$devVerify = flash('dev_verify_url');
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('settings.title')) ?></h2>
        <p class="page-head__lead"><?= e(__('settings.lead')) ?></p>
    </div>
    <a class="btn btn--ghost btn--sm" href="<?= e(url('dashboard')) ?>"><?= e(__('nav.dashboard')) ?></a>
</div>

<nav class="section-nav" aria-label="<?= e(__('settings.title')) ?>">
    <?php foreach ($sections as $section): ?>
        <a href="#<?= e($section['id']) ?>"><?= e($section['label']) ?></a>
    <?php endforeach; ?>
</nav>

<section class="card" id="account">
    <div class="card__head"><h2><?= e(__('settings.account')) ?></h2></div>
    <p class="muted"><?= e(__('settings.account_hint')) ?></p>
    <?php if ($devVerify): ?>
        <div class="notice notice--warn">
            <p><?= e(__('auth.dev_link_body')) ?></p>
            <a class="btn btn--sm btn--outline" href="<?= e((string) $devVerify) ?>"><?= e(__('auth.verify_button')) ?></a>
        </div>
    <?php endif; ?>
    <form class="form form--grid" method="post" action="<?= e(url('settings/account')) ?>">
        <?= csrf_field() ?>
        <div class="field">
            <label for="name"><?= e(__('settings.display_name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="120" value="<?= e((string) $user['name']) ?>">
        </div>
        <div class="field">
            <label for="email"><?= e(__('common.email')) ?></label>
            <input id="email" name="email" type="email" required maxlength="190" value="<?= e((string) $user['email']) ?>">
            <p class="field__hint"><?= e(__('settings.email_hint')) ?></p>
        </div>
        <div class="field field--actions field--span2">
            <button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button>
        </div>
    </form>
</section>

<section class="card" id="security">
    <div class="card__head"><h2><?= e(__('settings.security')) ?></h2></div>
    <p class="muted"><?= e(__('settings.security_hint')) ?></p>
    <form class="form form--grid" method="post" action="<?= e(url('settings/password')) ?>">
        <?= csrf_field() ?>
        <div class="field">
            <label for="current_password"><?= e(__('settings.current_password')) ?></label>
            <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        </div>
        <div class="field">
            <label for="new_password"><?= e(__('settings.new_password')) ?></label>
            <input id="new_password" name="password" type="password" autocomplete="new-password" required minlength="10">
            <p class="field__hint"><?= e(__('auth.password_rules')) ?></p>
        </div>
        <div class="field">
            <label for="new_password_confirmation"><?= e(__('settings.confirm_password')) ?></label>
            <input id="new_password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        </div>
        <div class="field field--actions field--span2">
            <button class="btn btn--primary" type="submit"><?= e(__('settings.change_password')) ?></button>
        </div>
    </form>
    <form method="post" action="<?= e(url('settings/sessions/revoke')) ?>" data-confirm="<?= e(__('settings.revoke_sessions')) ?>?">
        <?= csrf_field() ?>
        <button class="btn btn--sm btn--outline" type="submit"><?= e(__('settings.revoke_sessions')) ?></button>
    </form>
</section>

<section class="card" id="preferences">
    <div class="card__head"><h2><?= e(__('settings.preferences')) ?></h2></div>
    <p class="muted"><?= e(__('settings.preferences_hint')) ?></p>
    <form class="form form--grid" method="post" action="<?= e(url('settings/preferences')) ?>">
        <?= csrf_field() ?>
        <div class="field">
            <label for="locale"><?= e(__('settings.locale')) ?></label>
            <select id="locale" name="locale">
                <option value="en" <?= (string) $settings['locale'] === 'en' ? 'selected' : '' ?>>English</option>
                <option value="ar" <?= (string) $settings['locale'] === 'ar' ? 'selected' : '' ?>>العربية</option>
            </select>
        </div>
        <div class="field">
            <label for="theme"><?= e(__('settings.theme')) ?></label>
            <?php $themeVal = (string) $settings['theme']; ?>
            <select id="theme" name="theme">
                <option value="system" <?= $themeVal === 'system' ? 'selected' : '' ?>><?= e(__('settings.theme_system')) ?></option>
                <option value="light" <?= $themeVal === 'light' ? 'selected' : '' ?>><?= e(__('settings.theme_light')) ?></option>
                <option value="dark" <?= $themeVal === 'dark' ? 'selected' : '' ?>><?= e(__('settings.theme_dark')) ?></option>
            </select>
        </div>
        <div class="field">
            <label for="timezone"><?= e(__('settings.timezone')) ?></label>
            <select id="timezone" name="timezone">
                <?php foreach ($timezones as $tz): ?>
                    <option value="<?= e($tz) ?>" <?= (string) $settings['timezone'] === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <fieldset class="fieldset field--span2">
            <legend><?= e(__('settings.email_notifications')) ?></legend>
            <p class="field__hint"><?= e(__('settings.email_notifications_hint')) ?></p>
            <label class="checkbox"><input type="checkbox" name="email_notifications" value="1" <?= !empty($settings['email_notifications']) ? 'checked' : '' ?>><span><?= e(__('settings.email_notifications')) ?></span></label>
            <label class="checkbox"><input type="checkbox" name="notify_new_matches" value="1" <?= !empty($settings['notify_new_matches']) ? 'checked' : '' ?>><span><?= e(__('settings.notify_matches')) ?></span></label>
            <label class="checkbox"><input type="checkbox" name="notify_application_status" value="1" <?= !empty($settings['notify_application_status']) ? 'checked' : '' ?>><span><?= e(__('settings.notify_status')) ?></span></label>
        </fieldset>
        <div class="field field--actions field--span2">
            <button class="btn btn--primary" type="submit"><?= e(__('settings.save_preferences')) ?></button>
        </div>
    </form>
</section>

<section class="card" id="ai">
    <div class="card__head">
        <h2><?= e(__('settings.ai')) ?></h2>
        <span class="pill <?= $aiCloud ? 'pill--on' : 'pill--off' ?>"><?= e($aiCloud ? __('misc.cloud_ai') : __('misc.local_only')) ?></span>
    </div>
    <p class="muted"><?= e(__('settings.ai_hint')) ?></p>
    <div class="notice notice--muted"><p><?= e(__('settings.ai_privacy')) ?></p></div>
    <form class="form form--grid" method="post" action="<?= e(url('settings/ai')) ?>">
        <?= csrf_field() ?>
        <div class="field">
            <label for="provider_slug"><?= e(__('settings.ai_provider')) ?></label>
            <select id="provider_slug" name="provider_slug" data-ai-provider>
                <?php foreach ($providers as $provider): ?>
                    <option value="<?= e((string) $provider['slug']) ?>"
                            data-base-url="<?= e((string) ($provider['base_url'] ?? '')) ?>"
                            data-model="<?= e((string) ($provider['default_model'] ?? '')) ?>"
                            <?= (string) $ai['provider_slug'] === (string) $provider['slug'] ? 'selected' : '' ?>>
                        <?= e((string) $provider['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="model"><?= e(__('settings.ai_model')) ?></label>
            <input id="model" name="model" type="text" maxlength="120" value="<?= e((string) ($ai['model'] ?? '')) ?>">
            <p class="field__hint"><?= e(__('settings.ai_models_hint')) ?></p>
        </div>
        <div class="field field--span2">
            <label for="base_url"><?= e(__('settings.ai_base_url')) ?></label>
            <input id="base_url" name="base_url" type="url" maxlength="255" value="<?= e((string) ($ai['base_url'] ?? '')) ?>" placeholder="https://api.example.com/v1">
            <p class="field__hint"><?= e(__('settings.ai_base_url_hint')) ?></p>
        </div>
        <div class="field field--span2">
            <label for="api_key"><?= e(__('settings.ai_key')) ?></label>
            <input id="api_key" name="api_key" type="password" autocomplete="off" maxlength="500" placeholder="<?= e(!empty($ai['api_key_masked']) ? __('settings.ai_key_set') . ' · ' . (string) $ai['api_key_masked'] : '') ?>">
            <p class="field__hint"><?= e(__('settings.ai_key_hint')) ?></p>
            <?php if (!empty($ai['api_key_masked'])): ?>
                <label class="checkbox"><input type="checkbox" name="clear_key" value="1"><span><?= e(__('settings.ai_clear_key')) ?></span></label>
            <?php endif; ?>
        </div>
        <div class="field field--span2">
            <label class="checkbox"><input type="checkbox" name="enabled" value="1" <?= !empty($ai['enabled']) ? 'checked' : '' ?>><span><?= e(__('settings.ai_enable')) ?></span></label>
            <label class="checkbox"><input type="checkbox" name="consent_share_data" value="1" <?= !empty($ai['consent_share_data']) ? 'checked' : '' ?>><span><?= e(__('settings.ai_consent')) ?></span></label>
        </div>
        <div class="field field--actions field--span2">
            <button class="btn btn--primary" type="submit"><?= e(__('settings.ai_save')) ?></button>
        </div>
    </form>
    <form method="post" action="<?= e(url('settings/ai/test')) ?>">
        <?= csrf_field() ?>
        <button class="btn btn--sm btn--outline" type="submit"><?= e(__('settings.ai_test')) ?></button>
    </form>
</section>

<section class="card" id="autoapply">
    <div class="card__head">
        <h2><?= e(__('settings.autoapply')) ?></h2>
        <span class="pill <?= !empty($autoApply['enabled']) ? 'pill--on' : 'pill--off' ?>"><?= e(!empty($autoApply['enabled']) ? __('misc.enabled') : __('misc.disabled')) ?></span>
    </div>
    <p class="muted"><?= e(__('settings.autoapply_hint')) ?></p>
    <div class="notice notice--muted"><p><?= e(__('settings.autoapply_safety')) ?></p></div>
    <form class="form form--grid" method="post" action="<?= e(url('settings/autoapply')) ?>">
        <?= csrf_field() ?>
        <div class="field field--span2">
            <label class="checkbox"><input type="checkbox" name="enabled" value="1" <?= !empty($autoApply['enabled']) ? 'checked' : '' ?>><span><?= e(__('settings.autoapply_enable')) ?></span></label>
        </div>
        <div class="field">
            <label for="mode"><?= e(__('settings.autoapply_mode')) ?></label>
            <?php $modeVal = (string) ($autoApply['mode'] ?? 'assisted'); ?>
            <select id="mode" name="mode">
                <option value="assisted" <?= $modeVal === 'assisted' ? 'selected' : '' ?>><?= e(__('settings.mode_assisted')) ?></option>
                <option value="automatic" <?= $modeVal === 'automatic' ? 'selected' : '' ?>><?= e(__('settings.mode_automatic')) ?></option>
            </select>
        </div>
        <div class="field">
            <label for="min_match_score"><?= e(__('settings.autoapply_score')) ?></label>
            <input id="min_match_score" name="min_match_score" type="number" min="0" max="100" value="<?= (int) ($autoApply['min_match_score'] ?? 75) ?>">
        </div>
        <div class="field">
            <label for="max_per_day"><?= e(__('settings.autoapply_max')) ?></label>
            <input id="max_per_day" name="max_per_day" type="number" min="1" max="<?= (int) $maxApplications ?>" value="<?= (int) ($autoApply['max_per_day'] ?? 5) ?>">
            <p class="field__hint"><?= e(__('settings.autoapply_max_hint', ['max' => (string) $maxApplications])) ?></p>
        </div>
        <div class="field">
            <label for="min_salary"><?= e(__('settings.autoapply_salary')) ?></label>
            <input id="min_salary" name="min_salary" type="number" min="0" step="100" value="<?= e((string) ($autoApply['min_salary'] ?? '')) ?>">
        </div>
        <div class="field field--span2">
            <label for="allowed_job_types"><?= e(__('settings.autoapply_types')) ?></label>
            <input id="allowed_job_types" name="allowed_job_types" type="text" value="<?= e($list($autoApply['allowed_job_types'] ?? null)) ?>">
            <p class="field__hint"><?= e(__('settings.autoapply_types_hint')) ?></p>
        </div>
        <div class="field field--span2">
            <label for="allowed_countries"><?= e(__('settings.autoapply_countries')) ?></label>
            <input id="allowed_countries" name="allowed_countries" type="text" value="<?= e($list($autoApply['allowed_countries'] ?? null)) ?>">
            <p class="field__hint"><?= e(__('settings.autoapply_countries_hint')) ?></p>
        </div>
        <div class="field">
            <label for="excluded_companies"><?= e(__('settings.autoapply_companies')) ?></label>
            <input id="excluded_companies" name="excluded_companies" type="text" value="<?= e($list($autoApply['excluded_companies'] ?? null)) ?>">
            <p class="field__hint"><?= e(__('settings.autoapply_companies_hint')) ?></p>
        </div>
        <div class="field">
            <label for="excluded_sources"><?= e(__('settings.autoapply_sources')) ?></label>
            <input id="excluded_sources" name="excluded_sources" type="text" value="<?= e($list($autoApply['excluded_sources'] ?? null)) ?>">
            <p class="field__hint"><?= e(__('settings.autoapply_sources_hint')) ?></p>
        </div>
        <fieldset class="fieldset field--span2">
            <legend><?= e(__('settings.autoapply')) ?></legend>
            <label class="checkbox"><input type="checkbox" name="only_verified_remote" value="1" <?= !empty($autoApply['only_verified_remote']) ? 'checked' : '' ?>><span><?= e(__('settings.autoapply_remote')) ?></span></label>
            <label class="checkbox"><input type="checkbox" name="auto_generate_cv" value="1" <?= !empty($autoApply['auto_generate_cv']) ? 'checked' : '' ?>><span><?= e(__('settings.autoapply_cv')) ?></span></label>
            <label class="checkbox"><input type="checkbox" name="auto_generate_cover_letter" value="1" <?= !empty($autoApply['auto_generate_cover_letter']) ? 'checked' : '' ?>><span><?= e(__('settings.autoapply_letter')) ?></span></label>
            <label class="checkbox"><input type="checkbox" name="auto_submit" value="1" <?= !empty($autoApply['auto_submit']) ? 'checked' : '' ?>><span><?= e(__('settings.autoapply_submit')) ?></span></label>
            <p class="field__hint"><?= e(__('settings.autoapply_submit_hint')) ?></p>
        </fieldset>
        <div class="field field--actions field--span2">
            <button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button>
        </div>
    </form>
</section>

<section class="card" id="sessions">
    <div class="card__head"><h2><?= e(__('settings.sessions')) ?></h2></div>
    <p class="muted"><?= e(__('settings.sessions_hint')) ?></p>
    <?php if ($sessions === []): ?>
        <p class="empty-inline"><?= e(__('settings.no_sessions')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(__('settings.sessions_agent')) ?></th>
                        <th scope="col"><?= e(__('settings.sessions_ip')) ?></th>
                        <th scope="col"><?= e(__('settings.sessions_seen')) ?></th>
                        <th scope="col"><?= e(__('common.actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $session): ?>
                        <tr>
                            <td><?= e(truncate((string) ($session['user_agent'] ?? __('common.unknown')), 70)) ?>
                                <?php if (hash_equals((string) ($currentSessionHash ?? ''), (string) ($session['session_hash'] ?? ''))): ?>
                                    <span class="badge"><?= e(__('settings.sessions_current')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="muted"><?= e((string) ($session['ip_address'] ?? '—')) ?></td>
                            <td class="muted"><?= e(time_ago((string) ($session['last_seen_at'] ?? $session['created_at']))) ?></td>
                            <td>
                                <?php if (!hash_equals((string) ($currentSessionHash ?? ''), (string) ($session['session_hash'] ?? ''))): ?>
                                    <form method="post" action="<?= e(url('settings/sessions/' . (int) ($session['id'] ?? 0) . '/revoke')) ?>" data-confirm="<?= e(__('settings.revoke_session_confirm', ['agent' => (string) ($session['user_agent'] ?? __('common.unknown'))])) ?>">
                                        <?= csrf_field() ?>
                                        <button class="btn btn--ghost btn--sm"><?= e(__('settings.revoke_session')) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" id="data">
    <div class="card__head"><h2><?= e(__('settings.data')) ?></h2></div>
    <p class="muted"><?= e(__('settings.data_hint')) ?></p>
    <a class="btn btn--outline" href="<?= e(url('settings/export')) ?>"><?= e(__('settings.export_data')) ?></a>
    <p class="field__hint"><?= e(__('settings.export_hint')) ?></p>
</section>

<section class="card card--danger" id="danger">
    <div class="card__head"><h2><?= e(__('settings.danger')) ?></h2></div>
    <p><?= e(__('settings.delete_warning')) ?></p>
    <form class="form form--grid" method="post" action="<?= e(url('settings/delete')) ?>" data-confirm="<?= e(__('settings.delete_warning')) ?>">
        <?= csrf_field() ?>
        <div class="field">
            <label for="delete_confirm"><?= e(__('settings.delete_type')) ?></label>
            <input id="delete_confirm" name="confirm" type="text" required autocomplete="off" placeholder="DELETE">
        </div>
        <div class="field">
            <label for="delete_password"><?= e(__('settings.delete_password')) ?></label>
            <input id="delete_password" name="password" type="password" required autocomplete="current-password">
        </div>
        <div class="field field--actions field--span2">
            <button class="btn btn--danger" type="submit"><?= e(__('settings.delete_button')) ?></button>
        </div>
    </form>
</section>
