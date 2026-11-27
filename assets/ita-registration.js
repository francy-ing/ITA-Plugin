(function () {
	'use strict';

	var cfg = window.itaLocale;
	var form = document.querySelector('form[data-ita="registration"]');
	if (!cfg || !form) {
		return;
	}
	var countrySelect = form.querySelector('#ita-country');
	var billingSame = form.querySelector('input[name="billing_same"]');
	var billingBox = form.querySelector('#ita-billing-fields');
	if (!countrySelect) {
		return;
	}

	function field(country, name) {
		var base = (cfg.locale['default'] && cfg.locale['default'][name]) || {};
		var over = (cfg.locale[country] && cfg.locale[country][name]) || {};
		var merged = {};
		Object.keys(base).forEach(function (k) { merged[k] = base[k]; });
		Object.keys(over).forEach(function (k) { merged[k] = over[k]; });
		return merged;
	}

	function setLabel(prefix, name, text, required) {
		var label = form.querySelector('#ita-label-' + prefix + name);
		if (!label || !text) {
			return;
		}
		label.textContent = text + (required ? ' *' : '');
	}

	function show(row, visible) {
		if (row) {
			row.classList.toggle('ita-hidden', !visible);
		}
	}

	function renderState(prefix, country, options, required) {
		var box = form.querySelector('#ita-statebox-' + prefix + 'state');
		if (!box) {
			return;
		}
		var current = box.querySelector('select, input');
		var value = current ? current.value : '';
		if (!value) {
			value = box.getAttribute('data-value') || '';
		}
		var id = 'ita-' + prefix + 'state';
		var name = prefix + 'state';
		var control;
		if (options && Object.keys(options).length) {
			control = document.createElement('select');
			var empty = document.createElement('option');
			empty.value = '';
			empty.textContent = '—';
			control.appendChild(empty);
			Object.keys(options).forEach(function (code) {
				var opt = document.createElement('option');
				opt.value = code;
				opt.textContent = options[code];
				if (code === value) {
					opt.selected = true;
				}
				control.appendChild(opt);
			});
		} else {
			control = document.createElement('input');
			control.type = 'text';
			control.maxLength = 80;
			control.value = value;
		}
		control.id = id;
		control.name = name;
		if (required) {
			control.setAttribute('required', 'required');
		}
		box.innerHTML = '';
		box.appendChild(control);
	}

	function applyAddress(prefix, country) {
		var city = field(country, 'city');
		var state = field(country, 'state');
		var zip = field(country, 'postcode');
		var options = cfg.states[country];
		var hasOptions = options && !Array.isArray(options) && Object.keys(options).length > 0;
		var stateKnownEmpty = Array.isArray(options) && options.length === 0;

		var stateHidden = !!state.hidden || stateKnownEmpty;
		var stateRequired = hasOptions && !!state.required;

		show(form.querySelector('#ita-row-' + prefix + 'city'), !city.hidden);
		show(form.querySelector('#ita-row-' + prefix + 'state'), !stateHidden);
		show(form.querySelector('#ita-row-' + prefix + 'zip'), !zip.hidden);

		setLabel(prefix, 'city', city.label, city.required !== false);
		setLabel(prefix, 'state', state.label, stateRequired);
		setLabel(prefix, 'zip', zip.label, !!zip.required);

		renderState(prefix, country, hasOptions ? options : null, stateRequired);
	}

	function apply() {
		var country = countrySelect.value;
		applyAddress('', country);
		applyAddress('billing_', country);
		form.querySelectorAll('[data-ita-only]').forEach(function (row) {
			show(row, row.getAttribute('data-ita-only') === country);
		});
	}

	function applyBilling() {
		if (billingBox && billingSame) {
			show(billingBox, !billingSame.checked);
		}
	}

	countrySelect.addEventListener('change', apply);
	if (billingSame) {
		billingSame.addEventListener('change', applyBilling);
	}
	apply();
	applyBilling();
})();

/*
 * Password: requisiti mostrati mentre si digita, conferma, "mostra password", blocco dell'invio se non va.
 * Le stesse regole sono controllate dal server (Validator::password_problem): qui servono solo a non far
 * ricaricare la pagina per un errore che si può vedere subito.
 */
