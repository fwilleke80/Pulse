<?php
/**
 * @file HelpLibraryTest.php
 * @brief Check help audiences, localization and rendered search.
 */
declare(strict_types=1);

namespace Pulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pulse\Controllers\HelpController;
use Pulse\Core\MarkdownRenderer;
use Pulse\Core\NotFoundException;
use Pulse\Core\Request;
use Pulse\Core\Translator;
use Pulse\Core\View;
use Pulse\Services\HelpLibrary;

final class HelpLibraryTest extends TestCase
{

	/** @brief Every shipped translation must be complete without fallback. */
	public function testTranslations(): void
	{
		foreach (['en', 'de', 'fr', 'it'] as $locale)
		{
			$library = pulse_help_library($locale, ['role' => 'administrator', 'is_super_user' => 1]);
			$links = $library->Page('', '')['links'];
			$folder = dirname(__DIR__, 2) . '/docs/help/' . $locale;
			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
			$count = 0;
			foreach ($files as $file)
			{
				if ($file->getExtension() === 'md')
				{
					++$count;
				}
			}
			$manifest = json_decode(file_get_contents(dirname($folder) . '/help.json'), true, 512, JSON_THROW_ON_ERROR);
			self::assertCount($count - 1, $links + array_flip($manifest['contextOnly']));
			foreach ($manifest['contextOnly'] as $id)
			{
				$visitor = $library->Page($id, '')['article'];
				self::assertSame($locale, $visitor['lang']);
				self::assertNotEmpty($visitor['body']);
			}
			foreach ($links as $id => $title)
			{
				$article = $library->Page($id, '')['article'];
				self::assertSame($locale, $article['lang']);
				self::assertNotEmpty($title);
				self::assertNotEmpty(trim($article['body']));
			}
		}
	}

	/** @brief Check cross-links and direct requests at each privilege boundary. */
	public function testVisibility(): void
	{
		$admin = pulse_help_library('en', ['role' => 'administrator', 'is_super_user' => 1]);
		self::assertArrayHasKey('administration/configuration/mail/smtp', $admin->Page('trouble', 'SMTP')['results']);
		foreach ([null, ['role' => 'user']] as $user)
		{
			$library = pulse_help_library('en', $user);
			$page = $library->Page($user ? 'trouble' : 'welcome', 'SMTP');
			self::assertEmpty($page['results']);
			self::assertArrayNotHasKey('administration', $page['links']);
			self::assertSame([], $library->Context('administration.index'));
			self::assertSame($user !== null, isset($page['links']['profile']));
			self::assertArrayHasKey('getting-started/signin', $page['links']);
			foreach (array_keys($page['links']) as $id)
			{
				$data = $library->Page($id, '');
				self::assertEmpty(array_diff_key($data['related'], $page['links']));
				self::assertEmpty(array_diff($data['neighbors'], array_keys($page['links'])));
			}
			$blocked = array_diff_key($admin->Page('', '')['links'], $page['links']);
			foreach ([...array_keys($blocked), '../en/backup', 'unknown'] as $id)
			{
				try
				{
					$library->Page($id, '');
					self::fail('Unexpected access to ' . $id);
				}
				catch (NotFoundException)
				{
					self::addToAssertionCount(1);
				}
			}
		}
	}

	/** @brief The maintenance subtree follows the same restriction as its routes. */
	public function testMaintenance(): void
	{
		$library = pulse_help_library('en', ['role' => 'administrator']);
		$page = $library->Page('administration', 'RESTORE');
		self::assertContains('administration/accounts', $page['children']['administration']);
		self::assertArrayNotHasKey('administration/maintenance', $page['links']);
		self::assertArrayNotHasKey('administration/maintenance/backup', $page['results']);
		self::assertArrayNotHasKey('logs', $library->Context('administration.index'));
		$this->expectException(NotFoundException::class);
		$library->Page('diagnostics', '');
	}

