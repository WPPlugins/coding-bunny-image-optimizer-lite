(function () {
	'use strict';

	var data = window.CBIO_REGEN || {};
	var i18n = data.i18n || {};
	var state = { ids: [], missingIds: [], thumbs: 0, counted: false };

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

	function format(n) {
		return Number(n || 0).toLocaleString();
	}

	document.addEventListener('DOMContentLoaded', function () {
		var form = document.getElementById('cbio-regen-form');
		if (!form) return;
		var button = document.getElementById('cbio-regen-start');
		var progress = document.getElementById('cbio-regen-progress');
		var bar = document.getElementById('cbio-regen-bar');
		var text = document.getElementById('cbio-regen-text');
		var message = document.getElementById('cbio-regen-message');
		var errorsList = document.getElementById('cbio-regen-errors');
		var missingImages = document.getElementById('cbio-regen-missing-images');
		var missingThumbs = document.getElementById('cbio-regen-missing-thumbs');

		function showMessage(type, textContent) {
			message.className = 'cbio-regen-message ' + type;
			message.textContent = textContent;
			message.hidden = false;
		}

		function count(silent) {
			button.disabled = true;
			if (!silent) showMessage('cbio-info', i18n.counting);
			return post({ action: 'cbio_regen_count' }).then(function (json) {
				if (!json || !json.success) throw new Error();
				state.ids = json.data.ids || [];
				state.missingIds = json.data.missingIds || [];
				state.thumbs = json.data.thumbs || 0;
				state.counted = true;
				missingImages.textContent = format(state.missingIds.length);
				missingThumbs.textContent = format(state.thumbs);
				if (!silent) message.hidden = true;
				button.disabled = false;
			}).catch(function () {
				missingImages.textContent = '–';
				missingThumbs.textContent = '–';
				if (!silent) showMessage('cbio-important', i18n.error);
				button.disabled = false;
			});
		}

		count();

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var mode = form.querySelector('input[name="mode"]:checked').value;
			var cleanup = form.querySelector('input[name="cleanup"]').checked;
			if (mode === 'all' && !window.confirm(i18n.confirm)) return;

			var queue = (mode === 'all' || cleanup ? state.ids : state.missingIds).slice();
			var total = queue.length;
			if (!total) {
				showMessage('cbio-approved', mode === 'all' ? i18n.none : i18n.noMissing);
				return;
			}

			var processed = 0;
			var done = 0;
			var failed = 0;
			button.disabled = true;
			errorsList.innerHTML = '';
			progress.style.display = 'block';
			bar.style.width = '0';
			text.textContent = i18n.progress.replace('%1$d', 0).replace('%2$d', format(total));
			showMessage('cbio-info', i18n.running);

			function finish() {
				button.disabled = false;
				if (failed) {
					showMessage('cbio-important', i18n.doneErrors.replace('%1$d', failed));
				} else {
					showMessage('cbio-approved', i18n.done.replace('%1$d', done).replace('%2$d', failed));
				}
				count(true);
			}

			function next() {
				if (!queue.length) {
					finish();
					return;
				}
				var chunk = queue.splice(0, 5);
				post({ action: 'cbio_regen_batch', ids: chunk, mode: mode, cleanup: cleanup ? '1' : '' }).then(function (res) {
					if (!res || !res.success) throw new Error();
					done += res.data.done;
					(res.data.errors || []).forEach(function (err) {
						failed++;
						var li = document.createElement('li');
						li.textContent = '#' + err.id + ' ' + (err.title || '') + ': ' + err.message;
						errorsList.appendChild(li);
					});
					processed += chunk.length;
					bar.style.width = Math.round(processed / total * 100) + '%';
					text.textContent = i18n.progress.replace('%1$d', format(processed)).replace('%2$d', format(total));
					next();
				}).catch(function () {
					button.disabled = false;
					showMessage('cbio-important', i18n.error);
				});
			}
			next();
		});
	});
})();
