<?php

declare(strict_types=1);

/**
 * หน้าที่: Topbar สำหรับบุคคลทั่วไป รองรับมือถือโดยไม่ใช้ JS
 * @var array $data active_menu และ tournament_id ที่ผ่านการตรวจสอบจาก Service
 */
if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

(static function (array $viewData): void {
    $config = require BASE_PATH . '/config/public-website.php';
    $active = $viewData['active_menu'] ?? 'home';
    $id = $viewData['tournament_id'] ?? null;
    $id = is_int($id) || is_string($id) ? (string) $id : '';
    $id = preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1 ? $id : '';
    $hasLogo = is_file(BASE_PATH . '/public/' . $config['logo']);
    $renderNav = static function () use ($config, $active, $id): void {
        foreach ($config['navigation'] as $key => $item) {
            $file = $item['file'];
            // เปิดใช้งานเฉพาะ endpoint ที่ติดตั้งแล้ว; ไม่ใช้ admin endpoint
            $available = is_file(BASE_PATH . '/public/' . $file);
            $href = $file;
            if ($id !== '' && in_array($key, ['sports', 'fixtures', 'standings'], true)) {
                $href .= '?' . http_build_query(['tournament_id' => $id]);
            }
            ?>
            <?php if ($available): ?>
                <a class="public-nav-link" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
            <?php else: ?>
                <span class="public-nav-link public-nav-link--disabled" aria-disabled="true" title="ยังไม่เปิดให้บริการ"><?= e($item['label']) ?></span>
            <?php endif; ?>
            <?php
        }
    };
    ?>
    <header class="public-topbar">
        <div class="public-container public-topbar-inner">
            <a class="public-brand" href="index.php" aria-label="<?= e($config['site_name']) ?> — หน้าแรก">
                <?php if ($hasLogo): ?>
                    <img class="public-brand-logo" src="<?= e($config['logo']) ?>" alt="ตรามหาวิทยาลัยเทคโนโลยีราชมงคลธัญบุรี" width="48" height="48">
                <?php endif; ?>
                <span class="public-brand-copy">
                    <strong><?= e($config['site_name']) ?></strong>
                    <span>ครุศาสตร์อุตสาหกรรม มทร.ธัญบุรี</span>
                </span>
            </a>
            <nav class="public-nav public-nav--desktop" aria-label="เมนูหลัก">
                <?php $renderNav(); ?>
            </nav>
            <details class="public-mobile-menu">
                <summary aria-label="เมนูหลัก"><i class="fa-solid fa-bars" aria-hidden="true"></i><span>เมนู</span></summary>
                <nav class="public-nav public-nav--mobile" aria-label="เมนูหลักบนมือถือ">
                    <?php $renderNav(); ?>
                </nav>
            </details>
        </div>
    </header>
    <?php
})(isset($data) && is_array($data) ? $data : []);
