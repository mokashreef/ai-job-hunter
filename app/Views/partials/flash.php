<?php
$messages = [];
foreach (['success' => 'success', 'error' => 'error', 'info' => 'info', 'warning' => 'warning'] as $key => $type) {
    $value = flash($key);
    if (is_string($value) && $value !== '') {
        $messages[] = ['type' => $type, 'text' => $value];
    }
}
if ($messages === []) {
    return;
}
?>
<div class="flash-stack" role="status" aria-live="polite">
    <?php foreach ($messages as $message): ?>
        <div class="alert alert--<?= e($message['type']) ?>" data-flash>
            <span class="alert__icon" aria-hidden="true">
                <?= $message['type'] === 'success' ? '✓' : ($message['type'] === 'error' ? '!' : 'i') ?>
            </span>
            <span class="alert__text"><?= e($message['text']) ?></span>
            <button class="alert__close" type="button" data-dismiss aria-label="<?= e(__('common.dismiss')) ?>">×</button>
        </div>
    <?php endforeach; ?>
</div>