	/** @brief Search is accent-insensitive and missing translations use English. */
	public function testSearchAndFallback(): void
	{
		$library = pulse_help_library('fr', ['role' => 'user']);
		self::assertArrayHasKey('monitors/editor/safety/postponement', $library->Page('', 'SECURITE confirmations')['results']);
		self::assertEmpty($library->Page('', '...')['results']);
		$dir = sys_get_temp_dir() . '/pulse-help-' . bin2hex(random_bytes(6));
		mkdir($dir . '/en', 0700, true);
		try
		{
			file_put_contents($dir . '/en/welcome.md', "# Welcome\nHello");
			$manifest = [
				'defaultLanguage' => 'en', 'languages' => ['de', 'en'],
				'permissions' => ['/' => 'reader', 'restricted' => 'unknown', 'denied' => 'unknown', 'denied/hidden' => 'reader'],
			];
			mkdir($dir . '/en/denied');
			foreach (['denied/index', 'denied/hidden', 'restricted'] as $name)
			{
				file_put_contents($dir . '/en/' . $name . '.md', "# Private\nSecret");
			}
			file_put_contents($dir . '/help.json', json_encode($manifest, JSON_THROW_ON_ERROR));
			$library = new HelpLibrary($dir, 'de', static fn (string $permission): bool => $permission === 'reader');
			self::assertSame(['welcome' => 'Welcome'], $library->Page('', '')['links']);
			self::assertSame('en', $library->Page('welcome', '')['article']['lang']);
		}
		finally
		{
			foreach (['denied/index', 'denied/hidden', 'restricted'] as $name)
			{
				unlink($dir . '/en/' . $name . '.md');
			}
			rmdir($dir . '/en/denied');
			unlink($dir . '/help.json');
			unlink($dir . '/en/welcome.md');
			rmdir($dir . '/en');
			rmdir($dir);
		}
	}

