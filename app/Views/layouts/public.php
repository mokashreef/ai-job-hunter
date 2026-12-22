<?php
$user = auth();
$siteName = (string) config('app.name', 'AI Job Hunter');
$siteName = lang() === 'ar' ? (string) config('app.name_ar', $siteName) : $siteName;
$targetLocale = lang() === 'ar' ? 'en' : 'ar';
$currentPath = \App\Core\Request::resolvePath();
$switchUrl = url('locale/' . $targetLocale . '?redirect=' . rawurlencode($currentPath));
$unread = 0;
$recentNotifications = [];
if ($user !== null) {
    $unread = \App\Services\NotificationService::unreadCount((int) $user['id']);
    $recentNotifications = \App\Services\NotificationService::recent((int) $user['id'], 5);
}
$pageTitle = isset($title) && $title !== '' ? $title . ' · ' . $siteName : $siteName . ' — ' . __('brand.tagline');
$canonical = $canonical ?? url(ltrim($currentPath, '/'));
$robots = $robots ?? '';
$ogType = $ogType ?? 'website';
$metaDescription = $meta_description ?? __('brand.meta_description');
$ogImage = $ogImage ?? asset('img/logo.svg');
$schemas = [];
$jsonLd = $jsonLd ?? [];
if (is_array($jsonLd)) {
    $schemas = (isset($jsonLd['@context']) || isset($jsonLd['@type'])) ? [$jsonLd] : $jsonLd;
}
?>
<!doctype html>
<html lang="<?= e(lang()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>" data-theme="<?= e(theme()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <?php if ($robots !== ''): ?><meta name="robots" content="<?= e($robots) ?>"><?php endif; ?>
    <?php if ($canonical !== ''): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif; ?>
    <meta property="og:site_name" content="<?= e($siteName) ?>">
    <meta property="og:type" content="<?= e($ogType) ?>">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($metaDescription) ?>">
    <?php if ($canonical !== ''): ?><meta property="og:url" content="<?= e($canonical) ?>"><?php endif; ?>
    <meta property="og:image" content="<?= e($ogImage) ?>">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?= e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= e($metaDescription) ?>">
    <link rel="alternate" type="application/rss+xml" title="<?= e(__('jobs.rss_title')) ?>" href="<?= e(url('jobs.rss')) ?>">
    <?php foreach ($schemas as $schema): ?>
        <?php if (is_array($schema)): ?><script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script><?php endif; ?>
    <?php endforeach; ?>
    <meta name="theme-color" content="#0f766e">
    <?= csrf_meta() ?>
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script>
        (function () {
            try {
                var p = document.documentElement.getAttribute('data-theme') || 'light';
                if (p === 'system') {
                    p = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
                }
                if (p === 'dark' || p === 'light') { document.documentElement.setAttribute('data-theme', p); }
            } catch (e) {}
        })();
    </script>
</head>
<body class="site site--public">
<a class="skip-link" href="#main"><?= e(__('a11y.skip_to_content')) ?></a>
<header class="site-header" data-header>
    <div class="container site-header__inner">
        <a class="brand" href="<?= e(url('/')) ?>" aria-label="<?= e($siteName) ?>">
            <span class="brand__mark" aria-hidden="true">
                <svg viewBox="0 0 32 32" width="30" height="30" role="img"><path d="M6 25c3.3-1.6 5-4.4 5-8.4V6h10v4H15v2h5v4h-5v2.6c0 5.2-2.4 8.7-7 10.4z" fill="currentColor"/><path d="M20 16.5 27 9l2 2-9 9.5-4.5-4.5 2-2z" fill="currentColor" opacity=".55"/></svg>
            </span>
            <span class="brand__text"><?= e($siteName) ?></span>
        </a>

        <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="primary-nav">
            <span></span><span></span><span></span>
            <span class="sr-only"><?= e(__('common.menu')) ?></span>
        </button>

        <nav class="site-nav" id="primary-nav" aria-label="<?= e(__('common.main_navigation')) ?>">
            <a class="<?= e(nav_active('/jobs')) ?>" href="<?= e(url('jobs')) ?>"><?= e(__('nav.jobs')) ?></a>
            <?php if ($user !== null): ?>
                <a class="<?= e(nav_active('/matches')) ?>" href="<?= e(url('matches')) ?>"><?= e(__('nav.matches')) ?></a>
                <a class="<?= e(nav_active('/applications')) ?>" href="<?= e(url('applications')) ?>"><?= e(__('nav.applications')) ?></a>
            <?php else: ?>
                <a href="<?= e(url('/#how')) ?>"><?= e(__('nav.how')) ?></a>
            <?php endif; ?>
            <a class="<?= e(nav_active('/about')) ?>" href="<?= e(url('about')) ?>"><?= e(__('nav.about')) ?></a>
            <a class="<?= e(nav_active('/faq')) ?>" href="<?= e(url('faq')) ?>"><?= e(__('nav.faq')) ?></a>
        </nav>

        <div class="site-header__actions">
            <a class="icon-btn lang-btn" href="<?= e($switchUrl) ?>" title="<?= e(__('nav.switch_language')) ?>" hreflang="<?= e($targetLocale) ?>">
                <?= lang() === 'ar' ? 'EN' : 'ع' ?>
            </a>
            <button class="icon-btn" type="button" data-theme-toggle title="<?= e(__('nav.toggle_theme')) ?>">
                <span class="theme-icon theme-icon--sun" aria-hidden="true">☀</span>
                <span class="theme-icon theme-icon--moon" aria-hidden="true">☾</span>
                <span class="sr-only"><?= e(__('nav.toggle_theme')) ?></span>
            </button>
            <?php if ($user !== null): ?>
                <div class="dropdown" data-dropdown>
                    <button class="icon-btn notif-btn" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
                        <span aria-hidden="true">◔</span>
                        <?php if ($unread > 0): ?><span class="notif-count"><?= $unread > 9 ? '9+' : $unread ?></span><?php endif; ?>
                        <span class="sr-only"><?= e(__('nav.notifications')) ?></span>
                    </button>
                    <div class="dropdown__panel" role="menu">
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
                <a class="btn btn--sm btn--primary" href="<?= e(url('dashboard')) ?>"><?= e(__('nav.dashboard')) ?></a>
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
                        <a class="dropdown__item" href="<?= e(url('resumes')) ?>"><?= e(__('nav.resumes')) ?></a>
                        <a class="dropdown__item" href="<?= e(url('settings')) ?>"><?= e(__('nav.settings')) ?></a>
                        <?php if (is_admin()): ?><a class="dropdown__item" href="<?= e(url('admin')) ?>"><?= e(__('nav.admin')) ?></a><?php endif; ?>
                        <form method="post" action="<?= e(url('logout')) ?>">
                            <?= csrf_field() ?>
                            <button class="dropdown__item dropdown__item--danger" type="submit"><?= e(__('nav.logout')) ?></button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <a class="btn btn--sm btn--ghost" href="<?= e(url('login')) ?>"><?= e(__('nav.login')) ?></a>
                <a class="btn btn--sm btn--primary" href="<?= e(url('register')) ?>"><?= e(__('nav.register')) ?></a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main id="main" class="site-main">
    <?php include APP_PATH . '/Views/partials/flash.php'; ?>
    <?= $content ?? '' ?>
