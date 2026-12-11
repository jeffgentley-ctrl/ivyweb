/* Ivy DB Compare - front-end script */
(function () {
	'use strict';

	const $ = (id) => document.getElementById(id);
	const form = $('ivydbc-form');
	if (!form) return;
	const goBtn = $('ivydbc-go');
	const exportBtn = $('ivydbc-export');
	const sqlBtn = $('ivydbc-sql');
	const dirSel = $('ivydbc-dir');
	const statusEl = $('ivydbc-status');
	const progress = $('ivydbc-progress');
	const results = $('ivydbc-results');
	const banner = $('ivydbc-banner');
	const STORE = 'ivydbc-connections';
	const SKIP = (IVYDBC.skip || []).map((t) => t.toLowerCase());
	const IGNORE = (IVYDBC.ignore || []).map((t) => t.toLowerCase());
	const ANCHOR = String(IVYDBC.anchor || 'Customers');

	/* Customers decides whether A and B are copies of one database. */
	function verdict() {
		const r = dataRows.find((x) => x.table.toLowerCase() === ANCHOR.toLowerCase());
		if (!r || (r.status !== 'Same' && r.status !== 'Different')) return { kind: 'unknown', row: r };
		if (r.status === 'Same') return { kind: 'same', row: r };
		return { kind: r.separate ? 'separate' : 'related', row: r };
	}

	let schemaRows = [];
	let dataRows = [];
	let selected = new Set();
	let running = false;

	/* ---------- remember connection fields (never passwords) ---------- */
	try {
		const saved = JSON.parse(localStorage.getItem(STORE) || '{}');
		Object.keys(saved).forEach((name) => {
			const el = form.elements[name];
			if (el && !name.includes('password')) el.value = saved[name];
		});
	} catch (e) { /* ignore */ }

	function saveFields() {
		const out = {};
		Array.from(form.elements).forEach((el) => {
			if (el.name && !el.name.includes('password')) out[el.name] = el.value;
		});
		try { localStorage.setItem(STORE, JSON.stringify(out)); } catch (e) { /* ignore */ }
	}

	/* ---------- helpers ---------- */
	function setStatus(text, kind) {
		statusEl.textContent = text;
		statusEl.className = 'ivydbc-status' + (kind ? ' is-' + kind : '');
	}

	function connFields() {
		return Array.from(form.elements).filter((el) => el.name && /^[ab]\[/.test(el.name));
	}

	async function post(step, extra) {
		const body = new URLSearchParams();
		body.append('action', 'ivydbc');
		body.append('nonce', IVYDBC.nonce);
		body.append('step', step);
		connFields().forEach((el) => body.append(el.name, el.value));
		Object.keys(extra || {}).forEach((k) => body.append(k, extra[k]));

		const res = await fetch(IVYDBC.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
		let json;
		try {
			json = await res.json();
		} catch (e) {
			throw new Error('Server error (HTTP ' + res.status + '). The request may have timed out.');
		}
		if (!json.success) throw new Error((json.data && json.data.message) || 'Request failed.');
		return json.data;
	}

	function el(tag, attrs, text) {
		const e = document.createElement(tag);
		Object.keys(attrs || {}).forEach((k) => e.setAttribute(k, attrs[k]));
		if (text !== undefined && text !== null) e.textContent = text;
		return e;
	}

	function buildTable(table, headers, rows, rowClass) {
		table.textContent = '';
		const thead = el('thead');
		const htr = el('tr');
		headers.forEach((h) => htr.appendChild(el('th', {}, h)));
		thead.appendChild(htr);
		table.appendChild(thead);
		const tbody = el('tbody');
		rows.forEach((r) => {
			const tr = el('tr', { class: rowClass ? rowClass(r) : '' });
			r.forEach((c) => {
				const td = el('td', {}, c === null ? 'NULL' : String(c));
				if (c === null) td.className = 'ivydbc-null';
				tr.appendChild(td);
			});
			tbody.appendChild(tr);
		});
		table.appendChild(tbody);
	}

	function csv(rows) {
		return rows.map((r) => r.map((v) => {
			const s = v === null || v === undefined ? '' : String(v);
			return /[",\r\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
		}).join(',')).join('\r\n');
	}

	function download(name, text) {
		const blob = new Blob(['﻿' + text], { type: 'text/csv;charset=utf-8' });
		const a = el('a', { href: URL.createObjectURL(blob), download: name });
		document.body.appendChild(a);
		a.click();
		setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
	}

	/* ---------- tabs ---------- */
	function showTab(name) {
		document.querySelectorAll('.ivydbc .ivydbc-tabbtn').forEach((t) => t.classList.toggle('is-active', t.dataset.tab === name));
		document.querySelectorAll('.ivydbc-tab').forEach((p) => { p.hidden = p.dataset.tab !== name; });
	}
	document.querySelectorAll('.ivydbc .ivydbc-tabbtn').forEach((tab) => {
		tab.addEventListener('click', () => showTab(tab.dataset.tab));
	});

	/* ---------- what a table needs, for the chosen direction ---------- */
	function plan(r) {
		const dir = dirSel.value;
		const src = dir === 'b2a' ? 'b' : 'a';
		const tgt = dir === 'b2a' ? 'a' : 'b';
		const T = tgt.toUpperCase();
		if (r.status === 'Program table') return { kind: 'skip', text: 'Program table (skipped)', insertable: false };
		if (r.status === 'Ignored') return { kind: 'skip', text: 'Ignored', insertable: false };
		if (r.status === 'Same') return { kind: 'same', text: 'Same', insertable: false };
		if (r.status !== 'Different') return { kind: 'error', text: r.status, insertable: false };
		if (r.separate) return { kind: 'separate', text: 'No matching rows - review by hand (not copied)', insertable: false };

		const missing = r['only_' + src];
		const clash = r['clash_' + tgt];
		const edited = r['edited_' + tgt];
		const extra = r['only_' + tgt];
		const copied = r['copied_' + tgt];
		const canNew = r['new_ids_' + tgt];
		const parts = [];
		if (missing) parts.push(missing + ' missing in ' + T + ' - insert');
		if (clash) parts.push(canNew ? clash + ' ID clash - insert with new ID' : clash + ' ID clash - fix by hand (no auto ID)');
		if (edited) parts.push(edited + ' edited - not copied');
		if (extra) parts.push(extra + ' only in ' + T + ' - left alone');
		if (copied) parts.push(copied + ' already copied');
		if (r.cols_differ) parts.push('columns differ');
		const blocked = verdict().kind === 'separate';
		const insertable = !blocked && (missing > 0 || (clash > 0 && canNew));
		if (blocked) return { kind: 'note', text: 'Not copied - separate databases', insertable: false };
		return {
			kind: insertable ? 'copy' : 'note',
			text: parts.length ? parts.join(' · ') : 'Different - nothing to copy',
			insertable,
		};
	}

	function resetSelection() {
		selected = new Set(dataRows.filter((r) => plan(r).insertable).map((r) => r.table));
	}

	/* ---------- rendering ---------- */
	function renderSchema() {
		const tab = $('ivydbc-schema-tab');
		tab.hidden = schemaRows.length === 0;
		tab.textContent = 'Schema issues (' + schemaRows.length + ')';
		buildTable($('ivydbc-schema'), ['Difference', 'Table', 'Column', 'A', 'B'], schemaRows,
			(r) => (r[0].indexOf('only') !== -1 ? 'is-diff' : 'is-warn'));
	}

	function renderBanner() {
		const v = verdict();
		const noMatch = dataRows.filter((r) => r.status === 'Different' && r.separate &&
			r.table.toLowerCase() !== ANCHOR.toLowerCase());
		const lines = [];
		let cls = '';
		if (v.kind === 'separate') {
			cls = 'is-error';
			const r = v.row;
			lines.push(['These are separate databases. ', 'None of the ' + ANCHOR + ' records match between A (' + r.rows_a +
				' rows) and B (' + r.rows_b + ' rows). There is nothing to copy - check you are comparing the right two databases.']);
		} else if (v.kind === 'same' || v.kind === 'related') {
			cls = 'is-ok';
			const r = v.row;
			lines.push(['Same database. ', v.kind === 'same'
				? ANCHOR + ' records are identical in A and B (' + r.rows_a + ' rows).'
				: ANCHOR + ' records match' + (r.last_match ? ' through ' + (r.pk_name || 'ID') + ' ' + r.last_match : '') +
					' (' + r.matched + ' matching; A has ' + r.rows_a + ', B has ' + r.rows_b + ').']);
			if (noMatch.length) {
				cls = 'is-warn';
				lines.push(['', noMatch.length + ' table(s) have no matching rows and will not be copied - review by hand: ' + noMatch.map((r) => r.table).join(', ') + '.']);
			}
		} else {
			cls = 'is-warn';
			lines.push(['', 'Could not check the ' + ANCHOR + ' table (it is not in both databases), so check that these are copies of the same database before running any script.']);
		}
		if (schemaRows.length) {
			lines.push(['', schemaRows.length + ' schema issue(s) found - see the Schema issues tab.']);
			if (cls === 'is-ok') cls = 'is-warn';
		}
		banner.textContent = '';
		banner.className = 'ivydbc-banner ' + cls;
		lines.forEach((l, i) => {
			if (i) banner.appendChild(el('br'));
			if (l[0]) banner.appendChild(el('strong', {}, l[0]));
			banner.appendChild(document.createTextNode(l[1]));
		});
		banner.hidden = lines.length === 0;
	}

	function renderData() {
		const onlyDiff = $('ivydbc-onlydiff').checked;
		const table = $('ivydbc-datatable');
		table.textContent = '';
		const thead = el('thead');
		const htr = el('tr');
		['', 'Table', 'Rows A', 'Rows B', 'Matching', 'What to do'].forEach((h) => htr.appendChild(el('th', {}, h)));
		thead.appendChild(htr);
		table.appendChild(thead);
		const tbody = el('tbody');

		dataRows.forEach((r) => {
			const p = plan(r);
			if (onlyDiff && (p.kind === 'same' || p.kind === 'skip')) return;
			const tr = el('tr', { class: 'is-' + p.kind });

			const tdc = el('td', { class: 'ivydbc-cb' });
			if (p.insertable) {
				const cb = el('input', { type: 'checkbox', 'aria-label': 'Include ' + r.table });
				cb.checked = selected.has(r.table);
				cb.addEventListener('change', () => {
					if (cb.checked) selected.add(r.table); else selected.delete(r.table);
					updateSqlBtn();
				});
				tdc.appendChild(cb);
			}
			tr.appendChild(tdc);

			const tdn = el('td');
			if (r.status === 'Different') {
				const link = el('button', { type: 'button', class: 'ivydbc-link' }, r.table);
				link.addEventListener('click', () => { if (!running) loadRows(r.table); });
				tdn.appendChild(link);
			} else {
				tdn.textContent = r.table;
			}
			tr.appendChild(tdn);
			tr.appendChild(el('td', {}, r.rows_a === undefined ? '' : String(r.rows_a)));
			tr.appendChild(el('td', {}, r.rows_b === undefined ? '' : String(r.rows_b)));
			tr.appendChild(el('td', {}, r.status === 'Different' ? r.matched + ' of ' + r.shared : ''));
			tr.appendChild(el('td', {}, p.text));
			tbody.appendChild(tr);
		});
		table.appendChild(tbody);
		updateSqlBtn();
	}

	function updateSqlBtn() {
		const n = dataRows.filter((r) => selected.has(r.table) && plan(r).insertable).length;
		sqlBtn.disabled = running || n === 0;
		sqlBtn.textContent = n ? 'Download SQL script (' + n + ' table' + (n === 1 ? '' : 's') + ')' : 'Download SQL script';
	}

	$('ivydbc-onlydiff').addEventListener('change', renderData);
	dirSel.addEventListener('change', () => { resetSelection(); renderData(); });

	async function loadRows(table) {
		const box = $('ivydbc-rows');
		box.textContent = '';
		box.appendChild(el('h3', {}, 'Rows that differ: ' + table));
		const info = el('p', { class: 'ivydbc-hint' }, 'Loading rows…');
		box.appendChild(info);
		box.scrollIntoView({ behavior: 'smooth', block: 'start' });
		try {
			const d = await post('rows', { table });
			info.textContent = d.note + '. Showing up to ' + d.max + ' rows per group.';
			if (!d.rows.length) {
				box.appendChild(el('p', {}, 'No differing rows to show.'));
				return;
			}
			const exp = el('button', { type: 'button', class: 'ivydbc-btn' }, 'Export these rows (CSV)');
			exp.addEventListener('click', () => {
				const out = [['Status', 'Changed columns'].concat(d.cols)];
				d.rows.forEach((r) => out.push([r.status, r.changed].concat(r.values)));
				download(table + '_row_diff.csv', csv(out));
			});
			box.appendChild(el('p')).appendChild(exp);

			const wrap = el('div', { class: 'ivydbc-scroll' });
			const t = el('table', { class: 'ivydbc-table' });
			wrap.appendChild(t);
			box.appendChild(wrap);
			buildTable(t, ['Status', 'Changed columns'].concat(d.cols),
				d.rows.map((r) => [r.status, r.changed].concat(r.values)),
				(r) => (/\(B\)|in B/.test(r[0]) ? 'is-side-b' : 'is-side-a'));
		} catch (e) {
			info.textContent = 'Error: ' + e.message;
			info.className = 'ivydbc-error';
		}
	}

	/* ---------- compare ---------- */
	form.addEventListener('submit', async (ev) => {
		ev.preventDefault();
		if (running) return;
		running = true;
		saveFields();
		goBtn.disabled = true;
		exportBtn.disabled = true;
		schemaRows = [];
		dataRows = [];
		selected = new Set();
		banner.hidden = true;
		$('ivydbc-rows').textContent = '';
		results.hidden = true;
		progress.hidden = true;

		try {
			setStatus('Connecting and reading tables…');
			const s = await post('schema');
			schemaRows = s.schema;
			renderSchema();
			showTab('data');
			results.hidden = false;

			results.classList.remove('is-separate');
			// Check the Customers table first: if no records match, these are two
			// different databases and there is nothing to copy - stop here.
			let tables = s.tables;
			const anchorName = tables.find((t) => t.toLowerCase() === ANCHOR.toLowerCase());
			if (anchorName) {
				setStatus('Checking ' + anchorName + ' first…');
				try {
					dataRows.push(await post('table', { table: anchorName }));
				} catch (e) {
					dataRows.push({ table: anchorName, status: 'Error: ' + e.message });
				}
				tables = tables.filter((t) => t !== anchorName);
				if (verdict().kind === 'separate') {
					results.classList.add('is-separate');
					renderBanner();
					showTab(schemaRows.length ? 'schema' : 'data');
					setStatus('Stopped: the ' + anchorName + ' records do not match, so these are separate databases. Nothing else was compared.', 'error');
					return;
				}
			}
			progress.hidden = false;
			progress.max = Math.max(tables.length, 1);
			progress.value = 0;
			for (let i = 0; i < tables.length; i++) {
				const t = tables[i];
				if (SKIP.indexOf(t.toLowerCase()) !== -1) {
					dataRows.push({ table: t, status: 'Program table' });
				} else if (IGNORE.indexOf(t.toLowerCase()) !== -1) {
					dataRows.push({ table: t, status: 'Ignored' });
				} else {
					setStatus('Comparing ' + (i + 1) + ' / ' + tables.length + ': ' + t);
					try {
						dataRows.push(await post('table', { table: t }));
					} catch (e) {
						dataRows.push({ table: t, status: 'Error: ' + e.message });
					}
				}
				progress.value = i + 1;
				if (i % 5 === 4 || i === tables.length - 1) renderData();
			}

			resetSelection();
			renderData();
			renderBanner();
			const nDiff = dataRows.filter((r) => r.status === 'Different').length;
			const nCopy = selected.size;
			setStatus('Done. ' + nDiff + ' of ' + dataRows.length + ' tables differ' +
				(nCopy ? '; ' + nCopy + ' have rows to copy ' + dirSel.options[dirSel.selectedIndex].text + '.' : '.'), 'done');
			exportBtn.disabled = false;
		} catch (e) {
			setStatus('Failed: ' + e.message, 'error');
		} finally {
			running = false;
			goBtn.disabled = false;
			progress.hidden = true;
			updateSqlBtn();
		}
	});

	/* ---------- SQL script download (form post, streamed by the server) ---------- */
	sqlBtn.addEventListener('click', () => {
		const tables = dataRows.filter((r) => selected.has(r.table) && plan(r).insertable).map((r) => r.table);
		if (!tables.length) return;
		const f = el('form', { method: 'POST', action: IVYDBC.ajaxUrl, style: 'display:none' });
		const add = (name, value) => { const i = el('input', { type: 'hidden', name }); i.value = value; f.appendChild(i); };
		add('action', 'ivydbc_sql');
		add('nonce', IVYDBC.nonce);
		add('dir', dirSel.value);
		connFields().forEach((e) => add(e.name, e.value));
		tables.forEach((t) => add('tables[]', t));
		document.body.appendChild(f);
		f.submit();
		setTimeout(() => f.remove(), 1000);
		setStatus('Building the SQL script for ' + tables.length + ' table(s)… the download will start when it is ready. Review it, then run it in HeidiSQL against the "into" database.', 'done');
	});

	/* ---------- report ---------- */
	exportBtn.addEventListener('click', () => {
		const a = form.elements['a[host]'].value + '/' + form.elements['a[database]'].value;
		const b = form.elements['b[host]'].value + '/' + form.elements['b[database]'].value;
		const out = [['A: ' + a, 'B: ' + b, 'Direction: ' + dirSel.options[dirSel.selectedIndex].text], [],
			['DATA'], ['Table', 'Rows A', 'Rows B', 'Matching', 'What to do']]
			.concat(dataRows.map((r) => [r.table, r.rows_a, r.rows_b,
				r.status === 'Different' ? r.matched + ' of ' + r.shared : '', plan(r).text]))
			.concat([[], ['SCHEMA'], ['Difference', 'Table', 'Column', 'A', 'B']])
			.concat(schemaRows);
		download('db_compare_report.csv', csv(out));
	});
})();
