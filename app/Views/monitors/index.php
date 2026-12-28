<?php

/**
 * @file index.php
 * @brief Runtime-oriented monitor overview.
 * @author Frank Willeke
 */

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $monitors */
/** @var string $base_url */
/** @var bool $debugEnabled */
/** @var bool $mailEnabled */
/** @var string $cronStatus */
/** @var bool $showArchived */
/** @var string $locationReverseGeocodeUrl */
/** @var string $locale */

$activeMonitorCount = count(array_filter(
	$monitors,
	static fn (array $monitor): bool => !in_array(monitor_status($monitor), ['paused', 'escalated', 'archived'], true)
));
$locationRequested = count(array_filter(
	$monitors,
	static fn (array $monitor): bool => !in_array(monitor_status($monitor), ['paused', 'escalated', 'archived'], true)
		&& !empty($monitor['location_check_in_enabled'])
)) > 0;

ob_start();
?>

<?= pulse_heading(__('monitors.index.heading'), 'monitors.index', $locale, $currentUser ?? null) ?>
<?php if ($cronStatus !== 'recent'): ?>
	<div class="dashboard-system-warning" role="alert"><div><strong><?= e__('operations.cron.' . $cronStatus . '.heading') ?></strong><p><?= e__('operations.cron.message') ?></p></div></div>
<?php endif; ?>
<?php if ($showArchived): ?>
	<p><?= e__('monitors.index.archived.message') ?></p>
<?php endif; ?>

<nav class="monitor-view-tabs" aria-label="<?= e__('monitors.index.view.label') ?>">
	<a href="<?= e($base_url) ?>/monitors" class="monitor-view-tab<?= $showArchived ? '' : ' is-active' ?>"<?= $showArchived ? '' : ' aria-current="page"' ?>><?= e__('monitors.index.view.active') ?></a>
	<a href="<?= e($base_url) ?>/monitors?view=archived" class="monitor-view-tab<?= $showArchived ? ' is-active' : '' ?>"<?= $showArchived ? ' aria-current="page"' : '' ?>><?= e__('monitors.index.view.archived') ?></a>
</nav>

<?php if (!$showArchived): ?>
	<div class="monitor-index-command-bar">
		<a href="<?= e($base_url) ?>/monitors/new" class="button-link"><?= e__('monitors.index.add') ?></a>
		<?php if ($activeMonitorCount > 0): ?>
			<form method="post" action="<?= e($base_url) ?>/monitors/check-in" class="monitor-index-check-in"<?= $locationRequested ? ' ' . check_in_location_attributes($locationReverseGeocodeUrl, $locale) : '' ?>>
				<?= csrf_field() ?>
				<input type="hidden" name="redirect" value="/monitors">
				<?php if ($locationRequested): ?><?php require __DIR__ . '/../partials/check-in-location.php'; ?><?php endif; ?>
				<button type="submit" class="btn-primary btn-check-in"><span class="check-in-button-icon" aria-hidden="true">✓</span><span><?= e__('monitors.check_in.all') ?></span></button>
			</form>
		<?php endif; ?>
	</div>
<?php endif; ?>

<?php if ($monitors === []): ?>
	<p><?= e__($showArchived ? 'monitors.index.no_archived' : 'monitors.index.no_monitors') ?></p>
