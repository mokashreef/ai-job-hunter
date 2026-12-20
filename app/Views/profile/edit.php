<?php
/** @var array $bundle */
/** @var array $profile */
/** @var array $countries */
/** @var array $jobTypes */
/** @var array $levels */
/** @var array $skillCatalog */
$workTypes = json_list($profile['work_types'] ?? null);
$contractTypes = json_list($profile['contract_types'] ?? null);
$workCountries = json_list($profile['work_countries'] ?? null);
$val = static fn (string $key, mixed $default = '') => old($key, $profile[$key] ?? $default);
$dateVal = static fn (?string $d): string => $d ? substr($d, 0, 10) : '';
$sections = [
    ['id' => 'basics', 'label' => __('profile.basics')],
    ['id' => 'skills', 'label' => __('profile.skills_title')],
    ['id' => 'experience', 'label' => __('profile.experience_title')],
    ['id' => 'education', 'label' => __('profile.education_title')],
    ['id' => 'languages', 'label' => __('profile.languages_title')],
    ['id' => 'projects', 'label' => __('profile.projects_title')],
    ['id' => 'certifications', 'label' => __('profile.certifications_title')],
];
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('profile.title')) ?></h2>
        <p class="page-head__lead"><?= e(__('profile.lead')) ?></p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost btn--sm" href="<?= e(url('profile/import')) ?>"><?= e(__('resumes.import_cta')) ?></a>
        <a class="btn btn--ghost btn--sm" href="<?= e(url('profile/export')) ?>"><?= e(__('profile.export')) ?></a>
        <a class="btn btn--primary btn--sm" href="<?= e(url('matches')) ?>"><?= e(__('nav.matches')) ?></a>
    </div>
</div>

<nav class="section-nav" aria-label="<?= e(__('profile.title')) ?>">
    <?php foreach ($sections as $section): ?>
        <a href="#<?= e($section['id']) ?>"><?= e($section['label']) ?></a>
    <?php endforeach; ?>
</nav>

