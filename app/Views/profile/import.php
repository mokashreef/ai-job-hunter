<div class="page-head">
    <div>
        <h2 class="page-head__title"><?= e(__('profile.import_title')) ?></h2>
        <p class="page-head__lead"><?= e(__('profile.import_lead')) ?></p>
    </div>
    <a class="btn btn--ghost btn--sm" href="<?= e(url('profile')) ?>"><?= e(__('profile.title')) ?></a>
</div>

<div class="split">
    <section class="card">
        <form class="form" method="post" action="<?= e(url('profile/import')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="field">
                <label for="resume"><?= e(__('profile.import_choose')) ?></label>
                <input id="resume" name="resume" type="file" accept=".pdf,.docx,.txt,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,text/plain" required>
                <p class="field__hint"><?= e(__('profile.import_hint')) ?></p>
            </div>
            <div class="form__actions">
                <button class="btn btn--primary" type="submit"><?= e(__('profile.import_button')) ?></button>
                <a class="btn btn--ghost" href="<?= e(url('profile')) ?>"><?= e(__('common.cancel')) ?></a>
            </div>
        </form>
    </section>

    <aside class="card card--muted">
        <div class="card__head"><h2><?= e(__('common.how_it_works')) ?></h2></div>
        <ol class="step-list step-list--compact">
            <li class="step-list__item"><span class="step-list__num" aria-hidden="true">1</span><div class="step-list__body"><p><?= e(__('profile.import_lead')) ?></p></div></li>
            <li class="step-list__item"><span class="step-list__num" aria-hidden="true">2</span><div class="step-list__body"><p><?= e(__('profile.import_hint')) ?></p></div></li>
            <li class="step-list__item"><span class="step-list__num" aria-hidden="true">3</span><div class="step-list__body"><p><?= e(__('profile.basics_hint')) ?></p></div></li>
        </ol>
        <div class="notice notice--muted">
            <p><?= e(__('pages.privacy_s3_body')) ?></p>
        </div>
    </aside>
</div>
