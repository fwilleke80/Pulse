<?php

/**
 * @file NotificationQueueTest.php
 * @brief MySQL integration tests for durable, leased, retrying mail delivery.
 * @author Frank Willeke
 */

declare(strict_types=1);

namespace Pulse\Tests\Integration;

use PDO;
use Pulse\Core\Logger;
use Pulse\Core\NotificationLanguage;
use Pulse\Mail\MailTransportException;
use Pulse\Mail\MailTransportInterface;
use Pulse\Repositories\MailQueueRepository;
use Pulse\Repositories\MessageRepository;
use Pulse\Services\EscalationService;
use Pulse\Services\MailQueueWorker;
use Pulse\Services\MonitorExecutionService;
use Pulse\Services\MonitorStateMachine;
use Pulse\Services\NotificationComposer;
use Pulse\Services\NotificationScheduler;
use Pulse\Services\QuickCheckInService;
use Pulse\Tests\Support\DatabaseTestCase;

class NotificationQueueTest extends DatabaseTestCase
{
	private ?MailQueueRepository $_queue = null;

	/** @brief Seed the migrated schema with the data used by this test. */
	protected function setUp(): void
	{
		parent::setUp();
		$database = $this->_database;
		$this->_queue = new MailQueueRepository($database);
		$this->CreateFixture();
	}

	/** @brief A late scheduler must send the due notice before any follow-up reminder. */
	public function testSchedulerQueuesOwnerMessagesInOrder(): void
	{
		$logger = new Logger(sys_get_temp_dir() . '/pulse-scheduler-test.log');
		$config = ['name' => 'Pulse', 'base_url' => 'https://pulse.example.test', 'display_timezone' => 'UTC'];
		$composer = new NotificationComposer(new NotificationLanguage(['en'], 'en'), dirname(__DIR__, 2) . '/app/Lang', $config);
		$state = new MonitorStateMachine();
		$scheduler = new NotificationScheduler(
			$this->_database,
			new MonitorExecutionService($this->_database, $state, $logger),
			$this->_queue,
			$composer,
			new MessageRepository($this->_database),
			new QuickCheckInService($this->_database, $config),
			new EscalationService($this->_database, $state, $composer, $logger, 3),
			$logger,
			3
		);
		$worker = new MailQueueWorker($this->_queue, new RecordingMailTransport(), $logger, 120, [0]);
		$types = 'SELECT mail_type FROM mail_queue ORDER BY id';
		$scheduler->Run();
		$scheduler->Run();
		self::assertSame(['owner_due_notice'], $this->_connection->query($types)->fetchAll(PDO::FETCH_COLUMN));
		self::assertSame(1, $worker->Process(10)['sent']);
		$scheduler->Run();
		$scheduler->Run();
		self::assertSame(['owner_due_notice', 'owner_reminder'], $this->_connection->query($types)->fetchAll(PDO::FETCH_COLUMN));
		self::assertSame(1, $worker->Process(10)['sent']);
		self::assertSame(1, (int)$this->_connection->query('SELECT reminders_sent FROM check_cycles WHERE id = 1')->fetchColumn());
	}

	public function testSuccessfulReminderAdvancesCycleOnlyAfterTransportSuccess(): void
	{
		self::assertInstanceOf(MailQueueRepository::class, $this->_queue);
		$jobId = $this->EnqueueReminder('reminder:test:1');
		$transport = new RecordingMailTransport();
		$worker = new MailQueueWorker($this->_queue, $transport, new Logger(sys_get_temp_dir() . '/pulse-mail-test.log'), 120, [0]);
		$result = $worker->Process(10);

		self::assertSame(1, $result['sent']);
		self::assertSame('sent', $this->_connection?->query('SELECT status FROM mail_queue WHERE id = ' . $jobId)->fetchColumn());
		self::assertSame(1, (int)$this->_connection?->query('SELECT reminders_sent FROM check_cycles WHERE id = 1')->fetchColumn());
		self::assertSame(1, (int)$this->_connection?->query("SELECT COUNT(*) FROM audit_log WHERE event_type = 'mail.reminder_sent'")->fetchColumn());
		self::assertCount(1, $transport->Messages);
	}

