<?php
/**
 * @file DatabaseTestCase.php
 * @brief Run integration tests against the same schema as a fresh Pulse installation.
 */

declare(strict_types=1);

namespace Pulse\Tests\Support;

use PDO;
use PHPUnit\Framework\TestCase;
use Pulse\Core\Database;
use Pulse\Core\MigrationRunner;
use RuntimeException;

abstract class DatabaseTestCase extends TestCase
{
	protected Database $_database;
	protected ?PDO $_connection = null;

	/** @brief Refuse nonempty databases, even if the configured name ends in _test. */
	protected function setUp(): void
	{
		parent::setUp();
		$name = getenv('PULSE_TEST_DB_DATABASE');
		if (!is_string($name) || !str_ends_with($name, '_test'))
		{
			self::markTestSkipped('Set PULSE_TEST_DB_DATABASE to an empty dedicated database ending in _test.');
		}

		$this->_database = new Database([
			'host' => getenv('PULSE_TEST_DB_HOST') ?: 'localhost',
			'port' => (int)(getenv('PULSE_TEST_DB_PORT') ?: 3306),
			'database' => $name,
			'username' => getenv('PULSE_TEST_DB_USERNAME') ?: '',
			'password' => getenv('PULSE_TEST_DB_PASSWORD') ?: '',
			'charset' => 'utf8mb4',
		]);
		$pdo = $this->_database->GetConnection();
		if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $name || $pdo->query('SHOW TABLES')->fetchColumn() !== false)
		{
			throw new RuntimeException('Integration tests require an empty, dedicated test database.');
		}

		$this->_connection = $pdo;
		$directory = dirname(__DIR__, 2) . '/database/migrations';
		try
		{
			$this->InstallSchema($directory);
		}
		catch (\Throwable $error)
		{
			$this->CleanSchema();
			throw $error;
		}
	}

	/** @brief Migration-specific tests may prepare earlier data before applying an upgrade. */
	protected function InstallSchema(string $directory): void
	{
		(new MigrationRunner($this->_database, $directory))->Migrate();
	}

	/** @brief DDL commits implicitly, so transaction rollback alone cannot isolate tests. */
	protected function tearDown(): void
	{
		$this->CleanSchema();
		parent::tearDown();
	}

	/** @brief Remove only tables in the dedicated database verified empty at setup. */
	private function CleanSchema(): void
	{
		$pdo = $this->_connection;
		if ($pdo === null)
		{
			return;
		}

		if ($pdo->inTransaction())
		{
			$pdo->rollBack();
		}
		$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
		$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
		try
		{
			foreach ($tables as $table)
			{
				$pdo->exec('DROP TABLE `' . str_replace('`', '``', $table) . '`');
			}
		}
		finally
		{
			$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
			$this->_connection = null;
		}
	}
}
