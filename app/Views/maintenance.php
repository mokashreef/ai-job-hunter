<section class="section">
    <div class="container container--narrow">
        <div class="empty-state">
            <p class="empty-state__icon" aria-hidden="true">◷</p>
            <h1><?= e(__('maintenance.title')) ?></h1>
            <p><?= e(__('maintenance.body')) ?></p>
            <?php if (auth() !== null): ?>
                <a class="btn btn--primary" href="<?= e(url('login')) ?>"><?= e(__('nav.login')) ?></a>
            <?php endif; ?>
        </div>
    </div>
</section>
