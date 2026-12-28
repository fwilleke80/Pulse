<?php

/**
 * @file CompleteConfigurationSourceTest.php
 * @brief Static regressions for the complete-configuration editor and document upload message.
 * @author Frank Willeke
 */

declare(strict_types=1);

namespace Pulse\Tests\Unit;

use PHPUnit\Framework\TestCase;

class CompleteConfigurationSourceTest extends TestCase
{
	public function testUploadSuccessUsesTheOriginalFilename(): void
	{
		$controller = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/DocumentController.php');
		self::assertStringContainsString("['name' => \$originalFilename]", $controller);
		self::assertStringNotContainsString("['name' => \$this->_request->PostString('title'", $controller);
	}

	public function testEditorPairsTabsWithSections(): void
	{
		$view = \Pulse\Tests\Support\EditorFixture::Render('monitors.edit');
		foreach (['overview', 'details', 'schedule', 'documents', 'recipients', 'escalation', 'messages'] as $tab)
		{
			self::assertSame(1, substr_count($view, 'data-tab-target="' . $tab . '"'));
			self::assertSame(1, substr_count($view, 'data-tab-panel="' . $tab . '"'));
		}
	}

	public function testTabsHaveServerRenderedFallbacks(): void
	{
		$view = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/monitors/edit.php');
		$script = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/app.js');

		self::assertStringContainsString('class="monitor-tab-link', $view);
		self::assertStringContainsString("' hidden'", $view);
		self::assertStringContainsString('panel.hidden = !active;', $script);
	}

	public function testRecipientsHaveDedicatedConfigurationPages(): void
	{
		$view = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/monitors/edit.php');
		$recipientView = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/recipients/edit.php');

		self::assertStringContainsString('/monitors/recipients/edit?id=', $view);
		self::assertStringContainsString('data-message-override', $recipientView);
		self::assertStringContainsString('assignedDocumentIds', $recipientView);
		self::assertStringContainsString('deliveryHistory', $recipientView);
	}

	public function testMonitorTitlesLinkToTheEditorWithoutAnEditButton(): void
	{
		$view = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/monitors/index.php');
		$editTranslationKey = 'monitors.index.table.buttons.' . 'edit';

		self::assertStringContainsString('/monitors/edit?id=', $view);
		self::assertStringNotContainsString($editTranslationKey, $view);
	}

	public function testMonitorsPrecedeContactsInTheMainNavigation(): void
	{
		$layout = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/layouts/main.php');
		$monitorsPosition = strpos($layout, "e__('nav.monitors')");
		$contactsPosition = strpos($layout, "e__('nav.contacts')");

		self::assertNotFalse($monitorsPosition);
		self::assertNotFalse($contactsPosition);
		self::assertLessThan($contactsPosition, $monitorsPosition);
	}

	public function testLanguageSwitcherPreservesTheCompleteRequestTarget(): void
	{
		$bootstrap = (string)file_get_contents(dirname(__DIR__, 2) . '/bootstrap.php');
		$layout = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/layouts/main.php');

		self::assertStringContainsString("'currentTarget' => \$request->Target()", $bootstrap);
		self::assertStringContainsString('name="redirect" value="<?= e($currentTarget) ?>"', $layout);
		self::assertStringNotContainsString('name="redirect" value="<?= e($currentPath) ?>"', $layout);
	}

	public function testCancelButtonIsBesideTheMonitorSettingsSubmitButton(): void
	{
		$view = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/monitors/edit.php');
		$backTranslationKey = 'monitors.edit.' . 'back';

		self::assertStringContainsString('class="editor-save-actions"', $view);
		self::assertStringContainsString('class="button-link editor-cancel-button"', $view);
		self::assertStringContainsString("e__('monitors.edit.cancel')", $view);
		self::assertStringNotContainsString($backTranslationKey, $view);
	}

	public function testSavingMonitorSettingsPreservesTheActiveTab(): void
	{
		$view = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/monitors/edit.php');
		$controller = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/MonitorController.php');
		$script = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/app.js');

		self::assertStringContainsString('data-active-tab-input', $view);
		self::assertStringContainsString("PostString('active_tab'", $controller);
		self::assertStringContainsString("'&tab=' . \$returnTab", $controller);
		self::assertStringContainsString('activeTabInput.value = name', $script);
	}

	public function testMissingGeneratedVersionHasAnExplicitNonFatalFallback(): void
	{
		$bootstrap = (string)file_get_contents(dirname(__DIR__, 2) . '/bootstrap.php');
		$layout = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/layouts/main.php');

		self::assertStringContainsString('$appVersion = \'\';', $bootstrap);
		self::assertStringContainsString('if (is_file($versionFile))', $bootstrap);
		self::assertStringContainsString("__('footer.version_unavailable')", $layout);
		self::assertStringContainsString("'unversioned'", $layout);
	}

	public function testDeploymentDocumentationRequiresTheVersionGeneratorBeforeUpload(): void
	{
		$readme = (string)file_get_contents(dirname(__DIR__, 2) . '/README.md');
		$upgrade = (string)file_get_contents(dirname(__DIR__, 2) . '/docs/INSTALLATION.md');

		self::assertStringContainsString('python3 tools/write_version.py', $readme);
		self::assertStringContainsString('before uploading', strtolower($readme));
		self::assertStringContainsString('config/version.php', $readme);
		self::assertStringContainsString('python3 tools/write_version.py', $upgrade);
		self::assertStringContainsString('before uploading', strtolower($upgrade));
		self::assertStringContainsString('config/version.php', $upgrade);
	}
	public function testContactsAndRecipientsUseTheirNamesAsEditLinks(): void
	{
		$root = dirname(__DIR__, 2);
		$contacts = (string)file_get_contents($root . '/app/Views/contacts/index.php');
		$monitor = (string)file_get_contents($root . '/app/Views/monitors/edit.php');

		self::assertStringContainsString('/contacts/edit?id=', $contacts);
		self::assertStringNotContainsString('contacts.index.table.buttons.edit', $contacts);
		self::assertStringContainsString('/monitors/recipients/edit?id=', $monitor);
		self::assertStringNotContainsString('recipients.overview.edit', $monitor);
	}

	public function testDocumentListKeepsEditDownloadAndDeleteActionsTogether(): void
	{
		$view = \Pulse\Tests\Support\EditorFixture::Render('monitors.edit');
		self::assertMatchesRegularExpression('~data-document-id="2".*?<details[^>]+data-row-action-menu.*?/monitors/documents/edit\?monitor_id=8&amp;document_id=2.*?/monitors/documents/download\?monitor_id=8&amp;document_id=2.*?/monitors/documents/delete.*?</details>~s', $view);
		self::assertStringNotContainsString('form="document-update-', $view);
		self::assertStringNotContainsString('/monitors/documents/delete', \Pulse\Tests\Support\EditorFixture::Render('monitors.edit', true));
	}

}