(function () {
	'use strict';

	var t = window.itaPassword;
	var form = document.querySelector('form[data-ita="registration"]');
	if (!t || !form) {
		return;
	}
	var pass = form.querySelector('#ita-password');
	var confirm = form.querySelector('#ita-password_confirm');
	var email = form.querySelector('#ita-referent_email');
	if (!pass || !confirm) {
		return;
	}

	// Riepilogo errori del server: lo si porta in vista e riceve il focus (anche per chi usa lettori di schermo).
	var summary = form.querySelector('.ita-error-summary');
	if (summary) {
		summary.focus();
	}

	function item(text) {
		var li = document.createElement('li');
		li.textContent = text;
		return li;
	}

	var list = document.createElement('ul');
	list.className = 'ita-checklist';
	list.setAttribute('aria-live', 'polite');
	var rLength = item(t.length);
	var rSpaces = item(t.spaces);
	var rVariety = item(t.variety);
	var rEmail = item(t.email);
	list.appendChild(rLength);
	list.appendChild(rSpaces);
	list.appendChild(rVariety);
	list.appendChild(rEmail);
	pass.insertAdjacentElement('afterend', list);

	var matchMsg = document.createElement('p');
	matchMsg.className = 'ita-checklist-line';
	matchMsg.setAttribute('aria-live', 'polite');
	confirm.insertAdjacentElement('afterend', matchMsg);

	var toggleWrap = document.createElement('label');
	toggleWrap.className = 'ita-show-password';
	var toggle = document.createElement('input');
	toggle.type = 'checkbox';
	toggleWrap.appendChild(toggle);
	toggleWrap.appendChild(document.createTextNode(' ' + t.show));
	matchMsg.insertAdjacentElement('afterend', toggleWrap);
	toggle.addEventListener('change', function () {
		var type = toggle.checked ? 'text' : 'password';
		pass.type = type;
		confirm.type = type;
	});

	function mark(li, ok) {
		li.classList.toggle('is-ok', ok);
		li.classList.toggle('is-ko', !ok);
	}

	function state() {
		var value = pass.value;
		var lower = value.toLowerCase();
		var chars = Array.from(lower);
		var distinct = chars.filter(function (c, i) { return chars.indexOf(c) === i; }).length;
		var mail = email ? email.value.trim().toLowerCase() : '';
		var local = mail.split('@')[0] || '';
		var noEmail = !mail || (lower !== mail && (local.length < 4 || lower.indexOf(local) === -1));
		var s = {
			length: chars.length >= 12,
			spaces: value !== '' && !/\s/.test(value),
			variety: distinct >= 5,
			email: noEmail,
			match: value !== '' && value === confirm.value
		};
		s.rules = s.length && s.spaces && s.variety && s.email;
		s.ok = s.rules && s.match;
		return s;
	}

	function render() {
		var s = state();
		mark(rLength, s.length);
		mark(rSpaces, s.spaces);
		mark(rVariety, s.variety);
		mark(rEmail, s.email);
		if (confirm.value === '') {
			matchMsg.textContent = '';
			matchMsg.className = 'ita-checklist-line';
		} else {
			matchMsg.textContent = s.match ? t.match : t.mismatch;
			matchMsg.className = 'ita-checklist-line ' + (s.match ? 'is-ok' : 'is-ko');
		}
		var stale = form.querySelector('.ita-error-client');
		if (stale && s.ok) {
			stale.remove();
		}
		return s;
	}

	pass.addEventListener('input', render);
	confirm.addEventListener('input', render);
	if (email) {
		email.addEventListener('input', render);
	}
	render();

	/* Al momento dell'invio: campi obbligatori visibili, consensi e password, in un unico riepilogo in cima. */
	function labelOf(control) {
		var label = control.id ? form.querySelector('label[for="' + control.id + '"]') : null;
		if (!label) {
			label = control.closest('label');
		}
		return label ? label.textContent.replace(/\s*\*\s*$/, '').replace(/\s*\(obbligatorio\)\s*$/i, '').trim() : control.name;
	}

	function visible(el) {
		return !el.closest('.ita-hidden') && el.offsetParent !== null;
	}

	function problems() {
		var list = [];
		var seen = {};
		form.querySelectorAll('input[required], select[required], textarea[required]').forEach(function (el) {
			if (el === pass || el === confirm || !visible(el) || seen[el.name]) {
				return;
			}
			if (String(el.value).trim() === '') {
				seen[el.name] = true;
				list.push({ el: el, text: labelOf(el), msg: t.required });
			}
		});
		['consent_rules', 'consent_clauses', 'consent_privacy'].forEach(function (name) {
			var box = form.querySelector('input[name="' + name + '"]');
			if (box && !box.checked) {
				list.push({ el: box, text: (t.consents && t.consents[name]) || labelOf(box), msg: t.consent });
			}
		});
		var s = render();
		if (!s.rules) {
			list.push({ el: pass, text: labelOf(pass), msg: pass.value === '' ? t.required : t.fix });
		} else if (!s.match) {
			list.push({ el: confirm, text: labelOf(confirm), msg: confirm.value === '' ? t.required : t.mismatchShort });
		}
		return list;
	}

	function showSummary(list) {
		var box = form.querySelector('.ita-error-summary');
		if (!box) {
			box = document.createElement('div');
			box.className = 'ita-error-summary';
			box.setAttribute('role', 'alert');
			box.setAttribute('tabindex', '-1');
			form.insertBefore(box, form.firstChild);
		}
		box.innerHTML = '';
		var title = document.createElement('p');
		var strong = document.createElement('strong');
		strong.textContent = t.summary;
		title.appendChild(strong);
		box.appendChild(title);
		var ul = document.createElement('ul');
		list.forEach(function (p) {
			var li = document.createElement('li');
			var a = document.createElement('a');
			a.href = '#' + (p.el.id || '');
			a.textContent = p.text;
			a.addEventListener('click', function (e) {
				e.preventDefault();
				p.el.focus();
				p.el.scrollIntoView({ behavior: 'smooth', block: 'center' });
			});
			li.appendChild(a);
			li.appendChild(document.createTextNode(': ' + p.msg));
			ul.appendChild(li);
		});
		box.appendChild(ul);
		box.scrollIntoView({ behavior: 'smooth', block: 'start' });
		box.focus({ preventScroll: true });
	}

	form.addEventListener('submit', function (event) {
		var list = problems();
		if (!list.length) {
			return;
		}
		event.preventDefault();
		showSummary(list);
	});
})();
