document.addEventListener('DOMContentLoaded', function () {

		var nav = document.querySelector('.cbio-nav');
		if (!nav) return;
		var key = 'cbio_nav_groups';
		var saved = {};
		try { saved = JSON.parse(localStorage.getItem(key) || '{}') || {}; } catch (e) {}
		nav.querySelectorAll('.cbio-nav-group').forEach(function (group) {
			var id = group.getAttribute('data-group');
			var hasActive = !!group.querySelector('.cbio-sidebar-item--active, .is-expanded');
			if (!hasActive && Object.prototype.hasOwnProperty.call(saved, id)) {
				group.classList.toggle('is-open', !!saved[id]);
			}
			var button = group.querySelector('.cbio-nav-toggle');
			button.setAttribute('aria-expanded', group.classList.contains('is-open') ? 'true' : 'false');
			button.addEventListener('click', function () {
				var open = !group.classList.contains('is-open');
				group.classList.toggle('is-open', open);
				button.setAttribute('aria-expanded', open ? 'true' : 'false');
				saved[id] = open;
				try { localStorage.setItem(key, JSON.stringify(saved)); } catch (e) {}
			});
		});
		var mobile = nav.querySelector('.cbio-nav-mobile-toggle');
		var current = nav.querySelector('.cbio-nav-current');
		var label = nav.querySelector('.cbio-nav-mobile-label');
		if (label && current) label.textContent = current.textContent;
		if (mobile) {
			mobile.addEventListener('click', function () {
				var open = !nav.classList.contains('is-mobile-open');
				nav.classList.toggle('is-mobile-open', open);
				mobile.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}
	
});
