// MapLibre GL JS v6 dropped its UMD/global build, so it's imported directly
// here instead of relying on a `maplibregl` global from a separate script tag.
// Bump the ?ver= query whenever assets/vendor/maplibre-gl.mjs is re-vendored,
// so caches don't keep serving the old file under this same URL.
import * as maplibregl from '../vendor/maplibre-gl.mjs?ver=6.2.0';

/**
 * Front-end map: clustered pins for every geotagged post. Clicking an
 * unclustered pin opens a popup; if several pins sit close together (or a
 * cluster is small) it steps through them with Prev/Next.
 */
(function () {
	'use strict';

	// Pixel radius around a click within which nearby pins are treated as
	// "at this spot" and grouped into one steppable popup.
	var CLICK_RADIUS = 8;

	// Clusters with this many points or fewer open directly as a steppable
	// popup instead of zooming in. Bump this up if small clusters still feel
	// like they need an extra click to "unpack".
	var SMALL_CLUSTER_MAX = 8;

	// Screen width at or below which the mobile bottom sheet replaces the
	// desktop popup. Matches the breakpoint used in map.css for the
	// zoom/fullscreen controls.
	var MOBILE_BREAKPOINT = 768;

	function isMobile() {
		return window.matchMedia('(max-width: ' + MOBILE_BREAKPOINT + 'px)').matches;
	}

	/**
	 * Builds a fixed-to-viewport bottom sheet (with a dimmed backdrop) used
	 * in place of the desktop popup on phone-width screens. One is created
	 * per map instance and appended to <body> so it's never clipped by a
	 * theme container with overflow:hidden.
	 */
	function buildSheet() {
		var overlay = document.createElement('div');
		overlay.className = 'mappery-sheet-overlay';

		var sheet = document.createElement('div');
		sheet.className = 'mappery-sheet';

		var handle = document.createElement('div');
		handle.className = 'mappery-sheet-handle';

		var closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'mappery-sheet-close';
		closeBtn.setAttribute('aria-label', 'Close');
		closeBtn.textContent = '\u00D7';
		handle.appendChild(closeBtn);

		var body = document.createElement('div');
		body.className = 'mappery-sheet-body';

		sheet.appendChild(handle);
		sheet.appendChild(body);
		document.body.appendChild(overlay);
		document.body.appendChild(sheet);

		var scrollY = 0;
		function close() {
			sheet.classList.remove('open');
			overlay.classList.remove('open');
			document.body.style.position = '';
			document.body.style.top = '';
			document.body.style.left = '';
			document.body.style.right = '';
			window.scrollTo(0, scrollY);
		}
		function open() {
			scrollY = window.scrollY;
			document.body.style.position = 'fixed';
			document.body.style.top = '-' + scrollY + 'px';
			document.body.style.left = '0';
			document.body.style.right = '0';
			sheet.classList.add('open');
			overlay.classList.add('open');
		}

		closeBtn.addEventListener('click', close);
		overlay.addEventListener('click', close);

		return { body: body, open: open, close: close };
	}

	function initMap(container) {
		var config = JSON.parse(container.dataset.config);
		var homeView = {
			center: [
				parseFloat(container.dataset.lng) || 10,
				parseFloat(container.dataset.lat) || 25
			],
			zoom: parseFloat(container.dataset.zoom) || 1.7
		};

		var map = new maplibregl.Map({
			container: container,
			style: {
				version: 8,
				glyphs: config.glyphs,
				sources: {
					basemap: {
						type: 'raster',
						tiles: config.tiles,
						tileSize: 256,
						attribution: config.attribution
					}
				},
				layers: [{ id: 'basemap', type: 'raster', source: 'basemap' }]
			},
			center: homeView.center,
			zoom: homeView.zoom,
			dragRotate: false, // disables right-click / two-finger drag rotation
			touchPitch: false, // disables two-finger vertical drag to tilt
			pitchWithRotate: false, // prevents pitch changing alongside rotation
		});

		map.dragRotate.disable();
		map.keyboard.disableRotation(); // disables keyboard shortcuts that rotate (e.g. Shift+Left/Right)
		// Note: map.touchZoomRotate.disableRotation() is deliberately NOT called —
		// in this MapLibre version it also breaks pinch-to-zoom, not just rotation.
		// Trade-off: pinch-to-rotate remains possible on touch devices.


		map.addControl(new maplibregl.NavigationControl({
			showCompass: false,

		}), 'top-right');
		map.addControl(new HomeControl(homeView), 'top-right');
		map.addControl(new maplibregl.FullscreenControl(), 'top-right');

		var sheet = buildSheet();

		map.on('load', function () {
			fetch(container.dataset.markersUrl)
				.then(function (response) {
					if (!response.ok) {
						throw new Error('Failed to load markers (HTTP ' + response.status + ')');
					}
					return response.json();
				})
				.then(function (geojson) {
					addMarkerLayers(map, sheet, geojson);
					if (container.dataset.autofit === '1' && geojson.features.length) {
						map.fitBounds(featureBounds(geojson), { padding: 60, maxZoom: 10, duration: 0 });
					}
				})
				.catch(function (error) {
					console.error('Mappery:', error);
				});
		});
	}

	function featureBounds(geojson) {
		var bounds = new maplibregl.LngLatBounds();
		geojson.features.forEach(function (feature) {
			bounds.extend(feature.geometry.coordinates);
		});
		return bounds;
	}

	/**
	 * A button matching MapLibre's own control styling that flies back to
	 * the map's configured starting view.
	 */
	function HomeControl(homeView) {
		this._homeView = homeView;
	}

	HomeControl.prototype.onAdd = function (map) {
		this._map = map;

		this._button = document.createElement('button');
		this._button.type = 'button';
		this._button.className = 'maplibregl-ctrl-icon mappery-ctrl-home';
		this._button.setAttribute('aria-label', 'Reset view');
		this._button.title = 'Reset view';
		this._button.addEventListener('click', this._onClick.bind(this));

		this._container = document.createElement('div');
		this._container.className = 'maplibregl-ctrl maplibregl-ctrl-group';
		this._container.appendChild(this._button);

		return this._container;
	};

	HomeControl.prototype.onRemove = function () {
		this._container.parentNode.removeChild(this._container);
		this._map = undefined;
	};

	HomeControl.prototype._onClick = function () {
		this._map.easeTo({
			center: this._homeView.center,
			zoom: this._homeView.zoom,
			duration: 600
		});
	};

	function addMarkerLayers(map, sheet, geojson) {
		map.addSource('mappery-posts', {
			type: 'geojson',
			data: geojson,
			cluster: true,
			clusterMaxZoom: 14,
			clusterRadius: 50
		});

		map.addLayer({
			id: 'mappery-clusters',
			type: 'circle',
			source: 'mappery-posts',
			filter: ['has', 'point_count'],
			paint: {
				'circle-color': ['step', ['get', 'point_count'], '#5c85d6', 10, '#4264b0', 50, '#2c4680'],
				'circle-radius': ['step', ['get', 'point_count'], 16, 10, 22, 50, 28],
				'circle-stroke-width': 2,
				'circle-stroke-color': '#ffffff'
			}
		});

		map.addLayer({
			id: 'mappery-cluster-count',
			type: 'symbol',
			source: 'mappery-posts',
			filter: ['has', 'point_count'],
			layout: {
				'text-field': ['get', 'point_count_abbreviated'],
				'text-font': ['Noto Sans Regular'],
				'text-size': 13
			},
			paint: { 'text-color': '#ffffff' }
		});

		map.addLayer({
			id: 'mappery-points',
			type: 'circle',
			source: 'mappery-posts',
			filter: ['!', ['has', 'point_count']],
			paint: {
				'circle-color': '#e2574c',
				'circle-radius': 7,
				'circle-stroke-width': 2,
				'circle-stroke-color': '#ffffff'
			}
		});

		map.on('click', 'mappery-clusters', function (event) {
			var feature = event.features[0];
			var clusterId = feature.properties.cluster_id;
			var pointCount = feature.properties.point_count;
			var source = map.getSource('mappery-posts');

			if (pointCount <= SMALL_CLUSTER_MAX) {
				source.getClusterLeaves(clusterId, pointCount, 0)
					.then(function (leaves) {
						openStepperPopup(map, sheet, leaves, feature.geometry.coordinates, event.lngLat);
					})
					.catch(function (error) {
						console.error('Mappery:', error);
					});
				return;
			}

			source.getClusterExpansionZoom(clusterId).then(function (zoom) {
				map.easeTo({ center: feature.geometry.coordinates, zoom: zoom });
			});
		});

		map.on('click', 'mappery-points', function (event) {
			var bbox = [
				[event.point.x - CLICK_RADIUS, event.point.y - CLICK_RADIUS],
				[event.point.x + CLICK_RADIUS, event.point.y + CLICK_RADIUS]
			];
			var nearby = map.queryRenderedFeatures(bbox, { layers: ['mappery-points'] });
			if (!nearby.length) {
				return;
			}
			openStepperPopup(map, sheet, nearby, event.features[0].geometry.coordinates, event.lngLat);
		});

		['mappery-clusters', 'mappery-points'].forEach(function (layer) {
			map.on('mouseenter', layer, function () {
				map.getCanvas().style.cursor = 'pointer';
			});
			map.on('mouseleave', layer, function () {
				map.getCanvas().style.cursor = '';
			});
		});
	}

	/**
	 * Removes duplicate markers (the same pin can be returned twice near
	 * tile edges) and orders newest post first.
	 */
	function dedupeAndSort(features) {
		var seen = {};
		var result = [];
		features.forEach(function (feature) {
			var id = feature.properties.marker_id;
			if (!seen[id]) {
				seen[id] = true;
				result.push(feature);
			}
		});
		result.sort(function (a, b) {
			return (b.properties.date || 0) - (a.properties.date || 0);
		});
		return result;
	}

	/**
	 * Opens a single popup (desktop) or bottom sheet (mobile) for a set of
	 * features, with Prev/Next when there's more than one.
	 */
	function openStepperPopup(map, sheet, rawFeatures, coordinates, lngLat) {
		var features = dedupeAndSort(rawFeatures);
		if (!features.length) {
			return;
		}

		if (isMobile()) {
			openMobileSheet(sheet, features);
			return;
		}

		var adjusted = coordinates.slice();
		// Keep the popup on the copy of the world the user clicked.
		while (Math.abs(lngLat.lng - adjusted[0]) > 180) {
			adjusted[0] += lngLat.lng > adjusted[0] ? 360 : -360;
		}

		var index = 0;

		var popup = new maplibregl.Popup({ maxWidth: '300px', closeButton: true })
			.setLngLat(adjusted)
			.setDOMContent(buildPopup(features, index, goTo))
			.addTo(map);

		function goTo(newIndex) {
			index = newIndex;
			popup.setDOMContent(buildPopup(features, index, goTo));
		}

		// Close if the person clicks anywhere outside the popup, including
		// off the map entirely (MapLibre's own closeOnClick only covers
		// clicks elsewhere on the map canvas).
		function onDocumentClick(clickEvent) {
			var popupElement = popup.getElement();
			if (popupElement && !popupElement.contains(clickEvent.target)) {
				popup.remove();
			}
		}
		document.addEventListener('click', onDocumentClick, true);
		popup.on('close', function () {
			document.removeEventListener('click', onDocumentClick, true);
		});
	}

	function openMobileSheet(sheet, features) {
		var index = 0;

		function render() {
			sheet.body.textContent = '';
			sheet.body.appendChild(buildPopup(features, index, goTo));
		}
		function goTo(newIndex) {
			index = newIndex;
			render();
		}

		render();
		sheet.open();
	}

	// Built with DOM APIs (not innerHTML) so post titles/excerpts are inert text.
	function buildPopup(features, index, onStep) {
		var props = features[index].properties;
		var total = features.length;

		var root = document.createElement('div');
		root.className = 'mappery-popup' + (total > 1 ? ' mappery-popup--stepping' : '');

		if (total > 1) {
			var pager = document.createElement('div');
			pager.className = 'mappery-popup-pager';
			pager.textContent = 'Post ' + (index + 1) + ' of ' + total;
			root.appendChild(pager);
		}

		if (props.image) {
			var img = document.createElement('img');
			img.src = props.image;
			img.alt = props.title;
			img.loading = 'lazy';
			img.className = 'mappery-popup-image';
			root.appendChild(img);
		}

		var body = document.createElement('div');
		body.className = 'mappery-popup-body';

		var titleLink = document.createElement('a');
		titleLink.href = props.url;
		titleLink.className = 'mappery-popup-title-link';
		var title = document.createElement('strong');
		title.textContent = props.title;
		titleLink.appendChild(title);
		body.appendChild(titleLink);

		if (props.place_name) {
			var place = document.createElement('small');
			place.textContent = props.place_name;
			body.appendChild(place);
		}

		if (props.excerpt) {
			var excerpt = document.createElement('p');
			excerpt.textContent = props.excerpt;
			body.appendChild(excerpt);
		}

		root.appendChild(body);

		if (total > 1) {
			var nav = document.createElement('div');
			nav.className = 'mappery-popup-nav';

			var prev = document.createElement('button');
			prev.type = 'button';
			prev.textContent = '← Prev';
			prev.disabled = index === 0;
			prev.addEventListener('click', function () {
				onStep(index - 1);
			});

			var next = document.createElement('button');
			next.type = 'button';
			next.textContent = 'Next →';
			next.disabled = index === total - 1;
			next.addEventListener('click', function () {
				onStep(index + 1);
			});

			nav.appendChild(prev);
			nav.appendChild(next);
			root.appendChild(nav);
		}

		return root;
	}

	// Bootstraps every map on the page. Runs last, after every function above
	// (including HomeControl's prototype methods) is fully defined.
	document.querySelectorAll('.mappery-map').forEach(initMap);
})();
