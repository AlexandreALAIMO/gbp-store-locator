/**
 * WP Store Locator — JavaScript principal
 *
 * Dépendances :
 *   - Google Maps JavaScript API (libraries=places, loading=async)
 *   - @googlemaps/markerclusterer
 *
 * wslConfig (injecté par wp_localize_script) :
 *   restUrl, nonce, defaultLat, defaultLng, defaultZoom, defaultRadius,
 *   markerIcon, markerActive, markerWidth, markerHeight, i18n
 */

/* global google, markerClusterer, wslConfig */

'use strict';

// ── État global ────────────────────────────────────────────────────────────────

let map, clusterer;
let markers      = [];
let allStores    = [];
let activeId     = null;
let activeMarker = null; // référence au marqueur actif pour restaurer son icône
let searchCenter = null; // {lat, lng} du dernier centre de recherche

// ── Init callback Google Maps ──────────────────────────────────────────────────

window.wslInitMap = function () {
    const el = document.getElementById('wsl-map');
    if (!el) {
        if (window.wslSingleMapInit) window.wslSingleMapInit();
        return;
    }

    // wp_localize_script transmet tout en string — forcer les types numériques
    const defaultLat  = parseFloat(wslConfig.defaultLat)  || 46.603354;
    const defaultLng  = parseFloat(wslConfig.defaultLng)  || 1.888334;
    const defaultZoom = parseInt(wslConfig.defaultZoom, 10) || 6;

    map = new google.maps.Map(el, {
        center:            { lat: defaultLat, lng: defaultLng },
        zoom:              defaultZoom,
        mapId:             wslConfig.mapId || 'DEMO_MAP_ID',
        mapTypeControl:    false,
        streetViewControl: false,
        fullscreenControl: true,
        // 'auto' : Google bascule en 'cooperative' quand la page est défilable
        // (sur mobile, un doigt scrolle la page, deux doigts manipulent la carte),
        // ce qui évite de « piéger » le défilement comme le faisait 'greedy'.
        gestureHandling:   'auto',
    });

    clusterer = new markerClusterer.MarkerClusterer({ map });

    // Autocomplete classique — compatible avec Places API standard (pas besoin de Places API New)
    const container = document.getElementById('wsl-autocomplete-container');
    if (container) {
        const input = document.createElement('input');
        input.type        = 'text';
        input.placeholder = wslConfig.i18n.searchPlaceholder || 'Adresse, ville…';
        input.className   = 'wsl-locator__search-input';
        input.setAttribute('aria-label', wslConfig.i18n.searchPlaceholder || 'Adresse, ville…');
        container.appendChild(input);

        const autocomplete = new google.maps.places.Autocomplete(input, {
            types: ['geocode'],
        });

        autocomplete.addListener('place_changed', function () {
            const place = autocomplete.getPlace();
            if (!place.geometry?.location) return;
            const lat = place.geometry.location.lat();
            const lng = place.geometry.location.lng();
            // On ne zoome pas ici : fitMapToRadius (dans loadStores) gère le zoom
            // selon le rayon sélectionné, comme pour la géolocalisation.
            loadStores(lat, lng);
        });
    }

    document.getElementById('wsl-geolocate-btn')
        ?.addEventListener('click', geolocate);

    ['wsl-radius-select', 'wsl-service-select', 'wsl-open-now-check'].forEach(id => {
        document.getElementById(id)?.addEventListener('change', () => {
            if (searchCenter) {
                loadStores(searchCenter.lat, searchCenter.lng);
            } else {
                loadStores(); // pas de centre : recharge sans filtre de distance
            }
        });
    });

    loadStores();

    if (window.wslSingleMapInit) window.wslSingleMapInit();
};

// ── Géolocalisation ────────────────────────────────────────────────────────────

function geolocate() {
    if (!navigator.geolocation) {
        alert(wslConfig.i18n.geolocationUnsupported || 'Géolocalisation non supportée par votre navigateur.');
        return;
    }

    const btn = document.getElementById('wsl-geolocate-btn');
    btn?.classList.add('wsl-locator__geolocate--loading');

    navigator.geolocation.getCurrentPosition(
        (pos) => {
            btn?.classList.remove('wsl-locator__geolocate--loading');
            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;
            map.panTo({ lat, lng });
            map.setZoom(13);
            loadStores(lat, lng);
        },
        (err) => {
            btn?.classList.remove('wsl-locator__geolocate--loading');
            console.warn('Geolocation error:', err.message);
        }
    );
}

