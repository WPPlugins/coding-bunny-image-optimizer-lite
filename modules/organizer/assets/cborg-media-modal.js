(function () {
	'use strict';

	if (!window.wp || !wp.media || !wp.media.view || !wp.media.view.AttachmentsBrowser || !wp.media.view.AttachmentFilters) {
		return;
	}

	var data = window.CBORG_MODAL || {};
	var i18n = data.i18n || {};
	var categories = Array.isArray(data.categories) ? data.categories : [];
	var virtualFilters = Array.isArray(data.virtualFilters) ? data.virtualFilters : [];

	function escapeHtml(value) {
		return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
	}

	var CategoryFilter = wp.media.view.AttachmentFilters.extend({
		id: 'media-attachment-cborg-filter',
		className: 'attachment-filters cborg-modal-filter',

		createFilters: function () {
			var filters = {
				all: {
					text: escapeHtml(i18n.all || 'All categories'),
					props: { image_category: null },
					priority: 10
				}
			};

			categories.forEach(function (cat, index) {
				var depth = parseInt(cat.depth, 10) || 0;
				var prefix = depth > 0 ? new Array(depth + 1).join('\u2014 ') : '';
				filters['cborg_' + cat.slug] = {
					text: escapeHtml(prefix + cat.name + ' (' + cat.count + ')'),
					props: { image_category: cat.slug },
					priority: 20 + index
				};
			});

			virtualFilters.forEach(function (filter, index) {
				if (!filter || !filter.slug) return;
				filters['cborg_virtual_' + filter.slug] = {
					text: escapeHtml((filter.label || filter.slug) + ' (' + (parseInt(filter.count, 10) || 0) + ')'),
					props: { image_category: filter.slug },
					priority: 20 + categories.length + index
				};
			});

			this.filters = filters;
		}
	});

	var Browser = wp.media.view.AttachmentsBrowser;

	wp.media.view.AttachmentsBrowser = Browser.extend({
		createToolbar: function () {
			Browser.prototype.createToolbar.apply(this, arguments);

			if (!this.toolbar || !this.collection || !this.collection.props || categories.length === 0) {
				return;
			}

			this.toolbar.set('cborgCategoryLabel', new wp.media.view.Label({
				value: i18n.label || 'Filter by category',
				attributes: { 'for': 'media-attachment-cborg-filter' },
				priority: -74
			}).render());

			this.toolbar.set('cborgCategoryFilter', new CategoryFilter({
				controller: this.controller,
				model: this.collection.props,
				priority: -74
			}).render());

			var props = this.collection.props;
			var sync = function () {
				var slug = props.get('image_category') || '';
				var found = null;
				categories.forEach(function (cat) {
					if (cat.slug === slug) found = cat;
				});
				var isReal = !!found && slug !== 'uncategorized';
				if (window.CBORG && typeof window.CBORG.setUploadCategory === 'function') {
					window.CBORG.setUploadCategory(isReal ? slug : '', isReal ? found.name : '');
				}
			};
			this.listenTo(props, 'change:image_category', sync);
			sync();
		}
	});
})();
