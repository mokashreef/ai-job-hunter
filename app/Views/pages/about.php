<?php
$sections = [
    ['pages.about_mission_title', 'pages.about_mission_body'],
    ['pages.about_build_title', 'pages.about_build_body'],
    ['pages.about_free_title', 'pages.about_free_body'],
];
$does = ['pages.about_what_1', 'pages.about_what_2', 'pages.about_what_3', 'pages.about_what_4'];
$doesNot = ['pages.about_not_1', 'pages.about_not_2', 'pages.about_not_3'];
?>
<section class="page-hero">
    <div class="container container--narrow">
        <p class="eyebrow"><?= e(__('nav.about')) ?></p>
        <h1><?= e(__('pages.about_title')) ?></h1>
        <p class="page-hero__lead"><?= e(__('pages.about_lead')) ?></p>
    </div>
</section>

<section class="section section--tight">
    <div class="container container--narrow prose">
        <?php foreach ($sections as [$headingKey, $bodyKey]): ?>
            <h2><?= e(__($headingKey)) ?></h2>
            <p><?= e(__($bodyKey)) ?></p>
        <?php endforeach; ?>

        <h2><?= e(__('pages.about_what_title')) ?></h2>
        <ul class="check-list">
            <?php foreach ($does as $key): ?><li><?= e(__($key)) ?></li><?php endforeach; ?>
        </ul>

        <h2><?= e(__('pages.about_not_title')) ?></h2>
        <ul class="cross-list">
            <?php foreach ($doesNot as $key): ?><li><?= e(__($key)) ?></li><?php endforeach; ?>
        </ul>

        <h2><?= e(__('pages.about_ecosystem_title')) ?></h2>
        <p><?= e(__('pages.about_ecosystem_body')) ?></p>
        <ul class="link-list">
            <li><a href="https://code-elta6ur.net" target="_blank" rel="noopener noreferrer">code-elta6ur.net</a></li>
            <li><a href="https://code-elta6ur.com" target="_blank" rel="noopener noreferrer">code-elta6ur.com</a></li>
            <li><a href="https://github.com/mokashreef" target="_blank" rel="noopener noreferrer">github.com/mokashreef</a></li>
        </ul>

        <h2><?= e(__('pages.about_contact_title')) ?></h2>
        <p><?= e(__('pages.about_contact_body')) ?></p>
    </div>
</section>

<section class="section section--alt">
    <div class="container container--narrow cta-band">
        <div>
            <h2><?= e(__('home.start_title')) ?></h2>
            <p><?= e(__('home.start_body')) ?></p>
        </div>
        <div class="cta-band__actions">
            <?php if (auth() !== null): ?>
                <a class="btn btn--primary" href="<?= e(url('dashboard')) ?>"><?= e(__('nav.dashboard')) ?></a>
            <?php else: ?>
                <a class="btn btn--primary" href="<?= e(url('register')) ?>"><?= e(__('home.cta_primary')) ?></a>
                <a class="btn btn--ghost" href="<?= e(url('login')) ?>"><?= e(__('nav.login')) ?></a>
            <?php endif; ?>
        </div>
    </div>
</section>
