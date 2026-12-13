<?php
/**
 * @var array $pagination
 */
if (($pagination['pages'] ?? 1) <= 1) {
    return;
}
$currentPath = \App\Core\Request::resolvePath();
$query = $_GET;
$link = static function (int $page) use ($currentPath, $query): string {
    $query['page'] = $page;
    return url($currentPath . '?' . http_build_query($query));
};
$page = (int) $pagination['page'];
$pages = (int) $pagination['pages'];
$start = max(1, $page - 2);
$end = min($pages, $page + 2);
?>
<nav class="pagination" aria-label="<?= e(__('common.pagination')) ?>">
    <?php if ($page > 1): ?>
        <a class="pagination__link" href="<?= e($link($page - 1)) ?>" rel="prev">‹ <?= e(__('common.previous')) ?></a>
    <?php endif; ?>
    <?php if ($start > 1): ?>
        <a class="pagination__link" href="<?= e($link(1)) ?>">1</a>
        <?php if ($start > 2): ?><span class="pagination__ellipsis">…</span><?php endif; ?>
    <?php endif; ?>
    <?php for ($i = $start; $i <= $end; $i++): ?>
        <?php if ($i === $page): ?>
            <span class="pagination__link is-current" aria-current="page"><?= $i ?></span>
        <?php else: ?>
            <a class="pagination__link" href="<?= e($link($i)) ?>"><?= $i ?></a>
        <?php endif; ?>
    <?php endfor; ?>
    <?php if ($end < $pages): ?>
        <?php if ($end < $pages - 1): ?><span class="pagination__ellipsis">…</span><?php endif; ?>
        <a class="pagination__link" href="<?= e($link($pages)) ?>"><?= $pages ?></a>
    <?php endif; ?>
    <?php if ($page < $pages): ?>
        <a class="pagination__link" href="<?= e($link($page + 1)) ?>" rel="next"><?= e(__('common.next')) ?> ›</a>
    <?php endif; ?>
</nav>
