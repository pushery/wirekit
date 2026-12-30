/**
 * WireKit Map Alpine component — a peer-dependency adapter.
 *
 * Like chart (Chart.js) and editor (Tiptap), WireKit ships the themed chrome,
 * the declarative API, and the Alpine glue — but never bundles the heavy map
 * library. The app installs MapLibre GL (default) or Leaflet and supplies the
 * tiles; this glue detects whichever is present and drives it.
 *
 * The accessible path is the marker list rendered by the Blade view — always in
 * the DOM, never gated on the library. The visual map is a progressive
 * enhancement: if no supported library is loaded, the component degrades to the
 * list + a placeholder (and a one-time console hint, mirroring chart.js).
 *
 * Lifecycle resources held on `this`:
 *   - _map (the library map instance) — destroyed (remove()) in destroy().
 *   - _resizeObserver — disconnected in destroy().
 *   - while no engine is present: a `wirekit:map-engine` listener on window, and the
 *     timers and `load` listener of utils/await-peer.js, which looks for an engine and
 *     holds back the missing-engine hint. All released in destroy(), and the moment an
 *     engine boots the map.
 *   - _stopViewSync and _stopMarkersSync — the observers of the root's `data-wk-view` and
 *     `data-wk-markers`, through which a render's center, zoom and markers arrive in the
 *     running map. Released in destroy().
 *
 * @param {Object} config
 * @param {Array}  config.center   - [lat, lng]; with `zoom`, for a factory built outside Blade.
 *                                   Without both the view comes from the root's `data-wk-view`.
 * @param {number} config.zoom
 * @param {Array}  config.markers  - [{id,lat,lng,label,intent?}], for a factory built outside
 *                                   Blade. Without them the markers come from the root's
 *                                   `data-wk-markers`.
 * @param {string} config.provider - 'maplibre' | 'leaflet'
 * @param {string} config.styleUrl - tile/style URL (provider-specific)
 * @param {string} config.attribution - tile attribution HTML (Leaflet provider; shown
 *   in Leaflet's attribution control). Required by some tile sources (e.g. Osm).
 */
import { keepRaw } from '../utils/keep-raw.js';
import { prefersReducedMotion } from '../utils/motion.js';
import { awaitPeer } from '../utils/await-peer.js';
import { jsonValue, observeServerValue } from '../utils/server-value.js';

/*
 * The attributes of the root that carry what a render changes: the view (center and zoom) and the
 * markers. In `x-data` a change to either would have Alpine set the component back to the new
 * expression and start it again, which builds the map anew at its first view.
 */
const VIEW_ATTRIBUTE = 'data-wk-view';
const MARKERS_ATTRIBUTE = 'data-wk-markers';

/**
 * Map engines the host handed over, keyed by provider name.
 *
 * MapLibre GL 6 is published as an ES module only, and an ES module sets no global:
 * `import * as maplibregl from 'maplibre-gl'` leaves `window.maplibregl` undefined. A
 * bundled app passes the module here instead and needs no global at all. The window
 * globals are the fallback, so a page that assigns `window.maplibregl` itself — or
 * loads Leaflet's classic build, which sets `window.L` — needs no registration.
 */
const engines = {};

/** Dispatched on `window` by registerMapEngine(), so a map that mounted first can boot. */
const ENGINE_EVENT = 'wirekit:map-engine';

/**
 * Hand a map engine to every `<x-wirekit::map>` on the page — including maps that mounted
 * before it arrived, which boot the moment it does.
 *
 * @param {'maplibre'|'leaflet'} name
 * @param {object} engine  the module namespace: `import * as maplibregl from 'maplibre-gl'`
 */
export function registerMapEngine(name, engine) {
    // Thrown rather than tolerated: an engine filed under a name nothing looks up, or a
    // default export that is not the library, would read as registered and leave every map
    // on its fallback list with nothing in the console to say why.
    if (name !== 'maplibre' && name !== 'leaflet') {
        throw new TypeError(`registerMapEngine: unknown engine "${name}" — expected "maplibre" or "leaflet".`);
    }

    const entry = name === 'maplibre' ? 'Map' : 'map';

    if (!engine || typeof engine[entry] !== 'function') {
        throw new TypeError(`registerMapEngine: the "${name}" engine has no ${entry}() — pass the module namespace (import * as …), not its default export.`);
    }

    engines[name] = engine;

    if (typeof window !== 'undefined' && typeof window.dispatchEvent === 'function' && typeof CustomEvent === 'function') {
        window.dispatchEvent(new CustomEvent(ENGINE_EVENT, { detail: { name } }));
    }
}

