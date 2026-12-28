<?php
/**
 * @file HelpLibrary.php
 * @brief Discover Markdown chapters and resolve links inside an authorized tree.
 */
declare(strict_types=1);

namespace Pulse\Services;

use Closure;
use Pulse\Core\NotFoundException;
use UnexpectedValueException;

final class HelpLibrary
{
	private array $manifest;
	private string $fallback;
	private string $language;
	private Closure $allows;
	/** @var array<string, array> Authorized articles in reading order. */
	private array $nodes = [];
	/** @var array<string, string> Approved Markdown paths and their topic IDs. */
	private array $files = [];

	/**
	 * @brief Read policies eagerly and defer directory traversal until help is requested.
	 * @param callable(string):bool $allows Host permission check.
	 * @param array $host Optional page mappings and legacy topic aliases.
	 */
	public function __construct(private string $root, string $locale, callable $allows, private array $host = [])
	{
		$this->root = realpath($root) ?: throw new UnexpectedValueException('Missing help directory');
		$this->manifest = json_decode((string)file_get_contents($root . '/help.json'), true, 512, JSON_THROW_ON_ERROR);
		$this->fallback = $this->manifest['defaultLanguage'];
		$this->language = in_array($locale, $this->manifest['languages'], true) ? $locale : $this->fallback;
		$this->allows = Closure::fromCallable($allows);
		foreach ([$this->language, $this->fallback] as $language)
		{
			if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $language) || is_link("$root/$language"))
			{
				throw new UnexpectedValueException('Invalid help language');
			}
		}
	}

	/** @brief Keep the requested language even when the current article uses fallback text. */
	public function Language(): string
	{
		return $this->language;
	}

	/** @brief Top-level chapters may override the root default. Nested restrictions accumulate. */
	private function Allowed(string $id): bool
	{
		$rules = $this->manifest['permissions'] ?? [];
		$path = '';
		foreach (explode('/', $id) as $part)
		{
			$top = $path === '';
			$path = $top ? $part : "$path/$part";
			if (!$top && !array_key_exists($path, $rules))
			{
				continue;
			}
			$permission = array_key_exists($path, $rules) ? $rules[$path] : ($rules['/'] ?? null);
			if (!is_string($permission) || ($this->allows)($permission) !== true)
			{
				return false;
			}
		}
		return true;
	}

	/** @brief Filter host mappings without scanning the manual on ordinary pages. */
	public function Context(string $page): array
	{
		return array_filter($this->host['contexts'][$page] ?? [], $this->Allowed(...));
	}

	/** @brief Enumerate real chapters only. Never descend into denied or linked directories. */
	private function Discover(string $parent = ''): void
	{
		$prefix = $parent === '' ? '' : $parent . '/';
		$entries = [];
		foreach (array_unique([$this->fallback, $this->language]) as $lang)
		{
			$dir = $this->root . '/' . $lang . '/' . $prefix;
			if (!is_dir($dir) || !is_readable($dir) || realpath($dir) !== rtrim($dir, '/'))
			{
				continue;
			}
			foreach (scandir($dir) ?: [] as $name)
			{
				if (!preg_match('/^([a-zA-Z][a-zA-Z0-9_-]*)(\.md)?$/D', $name, $match)
					|| in_array($name, ['index.md', 'README.md'], true) || is_link($dir . $name))
				{
					continue;
				}
				$key = $match[1];
				$id = $prefix . $key;
				if (!$this->Allowed($id))
				{
					continue;
				}
				$chapter = !isset($match[2]);
				// Overlay updates can leave the former flat articles beside the new folders.
				if (!$chapter && $parent === '' && isset($this->host['aliases'][$key]))
				{
					continue;
				}
				$file = $name . ($chapter ? '/index.md' : '');
				if (!is_link($dir . $file) && is_file($dir . $file) && is_readable($dir . $file))
				{
					$entries[$key][(int)$chapter][$lang] = $prefix . $file;
				}
			}
		}
		ksort($entries, SORT_NATURAL | SORT_FLAG_CASE);
		$order = $this->manifest['order'][$parent ?: '/'] ?? [];
		foreach (array_unique(array_merge($order, array_keys($entries))) as $key)
		{
			if (!isset($entries[$key]))
			{
				continue;
			}
			$chapter = isset($entries[$key][1]);
			$id = $prefix . $key;
			foreach (array_unique([$this->language, $this->fallback]) as $lang)
			{
				$file = $entries[$key][(int)$chapter][$lang] ?? null;
				if ($file === null)
				{
					continue;
				}
				$text = trim((string)file_get_contents($this->root . "/$lang/$file"));
				if (!str_starts_with($text, '# '))
				{
					continue;
				}
				[$heading, $body] = array_pad(explode("\n", $text, 2), 2, '');
				$title = trim(substr($heading, 2));
				[$body, $related] = array_pad(explode('<!-- related -->', $body, 2), 2, '');
				$body = trim(explode('<!-- chapters -->', $body, 2)[0]);
				$this->nodes[$id] = compact('id', 'parent', 'lang', 'file', 'title', 'body', 'related');
				$this->files[$file] = $id;
				if ($chapter)
				{
					$this->Discover($id);
				}
				break;
			}
		}
	}

	/** @brief Context-only pages remain subject to normal permissions but are outside the manual. */
	private function ContextOnly(string $id): bool
	{
		foreach ($this->manifest['contextOnly'] ?? [] as $prefix)
		{
			if ($id === $prefix || str_starts_with($id, $prefix . '/'))
			{
				return true;
			}
		}
		return false;
	}

	/** @brief Resolve a relative Markdown destination without opening user-supplied paths. */
	public function Resolve(string $from, string $target): ?string
	{
		if (!isset($this->nodes[$from]) || str_starts_with($target, '/') || !str_ends_with($target, '.md'))
		{
			return null;
		}
		$parts = explode('/', $this->nodes[$from]['file']);
		array_pop($parts);
		foreach (explode('/', $target) as $part)
		{
			if ($part === '..')
			{
				if (!array_pop($parts))
				{
					return null;
				}
			}
			elseif ($part !== '.')
			{
				$parts[] = $part;
			}
		}
		$targetId = $this->files[implode('/', $parts)] ?? null;
		return $targetId !== null && !$this->ContextOnly($targetId) ? $targetId : null;
	}

	/** @brief Resolve legacy IDs only against already authorized articles. */
	public function Page(string $id, string $query): array
	{
		if (!$this->nodes)
		{
			$this->Discover();
		}
		$id = $this->host['aliases'][$id] ?? $id;
		if ($id !== '' && !isset($this->nodes[$id]))
		{
			throw new NotFoundException();
		}
		$links = $children = $results = $crumbs = $related = $neighbors = [];
		$terms = preg_split('/\s+/u', self::Fold($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$article = $this->nodes[$id] ?? null;
		$contextOnly = $this->ContextOnly($id);
		foreach ($this->nodes as $key => $node)
		{
			if ($contextOnly || $this->ContextOnly($key))
			{
				continue;
			}
			$links[$key] = $node['title'];
			$children[$node['parent']][] = $key;
			if (!$terms)
			{
				continue;
			}
			$label = self::Fold($node['title']);
			$keywords = self::Fold(implode(' ', $this->manifest['keywords'][$key] ?? []));
			$haystack = $label . ' ' . $keywords . ' ' . self::Fold($node['body']);
			$score = 0;
			foreach ($terms as $term)
			{
				if (!str_contains($haystack, $term))
				{
					continue 2;
				}
				$score += str_contains($label, $term) ? 5 : (str_contains($keywords, $term) ? 3 : 1);
			}
			$results[$key] = $score;
		}
		arsort($results);
		if ($article && !$contextOnly)
		{
			for ($ancestor = $article['parent']; $ancestor !== ''; $ancestor = $this->nodes[$ancestor]['parent'])
			{
				array_unshift($crumbs, $ancestor);
			}
			preg_match_all('/\]\(([^)]+\.md)\)/', $article['related'], $matches);
			foreach ($matches[1] as $target)
			{
				$key = $this->Resolve($id, $target);
				if ($key !== null)
				{
					$related[$key] = $links[$key];
				}
			}
			$order = array_keys($links);
			$position = array_search($id, $order, true);
			foreach (['previous' => -1, 'next' => 1] as $direction => $offset)
			{
				$key = $order[$position + $offset] ?? null;
				if ($key !== null)
				{
					$neighbors[$direction] = $key;
				}
			}
		}
		if ($article !== null)
		{
			unset($article['related']);
		}
		return compact('contextOnly', 'article', 'related', 'neighbors', 'links', 'children', 'crumbs', 'query', 'results');
	}

	/** @brief Normalize accents, case and punctuation for local full-text matching. */
	private static function Fold(string $text): string
	{
		$text = strtr($text, [
			'Ä' => 'a', 'ä' => 'a', 'à' => 'a', 'À' => 'a', 'â' => 'a', 'Â' => 'a',
			'Ö' => 'o', 'ö' => 'o', 'ô' => 'o', 'Ô' => 'o', 'ò' => 'o', 'Ò' => 'o',
			'Ü' => 'u', 'ü' => 'u', 'ù' => 'u', 'Ù' => 'u', 'û' => 'u', 'Û' => 'u',
			'é' => 'e', 'É' => 'e', 'è' => 'e', 'È' => 'e', 'ê' => 'e', 'Ê' => 'e',
			'ë' => 'e', 'Ë' => 'e', 'ì' => 'i', 'Ì' => 'i', 'î' => 'i', 'Î' => 'i',
			'ï' => 'i', 'Ï' => 'i', 'ß' => 'ss', 'ẞ' => 'ss', 'ç' => 'c', 'Ç' => 'c',
			'œ' => 'oe', 'Œ' => 'oe',
		]);
		return strtolower((string)preg_replace('/[^\pL\pN]+/u', ' ', $text));
	}
}
