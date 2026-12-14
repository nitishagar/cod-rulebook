/**
 * COD Rulebook admin builders: hide-rule rows and per-zone overrides.
 *
 * Both builders edit the JSON inside Woo's own settings textareas, so saving
 * stays on the native flow. With JS disabled the raw boxes remain usable.
 */
(function () {
	'use strict';

	var cfg = window.codrbAdmin || {};
	var TYPES = [
		{ value: 'cart_total', label: 'Cart total' },
		{ value: 'products', label: 'Products' },
		{ value: 'categories', label: 'Categories' },
		{ value: 'shipping_zone', label: 'Shipping zone' },
		{ value: 'shipping_method', label: 'Shipping method' },
		{ value: 'postcode', label: 'Postcode' },
		{ value: 'country', label: 'Country' },
		{ value: 'state', label: 'State' },
		{ value: 'city', label: 'City' },
		{ value: 'user_role', label: 'User role' },
		{ value: 'customer_type', label: 'Customer type' },
		{ value: 'virtual', label: 'Virtual items' }
	];

	function el(tag, cls, text) {
		var node = document.createElement(tag);
		if (cls) node.className = cls;
		if (text !== undefined && text !== null) node.textContent = text;
		return node;
	}

	function select(options, value) {
		var s = el('select');
		options.forEach(function (opt) {
			var o = el('option', null, opt.label);
			o.value = opt.value;
			if (opt.value === value) o.selected = true;
			s.appendChild(o);
		});
		return s;
	}

	function input(value, placeholder, size) {
		var i = el('input');
		i.type = 'text';
		i.value = value || '';
		if (placeholder) i.placeholder = placeholder;
		if (size) i.size = size;
		return i;
	}

	function splitList(text) {
		return (text || '')
			.split(/[\n,]+/)
			.map(function (part) { return part.trim(); })
			.filter(function (part) { return part !== ''; });
	}

	function findField(name) {
		return document.querySelector('textarea[name="' + name + '"]');
	}

	function readJson(box, fallback) {
		try {
			var parsed = JSON.parse(box.value.trim() === '' ? 'null' : box.value);
			return parsed === null || parsed === undefined ? fallback : parsed;
		} catch (e) {
			return fallback;
		}
	}

	/* ------------------------------------------------------------------ */
	/* Rule builder                                                        */
	/* ------------------------------------------------------------------ */

	function operandEditors(row, rule, refresh) {
		var wrap = el('span', 'codrb-operands');
		var type = rule.type;

		function modeSelect(modes, current) {
			var labels = {
				in: 'is one of', not_in: 'is not one of',
				any_present: 'cart contains any of', none_present: 'cart contains none of',
				guest: 'visitor is a guest', logged_in: 'visitor is logged in'
			};
			var s = select(modes.map(function (m) { return { value: m, label: labels[m] || m }; }), current);
			s.className = 'codrb-mode';
			s.addEventListener('change', function () { rule.mode = s.value; refresh(); });
			return s;
		}

		function listInput(current, placeholder) {
			var box = input((current || []).join(', '), placeholder, 28);
			box.addEventListener('input', function () { rule._listText = box.value; });
			rule._listText = box.value;
			return box;
		}

		if (type === 'cart_total') {
			var cond = select(
				[{ value: 'above', label: 'is above' }, { value: 'below', label: 'is below' }],
				rule.condition || 'above'
			);
			rule.condition = cond.value;
			cond.addEventListener('change', function () { rule.condition = cond.value; });
			var amount = input(rule.amount || '', 'Amount', 10);
			amount.addEventListener('input', function () { rule.amount = amount.value; });
			wrap.appendChild(el('span', null, 'Cart total '));
			wrap.appendChild(cond);
			wrap.appendChild(amount);
		} else if (type === 'products' || type === 'categories') {
			wrap.appendChild(modeSelect(['any_present', 'none_present'], rule.mode || 'any_present'));
			rule.mode = rule.mode || 'any_present';
			wrap.appendChild(listInput(rule.ids, type === 'products' ? 'Product IDs, e.g. 12, 34' : 'Category IDs, e.g. 5, 9'));
		} else if (type === 'shipping_zone') {
			wrap.appendChild(modeSelect(['in', 'not_in'], rule.mode || 'in'));
			rule.mode = rule.mode || 'in';
			var zoneSelect = el('select');
			zoneSelect.multiple = true;
			zoneSelect.size = Math.min(6, Object.keys(cfg.zones || { 0: '' }).length);
			zoneSelect.className = 'codrb-zones';
			var chosen = {};
			(rule.zone_ids || []).forEach(function (id) { chosen[String(id)] = true; });
			Object.keys(cfg.zones || { 0: 'Rest of the world' }).forEach(function (id) {
				var o = el('option', null, cfg.zones[id]);
				o.value = id;
				if (chosen[id]) o.selected = true;
				zoneSelect.appendChild(o);
			});
			zoneSelect.addEventListener('change', function () {
				rule.zone_ids = Array.prototype.filter.call(zoneSelect.options, function (o) { return o.selected; })
					.map(function (o) { return o.value; });
			});
			rule.zone_ids = Array.prototype.filter.call(zoneSelect.options, function (o) { return o.selected; })
				.map(function (o) { return o.value; });
			wrap.appendChild(zoneSelect);
		} else if (type === 'shipping_method') {
			wrap.appendChild(modeSelect(['in', 'not_in'], rule.mode || 'in'));
			rule.mode = rule.mode || 'in';
			wrap.appendChild(listInput(rule.method_ids, 'e.g. flat_rate, flat_rate:3'));
		} else if (type === 'postcode') {
			wrap.appendChild(modeSelect(['in', 'not_in'], rule.mode || 'in'));
			rule.mode = rule.mode || 'in';
			wrap.appendChild(listInput(rule.patterns, 'e.g. 302001, 302010-302020, 1234*'));
		} else if (type === 'country' || type === 'state' || type === 'city') {
			wrap.appendChild(modeSelect(['in', 'not_in'], rule.mode || 'in'));
			rule.mode = rule.mode || 'in';
			wrap.appendChild(listInput(rule.values, type === 'country' ? 'e.g. IN, AE' : 'Comma-separated values'));
		} else if (type === 'user_role') {
			var mode = modeSelect(['in', 'not_in', 'guest', 'logged_in'], rule.mode || 'in');
			wrap.appendChild(mode);
			rule.mode = rule.mode || 'in';
			if (rule.mode === 'in' || rule.mode === 'not_in') {
				wrap.appendChild(listInput(rule.roles, 'Role slugs, e.g. customer, subscriber'));
			}
		} else if (type === 'customer_type') {
			var kind = select(
				[
					{ value: 'first_order', label: 'placing their first order' },
					{ value: 'returning', label: 'is a returning customer' },
					{ value: 'guest', label: 'is checking out as guest' }
				],
				rule.kind || 'first_order'
			);
			rule.kind = kind.value;
			kind.addEventListener('change', function () { rule.kind = kind.value; });
			wrap.appendChild(el('span', null, 'Customer is '));
			wrap.appendChild(kind);
		} else if (type === 'virtual') {
			var scope = select(
				[
					{ value: 'contains', label: 'cart contains virtual/downloadable items' },
					{ value: 'only', label: 'cart is only virtual/downloadable items' }
				],
				rule.scope || 'contains'
			);
			rule.scope = scope.value;
			scope.addEventListener('change', function () { rule.scope = scope.value; });
			wrap.appendChild(scope);
		}
		return wrap;
	}

	function serializeRule(rule) {
		var out = { id: rule.id, type: rule.type, message: rule.message || '' };
		if (rule.type === 'cart_total') {
			out.condition = rule.condition || 'above';
			out.amount = (rule.amount || '').trim();
		} else if (rule.type === 'products' || rule.type === 'categories') {
			out.mode = rule.mode || 'any_present';
			out.ids = splitList(rule._listText !== undefined ? rule._listText : (rule.ids || []).join(','))
				.map(function (v) { return parseInt(v, 10); })
				.filter(function (v) { return !isNaN(v); });
		} else if (rule.type === 'shipping_zone') {
			out.mode = rule.mode || 'in';
			out.zone_ids = rule.zone_ids || [];
		} else if (rule.type === 'shipping_method') {
			out.mode = rule.mode || 'in';
			out.method_ids = splitList(rule._listText !== undefined ? rule._listText : (rule.method_ids || []).join(','));
		} else if (rule.type === 'postcode') {
			out.mode = rule.mode || 'in';
			out.patterns = splitList(rule._listText !== undefined ? rule._listText : (rule.patterns || []).join(','));
		} else if (rule.type === 'country' || rule.type === 'state' || rule.type === 'city') {
			out.mode = rule.mode || 'in';
			out.values = splitList(rule._listText !== undefined ? rule._listText : (rule.values || []).join(','));
		} else if (rule.type === 'user_role') {
			out.mode = rule.mode || 'in';
			out.roles = (out.mode === 'in' || out.mode === 'not_in')
				? splitList(rule._listText !== undefined ? rule._listText : (rule.roles || []).join(','))
				: [];
		} else if (rule.type === 'customer_type') {
			out.kind = rule.kind || 'first_order';
		} else if (rule.type === 'virtual') {
			out.scope = rule.scope || 'contains';
		}
		return out;
	}

	function buildRules(box) {
		var rules = readJson(box, []);
		if (!Array.isArray(rules)) rules = [];
		var counter = rules.length;

		box.style.display = 'none';
		var container = el('div', 'codrb-rules');
		box.parentNode.insertBefore(container, box);

		function sync() {
			box.value = JSON.stringify(rules.map(serializeRule));
		}

		function render() {
			container.innerHTML = '';
			rules.forEach(function (rule, index) {
				var row = el('div', 'codrb-rule');
				var typeSel = select(TYPES, rule.type || 'cart_total');
				rule.type = typeSel.value;
				typeSel.className = 'codrb-type';
				typeSel.addEventListener('change', function () {
					rule.type = typeSel.value;
					delete rule._listText;
					render();
				});
				row.appendChild(typeSel);
				row.appendChild(operandEditors(row, rule, render));
				var msg = input(rule.message || '', 'Note (shown on the order)', 22);
				msg.className = 'codrb-message';
				msg.addEventListener('input', function () { rule.message = msg.value; sync(); });
				row.appendChild(msg);
				var del = el('button', 'button codrb-remove', 'Remove');
				del.type = 'button';
				del.addEventListener('click', function () { rules.splice(index, 1); render(); });
				row.appendChild(del);
				row.addEventListener('input', sync);
				row.addEventListener('change', sync);
				container.appendChild(row);
			});
			var add = el('button', 'button codrb-add', 'Add rule');
			add.type = 'button';
			add.addEventListener('click', function () {
				counter += 1;
				rules.push({ id: 'r' + counter, type: 'cart_total', condition: 'above', amount: '', message: '' });
				render();
				sync();
			});
			container.appendChild(add);
			sync();
		}
		render();
	}

	/* ------------------------------------------------------------------ */
	/* Per-zone overrides                                                  */
	/* ------------------------------------------------------------------ */

	function buildZones(box) {
		var overrides = readJson(box, {});
		if (Array.isArray(overrides) || typeof overrides !== 'object' || overrides === null) overrides = {};
		var rows = Object.keys(overrides).map(function (id) {
			return { zone: id, fixed: overrides[id].fixed || '', percent: overrides[id].percent || '' };
		});

		box.style.display = 'none';
		var container = el('div', 'codrb-zone-table');
		box.parentNode.insertBefore(container, box);

		function sync() {
			var out = {};
			rows.forEach(function (row) { out[row.zone] = { fixed: row.fixed, percent: row.percent }; });
			box.value = JSON.stringify(out);
		}

		function zoneOptions(selected) {
			return Object.keys(cfg.zones || { 0: 'Rest of the world' })
				.map(function (id) { return { value: id, label: cfg.zones[id] }; })
				.sort(function (a, b) { return parseInt(a.value, 10) - parseInt(b.value, 10); });
		}

		function render() {
			container.innerHTML = '';
			rows.forEach(function (row, index) {
				var line = el('div', 'codrb-zone-row');
				var zoneSel = select(zoneOptions(), row.zone);
				zoneSel.addEventListener('change', function () { row.zone = zoneSel.value; sync(); });
				var fixed = input(row.fixed, 'Fixed', 8);
				fixed.addEventListener('input', function () { row.fixed = fixed.value; sync(); });
				var percent = input(row.percent, 'Percent', 8);
				percent.addEventListener('input', function () { row.percent = percent.value; sync(); });
				var del = el('button', 'button codrb-remove', 'Remove');
				del.type = 'button';
				del.addEventListener('click', function () { rows.splice(index, 1); render(); sync(); });
				line.appendChild(zoneSel);
				line.appendChild(el('span', null, 'Fixed '));
				line.appendChild(fixed);
				line.appendChild(el('span', null, 'Percent '));
				line.appendChild(percent);
				line.appendChild(del);
				container.appendChild(line);
			});
			var add = el('button', 'button codrb-add', 'Add zone override');
			add.type = 'button';
			add.addEventListener('click', function () {
				rows.push({ zone: '0', fixed: '', percent: '' });
				render();
				sync();
			});
			container.appendChild(add);
			sync();
		}
		render();
	}

	document.addEventListener('DOMContentLoaded', function () {
		if (!cfg.rulesField && !cfg.zonesField) return;
		var rulesBox = cfg.rulesField ? findField(cfg.rulesField) : null;
		if (rulesBox) buildRules(rulesBox);
		var zonesBox = cfg.zonesField ? findField(cfg.zonesField) : null;
		if (zonesBox) buildZones(zonesBox);
	});
})();
