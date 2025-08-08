(function ($) {
	'use strict';

	// State container.
	const state = {
		cm: null,
		currentStylesheet: TJE_DATA.activeStylesheet,
		currentPath: null,
		exists: false,
		writable: false,
		dirWritable: false,
		dirty: false,
		ajv: null,
		schema: null
	};

	// Utility to create elements.
	const el = (tag, attrs = {}, ...children) => {
		const n = document.createElement(tag);
		Object.entries(attrs).forEach(([k, v]) => {
			if ('class' === k) {
				n.className = v;
			} else if (k.startsWith('on') && 'function' === typeof v) {
				n.addEventListener(k.substring(2), v);
			} else {
				n.setAttribute(k, v);
			}
		});
		children.forEach((c) => n.appendChild('string' === typeof c ? document.createTextNode(c) : c));
		return n;
	};

	document.addEventListener('DOMContentLoaded', init);

	async function init() {
		renderShell();
		bindEvents();
		await loadAjv();
		await loadPinnedSchema();
		populateThemes();
		selectTheme(state.currentStylesheet, true);
	}

	function renderShell() {
		const root = document.getElementById('tje-root');
		root.innerHTML = '';

		// Top bar.
		const header = el(
			'div',
			{ class: 'tje-row tje-topbar' },
			el(
				'div',
				{ class: 'tje-col' },
				el('label', { for: 'tje-theme' }, 'Theme'),
				el('select', { id: 'tje-theme', class: 'tje-select', 'aria-label': 'Theme' })
			),
			el(
				'div',
				{ class: 'tje-col tje-status' },
				el('span', { id: 'tje-schema-status', class: 'tje-chip' }, 'Schema: —'),
				el('span', { id: 'tje-file-status', class: 'tje-chip' }, 'File: —')
			)
		);

		// Toolbar.
		const toolbar = el(
			'div',
			{ class: 'tje-toolbar' },
			el('button', { id: 'tje-load', class: 'button' }, 'Reload'),
			el('button', { id: 'tje-create', class: 'button' }, 'Create theme.json'),
			el('button', { id: 'tje-save', class: 'button button-primary', disabled: true }, 'Save'),
			el('button', { id: 'tje-import', class: 'button' }, 'Import'),
			el('button', { id: 'tje-export', class: 'button' }, 'Export'),
			el('span', { id: 'tje-warning', class: 'tje-warning', role: 'status', 'aria-live': 'polite' }, '')
		);

		// Body: editor + sidebar.
		const body = el(
			'div',
			{ class: 'tje-body' },
			el('div', { class: 'tje-editor' }, el('textarea', { id: 'tje-textarea' })),
			el(
				'div',
				{ class: 'tje-sidebar' },
				el(
					'div',
					{ class: 'tje-panel' },
					el('div', { class: 'tje-panel-title' }, 'Common snippets'),
					buildSnippetList([
						{ label: 'Set version to 2', code: '"version": 2' },
						{ label: 'Empty color palette', code: '"settings": { "color": { "palette": [] } }' },
						{ label: 'Base font size (16px)', code: '"styles": { "typography": { "fontSize": "16px" } }' },
						{ label: 'Add custom template: Landing', code: '"customTemplates": [ { "name": "landing", "title": "Landing" } ]' },
						{ label: 'Add template part: Header', code: '"templateParts": [ { "name": "header", "title": "Header" } ]' }
					]),
					el('p', { class: 'description' }, 'Snippets insert at cursor; adjust commas as needed.')
				),
				el(
					'div',
					{ class: 'tje-panel' },
					el('div', { class: 'tje-panel-title' }, 'Info'),
					el('div', { id: 'tje-info' }, '—')
				),
				el(
					'div',
					{ class: 'tje-panel' },
					el('div', { class: 'tje-panel-title' }, 'Schema Warnings'),
					el('div', { id: 'tje-schema-warnings' }, '—')
				)
			)
		);

		root.appendChild(header);
		root.appendChild(toolbar);
		root.appendChild(body);

		// Initialize CodeMirror.
		const settings = wp.codeEditor.defaultSettings ? _.clone(wp.codeEditor.defaultSettings) : {};
		settings.codemirror = _.extend({}, settings.codemirror, {
			mode: 'application/json',
			lineNumbers: true,
			tabSize: 2,
			indentUnit: 2,
			matchBrackets: true,
			autoCloseBrackets: true
		});
		state.cm = wp.codeEditor.initialize($('#tje-textarea'), settings).codemirror;

		state.cm.on('change', () => {
			state.dirty = true;
			$('#tje-save').prop('disabled', false);
			validateJSON();
			debouncedSchemaValidation();
			updateSizeWarning();
		});
	}

	function buildSnippetList(items) {
		const list = el('div', { class: 'tje-snippet-list' });
		items.forEach((sn) => list.appendChild(snippetItem(sn.label, sn.code)));
		return list;
	}

	function snippetItem(label, code) {
		const btn = el(
			'button',
			{
				class: 'button tje-snippet',
				title: label,
				onclick: () => insertSnippet(code)
			},
			label
		);
		btn.setAttribute('aria-label', label);
		return btn;
	}

	function insertSnippet(snippet) {
		const doc = state.cm.getDoc();
		const pos = doc.getCursor();
		const prefix = pos.ch ? '\n' : '';
		doc.replaceRange(prefix + snippet, pos);
	}

	function bindEvents() {
		$('#tje-load').on('click', () => selectTheme($('#tje-theme').val(), true));
		$('#tje-create').on('click', onCreateClicked);
		$('#tje-save').on('click', onSaveClicked);
		$('#tje-import').on('click', onImportClicked);
		$('#tje-export').on('click', onExportClicked);

		window.addEventListener('beforeunload', (e) => {
			if (state.dirty) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
	}

	function populateThemes() {
		const sel = $('#tje-theme');
		sel.empty();
		let activeStylesheet = null;
		
		TJE_DATA.themes.forEach((t) => {
			const label = t.name + (t.isActive ? ' (active)' : '');
			sel.append($('<option>').val(t.stylesheet).text(label));
			if (t.isActive) {
				activeStylesheet = t.stylesheet;
			}
		});
		
		sel.on('change', () => selectTheme(sel.val(), true));
		
		// Set the active theme as default if found
		if (activeStylesheet) {
			state.currentStylesheet = activeStylesheet;
			sel.val(activeStylesheet);
		}
	}

	async function selectTheme(stylesheet, forceReload = false) {
		if (!forceReload && stylesheet === state.currentStylesheet && state.exists) {
			return;
		}
		state.currentStylesheet = stylesheet;
		$('#tje-save').prop('disabled', true);
		state.dirty = false;
		setInfo(TJE_DATA.i18n.loading);

		const res = await api('/load', { stylesheet });
		if (res.error) {
			return notice(res.error);
		}

		state.exists = !!res.exists;
		state.writable = !!res.writable;
		state.currentPath = res.path || null;

		const fileText = (state.exists ? 'File exists' : 'Missing') + (state.writable ? ' • Writable' : ' • Read-only');
		$('#tje-file-status').text(fileText).toggleClass('tje-bad', !state.writable);

		if (!state.exists) {
			setInfo(TJE_DATA.i18n.missing);
			state.cm.setValue('');
			return;
		}

		state.cm.setValue(res.json || '');
		state.cm.getDoc().clearHistory();
		state.dirty = false;

		validateJSON();
		debouncedSchemaValidation();
		updateSizeWarning();

		const revTime = res.backup && res.backup.modified ? new Date(res.backup.modified).toLocaleString() : null;
		const info = 'Path: ' + (res.path || '—') + (revTime ? '\nLast revision: ' + revTime : '');
		setInfo(info);
	}

	async function onCreateClicked() {
		if (state.exists) {
			return notice(TJE_DATA.i18n.file_exists);
		}
		if (!confirm('Create a new theme.json with a minimal scaffold?')) {
			return;
		}
		const minimal = '{\n\t"version": 2\n}\n';

		const res = await api('/create', {
			stylesheet: state.currentStylesheet,
			json: minimal
		});
		if (res.error) {
			return notice(res.error);
		}
		notice(TJE_DATA.i18n.created);
		selectTheme(state.currentStylesheet, true);
	}

	async function onSaveClicked() {
		const content = state.cm.getValue();

		try {
			JSON.parse(content);
		} catch (e) {
			return notice(TJE_DATA.i18n.invalid_json);
		}

		const size = new Blob([content]).size;
		if (size > TJE_DATA.limits.maxBytes) {
			if (!confirm(TJE_DATA.i18n.large_file)) {
				return;
			}
		}

		const res = await api('/save', {
			stylesheet: state.currentStylesheet,
			json: content,
			createIfMissing: !state.exists
		});
		if (res.error) {
			return notice(res.error);
		}

		state.dirty = false;
		$('#tje-save').prop('disabled', true);
		notice(TJE_DATA.i18n.saved);

		const revTime = res.backup && res.backup.modified ? new Date(res.backup.modified).toLocaleString() : null;
		const info = 'Path: ' + (res.path || '—') + (revTime ? '\nLast revision: ' + revTime : '');
		setInfo(info);
		$('#tje-file-status').text('File exists' + (state.writable ? ' • Writable' : ' • Read-only'));
	}

	function onImportClicked() {
		const input = el('input', { type: 'file', accept: 'application/json' });
		input.addEventListener('change', async () => {
			const file = input.files[0];
			if (!file) {
				return;
			}
			const text = await file.text();
			try {
				JSON.parse(text);
			} catch (e) {
				return notice('The imported file is not valid JSON.');
			}
			if (!confirm(TJE_DATA.i18n.overwrite_import)) {
				return;
			}
			state.cm.setValue(text);
			state.dirty = true;
			$('#tje-save').prop('disabled', false);
			validateJSON();
			debouncedSchemaValidation();
			updateSizeWarning();
		});
		input.click();
	}

	function onExportClicked() {
		const blob = new Blob([state.cm.getValue()], { type: 'application/json' });
		const a = el('a', { download: 'theme.json', href: URL.createObjectURL(blob) });
		document.body.appendChild(a);
		a.click();
		setTimeout(() => {
			URL.revokeObjectURL(a.href);
			a.remove();
		}, 0);
	}

	// Generic REST helper with nonce.
	async function api(path, body) {
		try {
			const res = await fetch(TJE_DATA.rest.base + path, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': TJE_DATA.rest.nonce
				},
				body: JSON.stringify(body || {})
			});
			const data = await res.json();
			if (!res.ok) {
				return { error: data && data.message ? data.message : 'Request failed' };
			}
			return data;
		} catch (e) {
			return { error: e.message || 'Network error' };
		}
	}

	function setInfo(text) {
		$('#tje-info').text(text);
	}

	function notice(text) {
		const n = $('#tje-warning');
		n.text(text);
		n.addClass('is-visible');
		setTimeout(() => n.removeClass('is-visible'), 4000);
	}

	// JSON validation — blocks save if invalid.
	function validateJSON() {
		const content = state.cm.getValue();
		let ok = true;
		try {
			JSON.parse(content);
		} catch (e) {
			ok = false;
		}
		if (!ok) {
			$('#tje-schema-status').text('JSON: invalid').addClass('tje-bad');
			$('#tje-save').prop('disabled', true);
		} else {
			$('#tje-schema-status').text('JSON: OK').removeClass('tje-bad');
		}
	}

	// Schema validation — warnings only.
	let schemaTimer = null;
	function debouncedSchemaValidation() {
		clearTimeout(schemaTimer);
		schemaTimer = setTimeout(runSchemaValidation, 500);
	}

	function updateSizeWarning() {
		const size = new Blob([state.cm.getValue()]).size;
		if (size > TJE_DATA.limits.maxBytes) {
			$('#tje-warning')
				.text('Large file (' + Math.round(size / 1024) + ' KB). Consider splitting settings.')
				.addClass('is-visible');
		}
	}

	function schemaUnavailable() {
		$('#tje-schema-status').text('Schema: unavailable').addClass('tje-bad');
		$('#tje-schema-warnings').text('—');
	}

	async function runSchemaValidation() {
		if (!state.ajv || !state.schema) {
			return schemaUnavailable();
		}
		let obj;
		try {
			obj = JSON.parse(state.cm.getValue());
		} catch (e) {
			return schemaUnavailable();
		}

		try {
			const validate = state.ajv.compile(state.schema);
			
			validate(obj);
			const warningCount = validate.errors ? validate.errors.length : 0;

			if (warningCount > 0) {
				$('#tje-schema-status')
					.text('Schema: ' + warningCount + ' warning' + (warningCount > 1 ? 's' : ''))
					.addClass('tje-bad');
				const messages = validate.errors
					.map((e) => (e.instancePath || '/') + ': ' + e.message)
					.join('\n');
				setInfo('Path: ' + (state.currentPath || '—'));
				$('#tje-schema-warnings').html(messages.replace(/\n/g, '<br>'));
			} else {
				$('#tje-schema-status').text('Schema: OK').removeClass('tje-bad');
				$('#tje-schema-warnings').text('—');
			}
		} catch (e) {
			schemaUnavailable();
		}
	}

	async function loadAjv() {
		// Try to get Ajv instance - it might be a constructor that needs instantiation
		let AjvClass = window.ajv7 || window.Ajv || window.ajv || null;
		
		if (AjvClass) {
			// Check if it's a constructor (has 'new' keyword behavior)
			if (typeof AjvClass === 'function') {
				try {
					// Configure Ajv with allowMatchingProperties to be less strict
					state.ajv = new AjvClass({
						allErrors: true,
						allowMatchingProperties: true
					});
				} catch (e) {
					// If constructor fails, try using it directly
					state.ajv = AjvClass;
				}
			} else {
				state.ajv = AjvClass;
			}
		} else {
			state.ajv = null;
		}
	}

	async function loadPinnedSchema() {
		try {
			const res = await fetch(TJE_DATA.schema.pinnedUrl, { cache: 'no-store' });
			if (!res.ok) {
				throw new Error('Local schema fetch failed: ' + res.status);
			}
			state.schema = await res.json();
		} catch (e) {
			state.schema = null;
		}
	}


})(jQuery);