<section class="card" id="basics">
    <div class="card__head">
        <h2><?= e(__('profile.basics')) ?></h2>
        <span class="pill pill--off"><?= (int) ($bundle['completeness'] ?? 0) ?>%</span>
    </div>
    <p class="muted"><?= e(__('profile.basics_hint')) ?></p>
    <form class="form form--grid" method="post" action="<?= e(url('profile')) ?>">
        <?= csrf_field() ?>
        <div class="field field--span2">
            <label for="full_name"><?= e(__('profile.full_name')) ?> <span class="req">*</span></label>
            <input id="full_name" name="full_name" type="text" required maxlength="160" value="<?= e($val('full_name')) ?>">
        </div>
        <div class="field field--span2">
            <label for="headline"><?= e(__('profile.headline')) ?></label>
            <input id="headline" name="headline" type="text" maxlength="190" value="<?= e($val('headline')) ?>" placeholder="<?= e(__('profile.headline_placeholder')) ?>">
        </div>
        <div class="field">
            <label for="p-email"><?= e(__('profile.email')) ?></label>
            <input id="p-email" name="email" type="email" maxlength="190" value="<?= e($val('email')) ?>">
        </div>
        <div class="field">
            <label for="phone"><?= e(__('profile.phone')) ?></label>
            <input id="phone" name="phone" type="tel" maxlength="40" value="<?= e($val('phone')) ?>">
        </div>
        <div class="field">
            <label for="country"><?= e(__('profile.country')) ?></label>
            <select id="country" name="country">
                <option value=""><?= e(__('common.none')) ?></option>
                <?php foreach ($countries as $code => $names): ?>
                    <option value="<?= e($code) ?>" <?= strtoupper((string) $val('country')) === $code ? 'selected' : '' ?>><?= e(country_name((string) $code)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="city"><?= e(__('profile.city')) ?></label>
            <input id="city" name="city" type="text" maxlength="120" value="<?= e($val('city')) ?>">
        </div>
        <div class="field">
            <label for="address"><?= e(__('profile.address')) ?></label>
            <input id="address" name="address" type="text" maxlength="255" value="<?= e($val('address')) ?>">
        </div>
        <div class="field">
            <label for="availability"><?= e(__('profile.availability')) ?></label>
            <input id="availability" name="availability" type="text" maxlength="80" value="<?= e($val('availability')) ?>" placeholder="<?= e(__('profile.availability_placeholder')) ?>">
        </div>
        <div class="field">
            <label for="linkedin"><?= e(__('profile.linkedin')) ?></label>
            <input id="linkedin" name="linkedin" type="url" maxlength="255" value="<?= e($val('linkedin')) ?>" placeholder="https://">
        </div>
        <div class="field">
            <label for="github"><?= e(__('profile.github')) ?></label>
            <input id="github" name="github" type="url" maxlength="255" value="<?= e($val('github')) ?>" placeholder="https://">
        </div>
        <div class="field field--span2">
            <label for="portfolio"><?= e(__('profile.portfolio')) ?></label>
            <input id="portfolio" name="portfolio" type="url" maxlength="255" value="<?= e($val('portfolio')) ?>" placeholder="https://">
        </div>
        <div class="field field--span2">
            <label for="summary"><?= e(__('profile.summary')) ?></label>
            <textarea id="summary" name="summary" rows="5" maxlength="8000"><?= e($val('summary')) ?></textarea>
            <p class="field__hint"><?= e(__('profile.summary_hint')) ?></p>
        </div>
        <div class="field">
            <label for="years_experience"><?= e(__('profile.years_experience')) ?></label>
            <input id="years_experience" name="years_experience" type="number" min="0" max="70" step="0.5" value="<?= e($val('years_experience')) ?>">
        </div>
        <div class="field">
            <label for="expected_salary"><?= e(__('profile.expected_salary')) ?></label>
            <div class="field__inline">
                <input id="expected_salary" name="expected_salary" type="number" min="0" step="100" value="<?= e($val('expected_salary')) ?>">
                <input name="salary_currency" type="text" maxlength="3" class="input--currency" value="<?= e($val('salary_currency', 'USD')) ?>" aria-label="<?= e(__('profile.salary_currency')) ?>">
            </div>
            <p class="field__hint"><?= e(__('profile.expected_salary_hint')) ?></p>
        </div>
        <div class="field">
            <label for="remote_preference"><?= e(__('profile.remote_preference')) ?></label>
            <?php $rp = (string) $val('remote_preference', 'any'); ?>
            <select id="remote_preference" name="remote_preference">
                <option value="any" <?= $rp === 'any' ? 'selected' : '' ?>><?= e(__('profile.remote_any')) ?></option>
                <option value="remote" <?= $rp === 'remote' ? 'selected' : '' ?>><?= e(__('remote.remote')) ?></option>
                <option value="hybrid" <?= $rp === 'hybrid' ? 'selected' : '' ?>><?= e(__('remote.hybrid')) ?></option>
                <option value="onsite" <?= $rp === 'onsite' ? 'selected' : '' ?>><?= e(__('remote.onsite')) ?></option>
            </select>
        </div>

        <fieldset class="fieldset field--span2">
            <legend><?= e(__('profile.work_types')) ?></legend>
            <p class="field__hint"><?= e(__('profile.work_types_hint')) ?></p>
            <div class="check-grid">
                <?php foreach ($jobTypes as $canonical => $langKey): ?>
                    <label class="checkbox">
                        <input type="checkbox" name="work_types[]" value="<?= e($canonical) ?>" <?= in_array($canonical, $workTypes, true) ? 'checked' : '' ?>>
                        <span><?= e(__($langKey)) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <fieldset class="fieldset field--span2">
            <legend><?= e(__('profile.contract_types')) ?></legend>
            <p class="field__hint"><?= e(__('profile.contract_types_hint')) ?></p>
            <div class="check-grid">
                <?php foreach ($jobTypes as $canonical => $langKey): ?>
                    <label class="checkbox">
                        <input type="checkbox" name="contract_types[]" value="<?= e($canonical) ?>" <?= in_array($canonical, $contractTypes, true) ? 'checked' : '' ?>>
                        <span><?= e(__($langKey)) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <fieldset class="fieldset field--span2">
            <legend><?= e(__('profile.work_countries')) ?></legend>
            <p class="field__hint"><?= e(__('profile.work_countries_hint')) ?></p>
            <select name="work_countries[]" multiple size="8" aria-label="<?= e(__('profile.work_countries')) ?>">
                <?php foreach ($countries as $code => $names): ?>
                    <option value="<?= e($code) ?>" <?= in_array($code, $workCountries, true) ? 'selected' : '' ?>><?= e(country_name((string) $code)) ?></option>
                <?php endforeach; ?>
            </select>
        </fieldset>

        <div class="field field--span2 form__actions">
            <button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button>
        </div>
    </form>
</section>

<section class="card" id="skills">
    <div class="card__head"><h2><?= e(__('profile.skills_title')) ?></h2></div>
    <p class="muted"><?= e(__('profile.skills_lead')) ?></p>
    <?php if (($bundle['skills'] ?? []) === []): ?>
        <p class="empty-inline"><?= e(__('profile.no_items')) ?></p>
    <?php else: ?>
        <div class="chip-list chip-list--editable">
            <?php foreach ($bundle['skills'] as $skill): ?>
                <details class="chip-editor">
                    <summary>
                        <span class="skill-tag"><?= e($skill['name']) ?></span>
                        <small><?= e(__('profile.' . ($skill['level'] ?? 'intermediate'))) ?></small>
                    </summary>
                    <form class="form form--compact" method="post" action="<?= e(url('profile/skill/' . (int) $skill['id'])) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label><?= e(__('profile.skill_name')) ?></label>
                            <input name="name" type="text" maxlength="80" required value="<?= e($skill['name']) ?>" list="skill-catalog">
                        </div>
                        <div class="field-row">
                            <div class="field">
                                <label><?= e(__('profile.skill_category')) ?></label>
                                <select name="category">
                                    <option value="technical" <?= ($skill['category'] ?? '') === 'technical' ? 'selected' : '' ?>><?= e(__('profile.technical')) ?></option>
                                    <option value="soft" <?= ($skill['category'] ?? '') === 'soft' ? 'selected' : '' ?>><?= e(__('profile.soft')) ?></option>
                                </select>
                            </div>
                            <div class="field">
                                <label><?= e(__('profile.skill_level')) ?></label>
                                <select name="level">
                                    <?php foreach (['beginner', 'intermediate', 'advanced', 'expert'] as $level): ?>
                                        <option value="<?= e($level) ?>" <?= ($skill['level'] ?? '') === $level ? 'selected' : '' ?>><?= e(__('profile.' . $level)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label><?= e(__('profile.years')) ?></label>
                                <input name="years_experience" type="number" min="0" max="60" step="0.5" value="<?= e((string) ($skill['years_experience'] ?? '')) ?>">
                            </div>
                        </div>
                        <div class="form__actions">
                            <button class="btn btn--sm btn--primary" type="submit"><?= e(__('common.save')) ?></button>
                        </div>
                    </form>
                    <form method="post" action="<?= e(url('profile/skill/' . (int) $skill['id'] . '/delete')) ?>" data-confirm="<?= e(__('profile.delete_confirm')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--xs btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form class="form form--inline" method="post" action="<?= e(url('profile/skill')) ?>">
        <?= csrf_field() ?>
        <div class="field">
            <label for="new-skill"><?= e(__('profile.skill_add')) ?></label>
            <input id="new-skill" name="name" type="text" maxlength="80" required list="skill-catalog" placeholder="<?= e(__('profile.skill_name')) ?>">
            <datalist id="skill-catalog">
                <?php foreach ($skillCatalog as $canonical => $meta): ?>
                    <option value="<?= e($meta['display'] ?? $canonical) ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </div>
        <div class="field">
            <label for="new-skill-category"><?= e(__('profile.skill_category')) ?></label>
            <select id="new-skill-category" name="category">
                <option value="technical"><?= e(__('profile.technical')) ?></option>
                <option value="soft"><?= e(__('profile.soft')) ?></option>
            </select>
        </div>
        <div class="field">
            <label for="new-skill-level"><?= e(__('profile.skill_level')) ?></label>
            <select id="new-skill-level" name="level">
                <?php foreach (['beginner', 'intermediate', 'advanced', 'expert'] as $level): ?>
                    <option value="<?= e($level) ?>" <?= $level === 'intermediate' ? 'selected' : '' ?>><?= e(__('profile.' . $level)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn--outline" type="submit"><?= e(__('common.add')) ?></button>
    </form>
</section>

<section class="card" id="experience">
    <div class="card__head"><h2><?= e(__('profile.experience_title')) ?></h2></div>
    <p class="muted"><?= e(__('profile.experience_lead')) ?></p>
    <?php if (($bundle['experiences'] ?? []) === []): ?>
        <p class="empty-inline"><?= e(__('profile.no_items')) ?></p>
    <?php else: ?>
        <div class="item-list">
            <?php foreach ($bundle['experiences'] as $exp): ?>
                <details class="item-card">
                    <summary>
                        <div>
                            <strong><?= e($exp['title']) ?></strong>
                            <span class="muted"> · <?= e($exp['company']) ?></span>
                        </div>
                        <small>
                            <?= e(format_date((string) $exp['start_date'])) ?> —
                            <?= !empty($exp['is_current']) ? e(__('common.present')) : e(format_date((string) $exp['end_date'])) ?>
                        </small>
                    </summary>
                    <form class="form form--grid" method="post" action="<?= e(url('profile/experience/' . (int) $exp['id'])) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label><?= e(__('profile.job_title')) ?> <span class="req">*</span></label>
                            <input name="title" type="text" required maxlength="190" value="<?= e($exp['title']) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.company')) ?> <span class="req">*</span></label>
                            <input name="company" type="text" required maxlength="190" value="<?= e($exp['company']) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('common.location')) ?></label>
                            <input name="location" type="text" maxlength="190" value="<?= e((string) ($exp['location'] ?? '')) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.start_date')) ?></label>
                            <input name="start_date" type="date" value="<?= e($dateVal($exp['start_date'] ?? null)) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.end_date')) ?></label>
                            <input name="end_date" type="date" value="<?= e($dateVal($exp['end_date'] ?? null)) ?>">
                        </div>
                        <div class="field field--check">
                            <label class="checkbox">
                                <input type="checkbox" name="is_current" value="1" <?= !empty($exp['is_current']) ? 'checked' : '' ?>>
                                <span><?= e(__('profile.current_role')) ?></span>
                            </label>
                        </div>
                        <div class="field field--span2">
                            <label><?= e(__('profile.description')) ?></label>
                            <textarea name="description" rows="4" maxlength="12000"><?= e((string) ($exp['description'] ?? '')) ?></textarea>
                        </div>
                        <div class="field field--span2 form__actions">
                            <button class="btn btn--sm btn--primary" type="submit"><?= e(__('common.save')) ?></button>
                        </div>
                    </form>
                    <form method="post" action="<?= e(url('profile/experience/' . (int) $exp['id'] . '/delete')) ?>" data-confirm="<?= e(__('profile.delete_confirm')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--xs btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <details class="add-panel">
        <summary class="btn btn--outline"><?= e(__('profile.add_experience')) ?></summary>
        <form class="form form--grid" method="post" action="<?= e(url('profile/experience')) ?>">
            <?= csrf_field() ?>
            <div class="field">
                <label><?= e(__('profile.job_title')) ?> <span class="req">*</span></label>
                <input name="title" type="text" required maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('profile.company')) ?> <span class="req">*</span></label>
                <input name="company" type="text" required maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('common.location')) ?></label>
                <input name="location" type="text" maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('profile.start_date')) ?></label>
                <input name="start_date" type="date">
            </div>
            <div class="field">
                <label><?= e(__('profile.end_date')) ?></label>
                <input name="end_date" type="date">
            </div>
            <div class="field field--check">
                <label class="checkbox"><input type="checkbox" name="is_current" value="1"><span><?= e(__('profile.current_role')) ?></span></label>
            </div>
            <div class="field field--span2">
                <label><?= e(__('profile.description')) ?></label>
                <textarea name="description" rows="3" maxlength="12000"></textarea>
            </div>
            <div class="field field--span2 form__actions">
                <button class="btn btn--primary" type="submit"><?= e(__('common.add')) ?></button>
            </div>
        </form>
    </details>
