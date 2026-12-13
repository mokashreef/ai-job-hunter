<?php
$sections = [];
for ($i = 1; $i <= 9; $i++) {
    $sections[] = ['pages.terms_s' . $i . '_title', 'pages.terms_s' . $i . '_body'];
}
?>
<section class="page-hero">
    <div class="container container--narrow">
        <p class="eyebrow"><?= e(__('nav.terms')) ?></p>
        <h1><?= e(__('pages.terms_title')) ?></h1>
        <p class="page-hero__lead"><?= e(__('pages.terms_lead')) ?></p>
        <p class="page-hero__meta"><?= e(__('pages.privacy_updated', ['date' => format_date('2026-01-01')])) ?></p>
    </div>
</section>

<section class="section section--tight">
    <div class="container container--narrow prose">
        <?php foreach ($sections as [$headingKey, $bodyKey]): ?>
            <h2><?= e(__($headingKey)) ?></h2>
            <p><?= e(__($bodyKey)) ?></p>
        <?php endforeach; ?>
        <div class="notice notice--muted">
            <p><?= e(__('pages.terms_note')) ?></p>
            <p><a href="<?= e(url('privacy')) ?>"><?= e(__('nav.privacy')) ?></a> · <a href="<?= e(url('faq')) ?>"><?= e(__('nav.faq')) ?></a></p>
        </div>
    </div>
</section>