	public function testSuccessfulDueNoticeRecordsSeparateCycleState(): void
	{
		self::assertInstanceOf(MailQueueRepository::class, $this->_queue);
		$jobId = $this->_queue->Enqueue([
			'user_id' => 1,
			'check_cycle_id' => 1,
			'monitor_id' => 1,
			'contact_id' => null,
			'mail_type' => 'owner_due_notice',
			'idempotency_key' => 'due-notice:test:1',
			'reminder_number' => null,
			'recipient_email' => 'owner@example.com',
			'subject' => 'Check-in due',
			'body_text' => 'Please check in.',
			'max_attempts' => 3,
			'available_at' => gmdate('Y-m-d H:i:s'),
		]);
		$transport = new RecordingMailTransport();
		$worker = new MailQueueWorker($this->_queue, $transport, new Logger(sys_get_temp_dir() . '/pulse-mail-test.log'), 120, [0]);

		self::assertSame(1, $worker->Process(10)['sent']);
		self::assertSame('sent', $this->_connection?->query('SELECT status FROM mail_queue WHERE id = ' . $jobId)->fetchColumn());
		self::assertIsString($this->_connection?->query('SELECT due_notice_sent_at FROM check_cycles WHERE id = 1')->fetchColumn());
		self::assertSame(0, (int)$this->_connection?->query('SELECT reminders_sent FROM check_cycles WHERE id = 1')->fetchColumn());
		self::assertSame(1, (int)$this->_connection?->query("SELECT COUNT(*) FROM audit_log WHERE event_type = 'mail.due_notice_sent'")->fetchColumn());
	}

	public function testTransientFailureIsRetriedAndThenSent(): void
	{
		self::assertInstanceOf(MailQueueRepository::class, $this->_queue);
		$jobId = $this->EnqueueReminder('reminder:test:retry');
		$transport = new RecordingMailTransport(1);
		$worker = new MailQueueWorker($this->_queue, $transport, new Logger(sys_get_temp_dir() . '/pulse-mail-test.log'), 120, [0]);

		self::assertSame(1, $worker->Process(10)['retrying']);
		self::assertSame(0, (int)$this->_connection?->query('SELECT reminders_sent FROM check_cycles WHERE id = 1')->fetchColumn());
		self::assertSame(1, $worker->Process(10)['sent']);
		self::assertSame('sent', $this->_connection?->query('SELECT status FROM mail_queue WHERE id = ' . $jobId)->fetchColumn());
		self::assertSame(2, (int)$this->_connection?->query('SELECT attempt_count FROM mail_queue WHERE id = ' . $jobId)->fetchColumn());
	}

	public function testIdempotencyAndSkipLockedPreventDuplicateClaims(): void
	{
		self::assertInstanceOf(MailQueueRepository::class, $this->_queue);
		$firstId = $this->EnqueueReminder('reminder:test:unique');
		$secondId = $this->EnqueueReminder('reminder:test:unique');
		self::assertSame($firstId, $secondId);
		self::assertCount(1, $this->_queue->ClaimBatch('worker-a', 10, 120));
		self::assertCount(0, $this->_queue->ClaimBatch('worker-b', 10, 120));
	}

	/** @brief Emergency owner warnings are claimed ahead of earlier recipient jobs. */
	public function testOwnerReleaseWarningHasPriorityAndIsClaimedOnlyOnce(): void
	{
		self::assertInstanceOf(MailQueueRepository::class, $this->_queue);
		$recipientId = $this->_queue->Enqueue([
			'user_id' => 1,
			'check_cycle_id' => 1,
			'monitor_id' => 1,
			'mail_type' => 'recipient_notification',
			'idempotency_key' => 'recipient:test:priority',
			'recipient_email' => 'recipient@example.test',
			'subject' => 'Recipient',
			'body_text' => 'Release link',
			'max_attempts' => 3,
			'available_at' => gmdate('Y-m-d H:i:s', time() - 60),
		]);
		$ownerId = $this->_queue->Enqueue([
			'user_id' => 1,
			'check_cycle_id' => 1,
			'monitor_id' => 1,
			'mail_type' => 'owner_release_warning',
			'idempotency_key' => 'owner-warning:test:priority',
			'recipient_email' => 'owner@example.test',
			'subject' => 'Final warning',
			'body_text' => 'Emergency stop link',
			'max_attempts' => 3,
			'available_at' => gmdate('Y-m-d H:i:s'),
		]);

		self::assertLessThan($ownerId, $recipientId);
		$first = $this->_queue->ClaimBatch('worker-a', 1, 120);
		self::assertCount(1, $first);
		self::assertSame($ownerId, (int)$first[0]['id']);
		self::assertSame('owner_release_warning', $first[0]['mail_type']);
		self::assertNull($this->_queue->ClaimById($ownerId, 'worker-b', 120));
		$second = $this->_queue->ClaimBatch('worker-b', 1, 120);
		self::assertCount(1, $second);
		self::assertSame($recipientId, (int)$second[0]['id']);
	}

