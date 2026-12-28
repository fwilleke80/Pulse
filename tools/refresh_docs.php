<?php
/**
 * @file refresh_docs.php
 * @brief Optional one-time consolidation after a 1.6.1 or earlier overlay installer.
 */
declare(strict_types=1);

use Pulse\Services\DocumentationSwap;

if (PHP_SAPI !== 'cli')
{
	exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/app/Services/DocumentationSwap.php';
$gate = fopen($root . '/storage/maintenance.operation', 'c');
if (!$gate || !flock($gate, LOCK_EX | LOCK_NB) || is_file($root . '/storage/maintenance.lock'))
{
	throw new RuntimeException('Maintenance or another request is active. Try again later.');
}
$manifest = json_decode((string)file_get_contents($root . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
if ($manifest['version'] !== (require $root . '/config/version.php') || !is_array($manifest['files']))
{
	throw new RuntimeException('This command requires the matching installed update manifest.');
}
$docs = $root . '/docs';
if (realpath($docs) !== $docs)
{
	throw new RuntimeException('Expected an installed documentation directory.');
}
$staging = $root . '/storage/rollbacks/docs-' . bin2hex(random_bytes(6));
if (!mkdir($staging, 0700, true))
{
	throw new RuntimeException('Cannot stage documentation.');
}
foreach ($manifest['files'] as $path => $info)
{
	if (!str_starts_with($path, 'docs/'))
	{
		continue;
	}
	$file = $root . '/' . $path;
	if (realpath($file) !== $file || !is_file($file))
	{
		throw new RuntimeException('Missing or unexpected documentation path.');
	}
	$target = $staging . '/' . $path;
	if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0750, true))
	{
		throw new RuntimeException('Cannot stage documentation directory.');
	}
	if (!copy($file, $target) || hash_file('sha256', $target) !== $info['sha256'])
	{
		throw new RuntimeException('Documentation differs from the release. No files replaced.');
	}
}
$swap = new DocumentationSwap($docs, $staging . '/docs', $staging . '/previous');
try
{
	$swap->Apply();
}
catch (Throwable $error)
{
	if (!$swap->Restore())
	{
		throw new RuntimeException('Restore the original documentation from ' . $staging . '/previous', 0, $error);
	}
	throw $error;
}
echo 'Documentation refreshed. Previous directory retained in ' . $staging . '/previous' . PHP_EOL;
