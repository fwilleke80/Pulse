<?php
/**
 * @file HelpController.php
 * @brief Read-only browser and contextual help endpoint.
 */
declare(strict_types=1);

namespace Pulse\Controllers;

use Pulse\Core\MarkdownRenderer;
use Pulse\Core\Request;
use Pulse\Core\View;
use Pulse\Services\HelpLibrary;

final class HelpController
{
	/** @brief Share the same audience checks for fragment and full-page navigation. */
	public function __construct(
		private View $view,
		private Request $request,
		private MarkdownRenderer $markdown,
		private HelpLibrary $library
	)
	{
	}

	/** @brief Render only registered Markdown. User queries remain escaped text. */
	public function Show(): string
	{
		$id = $this->request->QueryString('topic');
		$query = $id === '' ? $this->request->QueryString('q', 512) : '';
		$data = $this->library->Page($id, $query);
		$data['panel'] = $this->request->QueryString('panel') === '1';
		$article = $data['article'];
		$data['html'] = $article === null ? '' : $this->markdown->WithLinks($article['body'],
			function (string $target) use ($article): ?string
			{
				$topic = $this->library->Resolve($article['id'], $target);
				return $topic === null ? null : '/help?' . http_build_query([
					'lang' => $this->library->Language(), 'topic' => $topic,
				]);
			});
		return $this->view->Render('help.index', $data);
	}
}
