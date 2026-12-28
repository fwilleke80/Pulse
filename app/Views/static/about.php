<?php

/**
 * @file about.php
 * @brief About page view.
 * @author Frank Willeke
 */

declare(strict_types=1);

/** @var string $base_url */

ob_start();
?>

<?= pulse_heading(__('about.heading'), 'static.about', $locale, $currentUser ?? null) ?>
<p><?= e__('about.message.1') ?></p>
<p><?= e__('about.message.2') ?></p>

<?php
$content = ob_get_clean();
$title = e__('about.title');
require __DIR__ . '/../layouts/main.php';