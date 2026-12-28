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
		$data['html'] = $this->markdown->ToHtml($data['article']['body'] ?? '');
		return $this->view->Render('help.index', $data);
	}
}
