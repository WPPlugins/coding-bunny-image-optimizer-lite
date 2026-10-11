(function($){
	'use strict';

	function countLabel(count) {
		var label = (window.CBORG_VARS && CBORG_VARS.i18n && CBORG_VARS.i18n.nImages) || '%d images';
		return $('<div class="cborg-drag-helper"></div>').text(label.replace('%d', count));
	}

	function notify(message, type) {
		if (window.CBORG && typeof window.CBORG.showNotice === 'function') {
			window.CBORG.showNotice(message, type);
		} else {
			alert(message);
		}
	}

	function refreshCurrentView() {
		if (window.wp && wp.media && wp.media.frame && document.querySelector('.attachments-browser')) {
			var browser = wp.media.frame.content.get();
			if (browser && browser.collection) {
				var selection = wp.media.frame.state().get('selection');
				if (selection) selection.reset();
				browser.collection.props.set({ ignore: (+ new Date()) });
			}
			return;
		}
		if (window.CBORG && typeof window.CBORG.refreshList === 'function') {
			window.CBORG.refreshList(window.location.pathname + window.location.search);
		}
	}

	function enableListViewDragDrop() {
		$('table.wp-list-table tbody tr').not('.ui-draggable').filter(function(){
			return $(this).find('th.check-column input[type="checkbox"]').length > 0;
		}).draggable({
			helper: function() {
				var checked = $('tbody th.check-column input[type="checkbox"]:checked');
				if (checked.length > 1 && $(this).find('th.check-column input[type="checkbox"]').is(':checked')) {
					return countLabel(checked.length);
				}
				var $row = $(this);
				var $thumb = $row.find('.column-title img, .column-icon img').first().clone().css({
					width: '40px', height: '40px', 'margin-right': '10px', 'vertical-align':'middle'
				});
				var title = $row.find('.column-title strong, .column-title a').first().text() || '';
				var $helper = $('<div class="cborg-drag-helper"></div>');
				if($thumb.length) $helper.append($thumb);
				$helper.append($('<span></span>').text(title));
				return $helper;
			},
			revert: "invalid",
			appendTo: "body",
			zIndex: 10000,
			cursor: "move",
			containment: "window",
			start: function() {
				$('#cborg-sidebar .cborg-cat-link').addClass('cborg-drop-ready');
			},
			stop: function() {
				$('#cborg-sidebar .cborg-cat-link').removeClass('cborg-drop-ready');
			}
		});
	}

	function enableGridViewDragDrop() {
		function initDraggable() {
			$('.attachments .attachment').not('.ui-draggable').draggable({
				helper: function() {
					var selection = window.wp && wp.media && wp.media.frame && wp.media.frame.state().get('selection');
					var selectedIds = [];
					if (selection) {
						selection.each(function(model){
							selectedIds.push(model.get('id'));
						});
					}

					if (selectedIds.length > 1 && $(this).hasClass('selected')) {
						return countLabel(selectedIds.length);
					}

					if (selectedIds.length > 1) {
						return countLabel(selectedIds.length);
					}

					var $img = $(this).find('img').first().clone().css({
						width: '40px', height: '40px', 'margin-right': '10px', 'vertical-align':'middle'
					});
					var title = $(this).attr('data-title') ||
					$(this).attr('data-alt') ||
					$(this).find('img').attr('alt') || '';
					var $helper = $('<div class="cborg-drag-helper"></div>');
					if($img.length) $helper.append($img);
					$helper.append($('<span></span>').text(title));
					return $helper;
				},
				revert: "invalid",
				appendTo: "body",
				zIndex: 10000,
				cursor: "move",
				containment: "window",
				start: function() {
					$('#cborg-sidebar .cborg-cat-link').addClass('cborg-drop-ready');
				},
				stop: function() {
					$('#cborg-sidebar .cborg-cat-link').removeClass('cborg-drop-ready');
				}
			});
		}
		var pending = null;
		function schedule() {
			if (pending) return;
			pending = setTimeout(function(){
				pending = null;
				initDraggable();
			}, 100);
		}
		schedule();
		var browser = document.querySelector('.attachments-browser') || document.body;
		var observer = new MutationObserver(function(mutations) {
			for (var i = 0; i < mutations.length; i++) {
				if (mutations[i].addedNodes && mutations[i].addedNodes.length) {
					schedule();
					return;
				}
			}
		});
		observer.observe(browser, { childList: true, subtree: true });
	}

	function enableSidebarDropForBothViews() {
		$('#cborg-sidebar .cborg-cat-link').each(function() {
			var $catLink = $(this);
			$catLink.droppable({
				accept: function(element) {
					return $(element).is('table.wp-list-table tbody tr') || $(element).is('.attachment');
				},
				hoverClass: 'cborg-drop-hover',
				tolerance: 'pointer',
				drop: function(event, ui) {
					var selectedIds = [];
					if (ui.draggable.is('tr')) {
						selectedIds = $('tbody th.check-column input[type="checkbox"]:checked')
						.map(function() { return $(this).val(); }).get();
						if (selectedIds.length === 0) {
							selectedIds = [ui.draggable.find('th.check-column input[type="checkbox"]').val()];
						}
					} else if (ui.draggable.hasClass('attachment')) {
						if (window.wp && wp.media && wp.media.frame && wp.media.frame.state) {
							var selection = wp.media.frame.state().get('selection');
							selection.each(function(model){
								selectedIds.push(model.get('id'));
							});
						}
						if (!selectedIds.length) {
							selectedIds = [ui.draggable.data('id') || ui.draggable.attr('data-id')];
						}
					}
					var href = $(this).attr('href');
					var categorySlug = '';
					if (href && href.indexOf('image_category=') !== -1) {
						categorySlug = decodeURIComponent(href.split('image_category=')[1].split('&')[0]);
					}
					if ($(this).attr('data-virtual') === '1') {
						notify(CBORG_VARS?.i18n?.virtualDrop || 'This is a filter, not a category.', 'error');
						return;
					}
					if (!categorySlug) return;
					var categoryId = null;
					if (typeof CBORG_VARS !== "undefined" && CBORG_VARS.categories) {
						CBORG_VARS.categories.forEach(function(cat) {
							if (cat.slug === categorySlug) categoryId = cat.id;
						});
					}
					if (categoryId === null || typeof categoryId === "undefined") {
						notify(CBORG_VARS?.i18n?.catNotFound || 'Category not found.', 'error');
						return;
					}
					selectedIds = selectedIds.filter(function(id){ return id !== undefined && id !== null && id !== ''; });
					if (!selectedIds.length) {
						notify(CBORG_VARS?.i18n?.noImages || 'No images selected!', 'error');
						return;
					}
					$.ajax({
						url: CBORG_AJAX.ajax_url,
						method: 'POST',
						data: {
							action: 'cborg_set_terms',
							nonce: CBORG_AJAX.nonce,
							ids: selectedIds,
							category: categoryId
						}
					})
					.done(function(resp){
						var msg = (resp && resp.data && resp.data.message) ? resp.data.message : '';
						if (!resp || !resp.success) {
							notify(msg || CBORG_VARS?.i18n?.ajaxError || 'AJAX error!', 'error');
							return;
						}
						notify(msg || CBORG_VARS?.i18n?.assignmentOk || 'Assignment completed!', resp.data.skipped ? 'warning' : 'success');
						if (window.CBORG && typeof window.CBORG.updateCounts === 'function') {
							window.CBORG.updateCounts(resp.data.categories);
						}
						refreshCurrentView();
					})
					.fail(function(xhr){
						var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
						notify(msg || CBORG_VARS?.i18n?.ajaxError || 'AJAX error!', 'error');
					});
				}
			});
		});
	}

	function makeCategoriesSortable() {
		var $catUl = $('#cborg-sidebar > ul');
		if (!$catUl.length || !$.fn.sortable) return;
		var canManage = window.CBORG_VARS && CBORG_VARS.canManage && CBORG_VARS.canManage !== '0';
		if (!canManage) return;
		$catUl.sortable({
			items: '> li:not(.cborg-divider):not([data-fixed])',
			handle: '.cborg-cat-link',
			axis: 'y',
			cursor: 'move',
			update: function(event, ui) {
				var orderedSlugs = [];
				$catUl.find('> li:not([data-fixed]) > .cborg-cat-link').each(function(){
					orderedSlugs.push($(this).data('cat-slug') || '');
				});
				orderedSlugs = orderedSlugs.filter(Boolean);
				$.post(CBORG_AJAX.ajax_url, {
					action: 'cborg_sort_cats',
					nonce: CBORG_AJAX.nonce,
					order: orderedSlugs
				}).fail(function(xhr){
					var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
					notify(msg || CBORG_VARS?.i18n?.ajaxError || 'AJAX error!', 'error');
				});
			}
		});
	}

	window.CBORG = window.CBORG || {};
	window.CBORG.enableListViewDragDrop = enableListViewDragDrop;

	$(document).ready(function () {
		enableListViewDragDrop();
		enableSidebarDropForBothViews();
		enableGridViewDragDrop();
		makeCategoriesSortable();
		$('#cborg-sidebar .cborg-subcats').hide();
		$('#cborg-sidebar li.cborg-open > .cborg-subcats').show();
		window.CBORG.updateAllFolderIcons();
	});

})(jQuery);