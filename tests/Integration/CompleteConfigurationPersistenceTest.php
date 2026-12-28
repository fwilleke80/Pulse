<?php

/**
 * @file CompleteConfigurationPersistenceTest.php
 * @brief Verifies message and editable text-document persistence.
 * @author Frank Willeke
 */

declare(strict_types=1);

namespace Pulse\Tests\Integration;

use PDO;
use Pulse\Repositories\DocumentRepository;
use Pulse\Repositories\MessageRepository;
use Pulse\Repositories\MonitorRepository;
use Pulse\Tests\Support\DatabaseTestCase;

class CompleteConfigurationPersistenceTest extends DatabaseTestCase
{
	private ?MonitorRepository $_monitorRepository = null;
	private ?MessageRepository $_messageRepository = null;
	private ?DocumentRepository $_documentRepository = null;

	/** @brief Seed the migrated schema with the data used by this test. */
	protected function setUp(): void
	{
		parent::setUp();
		$database = $this->_database;
		$this->_monitorRepository = new MonitorRepository($database);
		$this->_messageRepository = new MessageRepository($database);
		$this->_documentRepository = new DocumentRepository($database);
		$this->CreateFixture();
	}

	public function testDefaultAndRecipientMessagesAreReplacedTogether(): void
	{
		self::assertInstanceOf(MonitorRepository::class, $this->_monitorRepository);
		self::assertInstanceOf(MessageRepository::class, $this->_messageRepository);
		$this->_monitorRepository->ReplaceContactsForMonitor(1, 1, [1, 2]);
		$assignmentIds = $this->AssignmentIds();

		$this->_messageRepository->ReplaceForMonitor(
			1,
			1,
			'Default subject',
			'Default body',
			[
				$assignmentIds[2] => [
					'subject' => 'Personal subject',
					'body_text' => 'Personal body',
				],
			]
		);

		$monitor = $this->_connection?->query('SELECT default_message_subject, default_message_body FROM monitors WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
		self::assertSame('Default subject', $monitor['default_message_subject'] ?? null);
		self::assertSame('Default body', $monitor['default_message_body'] ?? null);
		self::assertSame(
			[
				$assignmentIds[2] => [
					'subject' => 'Personal subject',
					'body_text' => 'Personal body',
				],
			],
			$this->_messageRepository->FindByMonitorIdForUser(1, 1)
		);

		$this->_messageRepository->ReplaceForMonitor(1, 1, null, null, []);
		self::assertSame([], $this->_messageRepository->FindByMonitorIdForUser(1, 1));
	}

	public function testTextDocumentCanBeCreatedEditedAndAssigned(): void
	{
		self::assertInstanceOf(MonitorRepository::class, $this->_monitorRepository);
		self::assertInstanceOf(DocumentRepository::class, $this->_documentRepository);
		$this->_monitorRepository->ReplaceContactsForMonitor(1, 1, [1]);
		$assignmentId = $this->AssignmentIds()[1];
		$documentId = $this->_documentRepository->CreateTextDocumentForMonitor(1, 'Instructions', 'Initial text');
		$this->_documentRepository->ReplaceRecipientsForDocument($documentId, [$assignmentId]);
		$this->_documentRepository->UpdateTextDocument($documentId, 'Updated instructions', 'Updated text');

		$document = $this->_documentRepository->FindByIdForMonitorAndUser($documentId, 1, 1);
		self::assertSame('text', $document['storage_type'] ?? null);
		self::assertSame('Updated instructions', $document['title'] ?? null);
		self::assertSame('Updated text', $document['text_content'] ?? null);
		self::assertSame([$assignmentId], $this->_documentRepository->FindAssignedMonitorContactIds($documentId));
	}

	public function testUploadedFileMetadataCanBeEditedWithoutChangingStorageIdentity(): void
	{
		self::assertInstanceOf(DocumentRepository::class, $this->_documentRepository);
		$documentId = $this->_documentRepository->CreateFileDocumentForMonitor(
			1,
			'Original title',
			null,
			'random-storage.bin',
			'original.pdf',
			'application/pdf',
			1234
		);
		$this->_documentRepository->UpdateFileDocumentMetadata($documentId, 'Readable title', 'Short description');

		$document = $this->_documentRepository->FindByIdForMonitorAndUser($documentId, 1, 1);
		self::assertSame('Readable title', $document['title'] ?? null);
		self::assertSame('Short description', $document['description'] ?? null);
		self::assertSame('random-storage.bin', $document['stored_filename'] ?? null);
		self::assertSame('original.pdf', $document['original_filename'] ?? null);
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
		$this->_connection->exec("INSERT INTO contacts (id, user_id, name, email) VALUES (1, 1, 'First', 'first@example.org'), (2, 1, 'Second', 'second@example.org')");
		$this->_connection->exec("INSERT INTO monitors (id,user_id,name,check_interval_days,response_window_days,reminder_interval_days) VALUES (1,1,'Weekly',7,2,1)");
	}
}
