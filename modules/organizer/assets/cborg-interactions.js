(function(){
	'use strict';

	function updateSidebarButtonsState() {
		var active = document.querySelector('#cborg-sidebar .cborg-cat-link.active');
		var catSlug = active ? active.getAttribute('data-cat-slug') || '' : '';
		var isAllFiles = (catSlug === '');
		var isUncategorized = (catSlug === 'uncategorized');
		var isVirtual = active ? active.getAttribute('data-virtual') === '1' : false;
		var disable = isAllFiles || isUncategorized || isVirtual;
		var exportBtn = document.getElementById('cborg-export-zip');
		if (exportBtn) {
			exportBtn.disabled = isAllFiles;
			exportBtn.classList.toggle('cborg-btn-disabled', isAllFiles);
		}
		[
			document.querySelector('#cborg-sidebar .cborg-edit-cat'),
			document.getElementById('cborg-copy-category'),
			document.getElementById('cborg-delete-category')
		].forEach(function(btn){
			if (btn) {
				btn.disabled = disable;
				btn.classList.toggle('cborg-btn-disabled', disable);
			}
		});
	}

	function t(key, fallback) {
		return (window.CBORG_VARS && window.CBORG_VARS.i18n && window.CBORG_VARS.i18n[key]) || fallback;
	}

	function notify(message, type) {
		if (window.CBORG && typeof window.CBORG.showNotice === 'function') {
			window.CBORG.showNotice(message, type);
		} else {
			alert(message);
		}
	}

	function refreshList(url) {
		var form = document.getElementById('posts-filter');
		var tbody = document.getElementById('the-list');
		if (!form || !tbody) {
			window.location.href = url;
			return;
		}
		var colCount = form.querySelectorAll('thead th, thead td').length || 1;
		tbody.innerHTML = '<tr><td colspan="' + colCount + '" style="text-align:center">' + t('loading', 'Loading...') + '</td></tr>';
		var fetchUrl = url + (url.indexOf('?') === -1 ? '?' : '&') + 'cborg-ajax=1';
		fetch(fetchUrl, { credentials: 'same-origin' }).then(function(resp){
			if (!resp.ok) throw new Error(resp.status);
			return resp.text();
		}).then(function(data){
			var tmp = document.createElement('div');
			tmp.innerHTML = data;
			var newRows = tmp.querySelector('#the-list');
			if (!newRows) {
				window.location.href = url;
				return;
			}
			tbody.innerHTML = newRows.innerHTML;
			var oldPages = form.querySelectorAll('.tablenav-pages');
			var newPages = tmp.querySelectorAll('#posts-filter .tablenav-pages');
			oldPages.forEach(function(el, i){
				if (newPages[i]) {
					el.className = newPages[i].className;
					el.innerHTML = newPages[i].innerHTML;
				}
			});
			form.querySelectorAll('thead .check-column input[type="checkbox"], tfoot .check-column input[type="checkbox"]').forEach(function(cb){ cb.checked = false; });
			if (history.replaceState) {
				history.replaceState({}, '', url);
			}
			if (window.CBORG && typeof window.CBORG.enableListViewDragDrop === 'function') {
				window.CBORG.enableListViewDragDrop();
			}
		}).catch(function(){
			window.location.href = url;
		});
	}

	window.CBORG = window.CBORG || {};
	window.CBORG.refreshList = refreshList;

	function postAction(data) {
		var params = new URLSearchParams();
		Object.keys(data).forEach(function(key){ params.append(key, data[key]); });
		params.append('nonce', window.CBORG_AJAX.nonce);
		return fetch(window.CBORG_AJAX.ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: params.toString()
		}).then(function(resp){
			return resp.json().catch(function(){ return null; });
		});
	}

	function findCategory(slug) {
		var found = null;
		((window.CBORG_VARS && window.CBORG_VARS.categories) || []).forEach(function(cat){
			if (cat.slug === slug) found = cat;
		});
		return found;
	}

	function syncUploadCategory(slug) {
		var cat = findCategory(slug || '');
		var isReal = !!cat && slug !== 'uncategorized';
		if (window.CBORG && typeof window.CBORG.setUploadCategory === 'function') {
			window.CBORG.setUploadCategory(isReal ? slug : '', isReal ? cat.name : '');
		}
		document.querySelectorAll('.wrap .page-title-action').forEach(function (link) {
			var href = link.getAttribute('href') || '';
			if (href.indexOf('media-new.php') === -1) return;
			try {
				var url = new URL(href, window.location.href);
				if (isReal) url.searchParams.set('cborg_category', slug);
				else url.searchParams.delete('cborg_category');
				link.setAttribute('href', url.pathname.split('/').pop() + (url.search ? url.search : ''));
			} catch (e) {}
		});
	}

	function buildBulkSelects() {
		var tree = (window.CBORG_VARS && window.CBORG_VARS.tree) || [];
		[['bulk-action-selector-top', 'cborg_bulk_category'], ['bulk-action-selector-bottom', 'cborg_bulk_category2']].forEach(function (pair) {
			var actionSelect = document.getElementById(pair[0]);
			if (!actionSelect || document.querySelector('select[name="' + pair[1] + '"]')) return;
			var select = document.createElement('select');
			select.name = pair[1];
			select.className = 'cborg-bulk-category';
			select.hidden = true;
			var placeholder = document.createElement('option');
			placeholder.value = '';
			placeholder.textContent = t('moveTo', 'Choose a category');
			select.appendChild(placeholder);
			tree.forEach(function (cat) {
				var option = document.createElement('option');
				option.value = String(cat.id);
				option.textContent = new Array((parseInt(cat.depth, 10) || 0) + 1).join('\u2014 ') + cat.name;
				select.appendChild(option);
			});
			actionSelect.insertAdjacentElement('afterend', select);
			var toggle = function () {
				select.hidden = actionSelect.value !== 'cborg_move';
			};
			actionSelect.addEventListener('change', toggle);
			toggle();
		});
		var form = document.getElementById('posts-filter');
		if (form && !form._cborgBulkBound) {
			form._cborgBulkBound = true;
			form.addEventListener('submit', function (e) {
				var submitter = e.submitter || document.activeElement;
				var isBottom = submitter && submitter.id === 'doaction2';
				var actionSelect = document.getElementById(isBottom ? 'bulk-action-selector-bottom' : 'bulk-action-selector-top');
				var catSelect = document.querySelector('select[name="' + (isBottom ? 'cborg_bulk_category2' : 'cborg_bulk_category') + '"]');
				if (actionSelect && actionSelect.value === 'cborg_move' && catSelect && !catSelect.value) {
					e.preventDefault();
					notify(t('chooseCategory', 'Choose the category to move the selected images to.'), 'error');
					catSelect.focus();
				}
			});
		}
	}

	const STORAGE_KEY = 'cborg_open_categories';
	function getOpenCategories() {
		try {
			return JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
		} catch (e) {
			return [];
		}
	}
	function setOpenCategories(slugs) {
		localStorage.setItem(STORAGE_KEY, JSON.stringify(slugs));
	}
	function addOpenCategory(slug) {
		var slugs = getOpenCategories();
		if (slugs.indexOf(slug) === -1) {
			slugs.push(slug);
			setOpenCategories(slugs);
		}
	}
	function removeOpenCategory(slug) {
		var slugs = getOpenCategories();
		var idx = slugs.indexOf(slug);
		if (idx !== -1) {
			slugs.splice(idx, 1);
			setOpenCategories(slugs);
		}
	}

	function slideDown(el, duration){
		el.style.display = '';
		var height = el.offsetHeight;
		el.style.overflow = 'hidden';
		el.style.height = '0';
		el.offsetHeight; // force reflow
		el.style.transition = 'height ' + duration + 'ms';
		el.style.height = height + 'px';
		setTimeout(function(){
			el.style.height = '';
			el.style.overflow = '';
			el.style.transition = '';
		}, duration);
	}
	function slideUp(el, duration){
		el.style.overflow = 'hidden';
		var height = el.offsetHeight;
		el.style.height = height + 'px';
		el.offsetHeight; // force reflow
		el.style.transition = 'height ' + duration + 'ms';
		el.style.height = '0';
		setTimeout(function(){
			el.style.display = 'none';
			el.style.height = '';
			el.style.overflow = '';
			el.style.transition = '';
		}, duration);
	}

	document.addEventListener('DOMContentLoaded', function () {
		if (window.CBORG && typeof window.CBORG.placeSidebarAndWrap === "function") {
			window.CBORG.placeSidebarAndWrap();
		}
		if (window.CBORG && typeof window.CBORG.enableSidebarResize === "function") {
			window.CBORG.enableSidebarResize();
		}

		document.addEventListener('click', function(e){
			var toggle = e.target.closest('#cborg-sidebar .cborg-cat-link .cborg-folder-toggle');
			if (!toggle) return;
			e.preventDefault(); e.stopPropagation();
			var li = toggle.closest('li');
			var subcats = li.querySelector('.cborg-subcats');
			var isOpen = li.classList.contains('cborg-open');
			var catLink = li.querySelector('.cborg-cat-link');
			var catSlug = catLink.getAttribute('data-cat-slug');
			if (isOpen) {
				li.classList.remove('cborg-open');
				if (subcats) slideUp(subcats, 150);
				if (catSlug) removeOpenCategory(catSlug);
			} else {
				li.classList.add('cborg-open');
				if (subcats) slideDown(subcats, 150);
				if (catSlug) addOpenCategory(catSlug);
			}
			if (window.CBORG && window.CBORG.updateAllFolderIcons) window.CBORG.updateAllFolderIcons();
		});

		document.addEventListener('click', function(e){
			var link = e.target.closest('#cborg-sidebar .cborg-cat-link');
			if (!link || (e.target.classList.contains('cborg-folder-toggle'))) return;
			var catSlug = link.getAttribute('data-cat-slug') || '';
			var isGrid = !!document.querySelector('.attachments-browser');
			var currentCatId = null;
			if (typeof window.CBORG_VARS !== "undefined" && window.CBORG_VARS.categories) {
				window.CBORG_VARS.categories.forEach(function(cat) {
					if (cat.slug === catSlug) currentCatId = cat.id;
				});
			}
			var editUrl = currentCatId ?
				'term.php?taxonomy=image_category&tag_ID=' + currentCatId + '&post_type=attachment' :
				'edit-tags.php?taxonomy=image_category&post_type=attachment';
			var editCatBtn = document.querySelector('.cborg-edit-cat');
			if (editCatBtn) editCatBtn.setAttribute('href', editUrl);

			document.querySelectorAll('#cborg-sidebar .cborg-cat-link').forEach(function(a){
				a.classList.remove('active');
			});
			link.classList.add('active');

			var li = link.closest('li');
			var parentLi = li.parentElement.closest('li');
			if (parentLi && parentLi.classList.contains('cborg-has-children')) {
				parentLi.classList.add('cborg-open');
				var parentSubcats = parentLi.querySelector('.cborg-subcats');
				if (parentSubcats) slideDown(parentSubcats, 150);
				var parentCatSlug = parentLi.querySelector('.cborg-cat-link').getAttribute('data-cat-slug');
				if (parentCatSlug) addOpenCategory(parentCatSlug);
			}
			if (window.CBORG && window.CBORG.updateAllFolderIcons) window.CBORG.updateAllFolderIcons();

			if (li.classList.contains('cborg-has-children')) {
				li.classList.add('cborg-open');
				var subcats = li.querySelector('.cborg-subcats');
				if (subcats) slideDown(subcats, 150);
				if (catSlug) addOpenCategory(catSlug);
			}

			updateSidebarButtonsState();
			syncUploadCategory(catSlug);

			if (window.wp && wp.media && wp.media.frame && isGrid) {
				e.preventDefault();
				var library = wp.media.frame.content.get().collection.props;
				library.unset('paged', { silent: true });
				library.set('image_category', catSlug);
				if (history.replaceState) {
					var params = new URLSearchParams(window.location.search);
					if (catSlug) params.set('image_category', catSlug);
					else params.delete('image_category');
					history.replaceState({}, '', window.location.pathname + '?' + params.toString());
				}
				return;
			}

			if (document.getElementById('the-list')) {
				e.preventDefault();
				var listParams = new URLSearchParams(window.location.search);
				if (catSlug) listParams.set('image_category', catSlug);
				else listParams.delete('image_category');
				listParams.set('mode', 'list');
				listParams.delete('paged');
				refreshList(window.location.pathname + '?' + listParams.toString());
				return;
			}
		});

		(function(){
			var params = new URLSearchParams(window.location.search);
			var activeCat = params.get('image_category');
			document.querySelectorAll('#cborg-sidebar .cborg-cat-link').forEach(function(a){
				a.classList.remove('active');
			});
			if (activeCat) {
				var sel = '#cborg-sidebar .cborg-cat-link[data-cat-slug="' + CSS.escape(activeCat) + '"]';
				var found = document.querySelector(sel);
				if (found) found.classList.add('active');
			} else {
				var first = document.querySelector('#cborg-sidebar .cborg-cat-link');
				if (first) first.classList.add('active');
			}
			document.querySelectorAll('#cborg-sidebar .cborg-subcats').forEach(function(ul){
				ul.style.display = 'none';
			});
			document.querySelectorAll('#cborg-sidebar li.cborg-open > .cborg-subcats').forEach(function(ul){
				ul.style.display = '';
			});
			var openCategories = getOpenCategories();
			if (openCategories && openCategories.length) {
				openCategories.forEach(function(slug) {
					var li = document.querySelector('#cborg-sidebar .cborg-cat-link[data-cat-slug="' + CSS.escape(String(slug)) + '"]');
					if (li) {
						var parentLi = li.closest('li');
						parentLi.classList.add('cborg-open');
						var subcats = parentLi.querySelector('.cborg-subcats');
						if (subcats) subcats.style.display = '';
					}
				});
			}
			if (window.CBORG && window.CBORG.updateAllFolderIcons) window.CBORG.updateAllFolderIcons();
			updateSidebarButtonsState();
			syncUploadCategory(activeCat || '');
			buildBulkSelects();
		})();

		document.addEventListener('click', function(e){
			var btn = e.target.closest('#cborg-collapse');
			if (!btn) return;
			e.preventDefault();
			var sidebar = document.getElementById('cborg-sidebar');
			if (sidebar && window.CBORG && typeof window.CBORG.setCollapsed === 'function') {
				window.CBORG.setCollapsed(sidebar, !sidebar.classList.contains('cborg-collapsed'), true);
			}
		});

		document.addEventListener('click', function(e){
			var btn = e.target.closest('#cborg-export-zip');
			if (!btn) return;
			e.preventDefault();
			var active = document.querySelector('#cborg-sidebar .cborg-cat-link.active');
			var currentCat = active ? (active.getAttribute('data-cat-slug') || '') : '';
			if (!currentCat) {
				notify(t('selectExport', 'Select the category to export.'), 'error');
				return;
			}
			var form = document.createElement('form');
			form.method = 'POST';
			form.action = window.CBORG_AJAX.ajax_url;
			form.style.display = 'none';
			[['action', 'cborg_export_zip'], ['nonce', window.CBORG_AJAX.nonce], ['category', currentCat]].forEach(function(pair){
				var input = document.createElement('input');
				input.type = 'hidden';
				input.name = pair[0];
				input.value = pair[1];
				form.appendChild(input);
			});
			document.body.appendChild(form);
			form.submit();
			setTimeout(function(){ form.remove(); }, 1000);
		});

		document.addEventListener('click', function(e){
			var btn = e.target.closest('#cborg-copy-category');
			if (!btn) return;
			e.preventDefault();
			if (btn.disabled) return;
			var active = document.querySelector('#cborg-sidebar .cborg-cat-link.active');
			var catSlug = active ? active.getAttribute('data-cat-slug') || '' : '';
			var catData = findCategory(catSlug);
			if (!catSlug || catSlug === 'uncategorized' || !catData) {
				notify(t('selectCopy', 'Select a category to copy.'), 'error');
				return;
			}
			var newName = prompt(t('copyPrompt', 'Name of the new category:'), t('copySuffix', '%s copy').replace('%s', catData.name));
			if (!newName) return;
			btn.disabled = true;
			postAction({ action: 'cborg_copy_cat', category_id: catData.id, name: newName }).then(function(json){
				if (json && json.success) {
					location.reload();
					return;
				}
				btn.disabled = false;
				notify((json && json.data && json.data.message) ? json.data.message : t('ajaxError', 'AJAX error!'), 'error');
			}).catch(function(){
				btn.disabled = false;
				notify(t('ajaxError', 'AJAX error!'), 'error');
			});
		});

		document.addEventListener('click', function(e){
			var btn = e.target.closest('#cborg-delete-category');
			if (!btn) return;
			e.preventDefault();
			if (btn.disabled) return;
			var active = document.querySelector('#cborg-sidebar .cborg-cat-link.active');
			var catSlug = active ? active.getAttribute('data-cat-slug') || '' : '';
			if (catSlug === 'uncategorized') {
				notify(t('cannotDelete', 'This category cannot be deleted.'), 'error');
				return;
			}
			var catData = findCategory(catSlug);
			if (!catSlug || !catData) {
				notify(t('selectDelete', 'Select a category to delete.'), 'error');
				return;
			}
			if (!confirm(t('deleteConfirm', 'Delete the category "%s"?').replace('%s', catData.name))) {
				return;
			}
			btn.disabled = true;
			postAction({ action: 'cborg_delete_cat', category_id: catData.id }).then(function(json){
				if (json && json.success) {
					var params = new URLSearchParams(window.location.search);
					params.delete('image_category');
					window.location.href = window.location.pathname + '?' + params.toString();
					return;
				}
				btn.disabled = false;
				notify((json && json.data && json.data.message) ? json.data.message : t('ajaxError', 'AJAX error!'), 'error');
			}).catch(function(){
				btn.disabled = false;
				notify(t('ajaxError', 'AJAX error!'), 'error');
			});
		});
	}); // DOMContentLoaded

})();