// ── Chargement des magasins (REST API) ─────────────────────────────────────────

function loadStores(lat, lng) {
    const radius  = parseInt(document.getElementById('wsl-radius-select')?.value || wslConfig.defaultRadius, 10);
    const service = document.getElementById('wsl-service-select')?.value || '';
    const openNow = document.getElementById('wsl-open-now-check')?.checked ? 1 : 0;

    showLoading(true);

    const params = new URLSearchParams({
        radius,
        open_now: openNow,
        service,
        limit: 100,
        _wpnonce: wslConfig.nonce,
    });

    if (lat !== undefined && lng !== undefined) {
        params.set('lat', lat);
        params.set('lng', lng);
        searchCenter = { lat, lng };
    }

    fetch(`${wslConfig.restUrl}?${params}`)
        .then(r => r.json())
        .then(stores => {
            allStores = stores;
            renderMarkers(stores);
            renderList(stores);
            // Adapter la vue au rayon dès qu'un centre est défini
            if (lat !== undefined && lng !== undefined) {
                fitMapToRadius(lat, lng, radius);
            }
        })
        .catch(err => {
            console.error('WSL API error:', err);
        })
        .finally(() => {
            showLoading(false);
        });
}

// ── Zoom adapté au rayon ───────────────────────────────────────────────────────

function fitMapToRadius(lat, lng, radiusKm) {
    const circle = new google.maps.Circle({
        center: { lat, lng },
        radius: radiusKm * 1000, // km → mètres
    });
    map.fitBounds(circle.getBounds());
    circle.setMap(null); // on n'affiche pas le cercle, on veut juste ses bounds
}

// ── Utilitaire : créer le contenu d'un marqueur ───────────────────────────────
//
// On utilise un <div> avec background-image CSS plutôt qu'un élément SVG inline
// ou un <img> : c'est la méthode la plus fiable avec AdvancedMarkerElement
// (le SVG inline via createElementNS peut ne pas s'afficher selon les navigateurs,
// et les data-URI en src d'img peuvent être bloqués par le shadow DOM du composant).
//
// Ancrage : AdvancedMarkerElement pointe sur le bas-centre de l'élément content.
// Le div a exactement les dimensions du marqueur ; le SVG pin est positionné
// background-position: center bottom pour aligner la pointe sur les coordonnées.

function buildMarkerDataUrl(color) {
    const svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 36 46">'
        + '<path d="M18 0C8.06 0 0 8.06 0 18c0 12.64 16.36 26.74 17.06 27.34a1.5 1.5 0 0 0 1.88 0C19.64 44.74 36 30.64 36 18 36 8.06 27.94 0 18 0z" fill="' + color + '"/>'
        + '<circle cx="18" cy="18" r="8" fill="#fff"/>'
        + '</svg>';
    return 'data:image/svg+xml,' + encodeURIComponent(svg);
}

function makeMarkerContent(customUrl, color) {
    const w   = parseInt(wslConfig.markerWidth,  10) || 36;
    const h   = parseInt(wslConfig.markerHeight, 10) || 46;
    const src = customUrl || buildMarkerDataUrl(color || '#2563eb');

    const el = document.createElement('div');
    el.style.width              = w + 'px';
    el.style.height             = h + 'px';
    el.style.backgroundImage    = "url('" + src + "')";
    el.style.backgroundSize     = 'contain';
    el.style.backgroundRepeat   = 'no-repeat';
    el.style.backgroundPosition = 'center bottom';
    return el;
}

// ── Marqueurs ──────────────────────────────────────────────────────────────────

function renderMarkers(stores) {
    if (markers.length > 0) {
        clusterer.clearMarkers(true);
    }
    markers      = [];
    activeMarker = null;
    activeId     = null;

    const { AdvancedMarkerElement } = google.maps.marker;

    stores.forEach(store => {
        if (!store.lat || !store.lng) return;

        const marker = new AdvancedMarkerElement({
            position: { lat: parseFloat(store.lat), lng: parseFloat(store.lng) },
            title:    store.title,
            content:  makeMarkerContent(wslConfig.markerIcon, wslConfig.markerColor),
        });

        marker.addListener('click', () => selectStore(store, marker));
        marker._storeId = store.id;
        markers.push(marker);
    });

    clusterer.addMarkers(markers);

    // Ajuste la vue pour englober tous les marqueurs (uniquement sans centre défini)
    if (markers.length > 0 && !searchCenter) {
        const bounds = new google.maps.LatLngBounds();
        markers.forEach(m => bounds.extend(m.position));
        map.fitBounds(bounds, 60);
    }
}

