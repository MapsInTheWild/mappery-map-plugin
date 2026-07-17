/**
 * Locations metabox: repeatable location rows. Search OpenCage via the
 * plugin's REST endpoint and add results as rows, or add rows manually.
 */
(function () {
	'use strict';

	var rowsEl = document.getElementById('mappery-rows');
	if (!rowsEl) {
		return;
	}

	var i18n = window.mapperyAdmin.i18n;
	var template = document.getElementById('mappery-row-template');
	var searchInput = document.getElementById('mappery-search');
	var searchBtn = document.getElementById('mappery-search-btn');
	var resultsEl = document.getElementById('mappery-results');
	var addManualBtn = document.getElementById('mappery-add-manual');
	var nextIndex = parseInt(rowsEl.dataset.nextIndex, 10) || 0;

	function badgeText(source, confidence) {
		if (!source) {
			return '';
		}
		return confidence ? source + ' · ' + confidence + '/10' : source;
	}

	function addRow(data) {
		var holder = document.createElement('div');
		holder.innerHTML = template.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
		var row = holder.querySelector('.mappery-row');
		row.querySelector('.mappery-field-place').value = data.place_name || '';
		row.querySelector('.mappery-field-lat').value = data.lat === undefined ? '' : data.lat;
		row.querySelector('.mappery-field-lng').value = data.lng === undefined ? '' : data.lng;
		row.querySelector('.mappery-field-source').value = data.source || 'manual';
		row.querySelector('.mappery-field-confidence').value =
			data.confidence === undefined || data.confidence === null ? '' : data.confidence;
		row.querySelector('.mappery-row-badge').textContent = badgeText(data.source || 'manual', data.confidence);
		rowsEl.appendChild(row);
		return row;
	}

	/* Row events (delegated so added rows work too). */

	rowsEl.addEventListener('click', function (event) {
		var removeBtn = event.target.closest('.mappery-row-remove');
		if (removeBtn) {
			removeBtn.closest('.mappery-row').remove();
		}
	});

	// Editing coordinates by hand makes that row manual again.
	rowsEl.addEventListener('input', function (event) {
		if (!event.target.matches('.mappery-field-lat, .mappery-field-lng')) {
			return;
		}
		var row = event.target.closest('.mappery-row');
		row.querySelector('.mappery-field-source').value = 'manual';
		row.querySelector('.mappery-field-confidence').value = '';
		row.querySelector('.mappery-row-badge').textContent = badgeText('manual', null);
	});

	addManualBtn.addEventListener('click', function () {
		var row = addRow({ source: 'manual' });
		row.querySelector('.mappery-field-place').focus();
	});

	/* Geocode search. */

	function setMessage(text, isError) {
		resultsEl.textContent = '';
		var p = document.createElement('p');
		p.className = isError ? 'mappery-error' : 'description';
		p.textContent = text;
		resultsEl.appendChild(p);
	}

	function renderResults(results) {
		resultsEl.textContent = '';
		if (!results.length) {
			setMessage(i18n.noResults);
			return;
		}
		var list = document.createElement('ul');
		list.className = 'mappery-result-list';
		results.forEach(function (result) {
			var item = document.createElement('li');
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'button-link';
			btn.textContent = result.formatted;
			btn.title = i18n.add;
			btn.addEventListener('click', function () {
				addRow({
					place_name: result.formatted,
					lat: result.lat,
					lng: result.lng,
					source: 'opencage',
					confidence: result.confidence
				});
			});
			item.appendChild(btn);
			if (result.confidence !== null) {
				var meta = document.createElement('small');
				meta.textContent = ' (' + i18n.confidence + ' ' + result.confidence + '/10)';
				item.appendChild(meta);
			}
			list.appendChild(item);
		});
		resultsEl.appendChild(list);
	}

	function search() {
		var query = searchInput.value.trim();
		if (!query) {
			setMessage(i18n.emptyQuery);
			return;
		}
		setMessage(i18n.searching);
		searchBtn.disabled = true;
		window.wp
			.apiFetch({ path: '/mappery/v1/geocode?q=' + encodeURIComponent(query) })
			.then(function (response) {
				renderResults(response.results || []);
			})
			.catch(function (error) {
				setMessage(error && error.message ? error.message : 'Error', true);
			})
			.finally(function () {
				searchBtn.disabled = false;
			});
	}

	searchBtn.addEventListener('click', search);
	searchInput.addEventListener('keydown', function (event) {
		if (event.key === 'Enter') {
			event.preventDefault();
			search();
		}
	});
})();