	/** @brief A reminder discarded by a reduced limit cannot be delivered after it is claimed. */
	public function testLoweredReminderLimitInvalidatesAlreadyQueuedReminder(): void
	{
		self::assertInstanceOf(MailQueueRepository::class, $this->_queue);
		$jobId = $this->EnqueueReminder('reminder:test:reduced-limit');
		$jobs = $this->_queue->ClaimBatch('worker-a', 1, 120);
		self::assertCount(1, $jobs);
		self::assertSame($jobId, (int)$jobs[0]['id']);
		self::assertTrue($this->_queue->IsStillDeliverable($jobs[0]));
		$this->_connection?->exec('UPDATE check_cycles SET max_reminders = 0 WHERE id = 1');
		self::assertFalse($this->_queue->IsStillDeliverable($jobs[0]));
		self::assertTrue($this->_queue->CancelClaim($jobId, 'worker-a'));
		self::assertSame('cancelled', $this->_connection?->query('SELECT status FROM mail_queue WHERE id = ' . $jobId)->fetchColumn());
	}

	private function EnqueueReminder(string $key): int
	{
		self::assertInstanceOf(MailQueueRepository::class, $this->_queue);
		return $this->_queue->Enqueue([
			'user_id' => 1,
			'check_cycle_id' => 1,
			'monitor_id' => 1,
			'contact_id' => null,
			'mail_type' => 'owner_reminder',
			'idempotency_key' => $key,
			'reminder_number' => 1,
			'recipient_email' => 'owner@example.com',
			'subject' => 'Reminder',
			'body_text' => 'Please check in.',
			'max_attempts' => 3,
			'available_at' => gmdate('Y-m-d H:i:s'),
		]);
	}

	/** @brief Seed the records required by this test class. */
	private function CreateFixture(): void
	{
		$this->_connection->exec("INSERT INTO users (id,email,display_name,password_hash) VALUES (1, 'owner@example.com', 'Owner', 'unused')");
		$this->_connection->exec("INSERT INTO monitors (id, user_id, name, check_interval_days, response_window_days, reminder_interval_days, max_reminders) VALUES (1, 1, 'Weekly check', 7, 2, 1, 3)");
		$this->_connection->exec("INSERT INTO check_cycles (id, monitor_id, status, started_at, due_at, response_deadline_at, max_reminders, reminders_sent, due_notice_sent_at, last_reminder_sent_at, updated_at) VALUES (1, 1, 'awaiting', UTC_TIMESTAMP() - INTERVAL 3 DAY, UTC_TIMESTAMP() - INTERVAL 2 DAY, UTC_TIMESTAMP() - INTERVAL 1 DAY, 3, 0, NULL, NULL, UTC_TIMESTAMP())");
	}
}

/** @brief Deterministic fake mail transport for queue integration tests. */
final class RecordingMailTransport implements MailTransportInterface
{
	/** @var array<int, array{recipient: string, subject: string, body: string}> */
	public array $Messages = [];
	private int $_failuresRemaining;

	/** @brief Constructs a transport that fails a selected number of first attempts. */
	public function __construct(int $failuresRemaining = 0)
	{
		$this->_failuresRemaining = $failuresRemaining;
	}

	/** @inheritDoc */
	public function Send(string $recipientEmail, string $subject, string $bodyText): void
	{
		if ($this->_failuresRemaining > 0)
		{
			$this->_failuresRemaining--;
			throw new MailTransportException('Synthetic transient failure.');
		}

		$this->Messages[] = ['recipient' => $recipientEmail, 'subject' => $subject, 'body' => $bodyText];
	}
}
