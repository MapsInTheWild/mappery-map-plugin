/**
 * Location metabox: search OpenCage via the plugin's REST endpoint and fill
 * the coordinate fields from a chosen result.
 */
(function () {
	'use strict';

	var searchInput = document.getElementById('mappery-search');
	if (!searchInput) {
		return;
	}

	var i18n = window.mapperyAdmin.i18n;
	var searchBtn = document.getElementById('mappery-search-btn');
	var resultsEl = document.getElementById('mappery-results');
	var placeEl = document.getElementById('mappery-place-name');
	var latEl = document.getElementById('mappery-latitude');
	var lngEl = document.getElementById('mappery-longitude');
	var sourceEl = document.getElementById('mappery-source');
	var confidenceEl = document.getElementById('mappery-confidence');

	function setMessage(text, isError) {
		resultsEl.textContent = '';
		var p = document.createElement('p');
		p.className = isError ? 'mappery-error' : 'description';
		p.textContent = text;
		resultsEl.appendChild(p);
	}

	function applyResult(result) {
		placeEl.value = result.formatted;
		latEl.value = result.lat;
		lngEl.value = result.lng;
		sourceEl.value = 'opencage';
		confidenceEl.value = result.confidence === null ? '' : result.confidence;
		resultsEl.textContent = '';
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
			btn.addEventListener('click', function () {
				applyResult(result);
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

	// Editing coordinates by hand makes the record manual again.
	[latEl, lngEl].forEach(function (el) {
		el.addEventListener('input', function () {
			sourceEl.value = 'manual';
			confidenceEl.value = '';
		});
	});
})();