</section>

<section class="card" id="education">
    <div class="card__head"><h2><?= e(__('profile.education_title')) ?></h2></div>
    <?php if (($bundle['education'] ?? []) === []): ?>
        <p class="empty-inline"><?= e(__('profile.no_items')) ?></p>
    <?php else: ?>
        <div class="item-list">
            <?php foreach ($bundle['education'] as $edu): ?>
                <details class="item-card">
                    <summary>
                        <div><strong><?= e($edu['institution']) ?></strong><span class="muted"> · <?= e((string) ($edu['degree'] ?? '')) ?></span></div>
                        <small><?= e(format_date((string) $edu['start_date'])) ?> — <?= e(format_date((string) $edu['end_date'])) ?></small>
                    </summary>
                    <form class="form form--grid" method="post" action="<?= e(url('profile/education/' . (int) $edu['id'])) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label><?= e(__('profile.institution')) ?> <span class="req">*</span></label>
                            <input name="institution" type="text" required maxlength="190" value="<?= e($edu['institution']) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.degree')) ?></label>
                            <input name="degree" type="text" maxlength="190" value="<?= e((string) ($edu['degree'] ?? '')) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.field_of_study')) ?></label>
                            <input name="field_of_study" type="text" maxlength="190" value="<?= e((string) ($edu['field_of_study'] ?? '')) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.start_date')) ?></label>
                            <input name="start_date" type="date" value="<?= e($dateVal($edu['start_date'] ?? null)) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.end_date')) ?></label>
                            <input name="end_date" type="date" value="<?= e($dateVal($edu['end_date'] ?? null)) ?>">
                        </div>
                        <div class="field field--span2">
                            <label><?= e(__('profile.description')) ?></label>
                            <textarea name="description" rows="3" maxlength="8000"><?= e((string) ($edu['description'] ?? '')) ?></textarea>
                        </div>
                        <div class="field field--span2 form__actions">
                            <button class="btn btn--sm btn--primary" type="submit"><?= e(__('common.save')) ?></button>
                        </div>
                    </form>
                    <form method="post" action="<?= e(url('profile/education/' . (int) $edu['id'] . '/delete')) ?>" data-confirm="<?= e(__('profile.delete_confirm')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--xs btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <details class="add-panel">
        <summary class="btn btn--outline"><?= e(__('profile.add_education')) ?></summary>
        <form class="form form--grid" method="post" action="<?= e(url('profile/education')) ?>">
            <?= csrf_field() ?>
            <div class="field">
                <label><?= e(__('profile.institution')) ?> <span class="req">*</span></label>
                <input name="institution" type="text" required maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('profile.degree')) ?></label>
                <input name="degree" type="text" maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('profile.field_of_study')) ?></label>
                <input name="field_of_study" type="text" maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('profile.start_date')) ?></label>
                <input name="start_date" type="date">
            </div>
            <div class="field">
                <label><?= e(__('profile.end_date')) ?></label>
                <input name="end_date" type="date">
            </div>
            <div class="field field--span2">
                <label><?= e(__('profile.description')) ?></label>
                <textarea name="description" rows="3" maxlength="8000"></textarea>
            </div>
            <div class="field field--span2 form__actions">
                <button class="btn btn--primary" type="submit"><?= e(__('common.add')) ?></button>
            </div>
        </form>
    </details>
