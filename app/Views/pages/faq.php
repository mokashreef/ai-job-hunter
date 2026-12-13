<?php
$faqs = [];
for ($i = 1; $i <= 9; $i++) {
    $faqs[] = ['q' => __('pages.faq_q' . $i), 'a' => __('pages.faq_a' . $i)];
}
?>
<section class="page-hero">
    <div class="container container--narrow">
        <p class="eyebrow"><?= e(__('nav.faq')) ?></p>
        <h1><?= e(__('pages.faq_title')) ?></h1>
        <p class="page-hero__lead"><?= e(__('pages.faq_lead')) ?></p>
    </div>
</section>

<section class="section section--tight">
    <div class="container container--narrow">
        <div class="faq-list">
            <?php foreach ($faqs as $index => $faq): ?>
                <details class="faq-item" <?= $index === 0 ? 'open' : '' ?>>
                    <summary><?= e($faq['q']) ?></summary>
                    <div class="faq-item__body"><p><?= e($faq['a']) ?></p></div>
                </details>
            <?php endforeach; ?>
        </div>
        <div class="info-band">
            <p><?= e(__('pages.faq_more')) ?></p>
            <a class="btn btn--outline" href="<?= e(url('about')) ?>"><?= e(__('nav.about')) ?></a>
        </div>
    </div>
</section>
