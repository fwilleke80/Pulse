/** @file help.js
 * @brief Local help navigation with independent history and no editor reloads.
 */
(() =>
{
	'use strict';
	/** @brief Follow tab selection even for keyboard navigation and deep links. */
	const context = document.querySelector('[data-help-tabs]');
	if (context)
	{
		const topics = JSON.parse(context.dataset.helpTabs);
		const tabs = document.querySelectorAll('[data-tab-target], .recipient-editor-tabs [data-subtab-target]');
		const sync = () =>
		{
			for (const tab of tabs)
			{
				if (tab.getAttribute('aria-selected') !== 'true') continue;
				const topic = topics[tab.dataset.tabTarget || tab.dataset.subtabTarget];
				if (!topic) continue;
				const url = new URL(context.href);
				url.searchParams.set('topic', topic);
				context.href = url.href;
				break;
			}
		};
		const observer = new MutationObserver(sync);
		for (const tab of tabs)
		{
			observer.observe(tab, { attributes: true, attributeFilter: ['aria-selected'] });
		}
		sync();
	}
	const panel = document.querySelector('[data-help-panel]');
	if (!panel || !panel.showModal || !window.fetch) return;

	const body = panel.querySelector('.help-scroll');
	const full = panel.querySelector('[data-full]');
	const back = panel.querySelector('[data-back]');
	const forward = panel.querySelector('[data-forward]');
	let entries = [];
	let index = -1;
	let opener;
	let request;
	let pressedOutside = false;

	/** @brief Backdrop events target the dialog, as do clicks on its empty space. */
	function onBackdrop(event)
	{
		if (event.target !== panel || event.button !== 0) return false;
		const rect = panel.getBoundingClientRect();
		return event.clientX < rect.left || event.clientX >= rect.right
			|| event.clientY < rect.top || event.clientY >= rect.bottom;
	}

	/** @brief Require a complete outside click so dragging from the article keeps it open. */
	panel.addEventListener('pointerdown', event =>
	{
		pressedOutside = onBackdrop(event);
	});
	panel.addEventListener('pointercancel', () => pressedOutside = false);
	panel.addEventListener('click', event =>
	{
		const dismiss = pressedOutside && onBackdrop(event);
		pressedOutside = false;
		if (!dismiss) return;
		event.preventDefault();
		event.stopPropagation();
		panel.close();
	});

	panel.querySelector('[data-close]').onclick = () => panel.close();
	panel.addEventListener('close', () =>
	{
		pressedOutside = false;
		request?.abort();
		request = null;
		body.replaceChildren();
		opener?.focus({ preventScroll: true });
	});

	// Guests can read the supplied article only. Native details remains usable without scripts.
	if (!full)
	{
		const local = document.querySelector('[data-local-help]');
		if (!local) return;
		opener = local.querySelector('summary');
		opener.addEventListener('click', event =>
		{
			event.preventDefault();
			body.replaceChildren(local.querySelector('article').cloneNode(true));
			panel.showModal();
			body.scrollTop = 0;
			body.focus({ preventScroll: true });
		});
		return;
	}

	/** @brief Discard stale responses and never inject a login page or a redirect. */
	async function navigate(url, position = null)
	{
		if (url.origin !== location.origin || url.pathname !== '/help') return;
		request?.abort();
		const current = new AbortController();
		request = current;
		if (position === null)
		{
			entries.splice(index + 1, entries.length, url.href);
			index++;
		}
		else
		{
			index = position;
		}
		back.disabled = index === 0;
		forward.disabled = index === entries.length - 1;
		full.href = url.href;
		url.searchParams.set('panel', '1');
		body.setAttribute('aria-busy', 'true');
		body.textContent = '…';
		try
		{
			const response = await fetch(url,
			{
				signal: current.signal, cache: 'no-store', redirect: 'error', referrerPolicy: 'no-referrer'
			});
			if (!response.ok) throw new Error();
			const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
			const reader = fragment.querySelector('[data-help-reader]');
			if (!reader) throw new Error();
			if (current !== request) return;
			body.replaceChildren(reader);
		}
		catch
		{
			if (current !== request || current.signal.aborted) return;
			body.textContent = panel.dataset.error;
		}
		body.removeAttribute('aria-busy');
		body.scrollTop = 0;
		body.focus({ preventScroll: true });
	}

	document.addEventListener('click', event =>
	{
		const link = event.target.closest('a[href]');
		if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
		const url = new URL(link.href);
		if (url.origin !== location.origin || url.pathname !== '/help') return;
		if (link.hasAttribute('data-help-open'))
		{
			opener = link;
			entries = [];
			index = -1;
			panel.showModal();
		}
		else if (!body.contains(link)) return;
		event.preventDefault();
		navigate(url);
	});
	panel.addEventListener('submit', event =>
	{
		event.preventDefault();
		const url = new URL(event.target.action);
		url.search = new URLSearchParams(new FormData(event.target));
		navigate(url);
	});
	back.onclick = () => navigate(new URL(entries[index - 1]), index - 1);
	forward.onclick = () => navigate(new URL(entries[index + 1]), index + 1);
})();
