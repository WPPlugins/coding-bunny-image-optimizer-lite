(function () {
	'use strict';

	var data = window.CBIO_RENAMER || {};
	var i18n = data.i18n || {};

	function rename(wrap) {
		var input = wrap.querySelector('.cbio-rename-input');
		var button = wrap.querySelector('.cbio-rename-button');
		var status = wrap.querySelector('.cbio-rename-status');
		if (!input || !button) return;
		button.disabled = true;
		status.textContent = i18n.renaming || '';
		var body = new URLSearchParams();
		body.append('action', 'cbio_rename_attachment');
		body.append('id', wrap.getAttribute('data-id'));
		body.append('nonce', wrap.getAttribute('data-nonce'));
		body.append('name', input.value);
		fetch(data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).then(function (resp) {
			return resp.json();
		}).then(function (json) {
			button.disabled = false;
			if (!json || !json.success) {
				status.textContent = (json && json.data && json.data.message) || i18n.error;
				return;
			}
			status.textContent = json.data.message;
			input.value = json.data.name.replace(/\.[^.]+$/, '');
			var id = parseInt(wrap.getAttribute('data-id'), 10);
			if (window.wp && wp.media && wp.media.attachment) {
				var model = wp.media.attachment(id);
				if (model) model.fetch();
			}
		}).catch(function () {
			button.disabled = false;
			status.textContent = i18n.error;
		});
	}

	document.addEventListener('click', function (e) {
		var button = e.target.closest('.cbio-rename-button');
		if (!button) return;
		e.preventDefault();
		var wrap = button.closest('.cbio-rename-field');
		if (wrap) rename(wrap);
	});

	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Enter' || !e.target.classList || !e.target.classList.contains('cbio-rename-input')) return;
		e.preventDefault();
		e.stopPropagation();
		var wrap = e.target.closest('.cbio-rename-field');
		if (wrap) rename(wrap);
	}, true);
})();
