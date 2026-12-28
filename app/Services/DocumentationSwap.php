<?php
/**
 * @file DocumentationSwap.php
 * @brief Replace the bundled documentation as one tree under the maintenance lock.
 */
declare(strict_types=1);

namespace Pulse\Services;

use RuntimeException;

final class DocumentationSwap
{
	private bool $saved = false;
	private bool $installed = false;

	/** @brief Keep the previous tree outside disposable staging, beside its recovery snapshot. */
	public function __construct(private string $live, private string $staged, private string $previous)
	{
	}

	/** @brief Publish only an already verified, complete documentation tree. */
	public function Apply(): void
	{
		if (is_link($this->live) || (file_exists($this->live) && !is_dir($this->live))
			|| is_link($this->staged) || file_exists($this->previous) || is_link($this->previous)
			|| !is_file($this->staged . '/README.md') || !is_file($this->staged . '/help/help.json')
			|| !is_file($this->staged . '/help/en/index.md'))
		{
			throw new RuntimeException('Invalid documentation source or destination.');
		}
		if (is_dir($this->live))
		{
			if (!rename($this->live, $this->previous))
			{
				throw new RuntimeException('Cannot preserve the previous documentation.');
			}
			$this->saved = true;
		}
		if (!rename($this->staged, $this->live))
		{
			throw new RuntimeException('Cannot install the new documentation.');
		}
		$this->installed = true;
	}

	/** @brief Put the exact original tree back if any subsequent update step fails. */
	public function Restore(): bool
	{
		if ($this->installed && !@rename($this->live, $this->staged))
		{
			return false;
		}
		return !$this->saved || @rename($this->previous, $this->live);
	}
}