// ── InfoWindow partagée ────────────────────────────────────────────────────────

let infoWindow = null;

function selectStore(store, marker) {
    // Fermer l'infowindow précédente
    if (infoWindow) infoWindow.close();

    // Restaurer l'icône de l'ancien marqueur actif
    if (activeMarker && activeMarker !== marker) {
        activeMarker.content = makeMarkerContent(wslConfig.markerIcon, wslConfig.markerColor);
    }

    // Activer le nouveau marqueur
    activeId     = store.id;
    activeMarker = marker;
    marker.content = makeMarkerContent(wslConfig.markerActive, wslConfig.markerActiveColor);

    renderListHighlight();

    const addr      = escapeHtml( [store.address?.street, store.address?.city].filter(Boolean).join(', ') );
    const title     = escapeHtml( store.title );
    const permalink = escapeHtml( store.permalink );
    const phone     = escapeHtml( store.phone );
    const phoneHref = escapeHtml( (store.phone || '').replace(/\s/g, '') );
    const mapsLink  = `https://www.google.com/maps/dir/?api=1&destination=${store.lat},${store.lng}`;
    const stars     = renderStarsHtml(store.rating);
    const badge     = store.is_open
        ? `<span class="wsl-badge wsl-badge--open">${escapeHtml(wslConfig.i18n.open)}</span>`
        : `<span class="wsl-badge wsl-badge--closed">${escapeHtml(wslConfig.i18n.closed)}</span>`;
    const todayHours = store.today_hours ? `<small>${escapeHtml(store.today_hours)}</small>` : '';
    const distance   = store.distance !== null ? `<small>${escapeHtml(store.distance)} km</small>` : '';
    const services   = store.services?.length
        ? `<div class="wsl-infowindow__services">${store.services.map(s => `<span class="wsl-tag">${escapeHtml(s.name)}</span>`).join('')}</div>`
        : '';

    const content = `
        <div class="wsl-infowindow">
            <strong class="wsl-infowindow__title">
                <a href="${permalink}" target="_blank" rel="noopener">${title}</a>
            </strong>
            <div class="wsl-infowindow__meta">${badge} ${todayHours} ${distance}</div>
            ${stars ? `<div class="wsl-infowindow__rating">${stars} <small>${escapeHtml(store.rating)}/5 (${escapeHtml(store.review_count)} ${escapeHtml(wslConfig.i18n.reviewsLabel)})</small></div>` : ''}
            ${addr ? `<p class="wsl-infowindow__address">📍 ${addr}</p>` : ''}
            ${store.phone ? `<p><a href="tel:${phoneHref}">📞 ${phone}</a></p>` : ''}
            ${services}
            <div class="wsl-infowindow__actions">
                <a href="${permalink}" class="wsl-btn" target="_blank" rel="noopener">${escapeHtml(wslConfig.i18n.viewStore)}</a>
                <a href="${mapsLink}" class="wsl-btn wsl-btn--secondary" target="_blank" rel="noopener">🗺 ${escapeHtml(wslConfig.i18n.directions)}</a>
            </div>
        </div>
    `;

    infoWindow = new google.maps.InfoWindow({ content });
    infoWindow.open(map, marker);
    map.panTo({ lat: parseFloat(store.lat), lng: parseFloat(store.lng) });
}

// ── Liste des résultats ────────────────────────────────────────────────────────

