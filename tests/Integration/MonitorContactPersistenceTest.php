<?php

/**
 * @file MonitorContactPersistenceTest.php
 * @brief Verifies that monitor edits preserve retained assignment IDs and recipient data.
 * @author Frank Willeke
 */

declare(strict_types=1);

namespace Pulse\Tests\Integration;

use PDO;
use Pulse\Repositories\MonitorRepository;
use Pulse\Tests\Support\DatabaseTestCase;

class MonitorContactPersistenceTest extends DatabaseTestCase
{
	private ?MonitorRepository $_repository = null;

	/** @brief Seed the migrated schema with the data used by this test. */
	protected function setUp(): void
	{
		parent::setUp();
		$database = $this->_database;
		$this->_repository = new MonitorRepository($database);
		$this->CreateFixture();
	}

	public function testRetainedAssignmentsKeepTheirIdsAndDependentData(): void
	{
		self::assertInstanceOf(MonitorRepository::class, $this->_repository);
		$this->_repository->ReplaceContactsForMonitor(1, 1, [1, 2]);
		$initial = $this->AssignmentIds();
		$retainedId = $initial[1];

		$this->_connection?->exec("INSERT INTO contact_messages (monitor_contact_id, subject, body_text) VALUES ({$retainedId}, 'Subject', 'Body')");
		$this->_connection?->exec("INSERT INTO documents (id, monitor_id, title, storage_type) VALUES (1, 1, 'Document', 'text')");
		$this->_connection?->exec("INSERT INTO document_monitor_contacts (document_id, monitor_contact_id) VALUES (1, {$retainedId})");

		$this->_repository->ReplaceContactsForMonitor(1, 1, [1, 2]);
		self::assertSame($retainedId, $this->AssignmentIds()[1]);
		self::assertSame(1, (int)$this->_connection?->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn());
		self::assertSame(1, (int)$this->_connection?->query('SELECT COUNT(*) FROM document_monitor_contacts')->fetchColumn());

		$this->_repository->ReplaceContactsForMonitor(1, 1, [2]);
		self::assertSame($retainedId, $this->AssignmentIds()[1]);
		self::assertSame([2], $this->_repository->FindContactIdsByMonitorId(1));
		self::assertSame(0, (int)$this->_connection?->query('SELECT is_assigned FROM monitor_contacts WHERE contact_id = 1')->fetchColumn());
		self::assertSame(1, (int)$this->_connection?->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn());
		self::assertSame(1, (int)$this->_connection?->query('SELECT COUNT(*) FROM document_monitor_contacts')->fetchColumn());
		$this->_repository->ReplaceContactsForMonitor(1, 1, [1, 2]);
		self::assertSame($retainedId, $this->AssignmentIds()[1]);
		self::assertSame([1, 2], $this->_repository->FindContactIdsByMonitorId(1));
		self::assertSame(1, (int)$this->_connection?->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn());
		self::assertSame(1, (int)$this->_connection?->query('SELECT COUNT(*) FROM document_monitor_contacts')->fetchColumn());
	}

	/** @return array<int, int> */
	private function AssignmentIds(): array
	{
		$rows = $this->_connection?->query('SELECT id, contact_id FROM monitor_contacts ORDER BY contact_id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
		$result = [];

		foreach ($rows as $row)
		{
			$result[(int)$row['contact_id']] = (int)$row['id'];
		}

		return $result;
	}

	/** @brief Seed the records required by this test class. */
	private function CreateFixture(): void
	{
		$this->_connection->exec("INSERT INTO users (id, email, password_hash, display_name) VALUES (1, 'owner@example.test', 'unused', 'Owner')");
		$this->_connection->exec("INSERT INTO contacts (id, user_id, name, email) VALUES (1, 1, 'A', 'a@example.test'), (2, 1, 'B', 'b@example.test')");
		$this->_connection->exec("INSERT INTO monitors (id,user_id,name,check_interval_days,response_window_days,reminder_interval_days) VALUES (1,1,'Weekly',7,2,1)");
	}
}
