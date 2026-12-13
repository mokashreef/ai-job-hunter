<?php
/** @var array $application */
/** @var array|null $job */
/** @var array|null $match */
/** @var array $documents */
/** @var array $logs */
/** @var array $answers */
/** @var array $evidence */
/** @var array $statuses */
/** @var bool $mailConfigured */
$status = (string) $application['status'];
$method = (string) ($application['method'] ?? ($job['application_method'] ?? 'external'));
$methodKey = in_array($method, ['email', 'api', 'external'], true) ? 'jobs.method_' . $method : 'jobs.method_unknown';
$methodHintKey = match ($method) {
    'email' => 'applications.method_email_hint',
    'api' => 'applications.method_api_hint',
    default => 'applications.method_manual_hint',
};
$locked = in_array($status, ['submitted', 'confirmed', 'interview', 'offer', 'rejected', 'withdrawn'], true);
$canSend = $method === 'email' && $mailConfigured && !$locked && !empty($job['application_email']);
?>
<div class="breadcrumb">
    <a href="<?= e(url('applications')) ?>"><?= e(__('applications.title')) ?></a>
    <span aria-hidden="true">/</span>
    <span><?= e(truncate((string) ($job['title'] ?? __('applications.detail_title')), 48)) ?></span>
</div>

<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('applications.detail_title')) ?></h2>
        <p class="page-head__lead">
            <?php if ($job !== null): ?>
                <a href="<?= e(url('jobs/' . (int) $job['id'])) ?>"><?= e($job['title']) ?></a> · <?= e($job['company']) ?>
            <?php else: ?>
                <?= e(__('applications.job_missing')) ?>
            <?php endif; ?>
        </p>
    </div>
    <div class="page-head__actions">
        <span class="status-pill status-pill--<?= e($status) ?>"><?= e(__('status.' . $status)) ?></span>
    </div>
</div>

