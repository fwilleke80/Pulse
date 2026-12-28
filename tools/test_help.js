/**
 * @file test_help.js
 * @brief Exercise a contextual help session in the rendered monitor editor.
 */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

/** @brief Supply the browser dialog API and a small local help response. */
async function testHelp()
{
	const dom = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'),
	{
		url: 'https://pulse.test/monitors/edit?id=8',
		runScripts: 'outside-only'
	});
	const { window } = dom;
	const { document } = window;
	const panel = document.querySelector('[data-help-panel]');
	const link = document.querySelector('.page-heading [data-help-open]');
	const input = document.querySelector('#name');
	const checkIn = document.querySelector('form[action="/monitors/check-in"] .btn-check-in');
	assert.equal(checkIn.querySelector('.check-in-button-icon').textContent, '✓');
	assert.equal(checkIn.form.elements.monitor_id.value, '8');
	input.value = 'Draft';
	panel.showModal = () => panel.setAttribute('open', '');
	panel.close = () =>
	{
		panel.removeAttribute('open');
		panel.dispatchEvent(new window.Event('close'));
	};
	const requests = [];
	window.fetch = async (url, options) =>
	{
		requests.push([url, options]);
		return {
			ok: true,
			text: async () => '<div data-help-reader><form action="/help"><input name="q" value="safety"></form></div>'
		};
	};
	window.eval(fs.readFileSync(path.join(__dirname, '../public/assets/help.js'), 'utf8'));
	const settle = () => new Promise(resolve => setImmediate(resolve));
	assert.equal(document.querySelectorAll('[data-help-open]').length, 1);
	assert.equal(new URL(link.href).searchParams.get('topic'), 'monitors/editor/messages');
	document.querySelector('[data-tab-target="messages"]').setAttribute('aria-selected', 'false');
	document.querySelector('[data-tab-target="schedule"]').setAttribute('aria-selected', 'true');
	await settle();
	assert.equal(new URL(link.href).searchParams.get('topic'), 'monitors/editor/schedule');
	link.click();
	await settle();
	assert.equal(panel.open, true);
	assert.equal(requests[0][0].searchParams.get('panel'), '1');
	assert.equal(requests[0][1].referrerPolicy, 'no-referrer');
	assert.equal(requests[0][0].searchParams.has('id'), false);
	panel.querySelector('form').requestSubmit();
	await settle();
	assert.equal(requests[1][0].searchParams.get('q'), 'safety');
	panel.querySelector('[data-back]').click();
	await settle();
	assert.equal(requests[2][0].href, requests[0][0].href);
	panel.querySelector('[data-forward]').click();
	await settle();
	assert.equal(requests[3][0].href, requests[1][0].href);
	assert.equal(panel.querySelector('[data-full]').href, 'https://pulse.test/help?q=safety');
	panel.querySelector('[data-close]').click();
	assert.equal(document.activeElement, link);
	assert.equal(input.value, 'Draft');
	assert.equal(panel.querySelector('[data-help-reader]'), null);
	link.click();
	await settle();
	panel.getBoundingClientRect = () => ({ left: 600, right: 1100, top: 0, bottom: 800 });
	const pointer = (type, clientX) => panel.dispatchEvent(new window.MouseEvent(type,
	{
		clientX, clientY: 100, bubbles: true, cancelable: true
	}));
	pointer('pointerdown', 750);
	pointer('click', 750);
	assert.equal(panel.open, true);
	pointer('pointerdown', 750);
	pointer('click', 200);
	assert.equal(panel.open, true);
	let escaped = false;
	document.addEventListener('click', () => escaped = true);
	pointer('pointerdown', 200);
	assert.equal(pointer('click', 200), false);
	assert.equal(escaped, false);
	assert.equal(panel.open, false);
	assert.equal(document.activeElement, link);
	assert.equal(input.value, 'Draft');
	dom.window.close();
	if (process.argv[3])
	{
		const recipient = new JSDOM(fs.readFileSync(process.argv[3], 'utf8'),
		{
			url: 'https://pulse.test/monitors/recipients/edit?id=7',
			runScripts: 'outside-only'
		});
		const page = recipient.window.document;
		recipient.window.eval(fs.readFileSync(path.join(__dirname, '../public/assets/help.js'), 'utf8'));
		for (const tab of page.querySelectorAll('[data-subtab-target]'))
		{
			tab.setAttribute('aria-selected', String(tab.dataset.subtabTarget === 'history'));
		}
		await settle();
		assert.equal(new URL(page.querySelector('[data-help-open]').href).searchParams.get('topic'), 'monitors/editor/recipients/editor/history');
		recipient.window.close();
	}
	console.log('Help search, history, focus, privacy and draft preservation passed');
}
testHelp().catch(error =>
{
	console.error(error);
	process.exitCode = 1;
});

/** @brief Local help opens without requesting a topic or exposing navigation. */
function testLocalHelp()
{
	const dom = new JSDOM(
		'<details data-local-help><summary>Help</summary><article>Portal</article></details>' +
		'<dialog data-help-panel><button data-close></button><div class="help-scroll"></div></dialog>',
		{ runScripts: 'outside-only' });
	const { window } = dom;
	const panel = window.document.querySelector('dialog');
	const summary = window.document.querySelector('summary');
	let requests = 0;
	window.fetch = () => ++requests;
	panel.showModal = () => panel.open = true;
	panel.close = () =>
	{
		panel.open = false;
		panel.dispatchEvent(new window.Event('close'));
	};
	window.eval(fs.readFileSync(path.join(__dirname, '../public/assets/help.js'), 'utf8'));
	summary.click();
	assert.equal(panel.open, true);
	assert.equal(panel.textContent, 'Portal');
	assert.equal(requests, 0);
	panel.querySelector('button').click();
	assert.equal(panel.open, false);
	assert.equal(window.document.activeElement, summary);
	window.close();
}
testLocalHelp();