</section>

<section class="card" id="languages">
    <div class="card__head"><h2><?= e(__('profile.languages_title')) ?></h2></div>
    <?php if (($bundle['languages'] ?? []) === []): ?>
        <p class="empty-inline"><?= e(__('profile.no_items')) ?></p>
    <?php else: ?>
        <div class="chip-list chip-list--editable">
            <?php foreach ($bundle['languages'] as $language): ?>
                <details class="chip-editor">
                    <summary>
                        <span class="skill-tag"><?= e($language['language']) ?></span>
                        <small><?= e(($language['proficiency'] ?? '') === 'native' ? __('proficiency.native') : (string) $language['proficiency']) ?></small>
                    </summary>
                    <form class="form form--compact" method="post" action="<?= e(url('profile/language/' . (int) $language['id'])) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label><?= e(__('profile.language')) ?></label>
                            <input name="language" type="text" required maxlength="60" value="<?= e($language['language']) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.proficiency')) ?></label>
                            <?php $prof = (string) ($language['proficiency'] ?? 'B1'); ?>
                            <select name="proficiency">
                                <?php foreach (['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'] as $level): ?>
                                    <option value="<?= e($level) ?>" <?= $prof === $level ? 'selected' : '' ?>><?= e($level === 'native' ? __('proficiency.native') : $level) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form__actions">
                            <button class="btn btn--sm btn--primary" type="submit"><?= e(__('common.save')) ?></button>
                        </div>
                    </form>
                    <form method="post" action="<?= e(url('profile/language/' . (int) $language['id'] . '/delete')) ?>" data-confirm="<?= e(__('profile.delete_confirm')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--xs btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form class="form form--inline" method="post" action="<?= e(url('profile/language')) ?>">
        <?= csrf_field() ?>
        <div class="field">
            <label for="new-language"><?= e(__('profile.add_language')) ?></label>
            <input id="new-language" name="language" type="text" maxlength="60" required placeholder="<?= e(__('profile.language')) ?>">
        </div>
        <div class="field">
            <label for="new-proficiency"><?= e(__('profile.proficiency')) ?></label>
            <select id="new-proficiency" name="proficiency">
                <?php foreach (['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'] as $level): ?>
                    <option value="<?= e($level) ?>" <?= $level === 'B1' ? 'selected' : '' ?>><?= e($level === 'native' ? __('proficiency.native') : $level) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn--outline" type="submit"><?= e(__('common.add')) ?></button>
    </form>
