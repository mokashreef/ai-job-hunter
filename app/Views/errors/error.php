<?php
$code = (int) ($code ?? 500);
$message = (string) ($message ?? __('errors.generic'));
$siteName = lang() === 'ar' ? (string) config('app.name_ar', 'AI Job Hunter') : (string) config('app.name', 'AI Job Hunter');
$titles = [
    400 => __('errors.400'),
    401 => __('errors.401'),
    403 => __('errors.403'),
    404 => __('errors.not_found_title'),
    405 => __('errors.405'),
    419 => __('errors.419'),
    429 => __('errors.429'),
    500 => __('errors.500'),
];
$heading = $titles[$code] ?? __('errors.generic');
$body = $code === 404 ? __('errors.not_found_body') : $message;
?>
<!doctype html>
<html lang="<?= e(lang()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>" data-theme="<?= e(theme()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $code ?> · <?= e($siteName) ?></title>
    <meta name="robots" content="noindex">
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="error-page">
<main class="error-card" id="main">
    <a class="brand brand--centered" href="<?= e(url('/')) ?>">
        <span class="brand__mark" aria-hidden="true">
            <svg viewBox="0 0 32 32" width="30" height="30" role="img"><path d="M6 25c3.3-1.6 5-4.4 5-8.4V6h10v4H15v2h5v4h-5v2.6c0 5.2-2.4 8.7-7 10.4z" fill="currentColor"/></svg>
        </span>
        <span class="brand__text"><?= e($siteName) ?></span>
    </a>
    <p class="error-code" aria-hidden="true"><?= $code ?></p>
    <h1><?= e($heading) ?></h1>
    <p class="error-body"><?= e($body) ?></p>
    <div class="error-actions">
        <a class="btn btn--primary" href="<?= e(url('/')) ?>"><?= e(__('errors.back_home')) ?></a>
        <a class="btn btn--ghost" href="<?= e(url('jobs')) ?>"><?= e(__('nav.jobs')) ?></a>
    </div>
    <p class="error-credit">© <?= date('Y') ?> Code Elta6ur · <?= e(__('brand.developed_by')) ?> Mohammad Abu Khashreef</p>
</main>
</body>
</html>
