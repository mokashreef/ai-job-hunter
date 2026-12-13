<?php
/** @var array $providers */
/** @var array $usage */
$typeKey = static fn (string $type): string => match ($type) {
    'local' => 'admin.local',
    'custom' => 'admin.custom',
    default => 'admin.openai_compatible',
};
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.ai')) ?></h2>
        <p class="page-head__lead"><?= e(__('settings.ai_privacy')) ?></p>
    </div>
</div>

<div class="card card--flush">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= e(__('admin.provider')) ?></th>
                    <th scope="col"><?= e(__('admin.provider_type')) ?></th>
                    <th scope="col"><?= e(__('admin.model')) ?></th>
                    <th scope="col"><?= e(__('admin.base_url')) ?></th>
                    <th scope="col"><?= e(__('admin.users_using')) ?></th>
                    <th scope="col"><?= e(__('admin.status')) ?></th>
                    <th scope="col"><span class="sr-only"><?= e(__('admin.actions')) ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($providers as $provider): ?>
                    <?php $isLocal = (string) $provider['slug'] === 'local'; ?>
                    <tr>
                        <td>
                            <strong><?= e((string) $provider['name']) ?></strong>
                            <br><small class="muted"><?= e((string) $provider['slug']) ?></small>
                            <?php if (!empty($provider['description'])): ?><br><small class="muted"><?= e(truncate((string) $provider['description'], 80)) ?></small><?php endif; ?>
                        </td>
                        <td class="muted">
                            <?= e(__($typeKey((string) $provider['type']))) ?>
                            <?php if (!empty($provider['is_builtin'])): ?><br><small class="muted"><?= e(__('admin.builtin')) ?></small><?php endif; ?>
                        </td>
                        <td class="muted"><?= e((string) ($provider['default_model'] ?? '—')) ?></td>
                        <td class="muted break-all"><small><?= e((string) ($provider['base_url'] ?? '—')) ?></small></td>
                        <td><?= (int) ($usage[(string) $provider['slug']] ?? 0) ?></td>
                        <td>
                            <span class="pill <?= !empty($provider['enabled']) ? 'pill--on' : 'pill--off' ?>"><?= e(!empty($provider['enabled']) ? __('misc.enabled') : __('misc.disabled')) ?></span>
                        </td>
                        <td class="table__actions">
                            <?php if ($isLocal): ?>
                                <span class="muted"><small><?= e(__('admin.local_provider_locked')) ?></small></span>
                            <?php else: ?>
                                <form method="post" action="<?= e(url('admin/ai/' . (int) $provider['id'] . '/toggle')) ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn--xs btn--ghost" type="submit"><?= e(!empty($provider['enabled']) ? __('admin.disable') : __('admin.enable')) ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="info-band">
    <p><?= e(__('misc.local_only')) ?> · <?= e(__('settings.ai_consent')) ?></p>
</div>
