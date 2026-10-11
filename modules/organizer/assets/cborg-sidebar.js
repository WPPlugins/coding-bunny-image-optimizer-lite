'use strict';

(function () {

	function buildSidebarHtml(currentCat, baseUrl) {
		let currentCatId = null;
		let currentCatColor = null;
		if (currentCat && window.CBORG_VARS?.categories) {
			window.CBORG_VARS.categories.forEach(cat => {
				if (cat.slug === currentCat) {
					currentCatId = cat.id;
					currentCatColor = cat.color || null;
				}
			});
		}
		const i18n = window.CBORG_VARS?.i18n || {};
		const canManage = !!window.CBORG_VARS?.canManage && window.CBORG_VARS.canManage !== '0' && window.CBORG_VARS.canManage !== '';
		const editUrl = currentCatId
			? `term.php?taxonomy=image_category&tag_ID=${currentCatId}&post_type=attachment`
			: 'edit-tags.php?taxonomy=image_category&post_type=attachment';

		let html = '<div id="cborg-sidebar">';
		html += `<div class="cborg-sidebar-header">
			<h3 class="cborg-sidebar-title">${window.CBORG_VARS?.i18n?.filterByCat || 'Categories'}</h3>
			<div class="cborg-toolbar">
				<button type="button" id="cborg-collapse" class="button button-small cborg-toolbar-btn cborg-collapse-btn" aria-expanded="true" aria-controls="cborg-sidebar" title="${escapeHTML(i18n.collapse || 'Collapse panel')}">
					<span class="dashicons dashicons-arrow-left-alt2"></span>
				</button>
				${canManage ? `
				<a href="edit-tags.php?taxonomy=image_category&post_type=attachment" class="button button-small cborg-toolbar-btn" target="_blank" rel="noopener" title="${escapeHTML(i18n.newCat || 'New Category')}">
					<span class="dashicons dashicons-plus-alt2"></span>
				</a>
				<a href="${editUrl}" class="button button-small cborg-toolbar-btn cborg-edit-cat" target="_blank" rel="noopener" title="${escapeHTML(i18n.editCat || 'Edit Category')}">
					<span class="dashicons dashicons-edit"></span>
				</a>
				` : ''}
				${canManage ? `<button type="button" id="cborg-copy-category" class="button button-small cborg-toolbar-btn" title="${escapeHTML(i18n.copyCat || 'Copy Category')}">
					<span class="dashicons dashicons-admin-page"></span>
				</button>
				<button type="button" id="cborg-delete-category" class="button button-small cborg-toolbar-btn" title="${escapeHTML(i18n.deleteCat || 'Delete Category')}">
					<span class="dashicons dashicons-trash"></span>
				</button>` : ''}
			</div>
		</div>`;

		html += '<ul>';

		html += `<li data-fixed="1">
			<a href="${baseUrl}" class="cborg-cat-link${!currentCat ? ' active' : ''}" data-cat-slug="" title="${escapeHTML(i18n.allCategories || 'All Files')}">
				<span class="cborg-folder-spacer"></span>
				<span class="cborg-cat-label">
					<span class="dashicons dashicons-images-alt2"></span>
					<span class="cborg-cat-text">${window.CBORG_VARS?.i18n?.allCategories || 'All Files'}</span>
				</span>
				<span class="cborg-cat-count"></span>
			</a>
		</li>`;

		const flat = window.CBORG_VARS?.categories || [];
		let uncatNode = null;
		const map = {};
		flat.forEach(item => {
			map[item.id] = {
				id: item.id,
				parent: item.parent || 0,
				slug: item.slug,
				name: item.name,
				count: typeof item.count === "number" ? item.count : 0,
				color: item.color || null,
				unused: item.unused,
				children: []
			};
		});
		flat.forEach(item => {
			const node = map[item.id];
			if (node.parent && node.parent !== 0 && map[node.parent]) {
				map[node.parent].children.push(node);
			}
		});
		flat.forEach(item => {
			if (item.slug === 'uncategorized') uncatNode = map[item.id];
		});
		if (uncatNode) {
			const slug = uncatNode.slug || '';
			const name = uncatNode.name || '';
			const count = typeof uncatNode.count === 'number' ? uncatNode.count : 0;
			const activeClass = (currentCat === slug) ? ' active' : '';
			const dashStyle = uncatNode.color ? `color:${uncatNode.color};` : '';
			html += `<li data-fixed="1">
				<a href="${baseUrl}&image_category=${encodeURIComponent(slug)}" class="cborg-cat-link${activeClass}" data-cat-slug="${escapeHTML(slug)}" title="${escapeHTML(name)}">
					<span class="cborg-folder-spacer"></span>
					<span class="cborg-cat-label">
						<span class="dashicons dashicons-category" style="${dashStyle}"></span>
						<span class="cborg-cat-text">${escapeHTML(name)}</span>
					</span>
					${unusedBadge(uncatNode.unused)}
					<span class="cborg-cat-count">${count}</span>
				</a>
			</li>`;
		}

		const virtualFilters = Array.isArray(window.CBORG_VARS?.virtualFilters) ? window.CBORG_VARS.virtualFilters : [];
		virtualFilters.forEach(filter => {
			const vSlug = String(filter.slug || '');
			if (!vSlug) return;
			const vActive = (currentCat === vSlug) ? ' active' : '';
			const vIcon = /^dashicons-[a-z0-9-]+$/.test(filter.icon || '') ? filter.icon : 'dashicons-filter';
			html += `<li data-fixed="1" class="cborg-virtual-item cborg-${escapeHTML(vSlug)}-item">
				<a href="${baseUrl}&image_category=${encodeURIComponent(vSlug)}" class="cborg-cat-link cborg-virtual-link${vActive}" data-cat-slug="${escapeHTML(vSlug)}" data-virtual="1" title="${escapeHTML(String(filter.title || filter.label || vSlug))}">
					<span class="cborg-folder-spacer"></span>
					<span class="cborg-cat-label">
						<span class="dashicons ${vIcon}"></span>
						<span class="cborg-cat-text">${escapeHTML(String(filter.label || vSlug))}</span>
					</span>
					<span class="cborg-cat-count">${parseInt(filter.count, 10) || 0}</span>
				</a>
			</li>`;
		});

		html += '<li class="cborg-divider"><hr class="cborg-cat-divider" /></li>';

		const roots = [];
		flat.forEach(item => {
			if (item.slug !== 'uncategorized') {
				const node = map[item.id];
				if (node.parent && node.parent !== 0 && map[node.parent]) {
				} else {
					roots.push(node);
				}
			}
		});

		function renderNode(node) {
			const slug = node.slug || '';
			if (slug === 'uncategorized') return;
			const name = node.name || '';
			const count = typeof node.count === 'number' ? node.count : 0;
			const activeClass = (currentCat === slug) ? ' active' : '';
			const dashStyle = node.color ? `color:${node.color};` : '';
			const hasChildren = node.children && node.children.length;
			const liClass = hasChildren ? 'cborg-has-children' : '';
			let openClass = '';
			if (hasChildren && containsSlug(node.children, currentCat)) {
				openClass = ' cborg-open';
			}
			html += `<li class="${liClass}${openClass}">`;
			html += `<a href="${baseUrl}${slug ? '&image_category=' + encodeURIComponent(slug) : ''}" class="cborg-cat-link${activeClass}" data-cat-slug="${escapeHTML(slug)}" title="${escapeHTML(name)}">` +
				(hasChildren
					? `<span class="cborg-folder-toggle" tabindex="0" role="button" aria-label="${escapeHTML(i18n.openSubcats || 'Show or hide subcategories')}"></span>`
					: '<span class="cborg-folder-spacer"></span>'
				) +
				`<span class="cborg-cat-label">
					<span class="dashicons dashicons-category" style="${dashStyle}"></span>
					<span class="cborg-cat-text">${escapeHTML(name)}</span>
				</span>
				${unusedBadge(node.unused)}
				<span class="cborg-cat-count">${count}</span>
			</a>`;
			if (hasChildren) {
				html += '<ul class="cborg-subcats">';
				node.children.forEach(child => renderNode(child));
				html += '</ul>';
			}
			html += '</li>';
		}
		function containsSlug(nodes, slug) {
			if (!slug) return false;
			return nodes.some(child => child.slug === slug || (child.children && containsSlug(child.children, slug)));
		}
		roots.forEach(root => renderNode(root));

		html += '</ul>';
		html += `<div class="cborg-sidebar-footer">
			<button type="button" id="cborg-export-zip" class="button button-primary">
				<span class="dashicons dashicons-download"></span>
				${escapeHTML(window.CBORG_VARS?.i18n?.exportCat || 'Export Selected Category')}
			</button>
		</div>`;
		html += '<div id="cborg-sidebar-resize-handle"></div>';

		html += '</div>';
		return html;
	}

	function unusedBadge(unused) {
		const value = parseInt(unused, 10) || 0;
		if (value <= 0) return '<span class="cborg-unused-badge" hidden></span>';
		const label = (window.CBORG_VARS?.i18n?.unusedBadge || '%d unused images').replace('%d', value);
		return `<span class="cborg-unused-badge" title="${escapeHTML(label)}" aria-label="${escapeHTML(label)}">${value}</span>`;
	}

	function escapeHTML(str) {
		if (typeof str !== "string") return "";
		return str.replace(/[&<>'"]/g, function (tag) {
			const charsToReplace = {
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'\'': '&#39;',
				'"': '&quot;'
			};
			return charsToReplace[tag] || tag;
		});
	}

	function updateAllFolderIcons() {
		const listItems = document.querySelectorAll('#cborg-sidebar li');
		listItems.forEach(li => {
			const icon = li.querySelector('.cborg-cat-link .dashicons-category, .cborg-cat-link .dashicons-open-folder');
			if (!icon) return;
			if (li.classList.contains('cborg-open') || (li.querySelector('.cborg-cat-link')?.classList.contains('active'))) {
				icon.classList.remove('dashicons-category');
				icon.classList.add('dashicons-open-folder');
			} else {
				icon.classList.remove('dashicons-open-folder');
				icon.classList.add('dashicons-category');
			}
		});
	}

	function placeSidebarAndWrap() {
		if (document.getElementById('cborg-global-container')) return;
		const wrap = document.querySelector('.wrap');
		if (!wrap) return;
		let sidebar = document.getElementById('cborg-sidebar');
		if (!sidebar) {
			const isGrid = !!document.querySelector('.attachments-browser');
			const params = new URLSearchParams(window.location.search);
			const currentCat = params.get('image_category') || '';
			const baseUrl = location.pathname + (isGrid ? '?mode=grid' : '?mode=list');
			const html = buildSidebarHtml(currentCat, baseUrl);
			const tempDiv = document.createElement('div');
			tempDiv.innerHTML = html;
			sidebar = tempDiv.firstChild;
		}
		const global = document.createElement('div');
		global.id = 'cborg-global-container';
		wrap.parentNode.insertBefore(global, wrap);
		global.appendChild(sidebar);
		global.appendChild(wrap);

		let savedWidth = 0;
		try {
			savedWidth = parseInt(localStorage.getItem(WIDTH_KEY), 10) || 0;
		} catch (e) {}
		if (savedWidth) {
			applySidebarWidth(sidebar, savedWidth, false);
		}
		setCollapsed(sidebar, isCollapsedSaved(), false);
	}

	const MIN_WIDTH = 220;
	const MAX_WIDTH = 600;
	const DEFAULT_WIDTH = 300;
	const WIDTH_KEY = 'cborg_sidebar_width';

	function applySidebarWidth(sidebar, width, save) {
		const value = Math.round(Math.min(MAX_WIDTH, Math.max(MIN_WIDTH, width)));
		sidebar.style.width = value + 'px';
		document.documentElement.style.setProperty('--cborg-sidebar-width', value + 'px');
		const handle = document.getElementById('cborg-sidebar-resize-handle');
		if (handle) handle.setAttribute('aria-valuenow', String(value));
		if (save) {
			try {
				localStorage.setItem(WIDTH_KEY, String(value));
			} catch (e) {}
		}
		return value;
	}

	function enableSidebarResize() {
		const sidebar = document.getElementById('cborg-sidebar');
		const handle = document.getElementById('cborg-sidebar-resize-handle');
		if (!sidebar || !handle) return;

		const i18n = window.CBORG_VARS?.i18n || {};
		handle.setAttribute('role', 'separator');
		handle.setAttribute('aria-orientation', 'vertical');
		handle.setAttribute('aria-valuemin', String(MIN_WIDTH));
		handle.setAttribute('aria-valuemax', String(MAX_WIDTH));
		handle.setAttribute('aria-valuenow', String(sidebar.offsetWidth));
		handle.setAttribute('aria-label', i18n.resizeSidebar || 'Resize the categories panel');
		handle.setAttribute('title', i18n.resizeHint || 'Drag to resize. Double-click to reset.');
		handle.tabIndex = 0;

		let startX = 0;
		let startWidth = 0;

		handle.addEventListener('pointerdown', function (e) {
			if (e.button !== 0) return;
			e.preventDefault();
			startX = e.clientX;
			startWidth = sidebar.getBoundingClientRect().width;
			handle.setPointerCapture(e.pointerId);
			document.body.classList.add('cborg-resizing');
		});

		handle.addEventListener('pointermove', function (e) {
			if (!handle.hasPointerCapture(e.pointerId)) return;
			applySidebarWidth(sidebar, startWidth + (e.clientX - startX), false);
		});

		function stop(e) {
			if (!handle.hasPointerCapture(e.pointerId)) return;
			handle.releasePointerCapture(e.pointerId);
			document.body.classList.remove('cborg-resizing');
			applySidebarWidth(sidebar, sidebar.getBoundingClientRect().width, true);
		}
		handle.addEventListener('pointerup', stop);
		handle.addEventListener('pointercancel', stop);

		handle.addEventListener('dblclick', function () {
			applySidebarWidth(sidebar, DEFAULT_WIDTH, true);
		});

		handle.addEventListener('keydown', function (e) {
			const step = e.shiftKey ? 50 : 10;
			const current = sidebar.getBoundingClientRect().width;
			if (e.key === 'ArrowLeft') {
				e.preventDefault();
				applySidebarWidth(sidebar, current - step, true);
			} else if (e.key === 'ArrowRight') {
				e.preventDefault();
				applySidebarWidth(sidebar, current + step, true);
			} else if (e.key === 'Home') {
				e.preventDefault();
				applySidebarWidth(sidebar, MIN_WIDTH, true);
			} else if (e.key === 'End') {
				e.preventDefault();
				applySidebarWidth(sidebar, MAX_WIDTH, true);
			}
		});
	}

	window.CBORG = window.CBORG || {};
	function updateCounts(categories, virtualFilters) {
		if (Array.isArray(categories)) {
			window.CBORG_VARS.categories = categories;
			categories.forEach(cat => {
				const link = document.querySelector('#cborg-sidebar .cborg-cat-link[data-cat-slug="' + CSS.escape(cat.slug) + '"]');
				if (!link) return;
				const count = link.querySelector('.cborg-cat-count');
				if (count) count.textContent = String(cat.count);
				const badge = link.querySelector('.cborg-unused-badge');
				if (badge) {
					const tmp = document.createElement('span');
					tmp.innerHTML = unusedBadge(cat.unused);
					badge.replaceWith(tmp.firstChild);
				}
			});
		}
		if (Array.isArray(virtualFilters)) {
			window.CBORG_VARS.virtualFilters = virtualFilters;
			virtualFilters.forEach(filter => {
				const count = document.querySelector('#cborg-sidebar .cborg-cat-link[data-cat-slug="' + CSS.escape(String(filter.slug)) + '"] .cborg-cat-count');
				if (count) count.textContent = String(parseInt(filter.count, 10) || 0);
			});
		}
	}

	const COLLAPSED_KEY = 'cborg_sidebar_collapsed';

	function setCollapsed(sidebar, collapsed, save) {
		if (!sidebar) return;
		const i18n = window.CBORG_VARS?.i18n || {};
		sidebar.classList.toggle('cborg-collapsed', collapsed);
		document.documentElement.classList.toggle('cborg-sidebar-collapsed', collapsed);
		const btn = sidebar.querySelector('#cborg-collapse');
		if (btn) {
			const label = collapsed ? (i18n.expand || 'Expand panel') : (i18n.collapse || 'Collapse panel');
			btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
			btn.setAttribute('aria-label', label);
			if (btn.hasAttribute('data-tooltip')) btn.setAttribute('data-tooltip', label);
			else btn.setAttribute('title', label);
			const icon = btn.querySelector('.dashicons');
			if (icon) {
				icon.classList.toggle('dashicons-arrow-left-alt2', !collapsed);
				icon.classList.toggle('dashicons-arrow-right-alt2', collapsed);
			}
		}
		if (save) {
			try {
				localStorage.setItem(COLLAPSED_KEY, collapsed ? '1' : '0');
			} catch (e) {}
		}
	}

	function isCollapsedSaved() {
		try {
			return localStorage.getItem(COLLAPSED_KEY) === '1';
		} catch (e) {
			return false;
		}
	}

	function showNotice(message, type) {
		if (!message) return;
		let box = document.getElementById('cborg-toast');
		if (!box) {
			box = document.createElement('div');
			box.id = 'cborg-toast';
			box.setAttribute('role', 'status');
			box.setAttribute('aria-live', 'polite');
			document.body.appendChild(box);
		}
		box.textContent = message;
		box.className = 'cborg-toast cborg-toast--' + (type || 'success') + ' cborg-toast--visible';
		clearTimeout(box._cborgTimer);
		box._cborgTimer = setTimeout(() => box.classList.remove('cborg-toast--visible'), type === 'error' ? 6000 : 3500);
	}

	window.CBORG.buildSidebarHtml = buildSidebarHtml;
	window.CBORG.updateCounts = updateCounts;
	window.CBORG.setCollapsed = setCollapsed;
	window.CBORG.showNotice = showNotice;
	window.CBORG.escapeHTML = escapeHTML;
	window.CBORG.updateAllFolderIcons = updateAllFolderIcons;
	window.CBORG.placeSidebarAndWrap = placeSidebarAndWrap;
	window.CBORG.enableSidebarResize = enableSidebarResize;

})();