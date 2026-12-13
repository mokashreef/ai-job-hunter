<?php
/** @var array $users */
/** @var array $pagination */
/** @var array $filters */
?>
<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('admin.users')) ?></h2>
        <p class="page-head__lead"><?= e(__('admin.showing', ['count' => (int) ($pagination['total'] ?? 0), 'total' => (int) ($pagination['total'] ?? 0)])) ?></p>
    </div>
</div>

<form class="filter-bar filter-bar--compact" method="get" action="<?= e(url('admin/users')) ?>">
    <div class="filter-grid">
        <div class="field field--grow">
            <label class="sr-only" for="q"><?= e(__('common.search')) ?></label>
            <input id="q" name="q" type="search" value="<?= e((string) $filters['q']) ?>" placeholder="<?= e(__('admin.search_users')) ?>">
        </div>
        <div class="field">
            <label for="status"><?= e(__('admin.status')) ?></label>
            <select id="status" name="status">
                <option value=""><?= e(__('admin.all_statuses')) ?></option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>><?= e(__('status.active')) ?></option>
                <option value="suspended" <?= $filters['status'] === 'suspended' ? 'selected' : '' ?>><?= e(__('status.suspended')) ?></option>
            </select>
        </div>
        <div class="field">
            <label for="role"><?= e(__('admin.role')) ?></label>
            <select id="role" name="role">
                <option value=""><?= e(__('admin.all_roles')) ?></option>
                <option value="user" <?= $filters['role'] === 'user' ? 'selected' : '' ?>><?= e(__('admin.user_badge')) ?></option>
                <option value="admin" <?= $filters['role'] === 'admin' ? 'selected' : '' ?>><?= e(__('admin.admin_badge')) ?></option>
            </select>
        </div>
        <div class="field field--actions">
            <button class="btn btn--outline" type="submit"><?= e(__('common.filter')) ?></button>
            <a class="btn btn--ghost" href="<?= e(url('admin/users')) ?>"><?= e(__('common.clear')) ?></a>
        </div>
    </div>
</form>

<div class="card card--flush">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= e(__('common.name')) ?></th>
                    <th scope="col"><?= e(__('admin.role')) ?></th>
                    <th scope="col"><?= e(__('admin.status')) ?></th>
                    <th scope="col"><?= e(__('admin.app_count')) ?></th>
                    <th scope="col"><?= e(__('admin.match_count')) ?></th>
                    <th scope="col"><?= e(__('admin.last_login')) ?></th>
                    <th scope="col"><span class="sr-only"><?= e(__('admin.actions')) ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <strong><?= e((string) $u['name']) ?></strong>
                            <br><small class="muted"><?= e((string) $u['email']) ?></small>
                            <?php if (!empty($u['headline'])): ?><br><small class="muted"><?= e(truncate((string) $u['headline'], 44)) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <span class="pill <?= (string) $u['role'] === 'admin' ? 'pill--on' : 'pill--off' ?>"><?= e((string) $u['role'] === 'admin' ? __('admin.admin_badge') : __('admin.user_badge')) ?></span>
                        </td>
                        <td>
                            <span class="status-pill status-pill--<?= e((string) $u['status']) ?>"><?= e(__('status.' . $u['status'])) ?></span>
                            <br><small class="muted"><?= e(!empty($u['email_verified_at']) ? __('admin.verified') : __('admin.unverified')) ?></small>
                        </td>
                        <td><?= (int) $u['app_count'] ?></td>
                        <td><?= (int) $u['match_count'] ?></td>
                        <td class="muted"><?= !empty($u['last_login_at']) ? e(time_ago((string) $u['last_login_at'])) : e(__('admin.never_logged_in')) ?></td>
                        <td class="table__actions">
                            <div class="inline-actions">
                                <form method="post" action="<?= e(url('admin/users/' . (int) $u['id'] . '/status')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="status" value="<?= (string) $u['status'] === 'active' ? 'suspended' : 'active' ?>">
                                    <button class="btn btn--xs btn--ghost" type="submit"><?= e((string) $u['status'] === 'active' ? __('admin.suspend') : __('admin.activate')) ?></button>
                                </form>
                                <form method="post" action="<?= e(url('admin/users/' . (int) $u['id'] . '/role')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="role" value="<?= (string) $u['role'] === 'admin' ? 'user' : 'admin' ?>">
                                    <button class="btn btn--xs btn--ghost" type="submit"><?= e((string) $u['role'] === 'admin' ? __('admin.make_user') : __('admin.make_admin')) ?></button>
                                </form>
                                <form method="post" action="<?= e(url('admin/users/' . (int) $u['id'] . '/sessions')) ?>" data-confirm="<?= e(__('admin.revoke_sessions')) ?>?">
                                    <?= csrf_field() ?>
                                    <button class="btn btn--xs btn--ghost" type="submit"><?= e(__('admin.revoke_sessions')) ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include APP_PATH . '/Views/partials/pagination.php'; ?>
