<?php
/**
 * @file InterfaceCopyTest.php
 * @brief Regression checks for localized check-in actions and message parameters.
 */

declare(strict_types=1);

namespace Pulse\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class InterfaceCopyTest extends TestCase
{
	/** @brief Catch missing translations and changes to runtime substitution names. */
	public function testCatalogParity(): void
	{
		$directory = dirname(__DIR__, 2) . '/app/Lang/';
		$english = require $directory . 'en.php';
		ksort($english);

		foreach (['de', 'fr', 'it'] as $locale)
		{
			$catalog = require $directory . $locale . '.php';
			ksort($catalog);
			self::assertSame(array_keys($english), array_keys($catalog), $locale);

			foreach ($english as $key => $text)
			{
				self::assertSame($this->parameters($text), $this->parameters($catalog[$key]), $locale . ': ' . $key);
			}
		}
	}

	/** @brief Check the distinct scopes of the two buttons and the action named in owner mail. */
	public function testCheckInLabels(): void
	{
		$root = dirname(__DIR__, 2) . '/app/';
		foreach (['home/dashboard', 'monitors/index', 'monitors/edit'] as $page)
		{
			$view = (string)file_get_contents($root . 'Views/' . $page . '.php');
			$key = $page === 'monitors/edit' ? 'monitors.check_in.submit' : 'monitors.check_in.all';
			self::assertStringContainsString("e__('" . $key . "')", $view);
			self::assertStringNotContainsString('monitors.status.next.cron_note', $view);
		}

		foreach (['en', 'de', 'fr', 'it'] as $locale)
		{
			$catalog = require $root . 'Lang/' . $locale . '.php';
			$all = $catalog['monitors.check_in.all'];
			self::assertNotSame($all, $catalog['monitors.check_in.submit']);

			foreach (['owner_due_notice.body', 'owner_due_notice.body_no_reminders', 'owner_reminder.body'] as $template)
			{
				self::assertStringContainsString($all, $catalog['mail.' . $template]);
			}
		}
	}

	/** @brief Return distinct parameter names regardless of word order.
	 * @return list<string>
	 */
	private function parameters(string $text): array
	{
		preg_match_all('/\{\w+\}/', $text, $matches);
		$names = array_unique($matches[0]);
		sort($names);
		return $names;
	}
}
