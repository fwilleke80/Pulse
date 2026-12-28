<?php
/**
 * @file EditorFixture.php
 * @brief Render the actual editors for PHPUnit and the existing JavaScript tests.
 */

declare(strict_types=1);

namespace Pulse\Tests\Support;

use Pulse\Core\CsrfTokenManager;
use Pulse\Core\Session;
use Pulse\Core\Translator;
use Pulse\Core\View;

final class EditorFixture
{
	/** @brief Exercise template errors and document actions without starting a browser session. */
	public static function Render(string $page, bool $archived = false): string
	{
		global $__pulseTranslator, $__pulseCsrfTokenManager;
		$previous = [$__pulseTranslator, $__pulseCsrfTokenManager];
		$root = dirname(__DIR__, 2);
		$view = new View($root . '/app/Views');
		$view->SetGlobals([
			'appName' => 'Pulse', 'appVersion' => require $root . '/config/version.php',
			'base_url' => '', 'locale' => 'en', 'availableLocales' => ['en', 'de'],
			'currentTarget' => '/', 'isAuthenticated' => true, 'currentUser' => ['role' => 'user', 'display_name' => 'Owner'],
			'flash' => null, 'uploadMaximumBytes' => 1048576,
			'documents' => [
				['id' => 1, 'title' => 'Assigned', 'storage_type' => 'text', 'description' => 'PRIVATE_DESCRIPTION'],
				['id' => 2, 'title' => 'Available', 'storage_type' => 'file', 'mime_type' => 'application/pdf', 'original_filename' => 'file.pdf'],
			],
		]);
		$recipient = [
			'id' => 7, 'monitor_id' => 8, 'monitor_name' => 'Weekly', 'name' => 'Sam',
			'contact_id' => 4, 'email' => 'sam@example.test', 'notification_locale' => 'en',
			'monitor_is_archived' => $archived, 'is_assigned' => true,
		];
		$template = ['subject' => 'Hello', 'body_text' => 'Open {url}'];
		$data = [
			'recipient' => $recipient, 'isArchivedMonitor' => $archived, 'assignedDocumentIds' => [1],
			'activeSection' => 'documents', 'deliveryHistory' => [], 'portalActivity' => [],
			'activeDelivery' => null, 'activeDeliveryDocuments' => [], 'messageIssues' => [],
			'defaultMessageIssues' => [], 'defaultPreview' => $template, 'preview' => $template, 'defaultTemplate' => $template,
		];
		if ($page === 'monitors.edit')
		{
			$data = [
				'monitor' => [
					'id' => 8, 'name' => 'Weekly', 'description' => '', 'is_archived' => $archived,
					'is_paused' => false, 'escalation_policy' => 'safety_contact', 'safety_required_confirmations' => 1,
					'check_interval_days' => 7, 'response_window_days' => 2, 'reminder_interval_days' => 1,
					'max_reminders' => 2, 'safety_response_window_days' => 1, 'safety_reminder_interval_days' => 1,
					'safety_max_reminders' => 1, 'safety_confirmation_days' => 2, 'safety_postponement_limit' => 1,
				],
				'contacts' => [['id' => 4, 'name' => 'Sam', 'email' => 'sam@example.test']],
				'assignedContactIds' => [], 'safetyContactIds' => [], 'monitorContacts' => [],
				'recipientConfigurationIssues' => [], 'defaultRecipientTemplateIssueCount' => 0,
				'messageOverrides' => [], 'ownerNotificationLocale' => 'en', 'mailDefaults' => [],
				'mailTemplates' => [
					'recipient_default' => ['de' => ['subject' => '', 'body_text' => 'Go {url}']],
					'owner_due_notice' => ['owner' => ['subject' => '', 'body_text' => 'Hello']],
					'safety_invitation' => ['de' => ['subject' => 'Test', 'body_text' => 'Go']],
				],
				'portalTemplates' => [], 'portalDefaults' => [], 'cronStatus' => 'recent',
				'monitorStatus' => [], 'monitorHistory' => [], 'activeTab' => 'messages',
				'activeMessageSection' => 'recipient', 'debugEnabled' => false, 'mailEnabled' => true,
			];
		}

		$depth = ob_get_level();
		try
		{
			$__pulseTranslator = new Translator($root . '/app/Lang', 'en');
			$__pulseCsrfTokenManager = new CsrfTokenManager(new class extends Session
			{
				/** @brief Provide a test-only token without writing session data. */
				public function Get(string $key, mixed $default = null): mixed
				{
					return str_repeat('a', 64);
				}
			});
			return $view->Render($page, $data);
		}
		finally
		{
			while (ob_get_level() > $depth)
			{
				ob_end_clean();
			}
			[$__pulseTranslator, $__pulseCsrfTokenManager] = $previous;
		}
	}
}
