<?php
$user = auth();
if ($user === null || !is_admin()) {
    redirect('/login');
}
$siteName = lang() === 'ar' ? (string) config('app.name_ar', 'AI Job Hunter') : (string) config('app.name', 'AI Job Hunter');
$targetLocale = lang() === 'ar' ? 'en' : 'ar';
$currentPath = \App\Core\Request::resolvePath();
$switchUrl = url('locale/' . $targetLocale . '?redirect=' . rawurlencode($currentPath));
$pageTitle = isset($title) && $title !== '' ? $title . ' · Admin · ' . $siteName : 'Admin · ' . $siteName;
$current = $currentPath;
$adminNav = [
    ['href' => '/admin', 'label' => __('admin.dashboard'), 'icon' => '◫', 'match' => '/admin'],
    ['href' => '/admin/users', 'label' => __('admin.users'), 'icon' => '◍', 'match' => '/admin/users'],
    ['href' => '/admin/jobs', 'label' => __('admin.jobs'), 'icon' => '▤', 'match' => '/admin/jobs'],
    ['href' => '/admin/applications', 'label' => __('admin.applications'), 'icon' => '✓', 'match' => '/admin/applications'],
    ['href' => '/admin/sources', 'label' => __('admin.sources'), 'icon' => '↧', 'match' => '/admin/sources'],
    ['href' => '/admin/cron', 'label' => __('admin.cron'), 'icon' => '⏱', 'match' => '/admin/cron'],
    ['href' => '/admin/queue', 'label' => __('admin.queue'), 'icon' => '≡', 'match' => '/admin/queue'],
    ['href' => '/admin/ai', 'label' => __('admin.ai'), 'icon' => '✦', 'match' => '/admin/ai'],
    ['href' => '/admin/settings', 'label' => __('admin.settings'), 'icon' => '⚙', 'match' => '/admin/settings'],
    ['href' => '/admin/audit', 'label' => __('admin.audit'), 'icon' => '▦', 'match' => '/admin/audit'],
];
?>
<!doctype html>
<html lang="<?= e(lang()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>" data-theme="<?= e(theme()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="robots" content="noindex">
    <?= csrf_meta() ?>
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script>(function(){try{var p=document.documentElement.getAttribute('data-theme')||'light';if(p==='system'){p=(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light';}if(p==='dark'||p==='light'){document.documentElement.setAttribute('data-theme',p);}}catch(e){}})();</script>
</head>
<body class="app-shell app-shell--admin">
<a class="skip-link" href="#main"><?= e(__('a11y.skip_to_content')) ?></a>
<div class="app-backdrop" data-sidebar-close hidden></div>
<aside class="sidebar sidebar--admin" id="sidebar" aria-label="<?= e(__('common.main_navigation')) ?>">
    <div class="sidebar__head">
        <a class="brand" href="<?= e(url('admin')) ?>">
            <span class="brand__mark" aria-hidden="true">
                <svg viewBox="0 0 32 32" width="26" height="26" role="img"><path d="M6 25c3.3-1.6 5-4.4 5-8.4V6h10v4H15v2h5v4h-5v2.6c0 5.2-2.4 8.7-7 10.4z" fill="currentColor"/></svg>
            </span>
            <span class="brand__text"><?= e($siteName) ?><small>Admin</small></span>
        </a>
        <button class="sidebar__close icon-btn" type="button" data-sidebar-close aria-label="<?= e(__('common.close')) ?>">×</button>
    </div>
    <nav class="side-nav">
        <?php foreach ($adminNav as $item): ?>
            <?php
            $isActive = $item['match'] === '/admin'
                ? in_array($current, ['/admin', '/admin/'], true)
                : str_starts_with($current, $item['match']);
            ?>
            <a class="side-nav__link <?= $isActive ? 'active' : '' ?>" href="<?= e(url($item['href'])) ?>">
                <span class="side-nav__icon" aria-hidden="true"><?= $item['icon'] ?></span>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
        <a class="side-nav__link" href="<?= e(url('dashboard')) ?>">
            <span class="side-nav__icon" aria-hidden="true">↩</span>
            <span><?= e(__('admin.back_to_app')) ?></span>
        </a>
    </nav>
    <div class="sidebar__foot">
        <div class="sidebar__tip">
            <strong><?= e(__('admin.sidebar_title')) ?></strong>
            <p><?= e(__('admin.sidebar_body')) ?></p>
        </div>
        <p class="sidebar__credit">© <?= date('Y') ?> Code Elta6ur<br><?= e(__('brand.developed_by')) ?> Mohammad Abu Khashreef</p>
    </div>
</aside>

<div class="app-frame">
    <header class="topbar">
        <button class="icon-btn topbar__menu" type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false">
            <span></span><span></span><span></span>
            <span class="sr-only"><?= e(__('common.menu')) ?></span>
        </button>
        <div class="topbar__title">
            <span class="topbar__eyebrow"><?= e(__('admin.console')) ?></span>
            <h1><?= e($title ?? __('admin.dashboard')) ?></h1>
        </div>
        <div class="topbar__actions">
            <a class="icon-btn" href="<?= e($switchUrl) ?>" title="<?= e(__('nav.switch_language')) ?>"><?= lang() === 'ar' ? 'EN' : 'ع' ?></a>
            <button class="icon-btn" type="button" data-theme-toggle title="<?= e(__('nav.toggle_theme')) ?>">
                <span class="theme-icon theme-icon--sun" aria-hidden="true">☀</span>
                <span class="theme-icon theme-icon--moon" aria-hidden="true">☾</span>
                <span class="sr-only"><?= e(__('nav.toggle_theme')) ?></span>
            </button>
            <div class="dropdown" data-dropdown>
                <button class="avatar" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false" title="<?= e((string) $user['name']) ?>">
                    <?= e(initials((string) $user['name'])) ?>
                </button>
                <div class="dropdown__panel dropdown__panel--right" role="menu">
                    <div class="dropdown__head">
                        <strong><?= e($user['name']) ?></strong>
                        <small><?= e($user['email']) ?></small>
                    </div>
                    <a class="dropdown__item" href="<?= e(url('dashboard')) ?>"><?= e(__('admin.back_to_app')) ?></a>
                    <a class="dropdown__item" href="<?= e(url('settings')) ?>"><?= e(__('nav.settings')) ?></a>
                    <form method="post" action="<?= e(url('logout')) ?>">
                        <?= csrf_field() ?>
                        <button class="dropdown__item dropdown__item--danger" type="submit"><?= e(__('nav.logout')) ?></button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <main id="main" class="app-main">
        <div class="container container--wide">
            <?php include APP_PATH . '/Views/partials/flash.php'; ?>
            <?= $content ?? '' ?>
        </div>
    </main>

    <footer class="app-foot">
        <div class="container container--wide">
            <p>© <?= date('Y') ?> Code Elta6ur · <?= e(__('brand.developed_by')) ?> <strong>Mohammad Abu Khashreef</strong></p>
            <p><?= e(__('brand.part_of')) ?></p>
            <p><a href="https://code-elta6ur.net" target="_blank" rel="noopener noreferrer">code-elta6ur.net</a> · <a href="https://code-elta6ur.com" target="_blank" rel="noopener noreferrer">code-elta6ur.com</a> · <a href="https://github.com/mokashreef" target="_blank" rel="noopener noreferrer">GitHub</a></p>
        </div>
    </footer>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