</main>

<footer class="site-footer">
    <div class="container">
        <div class="site-footer__grid">
            <div class="site-footer__brand">
                <a class="brand brand--footer" href="<?= e(url('/')) ?>">
                    <span class="brand__mark" aria-hidden="true">
                        <svg viewBox="0 0 32 32" width="26" height="26" role="img"><path d="M6 25c3.3-1.6 5-4.4 5-8.4V6h10v4H15v2h5v4h-5v2.6c0 5.2-2.4 8.7-7 10.4z" fill="currentColor"/></svg>
                    </span>
                    <span class="brand__text"><?= e($siteName) ?></span>
                </a>
                <p><?= e(__('brand.footer_lead')) ?></p>
                <p class="site-footer__free"><?= e(__('brand.free_forever')) ?></p>
            </div>
            <div>
                <h2 class="site-footer__title"><?= e(__('footer.product')) ?></h2>
                <ul class="site-footer__links">
                    <li><a href="<?= e(url('jobs')) ?>"><?= e(__('nav.jobs')) ?></a></li>
                    <li><a href="<?= e(url('jobs.rss')) ?>"><?= e(__('jobs.rss_link')) ?></a></li>
                    <li><a href="<?= e(url('register')) ?>"><?= e(__('nav.register')) ?></a></li>
                    <li><a href="<?= e(url('faq')) ?>"><?= e(__('nav.faq')) ?></a></li>
                </ul>
            </div>
            <div>
                <h2 class="site-footer__title"><?= e(__('footer.legal')) ?></h2>
                <ul class="site-footer__links">
                    <li><a href="<?= e(url('privacy')) ?>"><?= e(__('nav.privacy')) ?></a></li>
                    <li><a href="<?= e(url('terms')) ?>"><?= e(__('nav.terms')) ?></a></li>
                    <li><a href="<?= e(url('about')) ?>"><?= e(__('nav.about')) ?></a></li>
                </ul>
            </div>
            <div>
                <h2 class="site-footer__title"><?= e(__('footer.ecosystem')) ?></h2>
                <ul class="site-footer__links">
                    <li><a href="https://code-elta6ur.net" target="_blank" rel="noopener noreferrer">code-elta6ur.net</a></li>
                    <li><a href="https://code-elta6ur.com" target="_blank" rel="noopener noreferrer">code-elta6ur.com</a></li>
                    <li><a href="https://github.com/mokashreef" target="_blank" rel="noopener noreferrer">github.com/mokashreef</a></li>
                </ul>
            </div>
        </div>
        <div class="site-footer__bottom">
            <p>© <?= date('Y') ?> Code Elta6ur · <?= e(__('brand.developed_by')) ?> <strong>Mohammad Abu Khashreef</strong></p>
            <p><?= e(__('brand.part_of')) ?> · <a href="https://code-elta6ur.net" target="_blank" rel="noopener noreferrer">Code Elta6ur Ecosystem</a></p>
        </div>
        <p class="site-footer__disclaimer"><?= e(__('brand.source_disclaimer')) ?></p>
    </div>
</footer>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
