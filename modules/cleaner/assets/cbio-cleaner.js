(function () {
	'use strict';

	var data = window.CBIC_CLEANER || {};
	var i18n = data.i18n || {};

	function text(key, fallback) {
		return i18n[key] || fallback;
	}

	function initForm(form) {
		var checkAll = form.querySelector('.cbio-check-all');
		var counter = form.querySelector('.cbio-selected-count');
		var button = form.querySelector('.cbio-delete-button');
		var rows = function () {
			return Array.prototype.slice.call(form.querySelectorAll('.cbio-row-check'));
		};

		function refresh() {
			var all = rows();
			var checked = all.filter(function (cb) { return cb.checked; });
			all.forEach(function (cb) {
				var tr = cb.closest('tr');
				if (tr) tr.classList.toggle('is-selected', cb.checked);
			});
			if (counter) {
				counter.textContent = checked.length ? text('selected', '%d selected').replace('%d', checked.length) : '';
			}
			if (button) button.disabled = checked.length === 0;
			if (checkAll) {
				checkAll.checked = all.length > 0 && checked.length === all.length;
				checkAll.indeterminate = checked.length > 0 && checked.length < all.length;
			}
		}

		if (checkAll) {
			checkAll.addEventListener('change', function () {
				rows().forEach(function (cb) { cb.checked = checkAll.checked; });
				refresh();
			});
		}

		form.addEventListener('change', function (e) {
			if (e.target.classList.contains('cbio-row-check')) refresh();
		});

		form.addEventListener('click', function (e) {
			var tr = e.target.closest('tbody tr');
			if (!tr || e.target.closest('a, input, button, label')) return;
			var cb = tr.querySelector('.cbio-row-check');
			if (!cb) return;
			cb.checked = !cb.checked;
			refresh();
		});

		var selectCopies = form.querySelector('.cbio-select-copies');
		if (selectCopies) {
			selectCopies.addEventListener('click', function () {
				rows().forEach(function (cb) {
					var tr = cb.closest('tr');
					cb.checked = !!tr && tr.getAttribute('data-keep') !== '1' && tr.getAttribute('data-used') !== '1';
				});
				refresh();
			});
		}

		form.addEventListener('submit', function (e) {
			var checked = rows().filter(function (cb) { return cb.checked; });
			if (!checked.length) {
				e.preventDefault();
				return;
			}
			var inUse = checked.some(function (cb) {
				var tr = cb.closest('tr');
				return tr && tr.getAttribute('data-used') === '1';
			});
			if (inUse && !window.confirm(text('confirmInUse', 'Some of the selected images are in use. Continue?'))) {
				e.preventDefault();
				return;
			}
			if (!window.confirm(text('confirm', 'Delete %d selected items?').replace('%d', checked.length))) {
				e.preventDefault();
			}
		});

		refresh();
	}

	document.addEventListener('DOMContentLoaded', function () {
		Array.prototype.forEach.call(document.querySelectorAll('.cbio-results-form'), initForm);

		Array.prototype.forEach.call(document.querySelectorAll('.cbio-scan-form[data-chunked]'), function (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				var button = form.querySelector('.cbio-scan-button');
				var meta = form.querySelector('.cbio-scan-meta');
				var label = button ? button.querySelector('.cbio-scan-label') : null;
				var type = form.getAttribute('data-chunked');
				var first = true;
				if (button) {
					button.disabled = true;
					button.classList.add('is-busy');
				}
				if (label) label.textContent = text('scanning', 'Scanning…');

				function step() {
					var body = new URLSearchParams();
					body.append('action', 'cbic_scan_step');
					body.append('nonce', data.scanNonce || '');
					body.append('type', type);
					if (first) body.append('restart', '1');
					first = false;
					fetch(data.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: body.toString()
					}).then(function (resp) {
						if (!resp.ok) throw new Error(resp.status);
						return resp.json();
					}).then(function (json) {
						if (!json || !json.success) throw new Error();
						var d = json.data;
						if (meta) {
							if (d.phase === 'usage') {
								meta.textContent = text('scanUsage', 'Looking for the content that uses the images…');
							} else if (d.phase === 'hash' && d.step) {
								meta.textContent = text('scanCompare', '%1$s of %2$s').replace('%1$s', Number(d.step[0]).toLocaleString()).replace('%2$s', Number(d.step[1]).toLocaleString());
							} else {
								meta.textContent = text('scanProgress', '%1$s of %2$s').replace('%1$s', Number(d.processed).toLocaleString()).replace('%2$s', Number(d.total).toLocaleString());
							}
						}
						if (d.done) {
							window.location.href = form.getAttribute('data-done-url');
							return;
						}
						step();
					}).catch(function () {
						first = false;
						if (button) {
							button.disabled = false;
							button.classList.remove('is-busy');
						}
						if (label) label.textContent = text('scanning', 'Scanning…');
						if (meta) meta.textContent = text('scanError', 'The scan stopped because of an error.');
						form.setAttribute('data-resume', '1');
					});
				}
				if (form.getAttribute('data-resume') === '1') {
					first = false;
				}
				step();
			});
		});

		Array.prototype.forEach.call(document.querySelectorAll('.cbio-scan-form:not([data-chunked])'), function (form) {
			form.addEventListener('submit', function () {
				var button = form.querySelector('.cbio-scan-button');
				if (!button) return;
				button.classList.add('is-busy');
				button.setAttribute('aria-busy', 'true');
				var label = button.querySelector('.cbio-scan-label');
				if (label) label.textContent = text('scanning', 'Scanning…');
				setTimeout(function () { button.disabled = true; }, 0);
			});
		});
	});
})();
