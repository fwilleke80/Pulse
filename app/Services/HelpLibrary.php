<?php
/**
 * @file HelpLibrary.php
 * @brief Ordered Markdown chapters with application-supplied authorization.
 */
declare(strict_types=1);

namespace Pulse\Services;

use Pulse\Core\NotFoundException;
use UnexpectedValueException;

final class HelpLibrary
{
	/** @var array<string, array> Accessible definitions in depth-first order. */
	private array $nodes = [];
	private array $contexts;
	private string $fallback;
	private string $language;

	/**
	 * @brief Register chapters without opening any articles on ordinary application pages.
	 * @param callable(string):bool $allows Permission resolver supplied by the host.
	 */
	public function __construct(private string $root, string $locale, callable $allows)
	{
		$manifest = json_decode((string)file_get_contents($root . '/help.json'), true, 512, JSON_THROW_ON_ERROR);
		$this->fallback = $manifest['defaultLanguage'];
		$this->language = in_array($locale, $manifest['languages'], true) ? $locale : $this->fallback;
		foreach ([$this->language, $this->fallback] as $language)
		{
			if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $language))
			{
				throw new UnexpectedValueException('Invalid help language');
			}
		}
		$this->Register($manifest['categories'], null, $allows);
		$this->contexts = $manifest['contexts'] ?? [];
	}

	/** @brief A child may add a restriction but can never reopen a denied branch. */
	private function Register(array $entries, ?string $parent, callable $allows): void
	{
		foreach ($entries as $entry)
		{
			if (array_key_exists('access', $entry))
			{
				if (!is_string($entry['access']) || $allows($entry['access']) !== true)
				{
					continue;
				}
			}
			elseif ($parent === null)
			{
				continue;
			}
			$id = $entry['id'];
			$file = $entry['file'] ?? $id . '.md';
			if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]*$/D', $id) || isset($this->nodes[$id])
				|| !preg_match('~^(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_.-]+[.]md$~D', $file))
			{
				throw new UnexpectedValueException('Invalid or duplicate help topic');
			}
			$related = $entry['related'] ?? [];
			$keywords = $entry['keywords'] ?? [];
			$this->nodes[$id] = compact('id', 'file', 'parent', 'related', 'keywords');
			$this->Register($entry['topics'] ?? [], $id, $allows);
		}
	}

	/** @brief Return only permitted topic IDs for one page and its tabs. */
	public function Context(string $page): array
	{
		return array_filter($this->contexts[$page] ?? [], fn (string $id): bool => isset($this->nodes[$id]));
	}

	/** @brief Only read registered Markdown files inside the selected language directory. */
	private function Read(string $language, string $file): ?string
	{
		$dir = realpath($this->root . '/' . $language);
		if ($dir === false)
		{
			return null;
		}
		$path = realpath($dir . '/' . $file);
		if (!$path || !str_starts_with($path, $dir . DIRECTORY_SEPARATOR) || !is_file($path) || !is_readable($path))
		{
			return null;
		}
		$text = trim((string)file_get_contents($path));
		return str_starts_with($text, '# ') ? $text : null;
	}

	/** @brief Use the same filtered tree for direct requests, navigation and search. */
	public function Page(string $id, string $query): array
	{
		$links = $children = $results = $parents = $crumbs = $related = $neighbors = [];
		$terms = preg_split('/\s+/u', self::Fold($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$article = null;
		foreach ($this->nodes as $key => $node)
		{
			$parent = $node['parent'];
			if ($parent !== null && !isset($links[$parent]))
			{
				continue;
			}
			$lang = $this->language;
			$text = $this->Read($lang, $node['file']);
			if ($text === null && $lang !== $this->fallback)
			{
				$lang = $this->fallback;
				$text = $this->Read($lang, $node['file']);
			}
			if ($text === null)
			{
				continue;
			}
			[$heading, $body] = array_pad(explode("\n", $text, 2), 2, '');
			$title = trim(substr($heading, 2));
			$links[$key] = $title;
			$parents[$key] = $parent;
			$children[$parent ?? ''][] = $key;
			if ($id === $key)
			{
				$article = compact('id', 'title', 'body', 'lang');
			}
			if (!$terms)
			{
				continue;
			}
			$label = self::Fold($title);
			$keywords = self::Fold(implode(' ', $node['keywords']));
			$haystack = $label . ' ' . $keywords . ' ' . self::Fold($body);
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
		if ($id !== '')
		{
			if (!$article)
			{
				throw new NotFoundException();
			}
			for ($ancestor = $parents[$id]; $ancestor !== null; $ancestor = $parents[$ancestor])
			{
				array_unshift($crumbs, $ancestor);
			}
			$related = array_intersect_key($links, array_flip($this->nodes[$id]['related']));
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
		return compact('article', 'related', 'neighbors', 'links', 'children', 'crumbs', 'query', 'results');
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