	/** @brief Parent links, reader order, tab contexts and search come from the manifest. */
	public function testHierarchy(): void
	{
		$library = pulse_help_library('en', ['role' => 'administrator', 'is_super_user' => 1]);
		$page = $library->Page('recovery', '');
		self::assertSame(['profile', 'profile/security'], $page['crumbs']);
		self::assertSame('profile/security/totp', $page['neighbors']['previous']);
		self::assertSame('profile', $library->Context('profile.index')['profile']);
		self::assertSame('profile/security', $library->Context('profile.index')['security']);
		self::assertSame('dashboard', array_key_first($library->Page('', 'Startseite')['results']));
		$manifest = json_decode(file_get_contents(dirname(__DIR__, 2) . '/config/help.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach ($manifest['contexts'] as $name => $map)
		{
			self::assertSame($map, $library->Context($name));
			foreach ($map as $target)
			{
				self::assertSame($target, $library->Page($target, '')['article']['id']);
			}
		}
		foreach (array_keys($page['links']) as $id)
		{
			$data = $library->Page($id, '');
			self::assertContains($id, $page['children'][end($data['crumbs']) ?: '']);
		}
	}

	/** @brief Resolve only paths present in the current audience's tree. */
	public function testRelativeLinks(): void
	{
		$library = pulse_help_library('de', ['role' => 'user']);
		$article = $library->Page('passkeys', '')['article'];
		self::assertSame('profile/security/passkeys', $article['id']);
		self::assertSame('profile/security', $library->Resolve($article['id'], 'index.md'));
		self::assertSame('profile/email', $library->Resolve($article['id'], '../email.md'));
		self::assertNull($library->Resolve($article['id'], '../../administration/index.md'));
		self::assertNull($library->Resolve($article['id'], '../../../en/index.md'));
		self::assertNull($library->Resolve($article['id'], 'missing.md'));
		self::assertSame('profile/security/recovery', $library->Resolve('profile', 'security/recovery.md'));
		self::assertSame('profile/email', $library->Resolve('profile', 'email.md'));
	}

	/** @brief Visitors can reach their own instructions, including from an existing owner session. */
	public function testContextOnlyGuidance(): void
	{
		foreach ([null, ['role' => 'user'], ['role' => 'administrator', 'is_super_user' => 1]] as $user)
		{
			$library = pulse_help_library('en', $user);
			foreach (['safety.confirm' => 'respond', 'portal.access' => 'portal'] as $view => $leaf)
			{
				$id = 'getting-started/' . $leaf;
				self::assertSame($id, $library->Context($view)['default']);
				$help = $library->Page($id, '');
				self::assertTrue($help['contextOnly']);
				self::assertSame($id, $library->Page($leaf, '')['article']['id']);
				foreach (['related', 'neighbors', 'crumbs', 'links', 'children'] as $field)
				{
					self::assertEmpty($help[$field]);
				}
				$search = $library->Page('', $help['article']['title']);
				self::assertArrayNotHasKey($id, $search['links']);
				self::assertArrayNotHasKey($id, $search['results']);
				self::assertNull($library->Resolve('getting-started', $leaf . '.md'));
			}
			$page = $library->Page('getting-started', '');
			self::assertSame('getting-started/welcome', $page['neighbors']['next']);
			self::assertSame('getting-started/recipients', $library->Page('getting-started/safety-contacts', '')['neighbors']['next']);
		}
	}

	/** @brief Public pages contain a single fixed article and no help browser links. */
	public function testLocalHelp(): void
	{
		global $__pulseTranslator;
		$previous = $__pulseTranslator;
		try
		{
			foreach (['en', 'de', 'fr', 'it'] as $lang)
			{
				setTranslator(new Translator(dirname(__DIR__, 2) . '/app/Lang', $lang));
				$library = pulse_help_library($lang, null);
				foreach (['auth.login' => 'signin', 'portal.index' => 'portal', 'safety.confirm' => 'respond'] as $view => $leaf)
				{
					$html = pulse_heading('Test', $view, $lang, null);
					$title = $library->Page('getting-started/' . $leaf, '')['article']['title'];
					self::assertStringContainsString('<h2>' . e($title) . '</h2>', $html);
					self::assertSame(1, substr_count($html, '<article '));
					self::assertStringNotContainsString('<a ', $html);
					self::assertStringNotContainsString('/help', $html);
					if ($leaf === 'portal')
					{
						self::assertStringContainsString('</details></div><h1>Test</h1>', $html);
					}
				}
			}
		}
		finally
		{
			$__pulseTranslator = $previous;
		}
	}

	/** @brief Render a panel through the application controller and view. */
	public function testPanel(): void
	{
		global $__pulseTranslator;
		$previous = $__pulseTranslator;
		$root = dirname(__DIR__, 2);
		try
		{
			setTranslator(new Translator($root . '/app/Lang', 'en'));
			$view = new View($root . '/app/Views');
			$view->SetGlobals(['locale' => 'en', 'base_url' => '']);
			$request = new Request(['panel' => '1', 'q' => '<script>'], [], [], []);
			$html = (new HelpController($view, $request, new MarkdownRenderer(), pulse_help_library('en', null)))->Show();
			self::assertStringContainsString('data-help-reader', $html);
			self::assertStringContainsString('&lt;script&gt;', $html);
			self::assertStringNotContainsString('<script', $html);
			$request = new Request(['panel' => '1', 'topic' => 'passkeys'], [], [], []);
			$html = (new HelpController($view, $request, new MarkdownRenderer(), pulse_help_library('en', ['role' => 'user'])))->Show();
			self::assertStringContainsString('href="/help?lang=en&amp;topic=getting-started%2Fquick"', $html);
			self::assertStringNotContainsString('../../getting-started', $html);
		}
		finally
		{
			$__pulseTranslator = $previous;
		}
	}
}
