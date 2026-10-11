(function () {
	'use strict';

	if (!window.wp || !wp.Uploader || !wp.Uploader.prototype) {
		return;
	}

	var data = window.CBORG_UPLOAD || {};
	var i18n = data.i18n || {};
	var state = { slug: '', name: '' };

	window.CBORG = window.CBORG || {};

	window.CBORG.setUploadCategory = function (slug, name) {
		state.slug = slug ? String(slug) : '';
		state.name = name ? String(name) : '';
	};

	window.CBORG.getUploadCategory = function () {
		return { slug: state.slug, name: state.name };
	};

	function notify(message) {
		if (window.CBORG && typeof window.CBORG.showNotice === 'function') {
			window.CBORG.showNotice(message, 'success');
		} else if (window.wp && wp.a11y && typeof wp.a11y.speak === 'function') {
			wp.a11y.speak(message);
		}
	}

	function refreshCounts() {
		if (!data.ajax_url || !window.fetch) return;
		var params = new URLSearchParams();
		params.append('action', 'cborg_get_categories');
		params.append('nonce', data.nonce || '');
		fetch(data.ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: params.toString()
		}).then(function (resp) {
			return resp.json();
		}).then(function (json) {
			if (json && json.success && window.CBORG && typeof window.CBORG.updateCounts === 'function') {
				window.CBORG.updateCounts(json.data.categories, json.data.virtualFilters);
			}
		}).catch(function () {});
	}

	var originalInit = wp.Uploader.prototype.init;

	wp.Uploader.prototype.init = function () {
		if (typeof originalInit === 'function') {
			originalInit.apply(this, arguments);
		}

		var up = this.uploader;
		if (!up || up._cborgBound) {
			return;
		}
		up._cborgBound = true;

		up.bind('BeforeUpload', function (uploader) {
			var params = uploader.settings.multipart_params || {};
			if (state.slug) {
				params.cborg_category = state.slug;
			} else {
				delete params.cborg_category;
			}
			uploader.settings.multipart_params = params;
		});

		up.bind('FilesAdded', function () {
			if (state.slug && state.name) {
				notify((i18n.uploadingTo || 'Uploading to "%s".').replace('%s', state.name));
			}
		});

		up.bind('UploadComplete', function () {
			refreshCounts();
		});
	};
})();
