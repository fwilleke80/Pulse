<?php

/**
 * @file helpers.php
 * @brief Escaping, translation, CSRF, and date helpers for Pulse views.
 * @author Frank Willeke
 */

declare(strict_types=1);

use Pulse\Core\CsrfTokenManager;
use Pulse\Core\LanguageCatalog;
use Pulse\Core\MarkdownRenderer;
use Pulse\Core\NotificationLanguage;
use Pulse\Core\Translator;

$__pulseTranslator = null;
$__pulseCsrfTokenManager = null;
$__pulseLanguageCatalog = null;
$__pulseMarkdownRenderer = null;
$__pulseNotificationLanguage = null;
$__pulseDisplayTimezone = 'Europe/Berlin';

/** @brief Escapes a string for safe HTML output. @param string $value Input string. @return string */
function e(string $value): string
{
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** @brief Registers the global translator. @param Translator $translator Translator instance. */
function setTranslator(Translator $translator): void
{
	global $__pulseTranslator;
	$__pulseTranslator = $translator;
}


/** @brief Registers the Markdown renderer used by views and editor previews. @param MarkdownRenderer $renderer Renderer instance. */
function setMarkdownRenderer(MarkdownRenderer $renderer): void
{
	global $__pulseMarkdownRenderer;
	$__pulseMarkdownRenderer = $renderer;
}

/** @brief Renders trusted renderer output from untrusted Markdown source. @param string $markdown Markdown source. @return string Safe HTML. */
function markdown_html(string $markdown): string
{
	global $__pulseMarkdownRenderer;

	if (!$__pulseMarkdownRenderer instanceof MarkdownRenderer)
	{
		return '<p>' . nl2br(e($markdown)) . '</p>';
	}

	return $__pulseMarkdownRenderer->ToHtml($markdown);
}

/** @brief Renders email-styled trusted renderer output from untrusted Markdown source. @param string $markdown Markdown source. @return string Safe HTML. */
function markdown_email_html(string $markdown): string
{
	global $__pulseMarkdownRenderer;

	if (!$__pulseMarkdownRenderer instanceof MarkdownRenderer)
	{
		return '<p>' . nl2br(e($markdown)) . '</p>';
	}

	return $__pulseMarkdownRenderer->ToEmailHtml($markdown);
}

/**
 * @brief Builds the shared Edit/Preview Markdown field used throughout Pulse.
 * @param string $baseUrl Application base URL.
 * @param string $id Textarea ID.
 * @param string $name Textarea form field name.
 * @param string $value Markdown source.
 * @param int $rows Textarea row count.
 * @param string $mode Preview mode: web or email.
 * @param array<string, string|bool> $attributes Additional textarea attributes.
 * @return string Editor HTML.
 */
function markdown_editor(
	string $baseUrl,
	string $id,
	string $name,
	string $value,
	int $rows = 8,
	string $mode = 'web',
	array $attributes = []
): string
{
	$mode = $mode === 'email' ? 'email' : 'web';
	$attributeText = '';

	foreach ($attributes as $attribute => $attributeValue)
	{
		if ($attributeValue === false)
		{
			continue;
		}

		$attributeText .= ' ' . e($attribute);

		if ($attributeValue !== true)
		{
			$attributeText .= '="' . e((string)$attributeValue) . '"';
		}
	}

	$editorId = $id . '_markdown_editor';
	$editTabId = $editorId . '_edit_tab';
	$previewTabId = $editorId . '_preview_tab';
	$editPanelId = $editorId . '_edit_panel';
	$previewPanelId = $editorId . '_preview_panel';
	$previewClass = $mode === 'email' ? 'markdown-preview-output markdown-preview-email markdown-content' : 'markdown-preview-output markdown-content';

	return '<div class="markdown-editor" data-markdown-editor data-preview-mode="' . e($mode) . '" data-preview-url="' . e(rtrim($baseUrl, '/') . '/markdown/preview') . '" data-preview-loading="' . e__('markdown.editor.loading') . '" data-preview-error="' . e__('markdown.editor.error') . '">'
		. '<div class="markdown-editor-tabs" role="tablist" aria-label="' . e__('markdown.editor.tabs_label') . '">'
		. '<button type="button" id="' . e($editTabId) . '" class="markdown-editor-tab is-active" role="tab" aria-selected="true" aria-controls="' . e($editPanelId) . '" data-markdown-edit-tab>' . e__('markdown.editor.edit') . '</button>'
		. '<button type="button" id="' . e($previewTabId) . '" class="markdown-editor-tab" role="tab" aria-selected="false" aria-controls="' . e($previewPanelId) . '" data-markdown-preview-tab>' . e__('markdown.editor.preview') . '</button>'
		. '</div>'
		. '<div id="' . e($editPanelId) . '" role="tabpanel" aria-labelledby="' . e($editTabId) . '" data-markdown-edit-panel>'
		. '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="' . max(2, $rows) . '"' . $attributeText . '>' . e($value) . '</textarea>'
		. '</div>'
		. '<div id="' . e($previewPanelId) . '" class="markdown-preview-panel" role="tabpanel" aria-labelledby="' . e($previewTabId) . '" data-markdown-preview-panel hidden>'
		. '<div class="' . $previewClass . '" data-markdown-preview-output></div>'
		. '</div>'
		. '</div>'
		. '<p class="form-hint markdown-editor-hint">' . e__('markdown.editor.hint') . '</p>';
}

/**
 * @brief Formats an activity event, including the archived reminder number/total when recorded.
 * @param string $eventType Persisted event type.
 * @param string $translationKey Generic event translation key.
 * @param string $monitorName Monitor display name.
 * @param array<string, mixed> $context Persisted audit context.
 * @return string Localized activity description.
 */
function activity_event_text(string $eventType, string $translationKey, string $monitorName, array $context = []): string
{
	$number = (int)($context['reminder_number'] ?? 0);
	$total = (int)($context['max_reminders'] ?? 0);
	if ($eventType === 'mail.reminder_sent' && $number > 0 && $total >= $number)
	{
		return __('dashboard.activity.reminder_sent_numbered', [
			'name' => $monitorName,
			'number' => $number,
			'total' => $total,
		]);
	}
	return __($translationKey, ['name' => $monitorName]);
}

/** @brief Registers the global CSRF token manager. @param CsrfTokenManager $manager Token manager. */
function setCsrfTokenManager(CsrfTokenManager $manager): void
{
	global $__pulseCsrfTokenManager;
	$__pulseCsrfTokenManager = $manager;
}

/** @brief Sets the timezone used to format UTC database timestamps. @param string $timezone IANA timezone. */
function setDisplayTimezone(string $timezone): void
{
	global $__pulseDisplayTimezone;
	$__pulseDisplayTimezone = $timezone;
}


/** @brief Registers the installed-language catalog used by views. @param LanguageCatalog $catalog Language catalog. */
function setLanguageCatalog(LanguageCatalog $catalog): void
{
	global $__pulseLanguageCatalog;
	$__pulseLanguageCatalog = $catalog;
}

/**
 * @brief Returns the native display name for an installed locale.
 * @param string $locale Locale identifier.
 * @return string Human-readable language name.
 */
function language_name(string $locale): string
{
	global $__pulseLanguageCatalog;

	if ($__pulseLanguageCatalog instanceof LanguageCatalog)
	{
		return $__pulseLanguageCatalog->Name($locale);
	}

	return $locale;
}

/** @brief Returns a form-safe suffix for a locale identifier. @param string $locale Locale identifier. @return string */
function language_field_suffix(string $locale): string
{
	$suffix = preg_replace('/[^a-z0-9_]/i', '_', $locale);
	return is_string($suffix) ? $suffix : $locale;
}

/** @brief Registers the notification-language resolver used by views. @param NotificationLanguage $resolver Notification-language resolver. */
function setNotificationLanguageResolver(NotificationLanguage $resolver): void
{
	global $__pulseNotificationLanguage;
	$__pulseNotificationLanguage = $resolver;
}

/**
 * @brief Returns a translated language name with the deployment default as fallback.
 * @param string|null $locale Stored notification locale.
 * @return string Human-readable language name.
 */
function notification_language_name(?string $locale): string
{
	global $__pulseNotificationLanguage;

	if ($__pulseNotificationLanguage instanceof NotificationLanguage)
	{
		$locale = $__pulseNotificationLanguage->Resolve($locale);
	}
	else
	{
		$locale = is_string($locale) && trim($locale) !== '' ? trim($locale) : 'de';
	}

	return language_name((string)$locale);
}

/**
 * @brief Performs a raw translation.
 * @param string $key Translation key.
 * @param array<string, scalar|null> $params Translation parameters.
 * @return string
 */
function __(string $key, array $params = []): string
{
	global $__pulseTranslator;

	if (!$__pulseTranslator instanceof Translator)
	{
		return $key;
	}

	$text = $__pulseTranslator->Translate($key);

	foreach ($params as $name => $value)
	{
		$text = str_replace('{' . $name . '}', (string)$value, $text);
	}

	return $text;
}

/** @brief Returns an HTML-escaped translation. @param string $key Translation key. @param array<string, scalar|null> $params Translation parameters. @return string */
function e__(string $key, array $params = []): string
{
	return e(__($key, $params));
}

/** @brief Returns a hidden CSRF field for a state-changing form. @return string */
function csrf_field(): string
{
	global $__pulseCsrfTokenManager;

	if (!$__pulseCsrfTokenManager instanceof CsrfTokenManager)
	{
		throw new RuntimeException('CSRF token manager has not been initialized.');
	}

	return '<input type="hidden" name="_csrf_token" value="' . e($__pulseCsrfTokenManager->Token()) . '">' . PHP_EOL;
}

/**
 * @brief Builds escaped progressive-enhancement attributes for an optional location-aware check-in.
 * @param string $reverseGeocodeUrl Configured reverse-geocoding endpoint.
 * @param string $locale Current interface locale.
 * @return string HTML attributes without a leading space.
 */
function check_in_location_attributes(string $reverseGeocodeUrl, string $locale): string
{
	$attributes = [
		'data-check-in-location' => 'true',
		'data-location-geocode-url' => $reverseGeocodeUrl,
		'data-location-language' => $locale,
		'data-location-requesting' => __('location.check_in.requesting'),
		'data-location-recorded' => __('location.check_in.recorded'),
		'data-location-unavailable' => __('location.check_in.unavailable'),
		'data-location-denied' => __('location.check_in.denied'),
	];
	$rendered = [];

	foreach ($attributes as $name => $value)
	{
		$rendered[] = $name . '="' . e($value) . '"';
	}

	return implode(' ', $rendered);
}

/**
 * @brief Builds a direct OpenStreetMap marker URL for one recorded point.
 * @param string $baseUrl Configured OpenStreetMap base URL.
 * @param float $latitude Latitude.
 * @param float $longitude Longitude.
 * @param int $zoom Map zoom level.
 * @return string Absolute map URL.
 */
function openstreetmap_location_url(string $baseUrl, float $latitude, float $longitude, int $zoom = 18): string
{
	$zoom = max(1, min(19, $zoom));
	$latitudeValue = number_format($latitude, 7, '.', '');
	$longitudeValue = number_format($longitude, 7, '.', '');

	return rtrim($baseUrl, '/')
		. '/?mlat=' . rawurlencode($latitudeValue)
		. '&mlon=' . rawurlencode($longitudeValue)
		. '#map=' . $zoom . '/' . rawurlencode($latitudeValue) . '/' . rawurlencode($longitudeValue);
}

/** @brief Abbreviates a string to a maximum length. @param string $text Input text. @param int $maxLength Maximum length. @return string */
function abbrev(string $text, int $maxLength): string
{
	if ($maxLength <= 3 || strlen($text) <= $maxLength)
	{
		return $text;
	}

	return substr($text, 0, $maxLength - 3) . '...';
}

/**
 * @brief Formats a UTC database timestamp in the configured display timezone.
 * @param string|null $value UTC timestamp.
 * @param string $fallback Returned for empty or invalid input.
 * @return string
 */
function format_datetime(?string $value, string $fallback = '—'): string
{
	global $__pulseDisplayTimezone;

	if ($value === null || trim($value) === '')
	{
		return $fallback;
	}

	try
	{
		$date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
		return $date->setTimezone(new DateTimeZone($__pulseDisplayTimezone))->format('Y-m-d H:i');
	}
	catch (Throwable)
	{
		return $fallback;
	}
}

/**
 * @brief Formats the remaining delay before a retrying mail becomes eligible.
 * @param string|null $value UTC available-at timestamp.
 * @return string Localized relative wait such as "in 8 min".
 */
function format_retry_wait(?string $value): string
{
	if ($value === null || trim($value) === '')
	{
		return __('profile.notifications.queue_details.wait.less_than_minute');
	}

	try
	{
		$available = new DateTimeImmutable($value, new DateTimeZone('UTC'));
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$seconds = max(0, $available->getTimestamp() - $now->getTimestamp());

		if ($seconds < 60)
		{
			return __('profile.notifications.queue_details.wait.less_than_minute');
		}

		$minutes = (int)ceil($seconds / 60);

		if ($minutes < 60)
		{
			return __('profile.notifications.queue_details.wait.minutes', ['count' => $minutes]);
		}

		$hours = intdiv($minutes, 60);
		$remainingMinutes = $minutes % 60;

		if ($remainingMinutes === 0)
		{
			return __('profile.notifications.queue_details.wait.hours', ['count' => $hours]);
		}

		return __('profile.notifications.queue_details.wait.hours_minutes', [
			'hours' => $hours,
			'minutes' => $remainingMinutes,
		]);
	}
	catch (Throwable)
	{
		return __('profile.notifications.queue_details.wait.less_than_minute');
	}
}

/**
 * @brief Returns whether a monitor is active and currently due.
 * @param array<string, mixed> $monitor Monitor row.
 * @return bool
 */
function is_monitor_due(array $monitor): bool
{
	return in_array(monitor_status($monitor), ['awaiting', 'safety-pending', 'overdue'], true);
}

/**
 * @brief Returns the user-facing monitor state identifier.
 * @param array<string, mixed> $monitor Monitor row.
 * @return string One of checked-in, awaiting, safety-pending, overdue, escalated, paused, or archived.
 */
function monitor_status(array $monitor): string
{
	if (!empty($monitor['is_archived']))
	{
		return 'archived';
	}

	if (!empty($monitor['emergency_stopped_at']))
	{
		return 'paused';
	}

	if (!empty($monitor['is_paused']))
	{
		return 'paused';
	}

	$cycleStatus = (string)($monitor['latest_cycle_status'] ?? '');

	if ($cycleStatus === 'scheduled')
	{
		return 'checked-in';
	}

	if ($cycleStatus === 'safety_pending')
	{
		return 'safety-pending';
	}

	if (in_array($cycleStatus, ['awaiting', 'overdue', 'escalated'], true))
	{
		return $cycleStatus;
	}

	$nextDue = $monitor['next_check_due_at'] ?? null;

	if (!is_string($nextDue) || $nextDue === '')
	{
		return 'awaiting';
	}

	$dueTimestamp = strtotime($nextDue . ' UTC');

	if ($dueTimestamp === false || $dueTimestamp > time())
	{
		return 'checked-in';
	}

	return 'awaiting';
}

/**
 * @brief Returns the localized label for a monitor's next operational action.
 * @param array<string, mixed> $action Operational action descriptor.
 * @return string User-facing action label.
 */
function monitor_action_label(array $action): string
{
	$type = (string)($action['type'] ?? 'none');

	return match ($type)
	{
		'check_due' => __('monitors.status.action.check_due'),
		'due_notice' => __('monitors.status.action.due_notice'),
		'owner_reminder' => __('monitors.status.action.owner_reminder', [
			'number' => (int)($action['number'] ?? 1),
			'total' => (int)($action['total'] ?? 1),
		]),
		'safety_start' => __('monitors.status.action.safety_start'),
		'safety_invitation' => __('monitors.status.action.safety_invitation'),
		'safety_reminder' => __('monitors.status.action.safety_reminder', [
			'number' => (int)($action['number'] ?? 1),
			'total' => (int)($action['total'] ?? 1),
		]),
		'safety_postpone' => __('monitors.status.action.safety_postpone'),
		'safety_expiry' => __('monitors.status.action.safety_expiry'),
		'recipient_release' => __('monitors.status.action.recipient_release'),
		'owner_release_warning' => __('monitors.status.action.owner_release_warning'),
		'release_grace' => __('monitors.status.action.release_grace'),
		'recipient_delivery' => __('monitors.status.action.recipient_delivery'),
		'release_blocked' => __('monitors.status.action.release_blocked'),
		'escalated' => __('monitors.status.action.escalated'),
		'paused' => __('monitors.status.action.paused'),
		'archived' => __('monitors.status.action.archived'),
		default => __('monitors.status.action.none'),
	};
}

/**
 * @brief Returns a user-facing time label for an operational action.
 * @param array<string, mixed> $action Operational action descriptor.
 * @return string Formatted timestamp or a lifecycle-specific fallback.
 */
function monitor_action_time_label(array $action): string
{
	$timestamp = $action['at'] ?? null;

	if (is_string($timestamp) && $timestamp !== '')
	{
		return format_datetime($timestamp);
	}

	if (isset($action['relative_safety_days']))
	{
		$days = max(0, (int)$action['relative_safety_days']);

		return __(
			$days === 1 ? 'monitors.status.next.relative_safety_day' : 'monitors.status.next.relative_safety_days',
			['days' => $days]
		);
	}

	return match ((string)($action['type'] ?? 'none'))
	{
		'due_notice', 'safety_invitation', 'recipient_release', 'recipient_delivery', 'owner_release_warning' => __('monitors.status.next_cron'),
		'safety_postpone' => __('monitors.status.next.safety_any_time'),
		'paused' => __('monitors.status.no_action.paused'),
		'archived' => __('monitors.status.no_action.archived'),
		'escalated' => __('monitors.status.no_action.escalated'),
		'release_blocked' => __('monitors.status.no_action.blocked'),
		default => '—',
	};
}

/**
 * @brief Returns an optional condition label for a conditional future action.
 * @param array<string, mixed> $action Operational action descriptor.
 * @return string Empty string for unconditional actions.
 */
function monitor_action_condition_label(array $action): string
{
	return match ((string)($action['condition'] ?? ''))
	{
		'safety_confirmed' => __('monitors.status.next.condition.safety_confirmed'),
		'safety_pending' => __('monitors.status.next.condition.safety_pending'),
		'safety_unconfirmed' => __('monitors.status.next.condition.safety_unconfirmed'),
		default => '',
	};
}

/** @brief Formats a byte count using decimal B, KB, MB, GB or TB units. */
function format_file_size(int $bytes): string
{
	$size = (float)max(0, $bytes);
	$units = ['B', 'KB', 'MB', 'GB', 'TB'];
	$unit = 0;
	while ($size >= 1000 && $unit < count($units) - 1)
	{
		$size /= 1000;
		++$unit;
	}
	$number = $unit === 0 ? number_format($size, 0) : rtrim(rtrim(number_format($size, 1, '.', ','), '0'), '.');
	return $number . ' ' . $units[$unit];
}

/** @brief Keep Pulse roles out of the documentation reader. */
function pulse_help_library(string $locale, ?array $user): \Pulse\Services\HelpLibrary
{
	return new \Pulse\Services\HelpLibrary(dirname(__DIR__, 2) . '/docs/help', $locale,
		static fn (string $permission): bool => match ($permission)
		{
			'public' => true,
			'authenticated' => $user !== null,
			'administrator' => ($user['role'] ?? '') === 'administrator',
			'superuser' => ($user['role'] ?? '') === 'administrator'
				&& in_array($user['is_super_user'] ?? null, [true, 1, '1'], true),
			default => false,
		}, json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/config/help.json'), true, 512, JSON_THROW_ON_ERROR));
}

/** @brief Render only the fixed help text selected by the page. */
function pulse_local_help(\Pulse\Services\HelpLibrary $library, string $topic): string
{
	try
	{
		$article = $library->Page($topic, '')['article'];
	}
	catch (\Pulse\Core\NotFoundException)
	{
		return '';
	}
	$body = (new \Pulse\Core\MarkdownRenderer())->WithLinks($article['body'], static fn (string $url) => null);
	return '<details data-local-help><summary class="help-context"><span aria-hidden="true">?</span> '
		. e__('help.title') . '</summary><article class="help-reader help-page" lang="' . e($article['lang'])
		. '"><h2>' . e($article['title']) . '</h2>' . $body . '</article></details>';
}

/** @brief A single contextual link, usable before JavaScript runs and without page parameters. */
function pulse_heading(string $title, string $page, string $locale, ?array $user, string $tab = ''): string
{
	$library = pulse_help_library($locale, $user);
	$topics = $library->Context($page);
	$topic = $topics[$tab] ?? $topics['default'] ?? null;
	$html = '<div class="page-heading"><h1>' . e($title) . '</h1>';
	if ($topic !== null)
	{
		// Public pages embed one fixed article. No token, user input or browser route is needed.
		if ($user === null || $page === 'restricted' || str_starts_with($page, 'portal.') || str_starts_with($page, 'safety.'))
		{
			$help = pulse_local_help($library, $topic);
			if (str_starts_with($page, 'portal.'))
			{
				return '<div class="portal-help">' . $help . '</div><h1>' . e($title) . '</h1>';
			}
			return $html . $help . '</div>';
		}
		$url = '/help?topic=' . rawurlencode($topic) . '&lang=' . rawurlencode($locale);
		$html .= '<a class="help-context" data-help-open href="' . e($url)
			. '" data-help-tabs="' . e(json_encode($topics, JSON_THROW_ON_ERROR))
			. '" target="_blank" rel="noopener noreferrer"><span aria-hidden="true">?</span> ' . e__('help.title') . '</a>';
	}
	return $html . '</div>';
}
