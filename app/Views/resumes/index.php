<?php
/** @var array $resumes */
/** @var array $bundle */
/** @var bool $minimum */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('resumes.title')) ?></h2>
        <p class="page-head__lead"><?= e(__('resumes.lead')) ?></p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost btn--sm" href="<?= e(url('profile/import')) ?>"><?= e(__('resumes.import_cta')) ?></a>
        <a class="btn btn--primary btn--sm" href="<?= e(url('profile')) ?>"><?= e(__('profile.title')) ?></a>
    </div>
</div>

<section class="card">
    <div class="card__head"><h2><?= e(__('resumes.generate_title')) ?></h2></div>
    <p class="muted"><?= e(__('resumes.generate_lead')) ?></p>
    <?php if (!$minimum): ?>
        <div class="notice notice--warn">
            <p><?= e(__('resumes.profile_incomplete')) ?></p>
            <a class="btn btn--sm btn--outline" href="<?= e(url('profile')) ?>"><?= e(__('dashboard.complete_profile')) ?></a>
        </div>
    <?php else: ?>
        <form class="form form--inline" method="post" action="<?= e(url('resumes/generate')) ?>">
            <?= csrf_field() ?>
            <div class="field">
                <label for="format"><?= e(__('resumes.format')) ?></label>
                <select id="format" name="format">
                    <option value="pdf"><?= e(__('resumes.pdf')) ?></option>
                    <option value="docx"><?= e(__('resumes.docx')) ?></option>
                </select>
            </div>
            <button class="btn btn--primary" type="submit"><?= e(__('resumes.generate_button')) ?></button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card__head">
        <h2><?= e(__('resumes.title')) ?></h2>
        <span class="badge"><?= count($resumes) ?></span>
    </div>
    <?php if ($resumes === []): ?>
        <div class="empty-state empty-state--sm">
            <p class="empty-state__icon" aria-hidden="true">▣</p>
            <p><?= e(__('resumes.empty')) ?></p>
            <p class="muted"><?= e(__('resumes.empty_hint')) ?></p>
            <a class="btn btn--sm btn--outline" href="<?= e(url('profile/import')) ?>"><?= e(__('resumes.import_cta')) ?></a>
        </div>
    <?php else: ?>
        <div class="item-list">
            <?php foreach ($resumes as $resume): ?>
                <?php $isDefault = !empty($resume['is_default']); ?>
                <article class="item-card item-card--static">
                    <div class="item-card__head">
                        <div>
                            <strong><?= e($resume['title']) ?></strong>
                            <p class="muted">
                                <?= e(__('resumes.source_' . ($resume['source'] ?? 'manual'))) ?>
                                · <?= e(__('resumes.created')) ?> <?= e(format_date((string) $resume['created_at'])) ?>
                            </p>
                        </div>
                        <div class="chip-row">
                            <?php if ($isDefault): ?><span class="pill pill--on"><?= e(__('resumes.default')) ?></span><?php endif; ?>
                            <?php if (!empty($resume['original_name'])): ?>
                                <span class="chip chip--muted"><?= e(truncate((string) $resume['original_name'], 40)) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="item-card__actions">
                        <a class="btn btn--xs btn--outline" href="<?= e(url('resumes/' . (int) $resume['id'] . '/download/pdf')) ?>"><?= e(__('resumes.download_pdf')) ?></a>
                        <a class="btn btn--xs btn--outline" href="<?= e(url('resumes/' . (int) $resume['id'] . '/download/docx')) ?>"><?= e(__('resumes.download_docx')) ?></a>
                        <?php if (!$isDefault): ?>
                            <form method="post" action="<?= e(url('resumes/' . (int) $resume['id'] . '/default')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn--xs btn--ghost" type="submit"><?= e(__('resumes.make_default')) ?></button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('resumes/' . (int) $resume['id'] . '/delete')) ?>" data-confirm="<?= e(__('resumes.delete_confirm')) ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn--xs btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
