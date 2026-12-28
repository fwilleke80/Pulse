<?php

declare(strict_types=1);

namespace Pulse\Tests\Integration;

use PDO;
use Pulse\Repositories\AccountRepository;
use Pulse\Services\AccountService;
use Pulse\Tests\Support\DatabaseTestCase;
use RuntimeException;

final class AccountServiceIntegrationTest extends DatabaseTestCase
{
	private AccountService $_service;
	private int $_ownerId;

	/** @brief Seed the migrated schema with the data used by this test. */
	protected function setUp(): void
	{
		parent::setUp();
		$database = $this->_database;
		$this->_connection->exec('UPDATE account_settings SET registration_enabled = 1, registration_requires_approval = 1 WHERE id = 1');
		$this->_connection->exec("INSERT INTO users (email, password_hash, display_name, role, is_super_user, email_verified_at, approved_at) VALUES ('owner@example.com', 'unused', 'Owner', 'administrator', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())");
		$this->_ownerId = (int)$this->_connection->lastInsertId();
		$this->_service = new AccountService(new AccountRepository($database), ['base_url' => 'https://pulse.example', 'registration_enabled' => true, 'registration_requires_approval' => true]);
	}

	private function Register(): array
	{
		return $this->_service->Register(['email' => 'new@example.com', 'display_name' => 'New member', 'password' => 'A strong test password']);
	}

	private function LatestToken(): string
	{
		$body = (string)$this->_connection->query('SELECT body_text FROM mail_queue ORDER BY id DESC LIMIT 1')->fetchColumn();
		self::assertSame(1, preg_match('/token=([a-f0-9]{64})/', $body, $matches));
		return $matches[1];
	}

	public function testConfirmationDoesNotApproveAndCannotReplay(): void
	{
		$user = $this->Register();
		self::assertNull($user['email_verified_at']);
		self::assertNull($user['approved_at']);
		$token = $this->LatestToken();
		self::assertSame(hash('sha256', $token), $this->_connection->query('SELECT token_hash FROM account_tokens')->fetchColumn());
		$user = $this->_service->Confirm($token);
		self::assertNotNull($user['email_verified_at']);
		self::assertNull($user['approved_at']);
		$user = $this->_service->AdminUpdate($this->_ownerId, (int)$user['id'], ['approved' => true]);
		self::assertNotNull($user['approved_at']);
		self::assertSame(2, (int)$user['auth_version']);
		$this->expectException(RuntimeException::class);
		$this->_service->Confirm($token);
	}

	public function testCreateDoesNotSendUntilExplicitInviteAndAcceptSetsPassword(): void
	{
		$user = $this->_service->AdminCreate($this->_ownerId, ['email' => 'invited@example.com', 'display_name' => 'Invited']);
		self::assertSame(0, (int)$this->_connection->query('SELECT COUNT(*) FROM mail_queue')->fetchColumn());
		$this->_service->Invite($this->_ownerId, (int)$user['id']);
		$token = $this->LatestToken();
		$user = $this->_service->SetPassword($token, 'A new strong password');
		self::assertSame(0, (int)$user['password_change_required']);
		self::assertNotNull($user['email_verified_at']);
		self::assertNotNull($user['approved_at']);
		$hash = $this->_connection->query('SELECT password_hash FROM users WHERE id = ' . (int)$user['id'])->fetchColumn();
		self::assertTrue(password_verify('A new strong password', $hash));
		$this->expectException(RuntimeException::class);
		$this->_service->SetPassword($token, 'Another strong password');
	}

	public function testExpiredTokenCannotVerify(): void
	{
		$this->Register();
		$token = $this->LatestToken();
		$this->_connection->exec('UPDATE account_tokens SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND');
		$this->expectException(RuntimeException::class);
		$this->_service->Confirm($token);
	}

	public function testQueueFailureRollsBackUserTokenAndAudit(): void
	{
		$this->_connection->exec("CREATE TRIGGER account_test_queue_failure BEFORE INSERT ON mail_queue FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Injected queue failure'");
		try
		{
			$this->Register();
			self::fail('Expected queue insertion to fail.');
		}
		catch (\PDOException $exception)
		{
			self::assertStringContainsString('Injected queue failure', $exception->getMessage());
		}
		self::assertSame(1, (int)$this->_connection->query('SELECT COUNT(*) FROM users')->fetchColumn());
		self::assertSame(0, (int)$this->_connection->query('SELECT COUNT(*) FROM account_tokens')->fetchColumn());
		self::assertSame(0, (int)$this->_connection->query('SELECT COUNT(*) FROM audit_log')->fetchColumn());
		self::assertFalse($this->_connection->inTransaction());
	}

	public function testPasswordResetRevokesPasskeysAndOldLinksAndSessions(): void
	{
		$user = $this->Register();
		$id = (int)$user['id'];
		$oldToken = $this->LatestToken();
		$this->_connection->exec("INSERT INTO user_security_methods (user_id, method, label) VALUES ($id, 'passkey', 'Test passkey')");
		$this->_service->RequestPasswordReset($this->_ownerId, $id);
		$row = $this->_connection->query('SELECT * FROM users WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);
		self::assertSame(2, (int)$row['auth_version']);
		self::assertSame(1, (int)$row['password_change_required']);
		self::assertFalse(password_verify('A strong test password', $row['password_hash']));
		self::assertSame(0, (int)$this->_connection->query('SELECT COUNT(*) FROM user_security_methods')->fetchColumn());
		self::assertSame(1, (int)$this->_connection->query('SELECT COUNT(*) FROM account_tokens WHERE revoked_at IS NOT NULL')->fetchColumn());
		$this->expectException(RuntimeException::class);
		$this->_service->Confirm($oldToken);
	}

}