</section>

<section class="card" id="projects">
    <div class="card__head"><h2><?= e(__('profile.projects_title')) ?></h2></div>
    <p class="muted"><?= e(__('profile.projects_lead')) ?></p>
    <?php if (($bundle['projects'] ?? []) === []): ?>
        <p class="empty-inline"><?= e(__('profile.no_items')) ?></p>
    <?php else: ?>
        <div class="item-list">
            <?php foreach ($bundle['projects'] as $project): ?>
                <?php $tech = implode(', ', array_map('strval', json_list($project['tech'] ?? null))); ?>
                <details class="item-card">
                    <summary><strong><?= e($project['name']) ?></strong><small><?= e(truncate($tech, 60)) ?></small></summary>
                    <form class="form form--grid" method="post" action="<?= e(url('profile/project/' . (int) $project['id'])) ?>">
                        <?= csrf_field() ?>
                        <div class="field field--span2">
                            <label><?= e(__('profile.project_name')) ?> <span class="req">*</span></label>
                            <input name="name" type="text" required maxlength="190" value="<?= e($project['name']) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.project_url')) ?></label>
                            <input name="url" type="url" maxlength="255" value="<?= e((string) ($project['url'] ?? '')) ?>" placeholder="https://">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.tech')) ?></label>
                            <input name="tech" type="text" maxlength="500" value="<?= e($tech) ?>">
                            <p class="field__hint"><?= e(__('profile.tech_hint')) ?></p>
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.start_date')) ?></label>
                            <input name="start_date" type="date" value="<?= e($dateVal($project['start_date'] ?? null)) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.end_date')) ?></label>
                            <input name="end_date" type="date" value="<?= e($dateVal($project['end_date'] ?? null)) ?>">
                        </div>
                        <div class="field field--span2">
                            <label><?= e(__('profile.description')) ?></label>
                            <textarea name="description" rows="3" maxlength="8000"><?= e((string) ($project['description'] ?? '')) ?></textarea>
                        </div>
                        <div class="field field--span2 form__actions">
                            <button class="btn btn--sm btn--primary" type="submit"><?= e(__('common.save')) ?></button>
                        </div>
                    </form>
                    <form method="post" action="<?= e(url('profile/project/' . (int) $project['id'] . '/delete')) ?>" data-confirm="<?= e(__('profile.delete_confirm')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--xs btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <details class="add-panel">
        <summary class="btn btn--outline"><?= e(__('profile.add_project')) ?></summary>
        <form class="form form--grid" method="post" action="<?= e(url('profile/project')) ?>">
            <?= csrf_field() ?>
            <div class="field field--span2">
                <label><?= e(__('profile.project_name')) ?> <span class="req">*</span></label>
                <input name="name" type="text" required maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('profile.project_url')) ?></label>
                <input name="url" type="url" maxlength="255" placeholder="https://">
            </div>
            <div class="field">
                <label><?= e(__('profile.tech')) ?></label>
                <input name="tech" type="text" maxlength="500" placeholder="PHP, MySQL">
            </div>
            <div class="field">
                <label><?= e(__('profile.start_date')) ?></label>
                <input name="start_date" type="date">
            </div>
            <div class="field">
                <label><?= e(__('profile.end_date')) ?></label>
                <input name="end_date" type="date">
            </div>
            <div class="field field--span2">
                <label><?= e(__('profile.description')) ?></label>
                <textarea name="description" rows="3" maxlength="8000"></textarea>
            </div>
            <div class="field field--span2 form__actions">
                <button class="btn btn--primary" type="submit"><?= e(__('common.add')) ?></button>
            </div>
        </form>
    </details>
