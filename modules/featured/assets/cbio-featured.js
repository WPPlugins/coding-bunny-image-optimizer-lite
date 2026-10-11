(function () {
	'use strict';

	var data = window.CBIO_FEATURED || {};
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

	document.addEventListener('DOMContentLoaded', function () {
		var start = document.getElementById('cbio-featured-start');
		var message = document.getElementById('cbio-featured-message');
		var progress = document.getElementById('cbio-featured-progress');
		var bar = document.getElementById('cbio-featured-bar');
		var text = document.getElementById('cbio-featured-text');
		var tbody = document.getElementById('cbio-featured-results');
		var wrap = document.getElementById('cbio-featured-results-wrap');
		var missing = document.getElementById('cbio-featured-missing');

		function show(type, content) {
			message.className = 'cbio-regen-message ' + type;
			message.textContent = content;
			message.hidden = false;
		}

		function addRow(res) {
			var tr = document.createElement('tr');
			var tdImg = document.createElement('td');
			tdImg.className = 'cbio-col-thumb';
			if (res.image) {
				var img = document.createElement('img');
				img.className = 'cbio-thumb';
				img.src = res.image;
				img.alt = '';
				tdImg.appendChild(img);
			} else {
				var empty = document.createElement('span');
				empty.className = 'cbio-thumb cbio-thumb--empty';
				tdImg.appendChild(empty);
			}
			var tdTitle = document.createElement('td');
			var a = document.createElement('a');
			a.href = res.edit || '#';
			a.target = '_blank';
			a.rel = 'noopener noreferrer';
			a.textContent = res.title || ('#' + res.id);
			tdTitle.appendChild(a);
			var tdSource = document.createElement('td');
			var badge = document.createElement('span');
			badge.className = 'cbio-badge ' + (res.ok ? 'cbio-badge--success' : 'cbio-badge--muted');
			badge.textContent = res.ok ? res.source : i18n.notFound;
			tdSource.appendChild(badge);
			tr.appendChild(tdImg);
			tr.appendChild(tdTitle);
			tr.appendChild(tdSource);
			tbody.appendChild(tr);
		}

		if (start) {
			start.addEventListener('click', function () {
				start.disabled = true;
				tbody.innerHTML = '';
				post({ action: 'cbio_featured_ids' }).then(function (json) {
					if (!json || !json.success) throw new Error();
					var queue = json.data.ids || [];
					var total = queue.length;
					var processed = 0;
					var ok = 0;
					var none = 0;
					if (!total) {
						show('cbio-approved', i18n.none);
						return;
					}
					show('cbio-info', i18n.running);
					progress.style.display = 'block';
					wrap.hidden = false;
					function next() {
						if (!queue.length) {
							show(ok ? 'cbio-approved' : 'cbio-warning', i18n.done.replace('%1$d', ok).replace('%2$d', none));
							if (missing) missing.textContent = Number(none).toLocaleString();
							start.disabled = none === 0;
							return;
						}
						var chunk = queue.splice(0, 5);
						post({ action: 'cbio_featured_batch', ids: chunk }).then(function (res) {
							if (!res || !res.success) throw new Error();
							res.data.results.forEach(function (r) {
								if (r.ok) { ok++; } else { none++; }
								addRow(r);
							});
							processed += chunk.length;
							bar.style.width = Math.round(processed / total * 100) + '%';
							text.textContent = i18n.progress.replace('%1$s', processed.toLocaleString()).replace('%2$s', total.toLocaleString());
							next();
						}).catch(function () {
							start.disabled = false;
							show('cbio-important', i18n.error);
						});
					}
					next();
				}).catch(function () {
					start.disabled = false;
					show('cbio-important', i18n.error);
				});
			});
		}

		var choose = document.getElementById('cbio-featured-choose');
		var clear = document.getElementById('cbio-featured-clear');
		var input = document.getElementById('cbio-featured-fallback');
		var preview = document.getElementById('cbio-featured-fallback-preview');
		var frame = null;
		if (choose && window.wp && wp.media) {
			choose.addEventListener('click', function () {
				if (!frame) {
					frame = wp.media({ title: i18n.choose, button: { text: i18n.use }, library: { type: 'image' }, multiple: false });
					frame.on('select', function () {
						var att = frame.state().get('selection').first().toJSON();
						input.value = att.id;
						var url = (att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url);
						preview.innerHTML = '';
						var img = document.createElement('img');
						img.src = url;
						img.alt = '';
						preview.appendChild(img);
						clear.hidden = false;
					});
				}
				frame.open();
			});
		}
		if (clear) {
			clear.addEventListener('click', function () {
				input.value = '0';
				preview.innerHTML = '';
				clear.hidden = true;
			});
		}
	});
})();
