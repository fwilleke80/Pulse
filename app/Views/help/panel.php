<?php
/** @brief Keep the dialog outside editor forms and their unsaved-change listeners. */
declare(strict_types=1);
?>
<dialog class="help-panel" aria-label="<?= e__('help.title') ?>" data-help-panel data-error="<?= e__('help.error') ?>">
	<div class="help-tools">
		<?php if (!$localHelp): ?>
		<button type="button" data-back aria-label="<?= e__('help.back') ?>" disabled>←</button>
		<button type="button" data-forward aria-label="<?= e__('help.forward') ?>" disabled>→</button>
		<a href="<?= e($base_url) ?>/help" data-full target="_blank" rel="noopener noreferrer"><?= e__('help.full') ?> ↗</a>
		<?php endif; ?>
		<button type="button" data-close aria-label="<?= e__('help.close') ?>">×</button>
	</div>
	<div class="help-scroll" tabindex="-1" aria-live="polite"></div>
</dialog>
