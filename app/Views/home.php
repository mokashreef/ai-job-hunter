<?php
$stats = $stats ?? ['jobs' => 0, 'companies' => 0, 'sources' => 0, 'remote' => 0];
$latest = $latest ?? [];
$sources = $sources ?? [];
$matches = $matches ?? [];
$isAuth = auth() !== null;
?>
<section class="hero">
    <div class="container hero__inner">
        <div class="hero__copy">
            <p class="eyebrow"><?= e(__('home.eyebrow')) ?></p>
            <h1 class="hero__title"><?= e(__('home.hero_title')) ?></h1>
            <p class="hero__lead"><?= e(__('home.hero_lead')) ?></p>
            <div class="hero__actions">
                <?php if ($isAuth): ?>
                    <a class="btn btn--primary btn--lg" href="<?= e(url('matches')) ?>"><?= e(__('home.matches_title')) ?></a>
                    <a class="btn btn--ghost btn--lg" href="<?= e(url('jobs')) ?>"><?= e(__('home.cta_secondary')) ?></a>
                <?php else: ?>
                    <a class="btn btn--primary btn--lg" href="<?= e(url('register')) ?>"><?= e(__('home.cta_primary')) ?></a>
                    <a class="btn btn--ghost btn--lg" href="<?= e(url('jobs')) ?>"><?= e(__('home.cta_secondary')) ?></a>
                <?php endif; ?>
            </div>
            <p class="hero__note"><?= e(__('home.hero_note')) ?></p>
        </div>
        <div class="hero__panel" aria-hidden="true">
            <div class="hero-card">
                <div class="hero-card__head">
                    <span class="hero-card__dot"></span>
                    <span><?= e(__('home.stat_jobs')) ?></span>
                    <strong><?= number_format((int) $stats['jobs']) ?></strong>
                </div>
                <div class="hero-card__score">
                    <div class="score-ring"><span>87</span><small>%</small></div>
                    <div>
                        <strong><?= e(__('jobs.match_score')) ?></strong>
                        <p><?= e(__('match.engine_local')) ?></p>
                    </div>
                </div>
                <div class="hero-card__bars">
                    <span style="--w:92%"><i></i><em><?= e(__('match.cat_skills')) ?></em></span>
                    <span style="--w:78%"><i></i><em><?= e(__('match.cat_experience')) ?></em></span>
                    <span style="--w:64%"><i></i><em><?= e(__('match.cat_eligibility')) ?></em></span>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section section--tight">
    <div class="container">
        <div class="stat-grid">
            <div class="stat">
                <strong><?= number_format((int) $stats['jobs']) ?></strong>
                <span><?= e(__('home.stat_jobs')) ?></span>
            </div>
            <div class="stat">
                <strong><?= number_format((int) $stats['companies']) ?></strong>
                <span><?= e(__('home.stat_companies')) ?></span>
            </div>
            <div class="stat">
                <strong><?= number_format((int) $stats['sources']) ?></strong>
                <span><?= e(__('home.stat_sources')) ?></span>
            </div>
            <div class="stat">
                <strong><?= number_format((int) $stats['remote']) ?></strong>
                <span><?= e(__('home.stat_remote')) ?></span>
            </div>
        </div>
    </div>
</section>

<section class="section" id="how">
    <div class="container">
        <header class="section-head">
            <h2><?= e(__('home.how_title')) ?></h2>
            <p><?= e(__('home.how_lead')) ?></p>
        </header>
        <ol class="steps-grid">
            <?php
            $steps = [
                [__('home.how_1_title'), __('home.how_1_body')],
                [__('home.how_2_title'), __('home.how_2_body')],
                [__('home.how_3_title'), __('home.how_3_body')],
                [__('home.how_4_title'), __('home.how_4_body')],
            ];
            foreach ($steps as $index => $step): ?>
                <li class="step-card">
                    <span class="step-card__num" aria-hidden="true"><?= $index + 1 ?></span>
                    <h3><?= e($step[0]) ?></h3>
                    <p><?= e($step[1]) ?></p>
                </li>
            <?php endforeach; ?>
        </ol>
    </div>
</section>

<?php if ($matches !== []): ?>
<section class="section section--alt">
    <div class="container">
        <header class="section-head">
            <h2><?= e(__('home.matches_title')) ?></h2>
            <p><?= e(__('home.matches_lead')) ?></p>
        </header>
        <div class="job-grid">
            <?php foreach ($matches as $job): ?>
                <?php include APP_PATH . '/Views/partials/job-card.php'; ?>
            <?php endforeach; ?>
        </div>
        <div class="section-cta">
            <a class="btn btn--outline" href="<?= e(url('matches')) ?>"><?= e(__('common.view_all')) ?></a>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section">
    <div class="container">
        <header class="section-head section-head--split">
            <div>
                <h2><?= e(__('home.latest_title')) ?></h2>
                <p><?= e(__('home.latest_lead')) ?></p>
            </div>
            <a class="btn btn--ghost" href="<?= e(url('jobs')) ?>"><?= e(__('common.view_all')) ?></a>
        </header>
        <?php if ($latest === []): ?>
            <div class="empty-state">
                <p class="empty-state__icon" aria-hidden="true">◇</p>
                <h3><?= e(__('jobs.no_results')) ?></h3>
                <p><?= e(__('home.no_jobs')) ?></p>
            </div>
        <?php else: ?>
            <div class="job-grid">
                <?php foreach ($latest as $job): ?>
                    <?php include APP_PATH . '/Views/partials/job-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section section--alt">
    <div class="container">
        <header class="section-head">
            <h2><?= e(__('home.sources_title')) ?></h2>
            <p><?= e(__('home.sources_lead')) ?></p>
        </header>
        <?php if ($sources !== []): ?>
            <ul class="source-strip">
                <?php foreach ($sources as $source): ?>
                    <li class="source-chip">
                        <span class="source-chip__dot source-chip__dot--<?= e((string) ($source['last_status'] ?? 'never')) ?>" aria-hidden="true"></span>
                        <strong><?= e($source['name']) ?></strong>
                        <small><?= number_format((int) ($source['jobs_collected'] ?? 0)) ?> <?= e(__('admin.collected_total')) ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="attribution-note"><?= e(__('home.sources_attribution')) ?></p>
    </div>
</section>

<section class="section">
    <div class="container split-band">
        <div>
            <h2><?= e(__('home.privacy_title')) ?></h2>
            <p><?= e(__('home.privacy_body')) ?></p>
            <ul class="check-list">
                <li><?= e(__('auth.aside_point_1')) ?></li>
                <li><?= e(__('auth.aside_point_2')) ?></li>
                <li><?= e(__('auth.aside_point_4')) ?></li>
            </ul>
        </div>
        <div class="cta-card">
            <h3><?= e(__('home.start_title')) ?></h3>
            <p><?= e(__('home.start_body')) ?></p>
            <?php if ($isAuth): ?>
                <a class="btn btn--primary" href="<?= e(url('dashboard')) ?>"><?= e(__('nav.dashboard')) ?></a>
            <?php else: ?>
                <a class="btn btn--primary" href="<?= e(url('register')) ?>"><?= e(__('home.cta_primary')) ?></a>
                <a class="btn btn--ghost" href="<?= e(url('login')) ?>"><?= e(__('nav.login')) ?></a>
            <?php endif; ?>
            <p class="cta-card__note"><?= e(__('brand.free_forever')) ?></p>
        </div>
    </div>
</section>
