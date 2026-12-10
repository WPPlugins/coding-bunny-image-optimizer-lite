(function () {
	'use strict';

	var data = window.CBIC_UNUSED || {};
	var i18n = data.i18n || {};

	function num(n) {
		return Number(n || 0).toLocaleString();
	}

	function post(params) {
		var body = new URLSearchParams();
		Object.keys(params).forEach(function (key) {
			var value = params[key];
			if (Array.isArray(value)) {
				value.forEach(function (v) { body.append(key + '[]', v); });
			} else {
				body.append(key, value);
			}
		});
		body.append('nonce', data.nonce || '');
		return fetch(data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).then(function (resp) {
			if (!resp.ok) throw new Error(resp.status);
			return resp.json();
		});
	}

	function initBulk(root) {
		var type = root.getAttribute('data-type') || 'unused';

		var total = parseInt(root.getAttribute('data-total'), 10) || 0;
		var checkAll = root.querySelector('.cbio-check-all');
		var counter = root.querySelector('.cbio-selected-count');
		var deleteButton = root.querySelector('.cbio-delete-button');
		var keepButton = root.querySelector('.cbio-keep-button');
		var scope = root.querySelector('.cbio-select-scope');
		var progress = root.querySelector('.cbio-bulk-progress');
		var bar = progress ? progress.querySelector('.cbio-progress-bar') : null;
		var text = progress ? progress.querySelector('.cbio-progress-text') : null;
		var message = root.querySelector('.cbio-bulk-message');
		var allMode = false;

		function boxes() {
			return Array.prototype.slice.call(root.querySelectorAll('.cbio-row-check'));
		}

		function checked() {
			return boxes().filter(function (cb) { return cb.checked; });
		}

		function showMessage(type, content) {
			if (!message) return;
			message.className = 'cbio-regen-message cbio-bulk-message ' + type;
			message.textContent = content;
			message.hidden = false;
		}

		function refresh() {
			var list = boxes();
			var sel = checked();
			list.forEach(function (cb) {
				var item = cb.closest('tr, .cbio-grid-item');
				if (item) item.classList.toggle('is-selected', cb.checked);
			});
			if (allMode && sel.length !== list.length) {
				allMode = false;
			}
			var count = allMode ? total : sel.length;
			if (counter) counter.textContent = count ? (i18n.selected || '%s selected').replace('%s', num(count)) : '';
			if (deleteButton) deleteButton.disabled = count === 0;
			if (keepButton) keepButton.disabled = count === 0;
			if (checkAll) {
				checkAll.checked = list.length > 0 && sel.length === list.length;
				checkAll.indeterminate = sel.length > 0 && sel.length < list.length;
			}
			if (scope) {
				var pageFull = list.length > 0 && sel.length === list.length;
				scope.hidden = !pageFull;
				scope.querySelector('.cbio-scope-page').hidden = allMode;
				scope.querySelector('.cbio-scope-all').hidden = !allMode;
			}
		}

		if (checkAll) checkAll.addEventListener('change', function () {
			boxes().forEach(function (cb) { cb.checked = checkAll.checked; });
			if (!checkAll.checked) allMode = false;
			refresh();
		});

		root.addEventListener('change', function (e) {
			if (e.target.classList.contains('cbio-row-check')) refresh();
		});

		root.addEventListener('click', function (e) {
			var runAll = e.target.closest('.cbio-run-all');
			if (runAll) {
				allMode = true;
				run(runAll.getAttribute('data-mode') || 'delete');
				return;
			}
			if (e.target.closest('.cbio-select-every')) {
				allMode = true;
				refresh();
				return;
			}
			if (e.target.closest('.cbio-select-clear')) {
				allMode = false;
				boxes().forEach(function (cb) { cb.checked = false; });
				refresh();
				return;
			}
			var tr = e.target.closest('tbody tr');
			if (tr && !e.target.closest('a, input, button, label')) {
				var cb = tr.querySelector('.cbio-row-check');
				if (cb) {
					cb.checked = !cb.checked;
					refresh();
				}
			}
		});

		function collectIds() {
			if (!allMode) {
				return Promise.resolve(checked().map(function (cb) { return parseInt(cb.value, 10); }));
			}
			showMessage('cbio-info', i18n.loading);
			return post({ action: 'cbic_bulk_ids', type: type, month: root.getAttribute('data-month') || '', search: root.getAttribute('data-search') || '' }).then(function (json) {
				if (!json || !json.success) throw new Error();
				return json.data.ids || [];
			});
		}

		function run(mode) {
			var count = allMode ? total : checked().length;
			var question = mode === 'keep' ? i18n.confirmKeep : ({ orphan: i18n.confirmDeleteFiles, missing: i18n.confirmRemoveEntries, duplicate: i18n.confirmDeleteCopies }[type] || i18n.confirmDelete);
			if (!window.confirm(question.replace('%s', num(count)))) return;

			if (deleteButton) deleteButton.disabled = true;
			if (keepButton) keepButton.disabled = true;
			Array.prototype.forEach.call(root.querySelectorAll('.cbio-run-all'), function (b) { b.disabled = true; });
			collectIds().then(function (ids) {
				var queue = ids.slice();
				var all = queue.length;
				var processed = 0;
				var done = 0;
				var skipped = 0;
				if (progress) progress.style.display = 'block';
				function next() {
					if (!queue.length) {
						var summary = mode === 'keep' ? i18n.kept.replace('%s', num(done)) : '';
						if (skipped) summary += (summary ? ' ' : '') + i18n.skipped.replace('%s', num(skipped));
						try { if (summary) sessionStorage.setItem('cbic_unused_result', summary); } catch (e) {}
						var target = root.getAttribute('data-return');
						if (mode !== 'keep') target += (target.indexOf('?') === -1 ? '?' : '&') + 'deleted=' + done;
						window.location.href = target;
						return;
					}
					var chunk = queue.splice(0, 25);
					post({ action: 'cbic_bulk_batch', type: type, mode: mode, ids: chunk }).then(function (json) {
						if (!json || !json.success) throw new Error();
						done += json.data.done;
						skipped += json.data.skipped || 0;
						processed += chunk.length;
						if (bar) bar.style.width = Math.round(processed / all * 100) + '%';
						if (text) text.textContent = (mode === 'keep' ? i18n.keeping : i18n.deleting).replace('%1$s', num(processed)).replace('%2$s', num(all));
						next();
					}).catch(function () {
						showMessage('cbio-important', i18n.error);
					});
				}
				showMessage('cbio-info', (mode === 'keep' ? i18n.keeping : i18n.deleting).replace('%1$s', '0').replace('%2$s', num(all)));
				next();
			}).catch(function () {
				showMessage('cbio-important', i18n.error);
				refresh();
			});
		}

		if (deleteButton) deleteButton.addEventListener('click', function () { run('delete'); });
		if (keepButton) keepButton.addEventListener('click', function () { run('keep'); });

		try {
			var stored = sessionStorage.getItem('cbic_unused_result');
			if (stored) {
				sessionStorage.removeItem('cbic_unused_result');
				showMessage('cbio-approved', stored);
			}
		} catch (e) {}

		refresh();
	}

	document.addEventListener('DOMContentLoaded', function () {
		Array.prototype.forEach.call(document.querySelectorAll('.cbio-bulk-form'), initBulk);
	});
})();
