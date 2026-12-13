<?php
/** @var array $bundle */
/** @var array $steps */
$done = count(array_filter($steps, static fn (array $s): bool => (bool) ($s['done'] ?? false)));
$total = count($steps);
$percent = $total > 0 ? (int) round(($done / $total) * 100) : 0;
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('onboarding.title')) ?></h2>
        <p class="page-head__lead"><?= e(__('onboarding.lead')) ?></p>
    </div>
    <a class="btn btn--ghost btn--sm" href="<?= e(url('dashboard')) ?>"><?= e(__('nav.dashboard')) ?></a>
</div>

<section class="card">
    <div class="onboarding-head">
        <div class="meter" role="img" aria-label="<?= $percent ?>%">
            <span class="meter__bar" style="--value:<?= $percent ?>%"></span>
        </div>
        <strong><?= $done ?> / <?= $total ?></strong>
    </div>
    <ol class="step-list">
        <?php foreach ($steps as $index => $step): ?>
            <li class="step-list__item <?= !empty($step['done']) ? 'is-done' : '' ?>">
                <span class="step-list__num" aria-hidden="true"><?= $index + 1 ?></span>
                <div class="step-list__body">
                    <h3><?= e($step['label']) ?></h3>
                    <p><?= e($step['hint']) ?></p>
                </div>
                <div class="step-list__side">
                    <span class="pill <?= !empty($step['done']) ? 'pill--on' : 'pill--off' ?>">
                        <?= e(!empty($step['done']) ? __('onboarding.done') : __('onboarding.todo')) ?>
                    </span>
                    <a class="btn btn--sm btn--outline" href="<?= e(url($step['url'])) ?>"><?= e(__('onboarding.open')) ?></a>
                </div>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<div class="info-band">
    <p><?= e(__('dashboard.complete_profile_hint')) ?></p>
    <a class="btn btn--primary" href="<?= e(url('profile')) ?>"><?= e(__('dashboard.edit_profile')) ?></a>
</div>
