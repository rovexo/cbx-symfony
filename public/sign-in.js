/**
 * The staff's sign-in page: the passkey buttons (.cbx-host-signin-passkey). Everything else on the page is plain
 * forms; the fields' and buttons' behaviour is back-office.js.
 *
 * A button names where to ask for the passkey's question (data-options-url, answers JSON {options} or {message}) and
 * where to post what the browser answered (data-submit-url, field `response`). With data-username-field it sends the
 * e-mail address typed there (signing in with the passkey alone); with data-way it posts that way too (the second
 * step). What goes wrong is written into the card's .cbx-host-signin-answer.
 *
 * The browser's half of passkeys is CBX's own module (assets/javascript/passkeys.js), named by this script's
 * data-passkeys.
 */
const script = document.querySelector('script[data-passkeys]');
const token = document.querySelector('input[name="_token"]')?.value ?? '';

const say = (button, text) => {
	const place = button.closest('.cbx-host-signin-card')?.querySelector('.cbx-host-signin-answer');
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

const setBusy = (button, busy) => {
	const label = button.querySelector('span') ?? button;
	if (busy) {
		button.dataset.textIdle = label.textContent;
		label.textContent = button.dataset.textBusy ?? label.textContent;
	} else if (button.dataset.textIdle !== undefined) {
		label.textContent = button.dataset.textIdle;
	}
	button.disabled = busy;
	button.classList.toggle('cbx-host-button-busy', busy);
	button.setAttribute('aria-busy', busy ? 'true' : 'false');
};

const post = (url, fields) => {
	const form = document.createElement('form');
	form.method = 'post';
	form.action = url;
	form.hidden = true;
	Object.entries(fields).forEach(([name, value]) => {
		const field = document.createElement('input');
		field.type = 'hidden';
		field.name = name;
		field.value = value;
		form.appendChild(field);
	});
	document.body.appendChild(form);
	form.submit();
};

const usePasskey = async (button) => {
	const {default: passkeys} = await import(script.dataset.passkeys);

	if (!passkeys.isSupported()) {
		say(button, button.dataset.textUnsupported ?? '');
		return;
	}

	const usernameField = button.dataset.usernameField ? document.getElementById(button.dataset.usernameField) : null;
	const body = new URLSearchParams({_token: token});
	if (usernameField) {
		body.set('username', usernameField.value.trim());
	}

	say(button, '');
	setBusy(button, true);

	try {
		const answer = await fetch(button.dataset.optionsUrl, {method: 'POST', body, headers: {Accept: 'application/json'}, credentials: 'same-origin'});
		const data = await answer.json();

		if (!answer.ok || !data.options) {
			say(button, data.message ?? '');
			setBusy(button, false);
			usernameField?.focus();
			return;
		}

		let response;
		try {
			response = await passkeys.getAssertion(data.options);
		} catch (error) {
			say(button, button.dataset.textCancelled ?? '');
			setBusy(button, false);
			return;
		}

		const fields = {_token: token, response, return: document.querySelector('input[name="return"]')?.value ?? new URLSearchParams(window.location.search).get('return') ?? ''};
		if (button.dataset.way) {
			fields.way = button.dataset.way;
		}
		post(button.dataset.submitUrl, fields);
	} catch (error) {
		say(button, button.dataset.textCancelled ?? '');
		setBusy(button, false);
	}
};

document.querySelectorAll('.cbx-host-signin-passkey').forEach((button) => {
	button.addEventListener('click', () => usePasskey(button));
});
