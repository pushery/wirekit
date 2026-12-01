/**
 * The values the entries of a shared dropdown read.
 *
 * A shared dropdown draws its panel once for a whole list, and the trigger of each row brings the
 * values its entries act on, such as the id of its row. The panel is teleported to
 * `#wk-overlay-root`, and the dropdown's scope does not reach an entry there in the one place
 * that has to see it: Livewire leaves a name in `wire:click` alone only when
 * `getAlpineScopeKeys()` finds it, and that function climbs `parentElement` and reads each
 * element's own scope. The teleported panel's own scope is the empty one Alpine gives a teleport,
 * and above it stands the overlay root. So the values live in a scope of their own inside the
 * panel, on a wrapper that draws nothing, and this component is that scope. The dropdown hands it
 * the values of the trigger that opened it.
 *
 * Its names are the names the entries read: `wire:click="discount(line)"`. A name the new trigger
 * does not bring goes back to the value it was declared with, so no value of another row stays
 * behind. Each is written into this component's own data and never through `this`: a write
 * through Alpine's merged scope lands in the outermost scope when no scope holds the name yet.
 */
import { acceptedValues } from '../utils/shared-dropdowns.js';

/**
 * @param {Record<string, unknown>} initial the names the dropdown declares, with their values
 *     before any trigger opened it
 */
export default function wirekitDropdownValues(initial = {}) {
    const declared = acceptedValues(initial);
    // The names of values this scope holds, kept apart from its two members, which no value can
    // be named after (utils/shared-dropdowns.js).
    const names = new Set(Object.keys(declared));
    const data = { ...declared };

    const take = (values) => {
        const live = reactiveOf(data);
        const handed = acceptedValues(values);

        for (const name of names) {
            if (! Object.prototype.hasOwnProperty.call(handed, name)) {
                live[name] = declared[name];
            }
        }

        for (const [name, value] of Object.entries(handed)) {
            names.add(name);
            live[name] = value;
        }
    };

    data._wkTake = take;

    // A lazy panel is built when it first opens, and its scope may start after the dropdown handed
    // the values over. So it also takes them itself as it starts: `_values` is the dropdown's, the
    // values of the trigger the panel opened at, found through the scope across the teleport.
    data.init = function init() {
        const pending = this._values;

        if (pending && typeof pending === 'object') {
            take(pending);
        }
    };

    return data;
}

/**
 * The reactive form of the component's data, which Alpine keeps one of per object, or the data
 * itself where no Alpine is loaded.
 *
 * @param {object} data
 * @returns {object}
 */
function reactiveOf(data) {
    const alpine = globalThis.Alpine;

    return alpine && typeof alpine.reactive === 'function' ? alpine.reactive(data) : data;
}
