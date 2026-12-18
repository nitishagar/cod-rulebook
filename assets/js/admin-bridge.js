/* COD Rulebook bridge notice on the WooCommerce COD settings screen. */
(function () {
	'use strict';

	var cfg = window.codrbBridge || {};

	document.addEventListener('DOMContentLoaded', function () {
		var host = document.getElementById('wpbody-content');
		if (!host || !cfg.text || !cfg.url) {
			return;
		}
		var bar = document.createElement('div');
		bar.className = 'notice notice-info';
		bar.style.display = 'block';
		var p = document.createElement('p');
		p.appendChild(document.createTextNode(cfg.text + ' '));
		var a = document.createElement('a');
		a.href = cfg.url;
		a.textContent = cfg.link || cfg.url;
		p.appendChild(a);
		bar.appendChild(p);
		host.insertBefore(bar, host.firstChild);
	});
})();
