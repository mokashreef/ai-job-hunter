<?php
/** @var array $job */
/** @var array|null $match */
/** @var array|null $application */
/** @var bool $saved */
/** @var array $related */
/** @var array|null $user */
use App\Support\JobTypes;

$skills = $job['skills'] ?? json_list($job['required_skills'] ?? null);
$tags = $job['tag_list'] ?? json_list($job['tags'] ?? null);
$remote = (string) ($job['is_remote'] ?? 'unknown');
$method = (string) ($job['application_method'] ?? 'external');
$methodKey = in_array($method, ['email', 'api', 'external'], true) ? 'jobs.method_' . $method : 'jobs.method_unknown';
$score = isset($match['score']) ? (int) $match['score'] : null;
$eligibility = $match['eligibility'] ?? null;
$status = $application['status'] ?? null;
?>
<div class="breadcrumb">
    <a href="<?= e(url('jobs')) ?>"><?= e(__('jobs.title')) ?></a>
    <span aria-hidden="true">/</span>
    <span><?= e(truncate((string) $job['title'], 48)) ?></span>
</div>

<div class="detail-layout">
    <main class="detail-main">
        <header class="job-hero">
            <div class="job-hero__logo" aria-hidden="true"><?= e(initials((string) $job['company'])) ?></div>
            <div class="job-hero__body">
                <h1><?= e($job['title']) ?></h1>
                <p class="job-hero__company"><?= e($job['company']) ?></p>
                <div class="job-card__meta">
                    <?php if (!empty($job['location'])): ?><span class="chip chip--muted"><?= e($job['location']) ?></span><?php endif; ?>
                    <?php if ($remote !== 'unknown'): ?><span class="chip"><?= e(__('remote.' . $remote)) ?></span><?php endif; ?>
                    <?php if (!empty($job['employment_type'])): ?><span class="chip chip--muted"><?= e(JobTypes::label((string) $job['employment_type'])) ?></span><?php endif; ?>
                    <?php if (($job['experience_level'] ?? 'unknown') !== 'unknown'): ?><span class="chip chip--muted"><?= e(__('level.' . $job['experience_level'])) ?></span><?php endif; ?>
                    <?php if (!empty($job['published_at'])): ?><span class="job-card__age"><?= e(time_ago((string) $job['published_at'])) ?></span><?php endif; ?>
                </div>
            </div>
            <?php if ($score !== null): ?>
                <div class="job-hero__score">
                    <span class="match-badge match-badge--lg <?= e(score_class($score)) ?>"><strong><?= $score ?></strong><small>%</small></span>
                    <small><?= e(__('jobs.match_score')) ?></small>
                </div>
            <?php endif; ?>
        </header>

        <div class="prose job-body">
            <?php if (trim((string) ($job['description'] ?? '')) !== ''): ?>
                <h2><?= e(__('jobs.description')) ?></h2>
                <?= nl2br(e((string) $job['description'])) ?>
            <?php endif; ?>
            <?php if (trim((string) ($job['requirements'] ?? '')) !== ''): ?>
                <h2><?= e(__('jobs.requirements')) ?></h2>
                <?= nl2br(e((string) $job['requirements'])) ?>
            <?php endif; ?>
            <?php if ($skills !== [] || $tags !== []): ?>
                <h2><?= e(__('jobs.details')) ?></h2>
                <?php if ($skills !== []): ?>
                    <div class="chip-row">
                        <?php foreach ($skills as $skill): ?><span class="skill-tag"><?= e(is_array($skill) ? (string) ($skill['name'] ?? '') : $skill) ?></span><?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($tags !== []): ?>
                    <div class="chip-row">
                        <?php foreach ($tags as $tag): ?><span class="chip chip--muted"><?= e(is_array($tag) ? (string) ($tag['name'] ?? '') : $tag) ?></span><?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($match !== null): ?>
            <section class="card" id="match">
                <div class="card__head">
                    <h2><?= e(__('jobs.match_title')) ?></h2>
                    <span class="pill <?= $match['engine'] === 'ai' ? 'pill--on' : 'pill--off' ?>"><?= e($match['engine'] === 'ai' ? __('misc.cloud_ai') : __('misc.local_only')) ?></span>
                </div>
                <p class="muted"><?= e(__('jobs.match_lead')) ?></p>

                <div class="score-bars">
                    <?php foreach (($match['breakdown'] ?? []) as $row): ?>
                        <?php
                        $earned = (float) ($row['earned'] ?? 0);
                        $max = (float) ($row['max'] ?? 0);
                        $pct = $max > 0 ? (int) round(($earned / $max) * 100) : 0;
                        ?>
                        <div class="score-bar">
                            <div class="score-bar__label">
                                <span><?= e(__((string) ($row['label'] ?? 'match.cat_skills'))) ?></span>
                                <small><?= rtrim(rtrim(number_format($earned, 1), '0'), '.') ?> / <?= rtrim(rtrim(number_format($max, 1), '0'), '.') ?></small>
                            </div>
                            <div class="score-bar__track"><span class="score-bar__fill" style="--value:<?= $pct ?>%"></span></div>
                            <?php if (!empty($row['detail']['key'])): ?>
                                <p class="score-bar__detail"><?= e(t_item((array) $row['detail'])) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="match-columns">
                    <div>
                        <h3><?= e(__('jobs.match_strengths')) ?></h3>
                        <?php if (($match['strengths'] ?? []) === []): ?>
                            <p class="muted"><?= e(__('common.none')) ?></p>
                        <?php else: ?>
                            <ul class="check-list">
                                <?php foreach ($match['strengths'] as $item): ?><li><?= e(t_item((array) $item)) ?></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h3><?= e(__('jobs.match_gaps')) ?></h3>
                        <?php if (($match['missing_skills'] ?? []) === []): ?>
                            <p class="muted"><?= e(__('common.none')) ?></p>
                        <?php else: ?>
                            <div class="chip-row">
                                <?php foreach ($match['missing_skills'] as $skill): ?><span class="chip chip--warn"><?= e(is_array($skill) ? (string) ($skill['name'] ?? '') : $skill) ?></span><?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (($match['disqualifiers'] ?? []) !== []): ?>
                            <h3><?= e(__('jobs.match_disqualifiers')) ?></h3>
                            <ul class="cross-list">
                                <?php foreach ($match['disqualifiers'] as $item): ?><li><?= e(t_item((array) $item)) ?></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($eligibility !== null): ?>
            <section class="card eligibility-card eligibility--<?= e((string) ($eligibility['status'] ?? 'unknown')) ?>">
                <div class="card__head">
                    <h2><?= e(__('jobs.eligibility')) ?></h2>
                    <span class="eligibility eligibility--<?= e((string) ($eligibility['status'] ?? 'unknown')) ?>"><?= e(__('eligibility.' . (string) ($eligibility['status'] ?? 'unknown'))) ?></span>
                </div>
                <ul class="detail-list">
                    <?php if (!empty($eligibility['source'])): ?>
                        <li><span><?= e(__('jobs.eligibility_source')) ?></span><strong><?= e(__('eligibility.source_' . $eligibility['source'])) ?></strong></li>
                    <?php endif; ?>
                    <li><span><?= e(__('eligibility.confidence')) ?></span><strong><?= e(__('eligibility.confidence_' . ($eligibility['confidence'] ?? 'low'))) ?></strong></li>
                    <?php if (!empty($eligibility['allowed'])): ?>
                        <li><span><?= e(__('eligibility.accepted_from')) ?></span><strong><?= e(implode(', ', array_map('country_name', (array) $eligibility['allowed']))) ?></strong></li>
                    <?php endif; ?>
                    <?php if (!empty($eligibility['excluded'])): ?>
                        <li><span><?= e(__('eligibility.excluded_from')) ?></span><strong><?= e(implode(', ', array_map('country_name', (array) $eligibility['excluded']))) ?></strong></li>
                    <?php endif; ?>
                </ul>
                <?php if (($eligibility['status'] ?? '') === 'unknown'): ?>
                    <p class="muted"><?= e(__('jobs.eligibility_unknown_hint')) ?></p>
                <?php endif; ?>
                <?php foreach ((array) ($eligibility['reasons'] ?? []) as $reason): ?>
                    <p class="muted"><?= e(t_item((array) $reason)) ?></p>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>

    <aside class="detail-side">
        <section class="card card--sticky">
            <div class="card__head"><h2><?= e(__('jobs.application_method')) ?></h2></div>
            <p><span class="chip"><?= e(__($methodKey)) ?></span></p>
            <?php if ($status !== null): ?>
                <p class="status-line">
                    <span class="status-pill status-pill--<?= e((string) $status) ?>"><?= e(__('application.status_' . $status)) ?></span>
                    <a href="<?= e(url('applications/' . (int) $application['id'])) ?>"><?= e(__('common.open')) ?></a>
                </p>
            <?php endif; ?>

            <?php if ($user === null): ?>
                <a class="btn btn--primary btn--block" href="<?= e(url('login')) ?>"><?= e(__('auth.login_button')) ?></a>
                <p class="muted"><?= e(__('jobs.save_hint')) ?></p>
            <?php else: ?>
                <?php if ($status === null): ?>
                    <form method="post" action="<?= e(url('jobs/' . (int) $job['id'] . '/save')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--primary btn--block" type="submit"><?= e(__('jobs.save')) ?></button>
                    </form>
                    <p class="muted"><?= e(__('jobs.save_hint')) ?></p>
                <?php else: ?>
                    <a class="btn btn--primary btn--block" href="<?= e(url('applications/' . (int) $application['id'])) ?>"><?= e(__('applications.open_tracker')) ?></a>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($method === 'email' && !empty($job['application_email'])): ?>
                <p class="muted"><?= e(__('jobs.apply_email')) ?>: <a href="mailto:<?= e((string) $job['application_email']) ?>"><?= e((string) $job['application_email']) ?></a></p>
            <?php endif; ?>
            <?php if (!empty($job['original_url'])): ?>
                <a class="btn btn--outline btn--block" href="<?= e((string) $job['original_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e(__('jobs.apply_external')) ?></a>
            <?php endif; ?>
            <p class="source-note"><?= e(__('jobs.source_note')) ?></p>
            <?php if (!empty($job['source_name'])): ?>
                <p class="muted"><?= e(__('jobs.via_source', ['source' => (string) $job['source_name']])) ?></p>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card__head"><h2><?= e(__('jobs.details')) ?></h2></div>
            <ul class="detail-list">
                <?php if (!empty($job['salary_min']) || !empty($job['salary_max'])): ?>
                    <li><span><?= e(__('jobs.salary')) ?></span><strong><?= e(money((float) ($job['salary_max'] ?? $job['salary_min']), (string) ($job['salary_currency'] ?? 'USD'))) ?><?= !empty($job['salary_period']) ? ' ' . e(__('jobs.salary_period', ['period' => (string) $job['salary_period']])) : '' ?></strong></li>
                <?php endif; ?>
                <?php if (!empty($job['country'])): ?>
                    <li><span><?= e(__('profile.country')) ?></span><strong><?= e(country_name((string) $job['country'])) ?></strong></li>
                <?php endif; ?>
                <?php if (!empty($job['category'])): ?>
                    <li><span><?= e(__('jobs.details')) ?></span><strong><?= e((string) $job['category']) ?></strong></li>
                <?php endif; ?>
                <?php if (!empty($job['published_at'])): ?>
                    <li><span><?= e(__('jobs.published')) ?></span><strong><?= e(format_date((string) $job['published_at'])) ?></strong></li>
                <?php endif; ?>
                <?php if (!empty($job['expires_at'])): ?>
                    <li><span><?= e(__('jobs.closes')) ?></span><strong><?= e(format_date((string) $job['expires_at'])) ?></strong></li>
                <?php endif; ?>
            </ul>
        </section>

        <?php if ($related !== []): ?>
            <section class="card">
                <div class="card__head"><h2><?= e(__('jobs.related')) ?></h2></div>
                <ul class="link-list">
                    <?php foreach ($related as $item): ?>
                        <li>
                            <a href="<?= e(url('jobs/' . (int) $item['id'])) ?>"><?= e(truncate((string) $item['title'], 52)) ?></a>
                            <small><?= e((string) $item['company']) ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </aside>
</div>