<div class="detail-layout">
    <main class="detail-main">
        <section class="card">
            <div class="card__head">
                <h2><?= e(__('applications.documents')) ?></h2>
                <form method="post" action="<?= e(url('applications/' . (int) $application['id'] . '/generate')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn--sm btn--outline" type="submit" <?= $locked ? 'disabled' : '' ?>>
                        <?= e($documents === [] ? __('applications.prepare') : __('applications.regenerate')) ?>
                    </button>
                </form>
            </div>
            <?php if ($locked): ?><p class="muted"><?= e(__('applications.locked')) ?></p><?php endif; ?>
            <?php if ($documents === []): ?>
                <p class="empty-inline"><?= e(__('applications.no_documents')) ?></p>
            <?php else: ?>
                <ul class="doc-list">
                    <?php foreach ($documents as $doc): ?>
                        <li class="doc-item">
                            <span class="doc-item__icon" aria-hidden="true"><?= strtoupper((string) $doc['format']) ?></span>
                            <div class="doc-item__body">
                                <strong><?= e(__('applications.document_' . (string) $doc['type'])) ?></strong>
                                <small class="muted"><?= e(strtoupper((string) $doc['format'])) ?> · <?= e(format_date((string) $doc['created_at'])) ?></small>
                            </div>
                            <a class="btn btn--xs btn--outline" href="<?= e(url('applications/' . (int) $application['id'] . '/documents/' . (int) $doc['id'])) ?>"><?= e(__('common.download')) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card__head">
                <h2><?= e(__('applications.cover_letter')) ?></h2>
                <?php if (trim((string) $application['cover_letter']) !== ''): ?>
                    <a class="btn btn--xs btn--ghost" href="<?= e(url('applications/' . (int) $application['id'] . '/cover-letter')) ?>"><?= e(__('applications.download_cover_letter')) ?></a>
                <?php endif; ?>
            </div>
            <?php if (trim((string) $application['cover_letter']) === ''): ?>
                <p class="empty-inline"><?= e(__('applications.no_documents')) ?></p>
            <?php else: ?>
                <div class="letter-preview"><?= nl2br(e((string) $application['cover_letter'])) ?></div>
            <?php endif; ?>
        </section>

        <?php if ($answers !== []): ?>
            <section class="card">
                <div class="card__head"><h2><?= e(__('applications.answers')) ?></h2></div>
                <p class="muted"><?= e(__('applications.answers_hint')) ?></p>
                <div class="qa-list">
                    <?php foreach ($answers as $answer): ?>
                        <?php $needs = !empty($answer['needs_user_input']); ?>
                        <article class="qa-item <?= $needs ? 'qa-item--needs' : '' ?>">
                            <div class="qa-item__head">
                                <h3><?= e((string) ($answer['question'] ?? '')) ?></h3>
                                <span class="pill <?= $needs ? 'pill--warn' : 'pill--off' ?>">
                                    <?= e($needs ? __('applications.answer_needs_input') : __('applications.answer_source_' . ((string) ($answer['source'] ?? 'draft')))) ?>
                                </span>
                            </div>
                            <?php if (trim((string) ($answer['answer'] ?? '')) !== ''): ?>
                                <p><?= nl2br(e((string) $answer['answer'])) ?></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="card" id="notes">
            <div class="card__head"><h2><?= e(__('common.notes')) ?></h2></div>
            <form class="form form--grid" method="post" action="<?= e(url('applications/' . (int) $application['id'] . '/notes')) ?>">
                <?= csrf_field() ?>
                <div class="field field--span2">
                    <label for="notes"><?= e(__('common.notes')) ?></label>
                    <textarea id="notes" name="notes" rows="5" maxlength="8000"><?= e((string) ($application['notes'] ?? '')) ?></textarea>
                    <p class="field__hint"><?= e(__('applications.notes_hint')) ?></p>
                </div>
                <div class="field">
                    <label for="follow_up_at"><?= e(__('applications.follow_up')) ?></label>
                    <input id="follow_up_at" name="follow_up_at" type="date" value="<?= e((string) ($application['follow_up_at'] ?? '')) ?>">
                    <p class="field__hint"><?= e(__('applications.follow_up_hint')) ?></p>
                </div>
                <div class="field field--actions field--span2">
                    <button class="btn btn--primary" type="submit"><?= e(__('common.save_changes')) ?></button>
                </div>
            </form>
        </section>

        <section class="card">
            <div class="card__head"><h2><?= e(__('applications.timeline')) ?></h2></div>
            <?php if ($logs === []): ?>
                <p class="empty-inline"><?= e(__('common.none')) ?></p>
            <?php else: ?>
                <ul class="timeline">
                    <?php foreach ($logs as $log): ?>
                        <li class="timeline__item timeline__item--<?= e((string) $log['status']) ?>">
                            <span class="timeline__dot" aria-hidden="true"></span>
                            <div>
                                <strong><?= e((string) $log['action']) ?></strong>
                                <?php if (!empty($log['message'])): ?><p><?= e((string) $log['message']) ?></p><?php endif; ?>
                                <small class="muted"><?= e(time_ago((string) $log['created_at'])) ?> · <?= e(__('status.' . (string) $log['status'])) ?></small>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </main>

    <aside class="detail-side">
        <section class="card card--sticky">
            <div class="card__head"><h2><?= e(__('applications.submit_confirm_title')) ?></h2></div>
            <p><span class="chip"><?= e(__($methodKey)) ?></span></p>
            <p class="muted"><?= e(__($methodHintKey)) ?></p>

            <?php if ($locked): ?>
                <p class="notice notice--muted"><?= e(__('applications.already_applied_body')) ?></p>
                <?php if (in_array($status, ['submitted'], true)): ?>
                    <form method="post" action="<?= e(url('applications/' . (int) $application['id'] . '/confirm')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--primary btn--block" type="submit"><?= e(__('applications.mark_confirmed')) ?></button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <?php if ($canSend): ?>
                    <form method="post" action="<?= e(url('applications/' . (int) $application['id'] . '/submit')) ?>" data-confirm="<?= e(__('applications.submit_confirm_body')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--primary btn--block" type="submit"><?= e(__('applications.send_email')) ?></button>
                    </form>
                <?php elseif ($method === 'email' && !$mailConfigured): ?>
                    <div class="notice notice--warn"><p><?= e(__('applications.email_not_configured')) ?></p></div>
                <?php endif; ?>

                <?php if ($job !== null && !empty($job['original_url'])): ?>
                    <a class="btn btn--outline btn--block" href="<?= e((string) $job['original_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e(__('applications.open_external')) ?></a>
                    <p class="muted"><?= e(__('applications.external_confirm_body')) ?></p>
                    <form method="post" action="<?= e(url('applications/' . (int) $application['id'] . '/confirm')) ?>" data-confirm="<?= e(__('applications.external_confirm_body')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--ghost btn--block" type="submit"><?= e(__('applications.mark_sent')) ?></button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <hr>
            <form class="form" method="post" action="<?= e(url('applications/' . (int) $application['id'] . '/status')) ?>">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="status"><?= e(__('applications.update_status')) ?></label>
                    <select id="status" name="status">
                        <?php foreach ($statuses as $value => $langKey): ?>
                            <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e(__($langKey)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn--sm btn--outline" type="submit"><?= e(__('common.save')) ?></button>
            </form>
            <p class="muted"><?= e(__('applications.safety_body')) ?></p>
        </section>

        <section class="card">
            <div class="card__head"><h2><?= e(__('applications.evidence')) ?></h2></div>
            <p class="muted"><?= e(__('applications.evidence_note')) ?></p>
            <?php if ($evidence === []): ?>
                <p class="empty-inline"><?= e(__('applications.no_evidence')) ?></p>
            <?php else: ?>
                <ul class="detail-list">
                    <?php foreach ($evidence as $key => $value): ?>
                        <?php if (!is_scalar($value) || $value === '') { continue; } ?>
                        <li><span><?= e((string) $key) ?></span><strong><?= e((string) $value) ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card__head"><h2><?= e(__('applications.detail_title')) ?></h2></div>
            <ul class="detail-list">
                <li><span><?= e(__('applications.method')) ?></span><strong><?= e(__($methodKey)) ?></strong></li>
                <li><span><?= e(__('applications.score')) ?></span><strong><?= $application['match_score'] !== null ? (int) $application['match_score'] . '%' : e(__('common.none')) ?></strong></li>
                <li><span><?= e(__('common.created')) ?></span><strong><?= e(format_date((string) $application['created_at'])) ?></strong></li>
                <?php if (!empty($application['submitted_at'])): ?>
                    <li><span><?= e(__('status.submitted')) ?></span><strong><?= e(format_date((string) $application['submitted_at'])) ?></strong></li>
                <?php endif; ?>
                <?php if (!empty($application['failure_reason'])): ?>
                    <li><span><?= e(__('status.failed')) ?></span><strong><?= e(truncate((string) $application['failure_reason'], 120)) ?></strong></li>
                <?php endif; ?>
            </ul>
            <div class="danger-zone-item">
                <form method="post" action="<?= e(url('applications/' . (int) $application['id'] . '/delete')) ?>" data-confirm="<?= e(__('applications.delete_confirm')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn--sm btn--danger-ghost" type="submit"><?= e(__('common.delete')) ?></button>
                </form>
            </div>
        </section>
    </aside>
</div>
