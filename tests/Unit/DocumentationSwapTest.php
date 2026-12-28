<?php
/** @file DocumentationSwapTest.php
 * @brief Verify whole-tree replacement and recovery, including old and locally added files.
 */
declare(strict_types=1);

namespace Pulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pulse\Services\DocumentationSwap;

final class DocumentationSwapTest extends TestCase
{
	/** @brief An incomplete staging tree cannot remove live docs. Rollback restores the exact old tree. */
	public function testSwapAndRollback(): void
	{
		$root = sys_get_temp_dir() . '/pulse-docs-' . bin2hex(random_bytes(6));
		mkdir($root . '/docs', 0700, true);
		mkdir($root . '/new/help/en', 0700, true);
		try
		{
			file_put_contents($root . '/docs/obsolete.md', 'original');
			file_put_contents($root . '/new/README.md', 'new');
			$swap = new DocumentationSwap($root . '/docs', $root . '/new', $root . '/previous');
			try
			{
				$swap->Apply();
				self::fail('Accepted missing help files');
			}
			catch (\RuntimeException)
			{
				self::assertFileExists($root . '/docs/obsolete.md');
			}
			file_put_contents($root . '/new/help/help.json', '{}');
			file_put_contents($root . '/new/help/en/index.md', '# Pulse');
			$swap->Apply();
			self::assertFileDoesNotExist($root . '/docs/obsolete.md');
			self::assertFileExists($root . '/docs/help/en/index.md');
			self::assertFileExists($root . '/previous/obsolete.md');
			self::assertTrue($swap->Restore());
			self::assertSame('original', file_get_contents($root . '/docs/obsolete.md'));
			self::assertFileDoesNotExist($root . '/docs/help/en/index.md');
		}
		finally
		{
			$tree = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
			foreach (new \RecursiveIteratorIterator($tree, \RecursiveIteratorIterator::CHILD_FIRST) as $entry)
			{
				$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
			}
			rmdir($root);
		}
	}
}
