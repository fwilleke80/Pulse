<?php

/**
 * @file CronHealth.php
 * @brief Shared stale-cron classification used by operating surfaces.
 */

declare(strict_types=1);

namespace Pulse\Services;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/** @brief Classifies a successful-cron timestamp using Pulse's 24-hour health threshold. */
final class CronHealth
{
	/**
	 * @brief Returns recent, stale, or never.
	 * @param string|null $lastRun UTC database timestamp.
	 * @param int|null $now Unix time override for deterministic boundary tests.
	 */
	public static function Status(?string $lastRun, ?int $now = null): string
	{
		if ($lastRun === null || trim($lastRun) === '')
		{
			return 'never';
		}
		try
		{
			$timestamp = new DateTimeImmutable($lastRun, new DateTimeZone('UTC'));
			return (($now ?? time()) - $timestamp->getTimestamp()) > 86400 ? 'stale' : 'recent';
		}
		catch (Throwable)
		{
			return 'never';
		}
	}
}
