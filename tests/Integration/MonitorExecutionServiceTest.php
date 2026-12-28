<?php

/**
 * @file MonitorExecutionServiceTest.php
 * @brief MySQL integration tests for atomic check-in lifecycle operations.
 * @author Frank Willeke
 */

declare(strict_types=1);

namespace Pulse\Tests\Integration;

use PDO;
use Pulse\Core\Logger;
use Pulse\Services\MonitorExecutionService;
use Pulse\Services\MonitorStateMachine;
use Pulse\Tests\Support\DatabaseTestCase;

class MonitorExecutionServiceTest extends DatabaseTestCase
{
	private ?MonitorExecutionService $_service = null;

	/** @brief Seed the migrated schema with the data used by this test. */
	protected function setUp(): void
	{
		parent::setUp();
		$database = $this->_database;
		$this->_service = new MonitorExecutionService(
			$database,
			new MonitorStateMachine(),
			new Logger(sys_get_temp_dir() . '/pulse-lifecycle-test.log')
		);
		$this->CreateFixture();
	}

	public function testGlobalCheckInRestartsEveryActiveIntervalFromOneInstant(): void
	{
		self::assertInstanceOf(MonitorExecutionService::class, $this->_service);
		$this->_service->InitializeMonitorForUser(1, 1);
		$this->_service->InitializeMonitorForUser(2, 1);
		$result = $this->_service->CheckInAllActiveForUser(1);

		self::assertSame(['updated' => 2], $result);

		$rows = $this->_connection?->query('
			SELECT id, is_paused, last_confirmed_at, next_check_due_at,
				TIMESTAMPDIFF(DAY, last_confirmed_at, next_check_due_at) AS interval_days
			FROM monitors
			ORDER BY id
		')->fetchAll(PDO::FETCH_ASSOC) ?: [];

		self::assertSame($rows[0]['last_confirmed_at'], $rows[1]['last_confirmed_at']);
		self::assertSame(3, (int)$rows[0]['interval_days']);
		self::assertSame(10, (int)$rows[1]['interval_days']);
		self::assertNull($rows[2]['next_check_due_at']);
		self::assertSame(2, (int)$this->_connection?->query("SELECT COUNT(*) FROM check_cycles WHERE status = 'scheduled'")->fetchColumn());
		self::assertSame(2, (int)$this->_connection?->query("SELECT COUNT(*) FROM check_cycles WHERE status = 'confirmed'")->fetchColumn());
	}

	public function testPauseCancelsAndResumeStartsAFreshInterval(): void
	{
		self::assertInstanceOf(MonitorExecutionService::class, $this->_service);
		$this->_service->InitializeMonitorForUser(1, 1);

		self::assertTrue($this->_service->PauseMonitorForUser(1, 1));
		self::assertSame(1, (int)$this->_connection?->query('SELECT is_paused FROM monitors WHERE id = 1')->fetchColumn());
		$pausedMonitor = $this->_connection?->query('SELECT next_check_due_at FROM monitors WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
		self::assertIsArray($pausedMonitor);
		self::assertNull($pausedMonitor['next_check_due_at']);
		self::assertSame('cancelled', $this->_connection?->query('SELECT status FROM check_cycles WHERE monitor_id = 1 ORDER BY id DESC LIMIT 1')->fetchColumn());

		self::assertTrue($this->_service->ResumeMonitorForUser(1, 1));
		self::assertSame(0, (int)$this->_connection?->query('SELECT is_paused FROM monitors WHERE id = 1')->fetchColumn());
		self::assertSame(3, (int)$this->_connection?->query('SELECT TIMESTAMPDIFF(DAY, last_confirmed_at, next_check_due_at) FROM monitors WHERE id = 1')->fetchColumn());
		self::assertSame('scheduled', $this->_connection?->query('SELECT status FROM check_cycles WHERE monitor_id = 1 ORDER BY id DESC LIMIT 1')->fetchColumn());
	}

	public function testForceDueCreatesAPersistedAwaitingState(): void
	{
		self::assertInstanceOf(MonitorExecutionService::class, $this->_service);
		$this->_service->InitializeMonitorForUser(1, 1);

		self::assertTrue($this->_service->ForceDueForUser(1, 1));
		self::assertSame('awaiting', $this->_connection?->query('SELECT status FROM check_cycles WHERE monitor_id = 1 ORDER BY id DESC LIMIT 1')->fetchColumn());
		self::assertFalse($this->_service->ForceDueForUser(1, 1));
	}

	public function testEscalatedMonitorRequiresExplicitResetOrArchive(): void
	{
		self::assertInstanceOf(MonitorExecutionService::class, $this->_service);
		$this->_service->InitializeMonitorForUser(1, 1);
		self::assertTrue($this->_service->ForceDueForUser(1, 1));
		$cycleId = (int)$this->_connection?->query("SELECT id FROM check_cycles WHERE monitor_id = 1 ORDER BY id DESC LIMIT 1")->fetchColumn();
		$this->_connection?->exec('UPDATE check_cycles SET status = \'overdue\', overdue_at = UTC_TIMESTAMP() WHERE id = ' . $cycleId);
		self::assertTrue($this->_service->MarkCycleEscalated($cycleId));

		$result = $this->_service->CheckInAllActiveForUser(1);
		self::assertSame(1, (int)$result['updated']);
		self::assertSame('escalated', $this->_connection?->query('SELECT status FROM check_cycles WHERE id = ' . $cycleId)->fetchColumn());

		self::assertTrue($this->_service->ArchiveEscalatedMonitorForUser(1, 1));
		self::assertSame(1, (int)$this->_connection?->query('SELECT is_archived FROM monitors WHERE id = 1')->fetchColumn());
		self::assertTrue($this->_service->ResetAndReactivateMonitorForUser(1, 1));
		self::assertSame(0, (int)$this->_connection?->query('SELECT is_archived FROM monitors WHERE id = 1')->fetchColumn());
		self::assertSame('cancelled', $this->_connection?->query('SELECT status FROM check_cycles WHERE id = ' . $cycleId)->fetchColumn());
		self::assertSame('scheduled', $this->_connection?->query('SELECT status FROM check_cycles WHERE monitor_id = 1 ORDER BY id DESC LIMIT 1')->fetchColumn());
	}

	public function testAwaitingCycleAdoptsEditedFutureReminderSettings(): void
	{
		self::assertInstanceOf(MonitorExecutionService::class, $this->_service);
		$this->_connection?->exec("UPDATE monitors SET max_reminders = 10 WHERE id = 1");
		$this->_service->InitializeMonitorForUser(1, 1);
		self::assertTrue($this->_service->ForceDueForUser(1, 1));
		$this->_connection?->exec("
			UPDATE check_cycles
			SET due_notice_sent_at = UTC_TIMESTAMP(), reminders_sent = 1
			WHERE monitor_id = 1 AND status = 'awaiting'
		");
		$before = $this->_connection?->query("
			SELECT due_at, response_deadline_at, max_reminders
			FROM check_cycles
			WHERE monitor_id = 1 AND status = 'awaiting'
		")->fetch(PDO::FETCH_ASSOC);
		self::assertIsArray($before);
		self::assertSame(10, (int)$before['max_reminders']);

		$this->_connection?->exec("
			UPDATE monitors
			SET reminder_interval_days = 2,
				max_reminders = 5,
				escalation_policy = 'safety_contact',
				safety_response_window_days = 4,
				safety_reminder_interval_days = 2,
				safety_max_reminders = 3,
				safety_required_confirmations = 2,
				safety_confirmation_days = 6
			WHERE id = 1
		");
		$this->_service->SynchronizeMonitorForUser(1, 1);

		$after = $this->_connection?->query("
			SELECT status, due_at, response_deadline_at, reminder_interval_days, max_reminders,
				escalation_policy_snapshot, safety_response_window_days,
				safety_reminder_interval_days, safety_max_reminders,
				safety_required_confirmations, safety_confirmation_days
			FROM check_cycles
			WHERE monitor_id = 1 AND status = 'awaiting'
		")->fetch(PDO::FETCH_ASSOC);
		self::assertIsArray($after);
		self::assertSame('awaiting', $after['status']);
		self::assertSame($before['due_at'], $after['due_at']);
		self::assertSame($before['response_deadline_at'], $after['response_deadline_at']);
		self::assertSame(2, (int)$after['reminder_interval_days']);
		self::assertSame(5, (int)$after['max_reminders']);
		self::assertSame('safety_contact', $after['escalation_policy_snapshot']);
		self::assertSame(4, (int)$after['safety_response_window_days']);
		self::assertSame(2, (int)$after['safety_reminder_interval_days']);
		self::assertSame(3, (int)$after['safety_max_reminders']);
		self::assertSame(2, (int)$after['safety_required_confirmations']);
		self::assertSame(6, (int)$after['safety_confirmation_days']);
	}

	public function testOverdueRequiresTheInitialDueNoticeToHaveBeenSent(): void
	{
		self::assertInstanceOf(MonitorExecutionService::class, $this->_service);
		$this->_service->InitializeMonitorForUser(1, 1);
		self::assertTrue($this->_service->ForceDueForUser(1, 1));
		$this->_connection?->exec("
			UPDATE check_cycles
			SET response_deadline_at = TIMESTAMPADD(DAY, -3, UTC_TIMESTAMP()), reminders_sent = max_reminders
			WHERE monitor_id = 1 AND status = 'awaiting'
		");
		$cycleId = (int)$this->_connection?->query("SELECT id FROM check_cycles WHERE monitor_id = 1 AND status = 'awaiting'")->fetchColumn();

		self::assertFalse($this->_service->MarkCycleOverdue($cycleId));
		$this->_connection?->exec('UPDATE check_cycles SET due_notice_sent_at = UTC_TIMESTAMP() WHERE id = ' . $cycleId);
		self::assertTrue($this->_service->MarkCycleOverdue($cycleId));
	}

	/** @brief Seed the records required by this test class. */
	private function CreateFixture(): void
	{
		$this->_connection->exec("INSERT INTO users (id, email, password_hash, display_name) VALUES (1, 'owner@example.test', 'unused', 'Owner')");
		$this->_connection->exec("INSERT INTO monitors
			(id, user_id, name, check_interval_days, response_window_days, reminder_interval_days, max_reminders, is_paused, paused_at, last_confirmed_at, next_check_due_at, created_at, updated_at)
			VALUES
			(1, 1, 'Monitor 1', 3, 2, 1, 2, 0, NULL, UTC_TIMESTAMP(), TIMESTAMPADD(DAY, 3, UTC_TIMESTAMP()), UTC_TIMESTAMP(), UTC_TIMESTAMP()),
			(2, 1, 'Monitor 2', 10, 2, 1, 2, 0, NULL, UTC_TIMESTAMP(), TIMESTAMPADD(DAY, 10, UTC_TIMESTAMP()), UTC_TIMESTAMP(), UTC_TIMESTAMP()),
			(3, 1, 'Monitor 3', 7, 2, 1, 2, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP(), NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())");
	}
}
