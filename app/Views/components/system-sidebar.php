<?php

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

$menuClass = 'flex min-h-control w-full items-center gap-3 rounded-control px-3 py-2.5 text-menu lg:[[data-collapsed=true]_&]:justify-center lg:[[data-collapsed=true]_&]:gap-0';
?>
<nav class="p-4 lg:in-data-[collapsed=true]:px-2" aria-label="เมนูระบบส่วนกลาง">
    <ul class="space-y-1">
        <?php foreach ($data['system_menus'] as $menu): ?>
            <?php
            $active = $menu['key'] === $data['active_menu'];
            $label = $menu['label'];
            $enabled = $menu['url'] !== null;
            $stateClass = $active ? 'bg-nav-active font-semibold text-nav-active-text'
                : 'font-medium text-nav-text hover:bg-nav-hover hover:text-nav-hover-text';
            ?>
            <li>
                <?php if ($enabled): ?>
                    <a href="<?= e($menu['url']) ?>" title="<?= e($label) ?>"
                        <?= $active ? 'aria-current="page"' : '' ?>
                        class="<?= $menuClass ?> <?= $stateClass ?> focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                <?php else: ?>
                    <span role="link" aria-disabled="true" title="<?= e($label . ' (ยังไม่เปิดใช้งาน)') ?>"
                        class="<?= $menuClass ?> text-nav-disabled">
                <?php endif; ?>
                    <i class="system-icon <?= e($menu['icon']) ?> w-icon-md shrink-0 text-center text-icon-md <?= $enabled ? '' : 'text-nav-disabled-icon' ?>" aria-hidden="true"></i>
                    <span class="min-w-0 truncate lg:in-data-[collapsed=true]:sr-only"><?= e($label) ?></span>
                <?= $enabled ? '</a>' : '</span>' ?>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>
