<?php

/** @file result.php @brief Emergency stop outcome with no bearer-token disclosure. */

declare(strict_types=1);

/** @var bool $stopped */
ob_start();
?>
<?= pulse_heading(__('emergency.link.heading'), 'emergency.result', $locale, $currentUser ?? null) ?>
<p role="status"><?= e__($stopped ? 'emergency.link.stopped' : 'emergency.link.invalid') ?></p>
<?php
$content = ob_get_clean();
$title = e__('emergency.link.heading');
require __DIR__ . '/../layouts/main.php';
