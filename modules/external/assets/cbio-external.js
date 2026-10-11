(function () {
	'use strict';

	var data = window.CBIO_EXTERNAL || {};
	var i18n = data.i18n || {};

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
		body.append('nonce', data.nonce);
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

	function num(n) {
		return Number(n || 0).toLocaleString();
	}

	document.addEventListener('DOMContentLoaded', function () {
		var scanButton = document.getElementById('cbio-external-scan');
		var meta = document.getElementById('cbio-external-meta');
		var message = document.getElementById('cbio-external-message');

		function showMessage(type, textContent) {
			if (!message) return;
			message.className = 'cbio-regen-message ' + type;
			message.textContent = textContent;
			message.hidden = false;
		}

		if (scanButton) {
			scanButton.addEventListener('click', function () {
				scanButton.disabled = true;
				var first = true;
				function step() {
					var params = { action: 'cbio_external_scan' };
					if (first) params.restart = '1';
					first = false;
					post(params).then(function (json) {
						if (!json || !json.success) throw new Error();
						var d = json.data;
						meta.textContent = i18n.scanning.replace('%1$s', num(d.processed)).replace('%2$s', num(d.total));
						if (d.done) {
							window.location.reload();
							return;
						}
						step();
					}).catch(function () {
						scanButton.disabled = false;
						showMessage('cbio-important', i18n.error);
					});
				}
				step();
			});
		}

		var importButton = document.getElementById('cbio-external-import');
		if (!importButton) return;
		var all = document.getElementById('cbio-external-all');
		var selected = document.getElementById('cbio-external-selected');
		var progress = document.getElementById('cbio-external-progress');
		var bar = document.getElementById('cbio-external-bar');
		var text = document.getElementById('cbio-external-text');
		var count = document.getElementById('cbio-external-count');

		function boxes() {
			return Array.prototype.slice.call(document.querySelectorAll('.cbio-table .cbio-row-check:not(:disabled)'));
		}

		function refresh() {
			var checked = boxes().filter(function (cb) { return cb.checked; });
			selected.textContent = checked.length ? checked.length + '' : '';
			importButton.disabled = checked.length === 0;
			all.checked = checked.length > 0 && checked.length === boxes().length;
			all.indeterminate = checked.length > 0 && checked.length < boxes().length;
		}

		all.addEventListener('change', function () {
			boxes().forEach(function (cb) { cb.checked = all.checked; });
			refresh();
		});
		document.addEventListener('change', function (e) {
			if (e.target.classList && e.target.classList.contains('cbio-row-check')) refresh();
		});

		importButton.addEventListener('click', function () {
			var rows = boxes().filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.closest('tr'); });
			if (!rows.length) {
				showMessage('cbio-warning', i18n.select);
				return;
			}
			var total = rows.length;
			var processed = 0;
			var ok = 0;
			var failed = 0;
			importButton.disabled = true;
			progress.style.display = 'block';
			bar.style.width = '0';

			function next() {
				if (!rows.length) {
					importButton.disabled = false;
					showMessage(failed ? 'cbio-important' : 'cbio-approved', i18n.done.replace('%1$d', ok).replace('%2$d', failed));
					refresh();
					return;
				}
				var chunk = rows.splice(0, 2);
				post({ action: 'cbio_external_import', urls: chunk.map(function (tr) { return tr.getAttribute('data-url'); }) }).then(function (json) {
					if (!json || !json.success) throw new Error();
					json.data.results.forEach(function (res) {
						var tr = chunk.find(function (row) { return row.getAttribute('data-url') === res.url; });
						if (!tr) return;
						var status = tr.querySelector('.cbio-external-status');
						var cb = tr.querySelector('.cbio-row-check');
						if (res.ok) {
							ok++;
							cb.checked = false;
							cb.disabled = true;
							status.innerHTML = '<span class="cbio-badge cbio-badge--success"></span>';
							status.firstChild.textContent = i18n.imported;
							var img = tr.querySelector('img');
							if (img && res.newUrl) img.src = res.newUrl;
						} else {
							failed++;
							status.innerHTML = '<span class="cbio-badge cbio-badge--danger"></span>';
							status.firstChild.textContent = res.message;
						}
					});
					if (count) count.textContent = num(json.data.remaining);
					processed += chunk.length;
					bar.style.width = Math.round(processed / total * 100) + '%';
					text.textContent = i18n.importing.replace('%1$s', num(processed)).replace('%2$s', num(total));
					next();
				}).catch(function () {
					importButton.disabled = false;
					showMessage('cbio-important', i18n.error);
				});
			}
			next();
		});

		refresh();
	});
})();
