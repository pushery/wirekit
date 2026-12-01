import { applyTriggerAria } from '../utils/trigger-aria.js';
import { lazyPanelTemplate } from '../utils/lazy-panel.js';
import { sharedDropdown } from '../utils/shared-dropdowns.js';

/**
 * Dropdown trigger — puts the menu ARIA on the interactive child.
 *
 * The wrapper a developer writes around their button is a generic element, and
 * `aria-haspopup` / `aria-expanded` on one of those fails axe-core's
 * aria-allowed-attr rule. So the attributes go on the first focusable
 * descendant, and follow `open` from there.
 *
 * This was an inline `x-init` IIFE — an arrow function, two `const`s, an early
 * return and several statements, none of which Alpine's CSP build parses. Under
 * a strict Content-Security-Policy the trigger got no ARIA at all: it still
 * opened on click, and announced itself as a plain button that leads nowhere.
 *
 * It was also the third copy of this logic, after popover and hover-card, and it
 * had drifted from both — hence the shared util rather than a fourth.
 *
 * `aria-controls` points at the panel, whose id lives on an ancestor: the
 * trigger and the panel are siblings under the dropdown root, so the id is read
 * from the scope rather than passed down through markup.
 *
 * A trigger `for` a shared dropdown stands outside that dropdown, in a row of a list, and no
 * scope reaches from it to the panel it opens. It answers its own click and its own keys, asks for
 * the dropdown by name when it is used (utils/shared-dropdowns.js), and holds its own `isOpen`,
 * which the dropdown sets while its panel stands at this trigger and which `aria-expanded`
 * follows. A trigger of a dropdown of its own declares none of these: its `toggle()` and its
 * `isOpen` are the dropdown's, found through the scope.
 *
 * @param {Object}  config
 * @param {?string} config.labelFallback  name for an icon-only trigger
 * @param {?string} [config.shared]  the name of the shared dropdown this trigger opens
 * @param {Object}  [config.values]  the names and values this trigger hands the entries
 */
export default function wirekitDropdownTrigger(config = {}) {
    const name = typeof config.shared === 'string' && config.shared !== '' ? config.shared : null;

    if (name === null) {
        return ownTrigger(config);
    }

    return sharedTrigger(config, name);
}

/**
 * The trigger of a dropdown of its own, which stands inside the dropdown's root.
 *
 * @param {Object} config
 * @returns {Object}
 */
function ownTrigger(config) {
    return {
        // Puts the trigger's ARIA back after a Livewire morph takes it off; released in destroy().
        _stopTriggerAria: null,

        init() {
            const id = this.$wkAncestorData('[data-wk-panel-id]', 'wkPanelId') || null;
            // A lazy dropdown builds its panel the first time it is needed, and until then the
            // trigger names nothing (utils/lazy-panel.js). Asked of this trigger's own dropdown, the
            // nearest root with a panel id, so a lazy overlay around the dropdown does not answer.
            const root = typeof this.$el.closest === 'function' ? this.$el.closest('[data-wk-panel-id]') : null;
            const host = root && root.hasAttribute('data-wk-lazy-panel-host') ? root : null;
            const waiting = () => {
                const template = lazyPanelTemplate(host);

                return template !== null && template._wkBuilt !== true;
            };

            this._stopTriggerAria = applyTriggerAria(this.$el, this.$watch.bind(this), {
                haspopup: 'menu',
                controls: () => (waiting() ? null : id),
                labelFallback: config.labelFallback || null,
                missingTriggerWarning: '[wirekit] dropdown.trigger: slot has no focusable element (button/link). '
                    + 'Keyboard users cannot open the dropdown. Wrap the trigger content in a <button>.',
            });
        },

        destroy() {
            this._stopTriggerAria?.();
            this._stopTriggerAria = null;
        },
    };
}

/**
 * The trigger of a shared dropdown, in a row of a list.
 *
 * @param {Object} config
 * @param {string} name
 * @returns {Object}
 */
function sharedTrigger(config, name) {
    const values = config.values && typeof config.values === 'object' ? config.values : {};

    return {
        // True while the shared panel stands at this trigger; the dropdown sets it.
        isOpen: false,
        _stopTriggerAria: null,

        init() {
            this._stopTriggerAria = applyTriggerAria(this.$el, this.$watch.bind(this), {
                haspopup: 'menu',
                controls: () => sharedPanelId(name),
                labelFallback: config.labelFallback || null,
                missingTriggerWarning: `[wirekit] dropdown.trigger for "${name}": slot has no focusable element (button/link). `
                    + 'Keyboard users cannot open the menu. Wrap the trigger content in a <button>.',
            });
        },

        /**
         * Open the shared panel at this trigger, or close it where it stands here already.
         */
        toggle() {
            const dropdown = sharedDropdown(name);

            if (! dropdown) {
                console.warn(`[wirekit] dropdown.trigger: no shared dropdown named "${name}" on the page. `
                    + `Write <x-wirekit::dropdown shared name="${name}"> once beside the list.`);

                return;
            }

            if (dropdown.isOpen && dropdown._opener === this.$el) {
                dropdown.close();

                return;
            }

            dropdown.openFrom(this.$el, values, this);
        },

        /**
         * ArrowDown opens the panel at this trigger with its first entry focused, as it does on
         * the trigger of a dropdown of its own. Enter and Space press the button, which clicks.
         *
         * @param {KeyboardEvent} event
         */
        handleKeydown(event) {
            if (event.defaultPrevented || event.key !== 'ArrowDown') {
                return;
            }

            const dropdown = sharedDropdown(name);

            if (! dropdown || (dropdown.isOpen && dropdown._opener === this.$el)) {
                return;
            }

            event.preventDefault();
            dropdown.openFrom(this.$el, values, this);
        },

        destroy() {
            this._stopTriggerAria?.();
            this._stopTriggerAria = null;

            // A render that takes this trigger off the page while the panel stands at it closes
            // the panel, which would otherwise point at nothing.
            const dropdown = sharedDropdown(name);

            if (dropdown && dropdown.isOpen && dropdown._opener === this.$el) {
                dropdown.close();
            }
        },
    };
}

/**
 * The id of a shared dropdown's panel, read off its root, which carries it from the server, so a
 * trigger names it before the dropdown has started. None while a lazy panel is not built yet:
 * until then the id names no element.
 *
 * @param {string} name
 * @returns {?string}
 */
function sharedPanelId(name) {
    if (typeof document === 'undefined') {
        return null;
    }

    const escaped = typeof CSS !== 'undefined' && typeof CSS.escape === 'function' ? CSS.escape(name) : name.replace(/["\\]/g, '\\$&');
    const root = document.querySelector(`[data-wk-dropdown-shared="${escaped}"]`);

    if (! root) {
        return null;
    }

    if (root.hasAttribute('data-wk-lazy-panel-host')) {
        const template = lazyPanelTemplate(root);

        if (template !== null && template._wkBuilt !== true) {
            return null;
        }
    }

    return root.getAttribute('data-wk-panel-id') || null;
}
