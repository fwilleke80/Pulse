<?php
/**
 * @file index.php
 * @brief Render the same navigable help content in a panel or full page.
 */
declare(strict_types=1);

$home = $base_url . '/help?lang=' . rawurlencode($locale);
$topicUrl = static fn (string $key): string => $home . '&topic=' . rawurlencode($key);
$title = $article['title'] ?? __('help.title');
/** @brief Keep the active branch expanded and every chapter directly readable. */
$branch = static function (string $parent) use (&$branch, $children, $links, $crumbs, $article, $topicUrl): void
{
	foreach ($children[$parent] ?? [] as $key)
	{
		$current = ($article['id'] ?? '') === $key;
		$nested = isset($children[$key]);
		?>
		<?php if ($nested): ?>
			<details<?= $current || in_array($key, $crumbs, true) ? ' open' : '' ?>>
			<summary>
		<?php endif; ?>
		<a href="<?= e($topicUrl($key)) ?>"<?= $current ? ' aria-current="page"' : '' ?>><?= e($links[$key]) ?></a>
		<?php if ($nested): ?>
			</summary>
			<div class="help-branch"><?php $branch($key); ?></div>
			</details>
		<?php endif; ?>
		<?php
	}
};
ob_start();
?>
<div class="help-reader" data-help-reader lang="<?= e($locale) ?>">
	<?php if (!$contextOnly): ?>
	<form class="help-search" role="search" method="get" action="<?= e($base_url) ?>/help">
		<input type="hidden" name="lang" value="<?= e($locale) ?>">
		<input type="search" name="q" maxlength="120" value="<?= e($query) ?>" aria-label="<?= e__('help.search') ?>" placeholder="<?= e__('help.search') ?>">
		<button class="btn-primary" type="submit"><?= e__('help.go') ?></button>
	</form>
	<?php endif; ?>
	<?php if (!$contextOnly && !$panel && ($article || $query !== '')): ?>
	<div class="help-grid">
		<nav class="help-tree" aria-label="<?= e__('help.contents') ?>">
			<a href="<?= e($home) ?>"><?= e__('help.contents') ?></a>
			<?php $branch(''); ?>
		</nav>
	<?php endif; ?>
	<article class="help-page">
		<?php if (!$contextOnly && ($article || $query !== '')): ?>
			<nav class="help-crumb" aria-label="<?= e__('help.contents') ?>">
				<a href="<?= e($home) ?>"><?= e__('help.title') ?></a>
				<?php foreach ($crumbs as $key): ?>
					/ <a href="<?= e($topicUrl($key)) ?>"><?= e($links[$key]) ?></a>
				<?php endforeach; ?>
				/ <?= e($article['title'] ?? __('help.results')) ?>
			</nav>
		<?php endif; ?>
		<?php if ($article): ?>
			<?php if ($article['lang'] !== $locale): ?><p><?= e__('help.fallback') ?></p><?php endif; ?>
			<div lang="<?= e($article['lang']) ?>">
				<h1><?= e($article['title']) ?></h1>
				<?= $html ?>
			</div>
			<?php if (isset($children[$article['id']])): ?>
				<h2><?= e__('help.subtopics') ?></h2>
				<ul>
				<?php foreach ($children[$article['id']] as $key): ?>
					<li><a href="<?= e($topicUrl($key)) ?>"><?= e($links[$key]) ?></a></li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ($related): ?>
				<h2><?= e__('help.related') ?></h2>
				<ul>
				<?php foreach ($related as $key => $label): ?>
					<li><a href="<?= e($topicUrl($key)) ?>"><?= e($label) ?></a></li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ($neighbors): ?>
			<nav class="help-steps">
				<?php foreach ($neighbors as $direction => $key): ?>
					<a rel="<?= $direction === 'next' ? 'next' : 'prev' ?>" href="<?= e($topicUrl($key)) ?>"><small><?= e__('help.' . $direction) ?></small><?= e($links[$key]) ?></a>
				<?php endforeach; ?>
			</nav>
			<?php endif; ?>
		<?php elseif ($query !== ''): ?>
			<h1><?= e__('help.results') ?></h1>
			<?php if (!$results): ?><p><?= e__('help.none') ?></p><?php endif; ?>
			<?php foreach ($results as $key => $score): ?>
				<a class="help-result" href="<?= e($topicUrl($key)) ?>"><?= e($links[$key]) ?></a>
			<?php endforeach; ?>
		<?php else: ?>
			<h1><?= e__('help.title') ?></h1>
			<div class="help-sections">
			<?php foreach ($children[''] ?? [] as $root): ?>
				<section>
					<h2><a href="<?= e($topicUrl($root)) ?>"><?= e($links[$root]) ?></a></h2>
					<?php $branch($root); ?>
				</section>
			<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</article>
	<?php if (!$contextOnly && !$panel && ($article || $query !== '')): ?></div><?php endif; ?>
</div>
<?php
$content = ob_get_clean();
if ($panel)
{
	echo $content;
	return;
}
require __DIR__ . '/../layouts/main.php';
