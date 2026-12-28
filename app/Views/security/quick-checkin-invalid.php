<?php

/**
 * @file quick-checkin-invalid.php
 * @brief Expired or unavailable quick-check-in link page.
 * @author Frank Willeke
 */

declare(strict_types=1);

/** @var string $base_url */
ob_start();
?>

<?= pulse_heading(__('quick_checkin.invalid_heading'), 'security.quick-checkin-invalid', $locale, $currentUser ?? null) ?>
<p><?= e__('quick_checkin.invalid') ?></p>
<a class="button btn-primary" href="<?= e($base_url) ?>/"><?= e__('nav.dashboard') ?></a>

<?php
$content = ob_get_clean();
$title = __('quick_checkin.title');
require __DIR__ . '/../layouts/main.php';
