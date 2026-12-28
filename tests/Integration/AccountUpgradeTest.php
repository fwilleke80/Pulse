<?php
/**
 * @file AccountUpgradeTest.php
 * @brief Verify the original owner's protection across a real pre-account upgrade.
 */

declare(strict_types=1);

namespace Pulse\Tests\Integration;

use PDO;
use Pulse\Core\MigrationRunner;
use Pulse\Repositories\AccountRepository;
use Pulse\Services\AccountService;
use Pulse\Tests\Support\DatabaseTestCase;
use RuntimeException;

final class AccountUpgradeTest extends DatabaseTestCase
{
	/** @brief Seed pre-upgrade accounts before the account migration runs. */
	protected function InstallSchema(string $directory): void
	{
		$files = glob($directory . '/*.sql');
		self::assertIsArray($files);
		foreach ($files as $file)
		{
			if (basename($file) === '011_multiuser_accounts.sql')
			{
				$this->_connection->exec("INSERT INTO users (email, password_hash, display_name, role, created_at) VALUES
					('second@example.com', 'unused', 'Second', 'administrator', '2026-03-02'),
					('owner@example.com', 'unused', 'Owner', 'user', '2026-03-01')");
			}

			foreach (MigrationRunner::SplitStatements((string)file_get_contents($file)) as $statement)
			{
				$this->_connection->exec($statement);
			}
		}
	}

	/** @brief Oldest account wins even when it has the higher ID. */
	public function testMigrationProtectsEarliestOwnerAndBackfillsExistingAccounts(): void
	{
		$rows = $this->_connection->query('SELECT * FROM users ORDER BY created_at, id')->fetchAll(PDO::FETCH_ASSOC);
		self::assertCount(2, $rows);
		self::assertSame('owner@example.com', $rows[0]['email']);
		self::assertSame('administrator', $rows[0]['role']);
		self::assertSame(1, (int)$rows[0]['is_super_user']);
		self::assertSame(0, (int)$rows[1]['is_super_user']);
		foreach ($rows as $user)
		{
			self::assertNotNull($user['email_verified_at']);
			self::assertNotNull($user['approved_at']);
		}

		$service = new AccountService(new AccountRepository($this->_database), ['base_url' => 'https://pulse.example']);
		$this->expectException(RuntimeException::class);
		$service->AdminDelete((int)$rows[1]['id'], (int)$rows[0]['id']);
	}
}
