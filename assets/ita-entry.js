/* Scheda prodotto: domande specifiche e avviso sull'importazione nell'UE (regolamento art. 4), aggiornati mentre si compila.
   Stessa regola di Validator::eligibility, che resta il controllo che conta. */
(function () {
	'use strict';
	var cfg = window.itaEntry;
	if (!cfg) { return; }
	function el(id) { return document.getElementById(id); }
	var sub = el('ita-subcategory_id'), country = el('ita-country_production');
	var animal = el('ita-contains_animal'), plant = el('ita-contains_plant');
	var box = el('ita-art4'), questions = el('ita-eu-questions');
	if (!sub || !country || !box || !questions) { return; }

	function wrapper(input) { return input ? input.closest('.ita-cond') : null; }
	function toggle(node, show) { if (node) { node.hidden = !show; } }
	function has(list, code) { return (list || []).indexOf(code) !== -1; }

	function update() {
		var cons = cfg.constraints[sub.value] || '';
		toggle(wrapper(animal), cons === 'check_animal');
		toggle(wrapper(plant), cons === 'check_plant');

		var type = '';
		if (cons === 'animal' || cons === 'plant') { type = cons; }
		else if (cons === 'check_animal' && animal && animal.value === 'yes') { type = 'animal'; }
		else if (cons === 'check_plant' && plant && plant.value === 'yes') { type = 'plant'; }

		var code = country.value, needs = false, text = '';
		if (code) {
			if (has(cfg.blocked, code)) { needs = true; text = cfg.texts.blocked; }
			else if (type && !has(cfg.eu, code) && !has(cfg[type], code)) { needs = true; text = cfg.texts[type]; }
		}
		if (needs) { box.innerHTML = text; }
		toggle(box, needs);
		toggle(questions, needs);
	}

	[sub, country, animal, plant].forEach(function (node) {
		if (node) { node.addEventListener('change', update); }
	});
	update();
}());
