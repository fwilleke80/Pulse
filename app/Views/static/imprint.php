<?php

/**
 * @file imprint.php
 * @brief Imprint page view.
 * @author Frank Willeke
 */

declare(strict_types=1);

/** @var string $base_url */

ob_start();
?>

<?= pulse_heading(__('imprint.heading'), 'static.imprint', $locale, $currentUser ?? null) ?>
<p><?= __('imprint.contact.message') ?></p>

<?php
$content = ob_get_clean();
$title = e__('imprint.title');
require __DIR__ . '/../layouts/main.php';