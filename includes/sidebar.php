<?php

// Not a page: refuse to run when requested directly over HTTP.
// CLI tools (migrations, cron) legitimately include this file, so the
// guard only applies to web requests.
if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/**
 * ============================================================
 *  Layout — Clinical Sidebar
 * ------------------------------------------------------------
 *  Data-driven from includes/navigation.php. Renders grouped
 *  clinical, pharmacy stock, compliance and administration
 *  sections with the myHealth medical cross identity.
 * ============================================================
 */
if (!defined('BASE_PATH')) {
    exit;
}

$brandParts = preg_match('/^(.+?)([A-Z].*)$/', APP_NAME, $m)
    ? [$m[1], $m[2]]
    : [APP_NAME, ''];
$lastSection = null;
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <a href="<?= e(url('dashboard/index.php')) ?>" class="brand-link" title="<?= e(APP_NAME) ?> — Pharmacy &amp; Hospital">
            <span class="brand-mark" aria-hidden="true"><?= icon('medical-cross') ?></span>
            <span class="brand-stack">
                <span class="brand-text"><?= e($brandParts[0]) ?><span class="brand-accent"><?= e($brandParts[1]) ?></span></span>
                <span class="brand-sub">Pharmacy &amp; Hospital</span>
            </span>
        </a>
        <button type="button" class="sidebar-collapse-btn" data-sidebar-collapse
                title="Collapse sidebar" aria-label="Collapse sidebar" aria-expanded="true">
            <?= icon('chevron-left') ?>
        </button>
    </div>

    <nav class="sidebar-nav" aria-label="Main navigation">
        <?php foreach (nav_items() as $item): ?>
            <?php
            $sec = $item['section'] ?? null;
            if ($sec !== null && $sec !== $lastSection):
                $lastSection = $sec;
            ?>
                <div class="nav-section"><?= e($sec) ?></div>
            <?php endif; ?>

            <?php
            $icClass = 'nav-ic' . (!empty($item['accent']) ? ' nav-ic--' . $item['accent'] : '');
            ?>
            <?php if (empty($item['children'])): ?>
                <a href="<?= e(url($item['href'])) ?>"
                   title="<?= e($item['label']) ?>"
                   class="nav-link <?= nav_is_active($item['href']) ? 'is-active' : '' ?>">
                    <?= icon($item['icon'], $icClass) ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php else: ?>
                <div class="nav-group <?= nav_group_active($item) ? 'is-open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-toggle" data-nav-toggle title="<?= e($item['label']) ?>">
                        <?= icon($item['icon'], $icClass) ?>
                        <span><?= e($item['label']) ?></span>
                        <?= icon('chevron', 'nav-caret') ?>
                    </button>
                    <div class="nav-sub">
                        <div class="nav-sub-inner">
                            <?php foreach ($item['children'] as $child): ?>
                                <?php if (!nav_can_see($child)) { continue; } ?>
                                <a href="<?= e(url($child['href'])) ?>"
                                   title="<?= e($child['label']) ?>"
                                   class="nav-sub-link <?= nav_is_active($child['href']) ? 'is-active' : '' ?>">
                                    <?= icon($child['icon'] ?? 'pill', 'nav-sub-ic') ?>
                                    <span><?= e($child['label']) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-foot">
        <form method="POST" action="<?= e(url('logout.php')) ?>" style="margin:0;">
            <?= csrf_field() ?>
            <button type="submit" class="nav-link nav-link--muted"
                    style="width:100%; border:0; background:none; text-align:left; cursor:pointer; font:inherit;"
                    title="Sign out">
                <?= icon('logout', 'nav-ic') ?>
                <span>Sign out</span>
            </button>
        </form>
    </div>
</aside>
<div class="sidebar-backdrop" data-sidebar-close></div>
