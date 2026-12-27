/**
 * @file test_password_visibility.js
 * @brief Dependency-free regression for password visibility and mismatch behavior.
 */
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

/** @brief Creates a minimal password field supporting the behavior under test. */
function field(value)
{
	const classes = new Set();
	return {
		value,
		type: 'password',
		classList: {
			toggle(name, enabled)
			{
				if (enabled)
				{
					classes.add(name);
				}
				else
				{
					classes.delete(name);
				}
			},
			contains(name)
			{
				return classes.has(name);
			},
		},
		setAttribute(name, value)
		{
			assert.equal(name, 'type');
			this.type = value;
		},
	};
}

/** @brief Creates an independent password-change form with testable event listeners. */
function passwordForm()
{
	const controls = [field('current-secret'), field('new-secret'), field('new-secret')];
	const listeners = new Map();
	const checkbox = {
		checked: false,
		addEventListener(name, callback)
		{
			listeners.set('toggle:' + name, callback);
		},
	};
	for (const [name, control] of [['new', controls[1]], ['confirm', controls[2]]])
	{
		control.addEventListener = (eventName, callback) => listeners.set(name + ':' + eventName, callback);
	}
	const warning = field('');
	warning.classList.toggle('is-hidden', true);
	return {
		controls,
		checkbox,
		warning,
		fire(name)
		{
			assert.equal(typeof listeners.get(name), 'function', name + ' listener not installed');
			listeners.get(name)();
		},
		querySelectorAll(selector)
		{
			assert.equal(selector, '[data-password-visibility-field]');
			return controls;
		},
		querySelector(selector)
		{
			return {
				'[data-password-visibility-toggle]': checkbox,
				'[name="new_password"]': controls[1],
				'[name="confirm_password"]': controls[2],
				'[data-password-mismatch-warning]': warning,
			}[selector] ?? null;
		},
	};
}

const script = fs.readFileSync(path.join(__dirname, '../public/assets/app.js'), 'utf8');
const start = script.indexOf('// Resolve password controls within their own form');
const end = script.indexOf('const cronTokenField =', start);
assert.ok(start >= 0 && end > start, 'password handler must be present');

const forms = [passwordForm(), passwordForm()];
const document = {
	querySelectorAll(selector)
	{
		assert.equal(selector, '[data-password-visibility-form]');
		return forms;
	},
};

// Exercise the actual application handler, not a duplicated test implementation.
new Function('document', script.slice(start, end))(document);
assert.deepEqual(forms.map(form => form.controls.map(control => control.type)),
	[['password', 'password', 'password'], ['password', 'password', 'password']]);

forms[0].checkbox.checked = true;
forms[0].fire('toggle:change');
assert.deepEqual(forms[0].controls.map(control => control.type), ['text', 'text', 'text']);
assert.deepEqual(forms[1].controls.map(control => control.type), ['password', 'password', 'password']);
assert.deepEqual(forms[0].controls.map(control => control.value), ['current-secret', 'new-secret', 'new-secret']);

forms[0].controls[2].value = 'mismatch';
forms[0].fire('confirm:input');
assert.equal(forms[0].warning.classList.contains('is-hidden'), false);
forms[0].controls[2].value = 'new-secret';
forms[0].fire('confirm:input');
assert.equal(forms[0].warning.classList.contains('is-hidden'), true);

forms[0].checkbox.checked = false;
forms[0].fire('toggle:change');
assert.deepEqual(forms[0].controls.map(control => control.type), ['password', 'password', 'password']);
console.log('Password visibility: all fields, both directions, independent forms, unchanged values and mismatch validation passed');
