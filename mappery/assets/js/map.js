/**
 * Front-end map: clustered pins for every geotagged post, popup with the
 * featured image and excerpt on click.
 */
(function () {
	'use strict';

	var config = window.mapperyMapConfig;
	if (!config || typeof maplibregl === 'undefined') {
		return;
	}

	document.querySelectorAll('.mappery-map').forEach(initMap);

	function initMap(container) {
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
			center: [
				parseFloat(container.dataset.lng) || 10,
				parseFloat(container.dataset.lat) || 25
			],
			zoom: parseFloat(container.dataset.zoom) || 1.7,
			dragRotate: false,        // disables right-click / two-finger drag rotation
			touchZoomRotate: false,   // disables touch rotation gesture entirely
			pitchWithRotate: false,   // prevents pitch changing alongside rotation
		});

		map.dragRotate.disable();
		map.touchZoomRotate.disableRotation();
		map.keyboard.disableRotation(); // disables keyboard shortcuts that rotate (e.g. Shift+Left/Right)


		map.addControl(new maplibregl.NavigationControl({
			showCompass: false,

		}), 'top-right');
		map.addControl(new maplibregl.FullscreenControl(), 'top-right');

		map.on('load', function () {
			fetch(container.dataset.markersUrl)
				.then(function (response) {
					if (!response.ok) {
						throw new Error('Failed to load markers (HTTP ' + response.status + ')');
					}
					return response.json();
				})
				.then(function (geojson) {
					addMarkerLayers(map, geojson);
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

	function addMarkerLayers(map, geojson) {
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
			map.getSource('mappery-posts')
				.getClusterExpansionZoom(feature.properties.cluster_id)
				.then(function (zoom) {
					map.easeTo({ center: feature.geometry.coordinates, zoom: zoom });
				});
		});

		map.on('click', 'mappery-points', function (event) {
			var feature = event.features[0];
			var coordinates = feature.geometry.coordinates.slice();
			// Keep the popup on the copy of the world the user clicked.
			while (Math.abs(event.lngLat.lng - coordinates[0]) > 180) {
				coordinates[0] += event.lngLat.lng > coordinates[0] ? 360 : -360;
			}
			new maplibregl.Popup({ offset: 12, maxWidth: '320px' })
				.setLngLat(coordinates)
				.setDOMContent(buildPopup(feature.properties))
				.addTo(map);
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

	// Built with DOM APIs (not innerHTML) so post titles/excerpts are inert text.
	function buildPopup(props) {
		var root = document.createElement('div');
		root.className = 'mappery-popup';

		var link = document.createElement('a');
		link.href = props.url;

		if (props.image) {
			var img = document.createElement('img');
			img.src = props.image;
			img.alt = props.title;
			img.loading = 'lazy';
			link.appendChild(img);
		}

		var title = document.createElement('strong');
		title.textContent = props.title;
		link.appendChild(title);
		root.appendChild(link);

		if (props.excerpt) {
			var excerpt = document.createElement('p');
			excerpt.textContent = props.excerpt;
			root.appendChild(excerpt);
		}

		if (props.place_name) {
			var place = document.createElement('small');
			place.textContent = props.place_name;
			root.appendChild(place);
		}

		return root;
	}
})();
