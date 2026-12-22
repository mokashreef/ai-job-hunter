<?php
$user = auth();
if ($user === null) {
    redirect('/login');
}
$siteName = lang() === 'ar' ? (string) config('app.name_ar', 'AI Job Hunter') : (string) config('app.name', 'AI Job Hunter');
$targetLocale = lang() === 'ar' ? 'en' : 'ar';
$currentPath = \App\Core\Request::resolvePath();
$switchUrl = url('locale/' . $targetLocale . '?redirect=' . rawurlencode($currentPath));
$unread = \App\Services\NotificationService::unreadCount((int) $user['id']);
$recentNotifications = \App\Services\NotificationService::recent((int) $user['id'], 5);
$pageTitle = isset($title) && $title !== '' ? $title . ' · ' . $siteName : $siteName;
$verified = !empty($user['email_verified_at']);
$nav = [
    ['href' => '/dashboard', 'label' => __('nav.dashboard'), 'icon' => '◫', 'active' => '/dashboard'],
    ['href' => '/jobs', 'label' => __('nav.jobs'), 'icon' => '▤', 'active' => '/jobs'],
    ['href' => '/saved-searches', 'label' => __('nav.saved_searches'), 'icon' => '☆', 'active' => '/saved-searches'],
    ['href' => '/matches', 'label' => __('nav.matches'), 'icon' => '◎', 'active' => '/matches'],
    ['href' => '/applications', 'label' => __('nav.applications'), 'icon' => '✓', 'active' => '/applications'],
    ['href' => '/resumes', 'label' => __('nav.resumes'), 'icon' => '▣', 'active' => '/resumes'],
    ['href' => '/profile', 'label' => __('nav.profile'), 'icon' => '◍', 'active' => '/profile', 'prefix' => true],
    ['href' => '/notifications', 'label' => __('nav.notifications'), 'icon' => '◔', 'active' => '/notifications', 'badge' => $unread],
    ['href' => '/settings', 'label' => __('nav.settings'), 'icon' => '⚙', 'active' => '/settings'],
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
<body class="app-shell">
<a class="skip-link" href="#main"><?= e(__('a11y.skip_to_content')) ?></a>
<div class="app-backdrop" data-sidebar-close hidden></div>
<aside class="sidebar" id="sidebar" aria-label="<?= e(__('common.main_navigation')) ?>">
    <div class="sidebar__head">
        <a class="brand" href="<?= e(url('dashboard')) ?>">
            <span class="brand__mark" aria-hidden="true">
                <svg viewBox="0 0 32 32" width="26" height="26" role="img"><path d="M6 25c3.3-1.6 5-4.4 5-8.4V6h10v4H15v2h5v4h-5v2.6c0 5.2-2.4 8.7-7 10.4z" fill="currentColor"/></svg>
            </span>
            <span class="brand__text"><?= e($siteName) ?></span>
        </a>
        <button class="sidebar__close icon-btn" type="button" data-sidebar-close aria-label="<?= e(__('common.close')) ?>">×</button>
    </div>
    <nav class="side-nav">
        <?php foreach ($nav as $item): ?>
            <?php $active = (empty($item['prefix']) ? nav_active($item['active']) : (nav_active($item['active']) ? 'active' : '')); ?>
            <a class="side-nav__link <?= e($active) ?>" href="<?= e(url($item['href'])) ?>">
                <span class="side-nav__icon" aria-hidden="true"><?= $item['icon'] ?></span>
                <span><?= e($item['label']) ?></span>
                <?php if (!empty($item['badge'])): ?><span class="side-nav__badge"><?= (int) $item['badge'] > 9 ? '9+' : (int) $item['badge'] ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
        <?php if (is_admin()): ?>
            <a class="side-nav__link <?= e(nav_active('/admin')) ?>" href="<?= e(url('admin')) ?>">
                <span class="side-nav__icon" aria-hidden="true">⌘</span>
                <span><?= e(__('nav.admin')) ?></span>
            </a>
        <?php endif; ?>
    </nav>
    <div class="sidebar__foot">
        <div class="sidebar__tip">
            <strong><?= e(__('app.sidebar_tip_title')) ?></strong>
            <p><?= e(__('app.sidebar_tip_body')) ?></p>
            <a href="<?= e(url('faq')) ?>"><?= e(__('common.learn_more')) ?></a>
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
            <span class="topbar__eyebrow"><?= e(__('app.workspace')) ?></span>
            <h1><?= e($title ?? __('nav.dashboard')) ?></h1>
        </div>
        <div class="topbar__actions">
            <form class="topbar__search" method="get" action="<?= e(url('jobs')) ?>" role="search">
                <label class="sr-only" for="topbar-q"><?= e(__('jobs.search_placeholder')) ?></label>
                <input id="topbar-q" type="search" name="q" placeholder="<?= e(__('jobs.search_placeholder')) ?>" value="<?= e((string) ($_GET['q'] ?? '')) ?>">
            </form>
            <a class="icon-btn" href="<?= e($switchUrl) ?>" title="<?= e(__('nav.switch_language')) ?>"><?= lang() === 'ar' ? 'EN' : 'ع' ?></a>
            <button class="icon-btn" type="button" data-theme-toggle title="<?= e(__('nav.toggle_theme')) ?>">
                <span class="theme-icon theme-icon--sun" aria-hidden="true">☀</span>
                <span class="theme-icon theme-icon--moon" aria-hidden="true">☾</span>
                <span class="sr-only"><?= e(__('nav.toggle_theme')) ?></span>
            </button>
            <div class="dropdown" data-dropdown>
                <button class="icon-btn notif-btn" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
                    <span aria-hidden="true">◔</span>
                    <?php if ($unread > 0): ?><span class="notif-count"><?= $unread > 9 ? '9+' : $unread ?></span><?php endif; ?>
                    <span class="sr-only"><?= e(__('nav.notifications')) ?></span>
                </button>
                <div class="dropdown__panel dropdown__panel--right" role="menu">
                    <div class="dropdown__head">
                        <strong><?= e(__('nav.notifications')) ?></strong>
                        <a href="<?= e(url('notifications')) ?>"><?= e(__('common.view_all')) ?></a>
                    </div>
                    <?php if ($recentNotifications === []): ?>
                        <p class="dropdown__empty"><?= e(__('notifications.empty')) ?></p>
                    <?php else: ?>
                        <?php foreach ($recentNotifications as $n): ?>
                            <a class="dropdown__item <?= empty($n['read_at']) ? 'is-unread' : '' ?>" href="<?= e(url('notifications')) ?>">
                                <span><?= e($n['title']) ?></span>
                                <small><?= e(time_ago((string) $n['created_at'])) ?></small>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="dropdown" data-dropdown>
                <button class="avatar" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false" title="<?= e((string) $user['name']) ?>">
                    <?= e(initials((string) $user['name'])) ?>
                </button>
                <div class="dropdown__panel dropdown__panel--right" role="menu">
                    <div class="dropdown__head">
                        <strong><?= e($user['name']) ?></strong>
                        <small><?= e($user['email']) ?></small>
                    </div>
                    <a class="dropdown__item" href="<?= e(url('profile')) ?>"><?= e(__('nav.profile')) ?></a>
                    <a class="dropdown__item" href="<?= e(url('settings')) ?>"><?= e(__('nav.settings')) ?></a>
                    <?php if (is_admin()): ?><a class="dropdown__item" href="<?= e(url('admin')) ?>"><?= e(__('nav.admin')) ?></a><?php endif; ?>
                    <form method="post" action="<?= e(url('logout')) ?>">
                        <?= csrf_field() ?>
                        <button class="dropdown__item dropdown__item--danger" type="submit"><?= e(__('nav.logout')) ?></button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <?php if (!$verified): ?>
        <div class="verify-banner">
            <div class="container container--wide">
                <span aria-hidden="true">✉</span>
                <p><?= e(__('auth.verify_banner')) ?></p>
                <a class="btn btn--sm btn--outline" href="<?= e(url('account/verify')) ?>"><?= e(__('auth.verify_now')) ?></a>
            </div>
        </div>
    <?php endif; ?>

    <main id="main" class="app-main">
        <div class="container container--wide">
            <?php include APP_PATH . '/Views/partials/flash.php'; ?>
            <?= $content ?? '' ?>
        </div>
    </main>

    <footer class="app-foot">
        <div class="container container--wide">
            <p>© <?= date('Y') ?> Code Elta6ur · <?= e(__('brand.developed_by')) ?> <strong>Mohammad Abu Khashreef</strong> · <a href="https://code-elta6ur.net" target="_blank" rel="noopener noreferrer">Code Elta6ur Ecosystem</a></p>
            <p><a href="https://code-elta6ur.net" target="_blank" rel="noopener noreferrer">code-elta6ur.net</a> · <a href="https://code-elta6ur.com" target="_blank" rel="noopener noreferrer">code-elta6ur.com</a> · <a href="https://github.com/mokashreef" target="_blank" rel="noopener noreferrer">GitHub</a></p>
            <p><?= e(__('brand.free_forever')) ?></p>
        </div>
    </footer>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