</section>

<section class="card" id="certifications">
    <div class="card__head"><h2><?= e(__('profile.certifications_title')) ?></h2></div>
    <?php if (($bundle['certifications'] ?? []) === []): ?>
        <p class="empty-inline"><?= e(__('profile.no_items')) ?></p>
    <?php else: ?>
        <div class="item-list">
            <?php foreach ($bundle['certifications'] as $cert): ?>
                <details class="item-card">
                    <summary><strong><?= e($cert['name']) ?></strong><small><?= e((string) ($cert['issuer'] ?? '')) ?></small></summary>
                    <form class="form form--grid" method="post" action="<?= e(url('profile/certification/' . (int) $cert['id'])) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label><?= e(__('profile.certification_name')) ?> <span class="req">*</span></label>
                            <input name="name" type="text" required maxlength="190" value="<?= e($cert['name']) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.issuer')) ?></label>
                            <input name="issuer" type="text" maxlength="190" value="<?= e((string) ($cert['issuer'] ?? '')) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.issue_date')) ?></label>
                            <input name="issue_date" type="date" value="<?= e($dateVal($cert['issue_date'] ?? null)) ?>">
                        </div>
                        <div class="field">
                            <label><?= e(__('profile.credential_url')) ?></label>
                            <input name="credential_url" type="url" maxlength="255" value="<?= e((string) ($cert['credential_url'] ?? '')) ?>" placeholder="https://">
                        </div>
                        <div class="field field--span2 form__actions">
                            <button class="btn btn--sm btn--primary" type="submit"><?= e(__('common.save')) ?></button>
                        </div>
                    </form>
                    <form method="post" action="<?= e(url('profile/certification/' . (int) $cert['id'] . '/delete')) ?>" data-confirm="<?= e(__('profile.delete_confirm')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--xs btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <details class="add-panel">
        <summary class="btn btn--outline"><?= e(__('profile.add_certification')) ?></summary>
        <form class="form form--grid" method="post" action="<?= e(url('profile/certification')) ?>">
            <?= csrf_field() ?>
            <div class="field">
                <label><?= e(__('profile.certification_name')) ?> <span class="req">*</span></label>
                <input name="name" type="text" required maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('profile.issuer')) ?></label>
                <input name="issuer" type="text" maxlength="190">
            </div>
            <div class="field">
                <label><?= e(__('profile.issue_date')) ?></label>
                <input name="issue_date" type="date">
            </div>
            <div class="field">
                <label><?= e(__('profile.credential_url')) ?></label>
                <input name="credential_url" type="url" maxlength="255" placeholder="https://">
            </div>
            <div class="field field--span2 form__actions">
                <button class="btn btn--primary" type="submit"><?= e(__('common.add')) ?></button>
            </div>
        </form>
    </details>
</section>
