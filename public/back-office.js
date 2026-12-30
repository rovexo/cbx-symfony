/*
 * The frame of the back office and the staff's sign-in page (templates/_frame_*.html.twig, staff_sign_in.html.twig).
 *
 * No module and no library: the sign-in page has none of CBX's scripts. Everything hangs on classes, so a copied
 * template keeps working as long as it keeps them:
 *
 *   .cbx-host-sidebar-toggle        folds the side bar to a strip and opens it again; the choice is kept in the
 *                                   browser (localStorage, "cbx-host-sidebar")
 *   .cbx-host-topbar-menu-button    phones: slides the side bar in over the page
 *   .cbx-host-user-menu-button      opens the person's menu (.cbx-host-user-menu-panel)
 *   .cbx-host-signin-show           shows and hides the password
 *   .cbx-host-signin-form           its button says that the sign-in is on its way
 *
 *   .ajax-target-link            a link of CBX's menu: an ordinary link on a page without .configbox-ajax-target
 *
 * Events on .cbx-host-frame, bubbling: cbxHostSidebarToggled (detail.open), cbxHostUserMenuToggled (detail.open).
 */
(() => {
	const STORE_KEY = 'cbx-host-sidebar';

	const remember = (value) => {
		try {
			window.localStorage.setItem(STORE_KEY, value);
		} catch (error) {
			// Private mode: the choice lasts for this page
		}
	};

	const recall = () => {
		try {
			return window.localStorage.getItem(STORE_KEY);
		} catch (error) {
			return null;
		}
	};

	const tell = (frame, name, open) => {
		frame.dispatchEvent(new CustomEvent(name, { bubbles: true, detail: { open } }));
	};

	const initFrame = (frame) => {
		const sidebar = frame.querySelector('.cbx-host-sidebar');
		const toggle = frame.querySelector('.cbx-host-sidebar-toggle');
		const phoneButton = frame.querySelector('.cbx-host-topbar-menu-button');
		const shade = frame.querySelector('.cbx-host-frame-shade');
		const phone = window.matchMedia('(max-width: 767px)');

		const fold = (folded) => {
			frame.classList.toggle('cbx-host-frame-folded', folded);
			toggle?.setAttribute('aria-expanded', folded ? 'false' : 'true');
			tell(frame, 'cbxHostSidebarToggled', !folded);
		};

		const slide = (open) => {
			frame.classList.toggle('cbx-host-frame-menu-open', open);
			phoneButton?.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (shade) {
				shade.hidden = !open;
			}
			tell(frame, 'cbxHostSidebarToggled', open);
		};

		// The page's own first lines put the class on already, so that nothing moves; the button follows here
		if (frame.classList.contains('cbx-host-frame-folded') || (recall() === 'folded' && !phone.matches)) {
			fold(true);
		}

		toggle?.addEventListener('click', () => {
			if (phone.matches) {
				slide(false);
				return;
			}
			const folded = !frame.classList.contains('cbx-host-frame-folded');
			fold(folded);
			remember(folded ? 'folded' : 'open');
		});

		phoneButton?.addEventListener('click', () => slide(!frame.classList.contains('cbx-host-frame-menu-open')));
		shade?.addEventListener('click', () => slide(false));
		phone.addEventListener('change', () => slide(false));

		// Phones: a screen chosen in the menu closes it, so that the screen is seen
		sidebar?.addEventListener('click', (event) => {
			if (phone.matches && event.target.closest('a')) {
				slide(false);
			}
		});

		const userMenu = frame.querySelector('.cbx-host-user-menu');
		const userButton = userMenu?.querySelector('.cbx-host-user-menu-button');
		const userPanel = userMenu?.querySelector('.cbx-host-user-menu-panel');

		const openUserMenu = (open) => {
			if (!userButton || !userPanel || userPanel.hidden === !open) {
				return;
			}
			userPanel.hidden = !open;
			userButton.setAttribute('aria-expanded', open ? 'true' : 'false');
			tell(frame, 'cbxHostUserMenuToggled', open);
		};

		userButton?.addEventListener('click', () => openUserMenu(userPanel.hidden));

		document.addEventListener('click', (event) => {
			if (userMenu && !userMenu.contains(event.target)) {
				openUserMenu(false);
			}
		});

		document.addEventListener('keydown', (event) => {
			if (event.key !== 'Escape') {
				return;
			}
			if (userPanel && !userPanel.hidden) {
				openUserMenu(false);
				userButton.focus();
			}
			if (frame.classList.contains('cbx-host-frame-menu-open')) {
				slide(false);
				phoneButton?.focus();
			}
		});
	};

	const initSignIn = (page) => {
		const show = page.querySelector('.cbx-host-signin-show');
		const field = show ? document.getElementById(show.getAttribute('aria-controls')) : null;

		show?.addEventListener('click', () => {
			const shown = field.type === 'password';
			field.type = shown ? 'text' : 'password';
			show.setAttribute('aria-pressed', shown ? 'true' : 'false');
			show.textContent = shown ? show.dataset.textHide : show.dataset.textShow;
		});

		const form = page.querySelector('.cbx-host-signin-form');
		const submit = form?.querySelector('.cbx-host-signin-submit');

		form?.addEventListener('submit', () => {
			if (!submit) {
				return;
			}
			// The field shows dots again before the browser offers to keep the password
			if (field) {
				field.type = 'password';
			}
			submit.classList.add('cbx-host-button-busy');
			submit.setAttribute('aria-disabled', 'true');
			submit.textContent = submit.dataset.textBusy ?? submit.textContent;
		});

		// Back from the next page (the browser's own cache): the button is ready again
		window.addEventListener('pageshow', (event) => {
			if (event.persisted && submit) {
				window.location.reload();
			}
		});
	};

	// CBX's menu links load a screen into the page (.ajax-target-link into .configbox-ajax-target). A page of the
	// frame that is not CBX's own (sign-in security, "not available") has no such place: there the link is an
	// ordinary link. Asked before CBX's own handler, which listens on the document while the event comes back up.
	const keepPlainLinks = (event) => {
		const link = (event.target instanceof Element) ? event.target.closest('.cbx-host-frame .ajax-target-link') : null;

		if (link !== null && document.querySelector('.configbox-ajax-target') === null) {
			event.stopPropagation();
		}
	};

	const init = () => {
		document.addEventListener('click', keepPlainLinks, true);
		document.querySelectorAll('.cbx-host-frame').forEach(initFrame);
		document.querySelectorAll('.cbx-host-signin').forEach(initSignIn);
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
