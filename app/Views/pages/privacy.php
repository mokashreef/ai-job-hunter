<?php
$sections = [];
for ($i = 1; $i <= 9; $i++) {
    $sections[] = ['pages.privacy_s' . $i . '_title', 'pages.privacy_s' . $i . '_body'];
}
?>
<section class="page-hero">
    <div class="container container--narrow">
        <p class="eyebrow"><?= e(__('nav.privacy')) ?></p>
        <h1><?= e(__('pages.privacy_title')) ?></h1>
        <p class="page-hero__lead"><?= e(__('pages.privacy_lead')) ?></p>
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
            <p><?= e(__('pages.privacy_note')) ?></p>
            <p>
                <a href="https://code-elta6ur.net" target="_blank" rel="noopener noreferrer">code-elta6ur.net</a>
                ·
                <a href="https://github.com/mokashreef" target="_blank" rel="noopener noreferrer">github.com/mokashreef</a>
            </p>
        </div>
    </div>
</section>
