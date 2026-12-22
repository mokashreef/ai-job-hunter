<?php
/**
 * @var array $job
 * @var bool|null $saved
 */
$saved = $saved ?? ($job['saved'] ?? false);
$match = $job['match'] ?? null;
$score = isset($match['score']) ? (int) $match['score'] : null;
$eligibility = $match['eligibility'] ?? null;
$status = $job['application_status'] ?? null;
$skills = $job['skills'] ?? json_list($job['required_skills'] ?? null);
$remote = (string) ($job['is_remote'] ?? 'unknown');
?>
<article class="job-card">
    <div class="job-card__top">
        <div class="job-card__logo" aria-hidden="true"><?= e(initials((string) ($job['company'] ?? '?'))) ?></div>
        <div class="job-card__heading">
            <h3 class="job-card__title">
                <a href="<?= e(url('jobs/' . (int) $job['id'])) ?>"><?= e($job['title']) ?></a>
            </h3>
            <p class="job-card__company"><?= e($job['company']) ?></p>
        </div>
        <?php if ($score !== null): ?>
            <span class="match-badge <?= e(score_class($score)) ?>" title="<?= e(__('jobs.match_score')) ?>">
                <strong><?= $score ?></strong><small>%</small>
            </span>
        <?php endif; ?>
    </div>
    <div class="job-card__meta">
        <?php if (!empty($job['location'])): ?>
            <span class="chip chip--muted"><?= e($job['location']) ?></span>
        <?php endif; ?>
        <?php if ($remote !== 'unknown'): ?>
            <span class="chip"><?= e(__('remote.' . $remote)) ?></span>
        <?php endif; ?>
        <?php if (!empty($job['employment_type'])): ?>
            <span class="chip chip--muted"><?= e(\App\Support\JobTypes::label((string) $job['employment_type'])) ?></span>
        <?php endif; ?>
        <?php $salaryLabel = salary_text($job); ?>
        <?php if ($salaryLabel !== ''): ?>
            <span class="chip chip--salary"><?= e($salaryLabel) ?></span>
            <?php if (($salaryAnnual = salary_annual_text($job)) !== null): ?>
                <span class="chip chip--muted"><?= e($salaryAnnual) ?></span>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($job['published_at'])): ?>
            <span class="job-card__age"><?= e(time_ago((string) $job['published_at'])) ?></span>
        <?php endif; ?>
    </div>
    <?php if ($skills !== []): ?>
        <div class="job-card__skills">
            <?php foreach (array_slice($skills, 0, 4) as $skill): ?>
                <span class="skill-tag"><?= e(is_array($skill) ? ($skill['name'] ?? '') : $skill) ?></span>
            <?php endforeach; ?>
            <?php if (count($skills) > 4): ?><span class="skill-tag skill-tag--more">+<?= count($skills) - 4 ?></span><?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="job-card__footer">
        <div class="job-card__source">
            <?php if (!empty($job['source_name'])): ?>
                <span><?= e(__('jobs.via_source', ['source' => (string) $job['source_name']])) ?></span>
            <?php endif; ?>
            <?php if ($eligibility !== null): ?>
                <span class="eligibility eligibility--<?= e((string) ($eligibility['status'] ?? 'unknown')) ?>">
                    <?= e(__('eligibility.' . (string) ($eligibility['status'] ?? 'unknown'))) ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="job-card__actions">
            <?php if ($status !== null): ?>
                <span class="status-pill status-pill--<?= e((string) $status) ?>"><?= e(__('application.status_' . $status)) ?></span>
            <?php elseif ($saved): ?>
                <a class="btn btn--sm btn--ghost" href="<?= e(url('applications')) ?>"><?= e(__('jobs.in_tracker')) ?></a>
            <?php endif; ?>
            <a class="btn btn--sm btn--outline" href="<?= e(url('jobs/' . (int) $job['id'])) ?>"><?= e(__('jobs.view')) ?></a>
        </div>
    </div>
</article>