<?php else: ?>
	<div class="table-scroll">
		<table class="monitor-table monitor-list-table" data-sort-table>
			<thead>
				<tr>
					<th><button type="button" class="table-sort-button" data-sort-column="0"><?= e__('monitors.index.table.name') ?></button></th>
					<th><?= e__('monitors.index.table.description') ?></th>
					<th><button type="button" class="table-sort-button" data-sort-column="2" data-sort-kind="number"><?= e__('monitors.index.table.status') ?></button></th>
					<th><button type="button" class="table-sort-button" data-sort-column="3" data-sort-kind="date"><?= e__('monitors.index.table.last_confirmed') ?></button></th>
					<th><button type="button" class="table-sort-button" data-sort-column="4" data-sort-kind="date"><?= e__('monitors.index.table.next_action') ?></button></th>
					<th><?= e__('monitors.index.table.actions') ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($monitors as $monitor): ?>
					<?php
					$statusClass = monitor_status($monitor);
					$statusKey = 'monitors.status.' . $statusClass;
					// Lower sort values represent more urgent operational states.
					$statusPriority = match ($statusClass)
					{
						'overdue' => 0,
						'safety-pending' => 1,
						'awaiting' => 2,
						'escalated' => 3,
						'checked-in' => 4,
						'paused' => 5,
						'archived' => 6,
						default => 7,
					};
					$uncheckedContactCount = (int)($monitor['unchecked_contact_count'] ?? 0);
					$failedNotificationCount = (int)($monitor['failed_notification_count'] ?? 0);
					$releaseBlocked = (string)($monitor['latest_release_status'] ?? '') === 'blocked';
					$recipientConfigurationIssueCount = (int)($monitor['recipient_configuration_issue_count'] ?? 0);
					$cycleEscalationPolicy = (string)($monitor['latest_escalation_policy'] ?? $monitor['escalation_policy'] ?? 'direct');
					?>
					<tr class="monitor-row monitor-row-<?= e($statusClass) ?>">
						<td class="monitor-name" data-sort-value="<?= e((string)$monitor['name']) ?>">
							<a href="<?= e($base_url) ?>/monitors/edit?id=<?= (int)$monitor['id'] ?>">
								<strong><?= e(abbrev((string)$monitor['name'], 60)) ?></strong>
							</a>
						</td>
						<td class="monitor-description">
							<?= !empty($monitor['description']) ? e(abbrev((string)$monitor['description'], 120)) : '<span aria-hidden="true">—</span>' ?>
						</td>
						<td class="monitor-status-cell" data-sort-value="<?= $statusPriority ?>">
							<span class="status-badge status-<?= e($statusClass) ?>"><?= e__($statusKey) ?></span>
							<?php if ($failedNotificationCount > 0): ?>
								<small class="table-warning table-warning-critical"><?= e__('monitors.notifications.delivery_failed_short') ?></small>
							<?php endif; ?>
							<?php if ($releaseBlocked): ?>
								<small class="table-warning table-warning-critical"><?= e__('monitors.notifications.release_blocked_short') ?></small>
							<?php endif; ?>
							<?php if ($recipientConfigurationIssueCount > 0): ?>
								<small class="table-warning table-warning-critical"><?= e__('monitors.index.configuration_warning', ['count' => $recipientConfigurationIssueCount]) ?></small>
							<?php endif; ?>
							<?php if ($uncheckedContactCount > 0 && empty($monitor['is_paused'])): ?>
								<small class="table-warning"><?= e__(
									$uncheckedContactCount === 1
										? 'monitors.index.unchecked_contacts.one'
										: 'monitors.index.unchecked_contacts.many',
									['count' => $uncheckedContactCount]
								) ?></small>
							<?php endif; ?>
						</td>
						<td class="monitor-datetime" data-sort-value="<?= e((string)($monitor['last_confirmed_at'] ?? '')) ?>"><?= e(format_datetime(isset($monitor['last_confirmed_at']) ? (string)$monitor['last_confirmed_at'] : null)) ?></td>
						<?php
						$operationalStatus = is_array($monitor['operational_status'] ?? null) ? $monitor['operational_status'] : [];
						$nextAction = is_array($operationalStatus['next_action'] ?? null) ? $operationalStatus['next_action'] : ['type' => 'none', 'at' => null];
						?>
						<td class="monitor-datetime monitor-next-action" data-sort-value="<?= e((string)($nextAction['at'] ?? '')) ?>">
							<strong><?= e(monitor_action_time_label($nextAction)) ?></strong>
							<small><?= e(monitor_action_label($nextAction)) ?></small>
						</td>
						<td class="monitor-actions-cell">
							<?php
							$actionStatus = $statusClass;
							$actionRedirect = $showArchived ? '/monitors?view=archived' : '/monitors';
							$actionAllowDelete = (int)($monitor['release_history_count'] ?? 0) === 0;
							require __DIR__ . '/partials/actions.php';
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
$title = e__('monitors.index.title');
require __DIR__ . '/../layouts/main.php';
