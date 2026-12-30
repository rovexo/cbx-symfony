/**
 * "Sign-in security" of the back office (.cbx-host-security): everything on the page is plain forms; this script
 * adds what a form cannot do by itself.
 *
 * - A form with data-confirm asks that question before it is sent.
 * - A form's submit button shows data-text-busy and takes no second click while the form is on its way.
 * - .cbx-host-security-passkey-form: on submit the browser makes a passkey. The form names where the question for it
 *   comes from (data-options-url, answers JSON {options} or {message}); what the browser answered goes into the field
 *   `response`, and the form is sent. What goes wrong is written into the form's .cbx-host-security-answer.
 * - .cbx-host-security-copy copies the codes of its section (.cbx-host-security-code).
 *
 * The browser's half of passkeys is CBX's own module (assets/javascript/passkeys.js), named by this script's
 * data-passkeys.
 */
const script = document.querySelector('script[data-passkeys]');

const setBusy = (form, busy) => {
	const button = form.querySelector('button[type="submit"]');
	if (!button) {
		return;
	}
	const label = button.querySelector('span') ?? button;
	if (busy) {
		button.dataset.textIdle = label.textContent;
		label.textContent = button.dataset.textBusy ?? label.textContent;
	} else if (button.dataset.textIdle !== undefined) {
		label.textContent = button.dataset.textIdle;
	}
	button.classList.toggle('cbx-host-button-busy', busy);
	button.setAttribute('aria-busy', busy ? 'true' : 'false');
	button.setAttribute('aria-disabled', busy ? 'true' : 'false');
};

const say = (form, text) => {
	const place = form.querySelector('.cbx-host-security-answer');
	if (!place) {
		return;
	}
	place.textContent = '';
	if (text !== '') {
		const message = document.createElement('div');
		message.className = 'cbx-host-message cbx-host-message-error';
		message.setAttribute('role', 'alert');
		message.textContent = text;
		place.appendChild(message);
	}
};

const makePasskey = async (form) => {
	const {default: passkeys} = await import(script.dataset.passkeys);

	if (!passkeys.isSupported()) {
		say(form, form.dataset.textUnsupported ?? '');
		return;
	}

	say(form, '');
	setBusy(form, true);

	try {
		const body = new URLSearchParams({_token: form.elements._token.value});
		const answer = await fetch(form.dataset.optionsUrl, {method: 'POST', body, headers: {Accept: 'application/json'}, credentials: 'same-origin'});
		const data = await answer.json();

		if (!answer.ok || !data.options) {
			say(form, data.message ?? '');
			setBusy(form, false);
			return;
		}

		form.elements.response.value = await passkeys.createCredential(data.options);
		form.dataset.ready = '1';
		form.submit();
	} catch (error) {
		say(form, form.dataset.textCancelled ?? '');
		setBusy(form, false);
	}
};

const init = (page) => {
	page.querySelectorAll('form').forEach((form) => {
		form.addEventListener('submit', (event) => {
			if (form.querySelector('[aria-busy="true"]')) {
				event.preventDefault();
				return;
			}
			if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
				event.preventDefault();
				return;
			}
			if (form.classList.contains('cbx-host-security-passkey-form')) {
				event.preventDefault();
				makePasskey(form);
				return;
			}
			setBusy(form, true);
		});
	});

	page.querySelectorAll('.cbx-host-security-copy').forEach((button) => {
		button.addEventListener('click', async () => {
			const codes = [...button.closest('section').querySelectorAll('.cbx-host-security-code')].map((code) => code.textContent.trim());
			try {
				await navigator.clipboard.writeText(codes.join('\n'));
				button.textContent = button.dataset.textDone ?? button.textContent;
			} catch (error) {
				// No clipboard here: the codes stay on the page to be copied by hand
			}
		});
	});

	// Back from the next page (the browser's own cache): the buttons are ready again
	window.addEventListener('pageshow', (event) => {
		if (event.persisted) {
			page.querySelectorAll('form').forEach((form) => setBusy(form, false));
		}
	});
};

document.querySelectorAll('.cbx-host-security').forEach(init);