/** The engine behind a provider name: a registered one first, then the classic window global. */
function engineFor(name) {
    if (engines[name]) return engines[name];
    if (typeof window === 'undefined') return null;

    return (name === 'maplibre' ? window.maplibregl : window.L) || null;
}

/**
 * A zoom level as a number, or `fallback` where none is given. Zero is a level, the whole world in
 * one tile, so it is read as one rather than taken for a missing value.
 *
 * @param {unknown} value
 * @param {number} fallback
 * @returns {number}
 */
function zoomOf(value, fallback) {
    if (value === null || value === undefined || value === '') {
        return fallback;
    }

    const level = Number(value);

    return Number.isFinite(level) ? level : fallback;
}

export default function wirekitMap(config = {}) {
    return {
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        _loadFailureWarned: null,
        _tileLoaded: null,
        _tileFailed: null,

        /**
         * A marker's coordinates, to four decimals — roughly 11 meters, which is
         * the precision a list entry can usefully show.
         *
         * `Number` is unreachable from a directive under Alpine's CSP build, and
         * the coercion is not decorative: a marker's lat/lng arrive from the
         * developer's payload and may well be strings, on which toFixed does not
         * exist.
         */
        formatCoordinates(marker) {
            return `${Number(marker.lat).toFixed(4)}, ${Number(marker.lng).toFixed(4)}`;
        },

        center: Array.isArray(config.center) ? config.center : [0, 0],
        zoom: zoomOf(config.zoom, 2),
        markers: Array.isArray(config.markers) ? config.markers.map((m) => ({ ...m })) : [],
        provider: config.provider || 'maplibre',
        // 'respect' (default) | 'ignore' — whether prefers-reduced-data withholds tiles.
        reducedData: config.reducedData || 'respect',
        // True when tiles were withheld for the data preference rather than missing.
        // The template shows a "load anyway" control on this, not on `available`.
        dataDeferred: false,
        // The accessible name of a role="button" marker. Translated on the server —
        // this file has no translator — with the English kept as the fallback so a
        // directly-constructed factory still names its pins.
        _markerLabel: config.markerLabel || 'Map marker',
        styleUrl: config.styleUrl || null,
        attribution: config.attribution || null,
        available: false,
        // Currently-selected marker id (set by a list click or a map-pin click).
        // The Blade list highlights the matching row, so clicking a pin and clicking
        // a list row stay in sync.
        selectedId: null,
        _map: null,
        // ResizeObserver that keeps the GL canvas matched to its container (held so
        // destroy() can disconnect it — defensive observer cleanup).
        _resizeObserver: null,
        // The provider actually resolved at init (may differ from `provider` when it
        // falls back to whichever library is present). Drives _addMarker + panTo.
        _resolved: null,
        // id → library marker instance, so realtime upsert/remove and selection can
        // reach the rendered pins (not just the reactive `markers` array / the list).
        _markers: {},
        // While no engine is present: the `wirekit:map-engine` listener that boots this map
        // the moment one is registered, and the stop function utils/await-peer.js returns.
        // Both are released by _stopAwaitingEngine().
        _onEngine: null,
        _stopAwaitingPeer: null,
        // Stop following the root's view and markers; released in destroy().
        _stopViewSync: null,
        _stopMarkersSync: null,

        init() {
            /*
             * The view and the markers are read from attributes of the root rather than from
             * `x-data`, so the expression renders the same on every update, and followed from
             * there: markers the server changes reach the list and the pins, and a center or zoom
             * it changes moves the map, while the reader's own pan and zoom stay as long as the
             * server's view does. Values passed in `config`, as by a factory built outside Blade,
             * are taken as given. Read before the data preference below, so the list follows the
             * server even while the canvas waits.
             */
            const root = this.$root;

            if (typeof root?.getAttribute === 'function') {
                if (config.center === undefined && config.zoom === undefined) {
                    this._takeView(jsonValue(root.getAttribute(VIEW_ATTRIBUTE)), false);
                    this._stopViewSync = observeServerValue(root, (raw) => this._takeView(jsonValue(raw), true), VIEW_ATTRIBUTE);
                }

                if (config.markers === undefined) {
                    this._takeMarkers(jsonValue(root.getAttribute(MARKERS_ATTRIBUTE)));
                    this._stopMarkersSync = observeServerValue(root, (raw) => this._takeMarkers(jsonValue(raw)), MARKERS_ATTRIBUTE);
                }
            }

            /*
             * Tiles are the largest network cost this library can cause, and the only
             * one it controls at runtime.
             *
             * A reader who has asked their browser for less data has asked for exactly
             * this: a map view fetches tile after tile as it settles, and does it again
             * on every pan. Nothing else WireKit ships fetches anything — the stylesheet
             * contains no `url()` at all — so a CSS-level answer to this preference would
             * save precisely zero bytes and only look like an answer.
             *
             * The map is not broken by declining. It falls back to the accessible marker
             * list it already shows whenever the engine is absent, so the addresses,
             * names and links are all still there; what is withheld is the canvas. The
             * reader gets a control to load it anyway, because withholding without a way
             * through is a worse answer than not asking.
             *
             * `reducedData="ignore"` opts a specific map out — a delivery-tracking view
             * where the canvas is the content rather than an illustration of it.
             */
            if (this._prefersReducedData()) {
                this.available = false;
                this.dataDeferred = true;

                return;
            }

            this._boot();
        },
        destroy() {
            if (this._stopViewSync) {
                this._stopViewSync();
                this._stopViewSync = null;
            }
            if (this._stopMarkersSync) {
                this._stopMarkersSync();
                this._stopMarkersSync = null;
            }
            // An engine that arrives after this map is gone must not boot it, and a pending
            // missing-engine hint must not speak for a map that no longer exists.
            this._stopAwaitingEngine();
            // Disconnect the ResizeObserver before tearing the map down so a final
            // resize callback can't fire against a removed map — defensive observer
            // cleanup; a callback after teardown would break browser tests.
            if (this._resizeObserver && typeof this._resizeObserver.disconnect === 'function') {
                this._resizeObserver.disconnect();
            }
            this._resizeObserver = null;
            if (this._map && typeof this._map.remove === 'function') {
                this._map.remove();
            }
            this._map = null;
            this._markers = {};
        },

        /**
         * Has the reader asked their browser for less data?
         *
         * `prefers-reduced-data` is above this library's support baseline, which is
         * exactly why it is safe to read: a browser that does not know the query returns
         * `matches: false`, so the map loads its tiles right away. Nothing depends on the
         * feature: it is a progressive enhancement, and the enhancement is a saving rather
         * than a flourish.
         *
         * `matchMedia` itself is guarded because the Alpine factories are constructed in
         * a bare Node harness where it does not exist.
         */
        _prefersReducedData() {
            if (this.reducedData === 'ignore') {
                return false;
            }

            if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
                return false;
            }

            return window.matchMedia('(prefers-reduced-data: reduce)').matches === true;
        },

        /** Load the tiles anyway, from the control the fallback shows. */
        loadAnyway() {
            this.dataDeferred = false;
            this._boot();
        },

        /**
         * Draw the map if an engine is here, otherwise wait for one.
         *
         * One path for init() and loadAnyway(), so the two cannot drift. The library init
         * is wrapped in try/catch so a misconfigured tile source or style never breaks the
         * page — the marker list still works.
         */
        _boot() {
            this.available = this._detectProvider() !== null;

            if (!this.available) {
                this._awaitEngine();

                return;
            }

            this._stopAwaitingEngine();

            try {
                this._initLibrary();
            } catch (e) {
                this.available = false;
                this._warnMissing(e);
            }
        },

        /**
         * No engine yet: boot the moment one is registered or lands on `window`, and only later
         * call it missing.
         *
         * A bundled app registers MapLibre from its own entry, and that entry can run after
         * Alpine has mounted this map — a route-level entry, a dynamic import(). A page reached
         * through `wire:navigate` can do the same with a global: Livewire starts Alpine on the
         * new body once the new head's `src` scripts have loaded, and an inline module or a
         * script in the body runs after that. Saying "missing" on the spot would print an error
         * on a page that is about to work, and a developer who gates a browser suite on a clean
         * console would get a red run from a correct setup.
         *
         * So the map asks the way the chart adapters ask (utils/await-peer.js): it looks again
         * and again, the hint waits for the page to finish loading and a grace period after
         * that, and an engine that lands even later still boots the map. A registration does
         * not wait for the next look: its event boots the map at once.
         */
        _awaitEngine() {
            if (typeof window === 'undefined' || typeof window.addEventListener !== 'function') {
                this._warnMissing();

                return;
            }

            if (!this._onEngine) {
                this._onEngine = () => {
                    if (this.available || this.dataDeferred) return;
                    if (this._detectProvider() !== null) this._boot();
                };
                window.addEventListener(ENGINE_EVENT, this._onEngine);
            }

            if (!this._stopAwaitingPeer) {
                this._stopAwaitingPeer = awaitPeer({
                    isReady: () => this._detectProvider() !== null,
                    onReady: () => {
                        this._stopAwaitingPeer = null;
                        if (!this.available && !this.dataDeferred) this._boot();
                    },
                    onMissing: () => this._warnMissing(),
                });
            }
        },

        /** Release everything _awaitEngine() set up. Safe to call when it set up nothing. */
        _stopAwaitingEngine() {
            if (this._onEngine && typeof window !== 'undefined' && typeof window.removeEventListener === 'function') {
                window.removeEventListener(ENGINE_EVENT, this._onEngine);
            }

            this._onEngine = null;

            if (this._stopAwaitingPeer) {
                this._stopAwaitingPeer();
                this._stopAwaitingPeer = null;
            }
        },

        // ── Provider detection ───────────────────────────────────────────
        _detectProvider() {
            if (typeof window === 'undefined') return null;
            if (this.provider === 'leaflet' && engineFor('leaflet')) return 'leaflet';
            if (this.provider === 'maplibre' && engineFor('maplibre')) return 'maplibre';
            // Fall back to whichever is present.
            if (engineFor('maplibre')) return 'maplibre';
            if (engineFor('leaflet')) return 'leaflet';
            return null;
        },

        _initLibrary() {
            const el = this.$refs.canvas;
            if (!el) return;
            const which = this._detectProvider();
            this._resolved = which;
            // Resolved per call rather than kept on `this`: Alpine deep-proxies component
            // state, and the engine is a module namespace nothing here should wrap.
            const engine = engineFor(which);
            let map = null;
            if (which === 'maplibre') {
                map = new engine.Map({
                    container: el,
                    style: this.styleUrl || 'https://demotiles.maplibre.org/style.json',
                    center: [this.center[1], this.center[0]], // maplibre is [lng, lat]
                    zoom: this.zoom,
                });
            } else if (which === 'leaflet') {
                map = engine.map(el).setView(this.center, this.zoom);
                // Pass attribution through to Leaflet's tileLayer so the tile
                // source's required credit (e.g. OSM's '© OpenStreetMap
                // contributors') shows in the attribution control.
                if (this.styleUrl) {
                    const layer = engine.tileLayer(
                        this.styleUrl,
                        this.attribution ? { attribution: this.attribution } : undefined,
                    );
                    // Leaflet reports a tile that failed to load only through
                    // `tileerror` and logs nothing itself, so without this the
                    // canvas stays blank with no word in the console. The hint
                    // waits for `load`, which Leaflet fires once every tile in
                    // view has settled, loaded or failed: a tile missing at the
                    // edge of a set that covers one area fails as well, often
                    // before the others arrive, while the map draws.
                    if (typeof layer.on === 'function') {
                        layer.on('tileload', () => { this._tileLoaded = true; });
                        layer.on('tileerror', () => { this._tileFailed = true; });
                        layer.on('load', () => {
                            if (this._tileFailed && !this._tileLoaded) this._warnLoadFailure();
                        });
                    }
                    layer.addTo(map);
                }
            }
            // Mark the library instance raw before storing it on Alpine state.
            // Alpine deep-proxies component data via its vendored Vue reactivity,
            // and a proxied MapLibre map corrupts its internal WebGL render chain:
            // the style + tiles fetch fine (the network shows them loading) but the
            // GL canvas paints blank, while DOM markers still project — the exact
            // half-broken "tiles load, map stays empty" symptom. Leaflet renders
            // via DOM/img tiles and tolerates the proxy, but we mark both for
            // parity. `__v_skip` is the flag Vue's markRaw() sets and reactive()
            // honors — the same flag the editor sets on its ProseMirror instance.
            this._map = keepRaw(map);
            // Zoom controls. Leaflet's L.map() ships a zoom control by default, but
            // MapLibre ships no UI — add the standard NavigationControl (zoom in/out
            // + compass) so both engines have on-canvas zoom buttons (MapLibre
            // otherwise has no zoom buttons). Guarded for a stubbed/older
            // build without NavigationControl.
            if (which === 'maplibre' && this._map && typeof this._map.addControl === 'function'
                && typeof engine.NavigationControl === 'function') {
                this._map.addControl(new engine.NavigationControl());
            }
            // MapLibre logs an error itself only while nothing listens for `error`:
            // its `fire()` hands an ErrorEvent to `console.error` when there is no
            // listener, and to the listeners instead when there is one. So this
            // listener passes every error on unchanged, and adds the one-time hint
            // for a request that failed (a CSP connect-src block, a certificate
            // interception, the network, an HTTP error).
            if (which === 'maplibre' && this._map && typeof this._map.on === 'function') {
                this._map.on('error', (event) => this._reportMapError(event));
            }
            // Keep the GL canvas matched to its container.
            //
            // A ResizeObserver re-measures on every container size change
            // (responsive reflow, font load, sidebar wrap, container queries) and
            // calls the library's own resize — the canonical pattern for a
            // dynamically-sized map mount. The rAF is a belt-and-braces resize
            // right after mount; the load handler covers a style that
            // finishes after the last resize. All three are idempotent.
            //
            // The mount's height is not this observer's job. MapLibre adds
            // `maplibregl-map` (position: relative in maplibre-gl.css) to the
            // mount, which can override the template's `absolute` (equal
            // specificity, source order wins) and collapse the mount to height 0,
            // so MapLibre would fall back to clientHeight || 300 and resize()
            // would re-read 0 forever (the observer fires, but there is no height
            // to grow into). `h-full w-full` on the Blade mount (see
            // map.blade.php) holds under either computed position; the observer
            // here handles genuine size changes only.
            const resize = () => {
                if (!this._map) return;
                if (typeof this._map.resize === 'function') this._map.resize();
                else if (typeof this._map.invalidateSize === 'function') this._map.invalidateSize();
            };
            if (typeof window !== 'undefined' && typeof window.ResizeObserver === 'function') {
                this._resizeObserver = new window.ResizeObserver(resize);
                this._resizeObserver.observe(el);
            }
            if (typeof window !== 'undefined' && typeof window.requestAnimationFrame === 'function') {
                window.requestAnimationFrame(resize);
            }
            // Resize once more after the style/first render is ready, so the GL
            // viewport matches the (by-then-settled) container even if every earlier
            // resize read a transient height.
            if (which === 'maplibre' && this._map && typeof this._map.on === 'function') {
                this._map.on('load', resize);
            } else if (which === 'leaflet' && this._map && typeof this._map.whenReady === 'function') {
                this._map.whenReady(resize);
            }
            // One marker-creation path for both providers (and for realtime upsert):
            // intent color + click-to-select + label tooltip all live in _addMarker.
            this.markers.forEach((m) => this._addMarker(m));
        },

        // Resolve an intent to its computed theme color. Map pins are drawn by the
        // peer library outside WireKit's CSS, so we can't hand them a `var(--…)`
        // reference — we read the token's computed value off the component root, which
        // honors the active theme + any per-instance scope. A pin is a graphic that carries the
        // intent, so it takes the intent's text tone, which holds 3:1 on the page where the
        // fill tone of warning did not. Returns '' when there's no
        // DOM (node) — callers treat an empty color as "library default pin".
        _intentColor(intent) {
            const tokens = {
                accent: '--color-wk-accent-text',
                success: '--color-wk-success-text',
                warning: '--color-wk-warning-text',
                danger: '--color-wk-danger-text',
                info: '--color-wk-info-text',
            };
            const name = tokens[intent] || tokens.accent;
            if (typeof window === 'undefined' || typeof window.getComputedStyle !== 'function' || !this.$el) {
                return '';
            }
            return window.getComputedStyle(this.$el).getPropertyValue(name).trim();
        },

        // Escape a developer-supplied string for the popup/tooltip HTML below.
        // Both engines parse their content as HTML (Leaflet's bindTooltip and
        // MapLibre's Popup.setHTML), so an unescaped label/body would be a
        // stored-XSS sink for marker data (same precedent as the ApexCharts
        // tooltip escaping).
        _esc(value) {
            return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
            }[ch]));
        },

        // Popup/tooltip content — four variants, driven purely by the marker's
        // data shape (four tooltip variants):
        //   {label}                       → text-only line
        //   {label, body}                 → styled card (bold label + muted body)
        //   {label, image, body?}         → photo card above the text
        //   {label, image, tooltip:'image'} → IMAGE-ONLY bubble (label stays in
        //                                     the list + the pin's aria-label)
        // Inline styles, not classes — the bubble renders inside the map
        // library's own pane. _esc escapes every developer string, including
        // the image URL in the src attribute.
        _tipHtml(m) {
            const imageOnly = m.tooltip === 'image' && m.image;
            // Photo-ONLY bubbles need a definite width: Leaflet's tooltip (and
            // MapLibre's popup) shrink-wrap their content, so a bare `width:100%`
            // image has no width to resolve against and collapses to a sliver
            // (a photo-only bubble collapses to a sliver on Leaflet). When there's text
            // alongside (text-with-photo), the text gives the bubble its width, so
            // `width:100%` is correct there. 12rem ≈ the 320×180 source at a
            // readable size; max-width keeps it inside a small viewport.
            const imageWidth = imageOnly ? 'width:12rem;max-width:60vw' : 'width:100%';
            const image = m.image
                ? `<img src="${this._esc(m.image)}" alt="" style="display:block;${imageWidth};height:auto;max-height:7rem;object-fit:cover;border-radius:.375rem;${imageOnly ? '' : 'margin-bottom:.375rem'}" />`
                : '';
            if (imageOnly) return image;
            const label = `<div style="font-weight:600">${this._esc(m.label)}</div>`;
            const body = m.body ? `<div style="opacity:.75;font-size:.85em">${this._esc(m.body)}</div>` : '';
            return image + label + body;
        },

        // Every marker with content gets a hover/click bubble — the data shape
        // picks the variant (see _tipHtml). Only a marker with nothing to show
        // (no label, body, or image) binds none.
        _hasTip(m) {
            return !!(m && (m.label || m.body || m.image));
        },

        // A Leaflet teardrop pin as an inline-SVG divIcon, filled with the intent
        // color (Leaflet's default marker is a fixed PNG that can't be themed). The
        // `wk-map-pin` class resets Leaflet's default white div-icon box — see
        // dist/wirekit.css.
        _leafletIcon(color) {
            const svg = '<svg viewBox="0 0 24 36" width="24" height="36" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
                + '<path d="M12 0C5.4 0 0 5.4 0 12c0 9 12 24 12 24s12-15 12-24C24 5.4 18.6 0 12 0z" fill="' + color + '"/>'
                + '</svg>';
            return engineFor('leaflet').divIcon({
                html: svg,
                className: 'wk-map-pin',
                iconSize: [24, 36],
                iconAnchor: [12, 36],
                popupAnchor: [0, -34],
                tooltipAnchor: [0, -30],
            });
        },

        // Create one rendered pin and register it by id. Intent color, click-to-select
        // and a label tooltip are wired here for both providers.
        _addMarker(m) {
            if (!this._map || !m || m.id === undefined) return;
            const color = this._intentColor(m.intent);
            const engine = engineFor(this._resolved);
            if (this._resolved === 'maplibre') {
                // Don't rely on chained return values (robust + mockable): construct,
                // then position + attach. `color` empty → the library default pin.
                const marker = new engine.Marker(color ? { color } : undefined);
                marker.setLngLat([m.lng, m.lat]);
                marker.addTo(this._map);
                const node = typeof marker.getElement === 'function' ? marker.getElement() : null;
                if (node) {
                    node.style.cursor = 'pointer';
                    node.setAttribute('role', 'button');
                    node.setAttribute('aria-label', m.label || this._markerLabel);

                    /*
                     * A `role="button"` is a promise: focusable, and activated by Enter and
                     * Space. Without a tabindex and a key handler the pin would announce itself
                     * as a button to a reader who could then neither reach nor press it.
                     * Inside a `role="application"` container that is worse
                     * than usual: the browser's own fallbacks are off there, and the only
                     * keyboard behavior is the one the component provides.
                     *
                     * The accessible marker list beside the map remains the primary path;
                     * this makes the pin itself keep the contract it advertises.
                     */
                    node.setAttribute('tabindex', '0');
                    node.addEventListener('click', (e) => { e.stopPropagation(); this.selectMarker(m.id); });
                    node.addEventListener('keydown', (e) => {
                        if (e.key !== 'Enter' && e.key !== ' ') {
                            return;
                        }

                        // Space scrolls the page by default, and a map is exactly the place
                        // where that reads as the pin having done nothing.
                        e.preventDefault();
                        e.stopPropagation();
                        this.selectMarker(m.id);
                    });
                }
                if (this._hasTip(m) && engine.Popup) {
                    // setHTML, not setText: the bubble carries the image / label /
                    // muted `body` line (_tipHtml escapes all three). Bare-label
                    // pins get no popup — the label is already the aria-label + list row.
                    const popup = new engine.Popup({ offset: 24, closeButton: false }).setHTML(this._tipHtml(m));
                    marker.setPopup(popup);
                    // Open on hover. MapLibre's setPopup toggles the popup on marker
                    // click, but our click is reserved for selectMarker (pan + emit) —
                    // and the docs promise "hovering (or tapping) a pin opens a
                    // bubble", which is how Leaflet's bindTooltip already behaves. So
                    // wire mouseenter/leave to togglePopup for parity (MapLibre popups
                    // would otherwise be click-only, unlike Leaflet's hover tooltips).
                    // isOpen() guards keep enter/leave idempotent.
                    if (node) {
                        node.addEventListener('mouseenter', () => {
                            if (typeof popup.isOpen === 'function' && !popup.isOpen()) marker.togglePopup();
                        });
                        node.addEventListener('mouseleave', () => {
                            if (typeof popup.isOpen === 'function' && popup.isOpen()) marker.togglePopup();
                        });
                    }
                }
                this._markers[m.id] = keepRaw(marker);
            } else if (this._resolved === 'leaflet') {
                const marker = engine.marker([m.lat, m.lng], color ? { icon: this._leafletIcon(color) } : undefined);
                if (typeof marker.addTo === 'function') {
                    marker.addTo(this._map);
                }
                if (this._hasTip(m) && typeof marker.bindTooltip === 'function') {
                    // Leaflet tooltips parse HTML — _tipHtml escapes the developer
                    // strings and adds the optional image + muted `body` line. Bare
                    // labels get no tooltip (already the aria-label + list row).
                    marker.bindTooltip(this._tipHtml(m));
                }
                if (typeof marker.on === 'function') {
                    marker.on('click', () => this.selectMarker(m.id));
                }
                this._markers[m.id] = keepRaw(marker);
            }
        },

        _removeMapMarker(id) {
            const mk = this._markers[id];
            if (mk && typeof mk.remove === 'function') {
                mk.remove();
            }
            delete this._markers[id];
        },

        // ── Marker interaction (list + map share this) ──────────────────
        selectMarker(id) {
            const marker = this.markers.find((m) => m.id === id);
            if (!marker) return;
            // Persist the selection so the list highlights it (and a map-pin click
            // mirrors into the sidebar). Both entry points (list
            // button @click + the pin click handler in _addMarker) route here.
            this.selectedId = id;
            this.panTo(marker);
            this.$dispatch('marker-click', { id });
        },
        panTo(marker) {
            if (!this._map) return;
            // Use the resolved provider (the library actually in use), not the
            // requested one — _detectProvider can fall back to whichever is present.
            // Respect reduced-motion: jump instead of animating. Read once, because both
            // branches move the viewport — Leaflet's panTo animates by default and takes
            // the same `animate` option its flyTo does, so leaving it off would let a click in
            // the marker list (the component's keyboard path) slide the map for a reader who
            // has asked for no motion.
            const reduce = typeof window !== 'undefined' && window.matchMedia
                && prefersReducedMotion();
            if (this._resolved === 'leaflet' && typeof this._map.panTo === 'function') {
                this._map.panTo([marker.lat, marker.lng], { animate: !reduce });
            } else if (typeof this._map.flyTo === 'function') {
                this._map.flyTo({ center: [marker.lng, marker.lat], zoom: Math.max(this.zoom, 12), animate: !reduce });
            }
        },

        // ── Realtime marker diffing ──────────────────────────────────────
        upsertMarker(marker) {
            if (!marker || marker.id === undefined) return;
            const i = this.markers.findIndex((m) => m.id === marker.id);
            this.markers = i === -1 ? [...this.markers, { ...marker }] : this.markers.map((m) => (m.id === marker.id ? { ...m, ...marker } : m));
            // Keep the rendered pin in sync, not just the list: drop the old library
            // marker (if any) and re-add from the merged record (picks up moved
            // coordinates / a changed intent color).
            if (this._map) {
                this._removeMapMarker(marker.id);
                this._addMarker(this.markers.find((m) => m.id === marker.id));
            }
        },
        removeMarker(id) {
            this.markers = this.markers.filter((m) => m.id !== id);
            this._removeMapMarker(id);
            // A removed marker can't stay selected.
            if (this.selectedId === id) {
                this.selectedId = null;
            }
        },

        // ── What a render brings ─────────────────────────────────────────

        /**
         * Take the center and the zoom the server wrote. At the start they are where the map opens.
         * A later render that changes them moves the map there; one that leaves them as they were
         * writes nothing new, so the reader's own pan and zoom stay.
         *
         * @param {*}       view the parsed value of `data-wk-view`: { center: [lat, lng], zoom }
         * @param {boolean} move whether to move a drawn map to it
         */
        _takeView(view, move) {
            if (! view || typeof view !== 'object' || Array.isArray(view)) {
                return;
            }

            this.center = Array.isArray(view.center) ? view.center : [0, 0];
            this.zoom = zoomOf(view.zoom, 2);

            if (move) {
                this._moveTo();
            }
        },

        /** Move a drawn map to `center` and `zoom`, with no motion for a reader who asked for none. */
        _moveTo() {
            if (! this._map) {
                return;
            }

            const reduce = typeof window !== 'undefined' && window.matchMedia
                && prefersReducedMotion();

            if (this._resolved === 'leaflet' && typeof this._map.setView === 'function') {
                this._map.setView(this.center, this.zoom, { animate: ! reduce });
            } else if (typeof this._map.flyTo === 'function') {
                this._map.flyTo({ center: [this.center[1], this.center[0]], zoom: this.zoom, animate: ! reduce });
            }
        },

        /**
         * Take the markers the server wrote: the list beside the map and the pins on it. A pin
         * whose marker is unchanged stays as drawn, with its bubble; a changed one is drawn again
         * where its marker now is, a new one is added and one the list no longer holds is removed.
         * A selection whose marker is gone ends. A value that is not a list changes nothing.
         *
         * @param {*} markers the parsed value of `data-wk-markers`
         */
        _takeMarkers(markers) {
            if (! Array.isArray(markers)) {
                return;
            }

            const next = markers.map((m) => ({ ...m }));
            const before = new Map(this.markers.map((m) => [m.id, JSON.stringify(m)]));
            const ids = new Set(next.map((m) => m.id));

            this.markers = next;

            if (this.selectedId !== null && ! ids.has(this.selectedId)) {
                this.selectedId = null;
            }

            if (! this._map) {
                return;
            }

            for (const id of before.keys()) {
                if (! ids.has(id)) {
                    this._removeMapMarker(id);
                }
            }

            for (const m of next) {
                if (before.get(m.id) !== JSON.stringify(m)) {
                    this._removeMapMarker(m.id);
                    this._addMarker(m);
                }
            }
        },
        get markerCount() {
            return this.markers.length;
        },

        // A MapLibre `error` event, logged as MapLibre logs it when nobody listens,
        // with the original error object and a prefix a browser check can filter
        // on, plus the load-failure hint when the error is a failed request.
        // MapLibre raises every failed fetch as an AJAXError, which carries the
        // HTTP status (0 when no response arrived, as under a CSP block) and the
        // URL. Its other errors, a style that does not validate among them, carry
        // neither, and a hint about the network would send the reader the wrong way.
        // A tile answered with 404 raises no error at all: MapLibre draws a parent
        // tile in its place, so a tile set that covers one area never reaches here.
        _reportMapError(event) {
            const error = event ? event.error : undefined;
            if (error === undefined) return;

            console.error('[wirekit::map] MapLibre reported an error:', error);

            if (error && typeof error.status === 'number' && typeof error.url === 'string') {
                this._warnLoadFailure();
            }
        },

        // One-time hint when the map library loaded but its style/tiles DON'T,
        // naming the likely causes. A strict CSP is the classic one: MapLibre
        // fetches style.json + vector tiles via connect-src while Leaflet raster
        // tiles load via img-src, so one engine can render fine while the other
        // stays blank on the same page.
        _warnLoadFailure() {
            if (this._loadFailureWarned) return;
            this._loadFailureWarned = true;
             
            console.error(
                '[wirekit::map] The map library loaded but its style/tiles failed to load'
                + (this.styleUrl ? ` (${this.styleUrl})` : ' (default demo style)')
                + '. Check the network panel: a Content-Security-Policy block '
                + '(connect-src for MapLibre styles/tiles, img-src for Leaflet raster '
                + 'tiles), a certificate interception, or an offline tile source. '
                + 'The accessible marker list keeps working.',
            );
        },

        _warnMissing(error) {
            // Intentional one-time console hint — DX signal when the map peer
            // dependency is missing (mirrors chart.js's Chart.js-missing hint).
            if (typeof window === 'undefined') return;
            window.__wirekit_map_missing_warned__ ??= false;
            if (window.__wirekit_map_missing_warned__) return;
            window.__wirekit_map_missing_warned__ = true;
             
            // The message names both ways in, because MapLibre GL 6 sets no global on its own.
            // It also says which bundle each way belongs to: registerMapEngine() is
            // exported by the ESM build only, so a page without a bundler has to assign the global.
            // Assigning the global works from every bundle, so it comes first.
            console.error(
                '[wirekit::map] No supported map library found: none is on window (window.maplibregl, '
                + 'window.L), and none was registered with registerMapEngine() from wirekit.esm.js. '
                + 'MapLibre GL 6 is an ES module and sets no global of its own — assign it yourself '
                + '(window.maplibregl = maplibregl), or, when your bundler imports wirekit.esm.js, pass it '
                + 'to registerMapEngine(\'maplibre\', maplibregl). The accessible marker list still renders.',
                error || '',
            );
        },
    };
}