function renderList(stores) {
    const listEl  = document.getElementById('wsl-store-list');
    const countEl = document.getElementById('wsl-results-count');
    if (!listEl) return;

    if (countEl) {
        if (stores.length) {
            const isPlural = stores.length > 1;
            const pattern  = (isPlural ? wslConfig.i18n.resultsPlural : wslConfig.i18n.resultsSingular) || '{count} {entity}';
            const entity   = isPlural ? wslConfig.i18n.entityPlural : wslConfig.i18n.entitySingular;
            countEl.textContent = pattern
                .replace('{count}', stores.length)
                .replace('{entity}', entity);
        } else {
            countEl.textContent = wslConfig.i18n.noResults;
        }
    }

    if (!stores.length) {
        listEl.innerHTML = `<p class="wsl-locator__no-results">${wslConfig.i18n.noResults}</p>`;
        return;
    }

    listEl.innerHTML = stores.map(store => {
        const name  = escapeHtml( store.title );
        const addr  = escapeHtml( [store.address?.street, store.address?.zip, store.address?.city].filter(Boolean).join(' ') );
        const phone = escapeHtml( store.phone );
        const phoneHref = escapeHtml( (store.phone || '').replace(/\s/g, '') );
        const permalink = escapeHtml( store.permalink );
        const stars = renderStarsHtml(store.rating);
        const badge = store.is_open
            ? `<span class="wsl-badge wsl-badge--open">${escapeHtml(wslConfig.i18n.open)}</span>`
            : `<span class="wsl-badge wsl-badge--closed">${escapeHtml(wslConfig.i18n.closed)}</span>`;
        const distance = store.distance !== null ? `<span class="wsl-list-item__distance">${escapeHtml(store.distance)} km</span>` : '';
        const thumb = store.thumbnail
            ? `<img src="${escapeHtml(store.thumbnail)}" alt="" class="wsl-list-item__thumb" loading="lazy">`
            : '';
        const services = store.services?.length
            ? `<div class="wsl-list-item__services">${store.services.map(s => `<span class="wsl-tag">${escapeHtml(s.name)}</span>`).join('')}</div>`
            : '';

        return `
            <article class="wsl-list-item${store.id === activeId ? ' wsl-list-item--active' : ''}"
                     data-id="${store.id}" data-lat="${store.lat}" data-lng="${store.lng}">
                ${thumb}
                <div class="wsl-list-item__body">
                    <div class="wsl-list-item__header">
                        <strong class="wsl-list-item__name">${name}</strong>
                        ${distance}
                    </div>
                    <div class="wsl-list-item__meta">
                        ${badge}
                        ${store.today_hours ? `<small>${escapeHtml(store.today_hours)}</small>` : ''}
                    </div>
                    ${stars && store.rating ? `<div class="wsl-list-item__rating">${stars} <small>${escapeHtml(store.rating)}</small></div>` : ''}
                    ${addr ? `<p class="wsl-list-item__address">📍 ${addr}</p>` : ''}
                    ${store.phone ? `<p class="wsl-list-item__phone"><a href="tel:${phoneHref}">📞 ${phone}</a></p>` : ''}
                    ${services}
                    <div class="wsl-list-item__actions">
                        <a href="${permalink}" class="wsl-btn" style="font-size:0.82em;padding:5px 10px">${escapeHtml(wslConfig.i18n.viewStore)}</a>
                    </div>
                </div>
            </article>
        `;
    }).join('');

    listEl.querySelectorAll('.wsl-list-item').forEach(el => {
        el.addEventListener('click', (e) => {
            if (e.target.tagName === 'A') return;
            const id     = parseInt(el.dataset.id);
            const store  = allStores.find(s => s.id === id);
            const marker = markers.find(m => m._storeId === id);
            if (store && marker) selectStore(store, marker);
        });
    });
}

function renderListHighlight() {
    document.querySelectorAll('.wsl-list-item').forEach(el => {
        el.classList.toggle('wsl-list-item--active', parseInt(el.dataset.id) === activeId);
    });
    document.querySelector('.wsl-list-item--active')
        ?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// ── Utilitaires ────────────────────────────────────────────────────────────────

function showLoading(show) {
    const el = document.getElementById('wsl-map-loading');
    if (!el) return;
    el.classList.toggle('wsl-locator__loading--visible', show);
}

/**
 * Échappe une valeur destinée à être injectée dans du HTML via innerHTML.
 * Indispensable : les données proviennent de l'API REST (titres, adresses,
 * téléphones, services saisis en back-office) et sont insérées sans
 * assainissement par le navigateur. Sans ça : XSS stocké.
 */
function escapeHtml(value) {
    if (value === null || value === undefined) return '';
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// ⚠️ Doit rester synchronisé avec WSL_Single::render_stars() (PHP, frontend/class-single.php).
// Même algorithme (plein / demi à ≥ 0,5 / vide) pour un rendu identique carte ↔ fiche.
function renderStarsHtml(rating) {
    if (!rating) return '';
    const full  = Math.floor(rating);
    const half  = (rating - full) >= 0.5 ? 1 : 0;
    const empty = 5 - full - half;
    return '<span class="wsl-stars">'
        + '<span class="wsl-star wsl-star--full">★</span>'.repeat(full)
        + (half ? '<span class="wsl-star wsl-star--half">★</span>' : '')
        + '<span class="wsl-star wsl-star--empty">☆</span>'.repeat(empty)
        + '</span>';
}
