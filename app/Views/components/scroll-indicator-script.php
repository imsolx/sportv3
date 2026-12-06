<?php

$scrollIndicatorScript = 'assets/js/scroll-indicator.js';
$scrollIndicatorPath = dirname(__DIR__, 3) . '/public/' . $scrollIndicatorScript;
$scrollIndicatorVersion = is_file($scrollIndicatorPath) ? filemtime($scrollIndicatorPath) : false;

if ($scrollIndicatorVersion !== false):
?>
    <script src="<?= $scrollIndicatorScript ?>?v=<?= $scrollIndicatorVersion ?>" defer></script>
<?php endif; ?>
