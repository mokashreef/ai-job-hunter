<?php
$siteName = lang() === 'ar' ? (string) config('app.name_ar', 'AI Job Hunter') : (string) config('app.name', 'AI Job Hunter');
$targetLocale = lang() === 'ar' ? 'en' : 'ar';
$currentPath = \App\Core\Request::resolvePath();
$switchUrl = url('locale/' . $targetLocale . '?redirect=' . rawurlencode($currentPath));
$pageTitle = isset($title) && $title !== '' ? $title . ' · ' . $siteName : $siteName;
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
<body class="auth-page">
<a class="skip-link" href="#main"><?= e(__('a11y.skip_to_content')) ?></a>
<div class="auth-shell">
    <aside class="auth-aside">
        <a class="brand brand--inverse" href="<?= e(url('/')) ?>">
            <span class="brand__mark" aria-hidden="true">
                <svg viewBox="0 0 32 32" width="28" height="28" role="img"><path d="M6 25c3.3-1.6 5-4.4 5-8.4V6h10v4H15v2h5v4h-5v2.6c0 5.2-2.4 8.7-7 10.4z" fill="currentColor"/></svg>
            </span>
            <span class="brand__text"><?= e($siteName) ?></span>
        </a>
        <div class="auth-aside__body">
            <h1><?= e(__('auth.aside_title')) ?></h1>
            <p><?= e(__('auth.aside_lead')) ?></p>
            <ul class="check-list check-list--inverse">
                <li><?= e(__('auth.aside_point_1')) ?></li>
                <li><?= e(__('auth.aside_point_2')) ?></li>
                <li><?= e(__('auth.aside_point_3')) ?></li>
                <li><?= e(__('auth.aside_point_4')) ?></li>
            </ul>
        </div>
        <div class="auth-aside__foot">
            <p><?= e(__('brand.free_forever')) ?></p>
            <p>© <?= date('Y') ?> Code Elta6ur · <?= e(__('brand.developed_by')) ?> Mohammad Abu Khashreef</p>
            <p><a href="https://code-elta6ur.net" target="_blank" rel="noopener noreferrer">code-elta6ur.net</a> · <a href="https://code-elta6ur.com" target="_blank" rel="noopener noreferrer">code-elta6ur.com</a> · <a href="https://github.com/mokashreef" target="_blank" rel="noopener noreferrer">GitHub</a></p>
        </div>
    </aside>
    <main class="auth-main" id="main">
        <div class="auth-main__bar">
            <a class="btn btn--sm btn--ghost" href="<?= e($switchUrl) ?>" hreflang="<?= e($targetLocale) ?>"><?= lang() === 'ar' ? 'English' : 'العربية' ?></a>
            <button class="icon-btn" type="button" data-theme-toggle title="<?= e(__('nav.toggle_theme')) ?>">
                <span class="theme-icon theme-icon--sun" aria-hidden="true">☀</span>
                <span class="theme-icon theme-icon--moon" aria-hidden="true">☾</span>
                <span class="sr-only"><?= e(__('nav.toggle_theme')) ?></span>
            </button>
        </div>
        <div class="auth-card">
            <?php include APP_PATH . '/Views/partials/flash.php'; ?>
            <?= $content ?? '' ?>
        </div>
        <div class="auth-main__foot">
            <a href="<?= e(url('privacy')) ?>"><?= e(__('nav.privacy')) ?></a>
            <span>·</span>
            <a href="<?= e(url('terms')) ?>"><?= e(__('nav.terms')) ?></a>
            <span>·</span>
            <a href="<?= e(url('jobs')) ?>"><?= e(__('nav.jobs')) ?></a>
        </div>
    </main>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
