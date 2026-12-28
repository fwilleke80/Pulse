<?php
/**
 * @file invalid.php
 * @brief Generic unavailable-recipient-portal page.
 * @author Frank Willeke
 */
declare(strict_types=1);

ob_start();
?>
<?= pulse_heading(__('portal.invalid.heading'), 'portal.invalid', $locale, $currentUser ?? null) ?>
<p><?= e__('portal.invalid.message') ?></p>
<?php
$content = ob_get_clean();
$title = e__('portal.invalid.title');
require __DIR__ . '/../layouts/main.php';
