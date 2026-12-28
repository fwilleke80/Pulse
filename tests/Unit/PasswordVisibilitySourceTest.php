<?php

/**
 * @file PasswordVisibilitySourceTest.php
 * @brief Guards visibility controls on mandatory and voluntary password changes.
 */

declare(strict_types=1);

namespace Pulse\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** @brief Ensures a password-change checkbox controls the entire form, not a single field. */
final class PasswordVisibilitySourceTest extends TestCase
{
	/** @brief All password fields belong to the same visibility scope. */
	public function testPasswordFormRegistersEveryFieldAndToggle(): void
	{
		$source = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/profile/index.php');
		self::assertSame(1, substr_count($source, 'data-password-visibility-form'));
		self::assertSame(3, substr_count($source, 'data-password-visibility-field'));
		self::assertSame(1, substr_count($source, 'data-password-visibility-toggle'));
		foreach (['current_password', 'new_password', 'confirm_password'] as $field)
		{
			self::assertMatchesRegularExpression(
				'/<input\b[^>]*\bid="' . $field . '"[^>]*\bdata-password-visibility-field\b[^>]*>/s',
				$source
			);
		}
		self::assertStringContainsString('aria-controls="current_password new_password confirm_password"', $source);
	}

	/** @brief JavaScript resolves form-local fields and preserves independent mismatch validation. */
	public function testVisibilityAndMismatchHandlingAreFormScoped(): void
	{
		$script = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/app.js');
		self::assertStringContainsString("document.querySelectorAll('[data-password-visibility-form]')", $script);
		self::assertStringContainsString("form.querySelectorAll('[data-password-visibility-field]')", $script);
		self::assertStringContainsString("toggle.addEventListener('change', updateVisibility)", $script);
		self::assertStringContainsString("field.setAttribute('type', type)", $script);
		self::assertStringContainsString("form.querySelector('[data-password-mismatch-warning]')", $script);
		self::assertStringContainsString("newPassword.addEventListener('input', checkPasswords)", $script);
		self::assertStringNotContainsString("document.getElementById('new_password')", $script);
	}

	/** @brief Versioned assets must invalidate cached 1.5.9 JavaScript. */
	public function testNewVersionIsUsedForBrowserAssets(): void
	{
		$version = require dirname(__DIR__, 2) . '/config/version.php';
		self::assertTrue(version_compare($version, '1.5.9', '>'));
		self::assertStringContainsString('/assets/app.js?v=' . rawurlencode($version) . '"', \Pulse\Tests\Support\EditorFixture::Render('monitors.edit'));
	}
}
