(function () {
	'use strict';

	var SELECTOR = 'input[name="wp_small_business_invoice_settings[iban]"]';
	var TEXTS = window.wpsbIban || {};
	var TXT_VALID = TEXTS.valid || '✔ IBAN gültig';
	var TXT_INVALID = TEXTS.invalid || '✖ Ungültige IBAN (Prüfsumme/Format fehlerhaft)';

	function isValidIban(iban) {
		var s = String(iban).replace(/\s+/g, '').toUpperCase();
		if (!/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/.test(s)) {
			return false;
		}
		if (s.indexOf('DE') === 0 && s.length !== 22) {
			return false;
		}

		var r = s.slice(4) + s.slice(0, 4);
		var rem = 0;
		for (var i = 0; i < r.length; i++) {
			var c = r.charCodeAt(i);
			var v = (c >= 65 && c <= 90) ? String(c - 55) : r.charAt(i);
			for (var j = 0; j < v.length; j++) {
				rem = (rem * 10 + parseInt(v.charAt(j), 10)) % 97;
			}
		}
		return rem === 1;
	}

	document.addEventListener('DOMContentLoaded', function () {
		var input = document.querySelector(SELECTOR);
		if (!input) {
			return;
		}

		var msg = document.createElement('span');
		msg.className = 'wpsb-iban-msg';
		msg.style.cssText = 'margin-left:10px;font-weight:600;';
		input.insertAdjacentElement('afterend', msg);

		function check() {
			var val = input.value.trim();
			if (val === '') {
				msg.textContent = '';
				input.style.borderColor = '';
				return;
			}
			if (isValidIban(val)) {
				msg.textContent = TXT_VALID;
				msg.style.color = '#008a20';
				input.style.borderColor = '#008a20';
			} else {
				msg.textContent = TXT_INVALID;
				msg.style.color = '#d63638';
				input.style.borderColor = '#d63638';
			}
		}

		input.addEventListener('blur', check);
		input.addEventListener('change', check);
		check();
	});
})();
