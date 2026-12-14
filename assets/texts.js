/* Aspetto → Testi tradotti: ricerca, filtro "da tradurre" e invio dei soli campi cambiati. */
(function () {
	var form = document.getElementById('starter-testi-form');
	if (!form) return;

	var search = document.getElementById('starter-testi-cerca');
	var missing = document.getElementById('starter-testi-mancanti');
	var groups = Array.prototype.slice.call(form.querySelectorAll('.starter-testi__group'));
	var fields = Array.prototype.slice.call(form.querySelectorAll('[data-nome]'));
	var key = 'starter-testi-aperti';
	var sending = false;

	function changed() {
		return fields.filter(function (f) { return f.value !== f.defaultValue || f.dataset.conferma; });
	}

	function filter() {
		var words = search.value.trim().toLowerCase();
		var active = words !== '' || missing.checked;

		groups.forEach(function (group) {
			var shown = 0;
			group.querySelectorAll('.starter-testi__row').forEach(function (row) {
				var field = row.querySelector('[data-nome]');
				var text = (row.textContent + (field ? ' ' + field.value + ' ' + field.placeholder : '')).toLowerCase(); // Le immagini sono link, senza campo.
				var ok = (!words || text.indexOf(words) !== -1) && (!missing.checked || /missing|outdated/.test(row.dataset.stato));
				row.hidden = !ok;
				if (ok) shown++;
			});
			group.hidden = !shown;
			if (active) group.open = shown > 0;
		});
	}

	search.addEventListener('input', filter);
	missing.addEventListener('change', filter);
	search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

	/* L'originale è cambiato ma la traduzione va ancora bene: si salva così com'è. */
	form.addEventListener('click', function (e) {
		var button = e.target.closest('[data-conferma]');
		if (!button) return;
		button.closest('.starter-testi__row').querySelector('[data-nome]').dataset.conferma = '1';
		button.disabled = true;
		button.textContent = '✓ ' + button.textContent;
	});

	/* Dopo il salvataggio si ritrovano aperti gli stessi gruppi. */
	try {
		var open = JSON.parse(sessionStorage.getItem(key) || '[]');
		groups.forEach(function (g) { if (open.indexOf(g.id) !== -1) g.open = true; });
	} catch (e) {}

	form.addEventListener('submit', function () {
		var data = {};
		changed().forEach(function (f) { data[f.dataset.nome] = f.value; });
		form.elements.testi.value = JSON.stringify(data);
		sending = true;
		try {
			sessionStorage.setItem(key, JSON.stringify(groups.filter(function (g) { return g.open; }).map(function (g) { return g.id; })));
		} catch (e) {}
	});

	window.addEventListener('beforeunload', function (e) {
		if (!sending && changed().length) e.preventDefault();
	});
})();
