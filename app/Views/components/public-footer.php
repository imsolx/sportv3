<?php

declare(strict_types=1);

// หน้าที่: ข้อมูลหน่วยงานและช่องทางติดต่อที่ใช้ร่วมกันทุกหน้า Public
if (!defined('BASE_PATH')) {
    http_response_code(404);
    exit;
}

(static function (): void {
    $config = require BASE_PATH . '/config/public-website.php';
    $hasLogo = is_file(BASE_PATH . '/public/' . $config['logo']);
    $facebook = $config['facebook_url'] ?? null;
    $facebookHost = is_string($facebook) ? parse_url($facebook, PHP_URL_HOST) : null;
    $showFacebook = is_string($facebook)
        && parse_url($facebook, PHP_URL_SCHEME) === 'https'
        && in_array(strtolower((string) $facebookHost), ['facebook.com', 'www.facebook.com'], true);
    ?>
    <footer class="public-footer">
        <div class="public-container">
            <div class="public-footer-grid">
                <div>
                    <a class="public-brand" href="index.php">
                        <?php if ($hasLogo): ?>
                            <img class="public-brand-logo" src="<?= e($config['logo']) ?>" alt="ตรามหาวิทยาลัยเทคโนโลยีราชมงคลธัญบุรี" width="48" height="48">
                        <?php endif; ?>
                        <span class="public-brand-copy"><strong><?= e($config['site_name']) ?></strong><span>ระบบประชาสัมพันธ์และรายงานผลการแข่งขันกีฬา</span></span>
                    </a>
                    <p><?= e($config['faculty_name']) ?><br><?= e($config['university_name']) ?></p>
                </div>
                <div>
                    <h2>ที่อยู่และช่องทางติดต่อ</h2>
                    <address><?= e($config['address']) ?></address>
                    <a href="<?= e($config['contact_url']) ?>">ช่องทางติดต่อคณะ</a>
                </div>
                <div>
                    <h2>เว็บไซต์หน่วยงาน</h2>
                    <ul>
                        <li><a href="<?= e($config['faculty_url']) ?>">เว็บไซต์คณะครุศาสตร์อุตสาหกรรม</a></li>
                        <li><a href="<?= e($config['university_url']) ?>">เว็บไซต์มหาวิทยาลัย</a></li>
                        <?php if ($showFacebook): ?>
                            <li><a href="<?= e($facebook) ?>"><i class="fa-brands fa-facebook" aria-hidden="true"></i> Facebook หน่วยงาน</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
            <div class="public-footer-bottom">SPORT V3 — <?= e($config['faculty_name']) ?> มทร.ธัญบุรี</div>
        </div>
    </footer>
    <?php
})();
