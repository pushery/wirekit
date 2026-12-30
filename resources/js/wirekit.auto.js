/**
 * WireKit per page: the shared runtime, and the factories a page names.
 *
 * Built into `dist/auto/` as an ES module beside one module per factory
 * (`dist/auto/factories/<name>.js`), whose shared parts esbuild writes once as chunks. A page
 * imports this module and the factories its markup starts, and hands them to `register()`, so a
 * page that renders three components loads the runtime and those three.
 *
 * The runtime and the factories reach Alpine on `alpine:init`, as the other bundles do, so the
 * module script has to run before Alpine starts: the place of `@wirekitScripts` in front of
 * `@livewireScripts` keeps that, since a module script and its imports run in document order with
 * the deferred scripts after it. The globals a page reads outside a component, the highlight.js
 * plugin `wirekitCodeJoins` among them, need no Alpine and are set when this module runs, as the
 * full bundle sets them when it loads.
 *
 * An element a later Livewire response or a visit adds may start a factory the page did not load.
 * Alpine asks every interceptor before it runs an element's directives, so the runtime holds such
 * an element back, loads the factory's module beside this one and starts the element then.
 *
 * An application that bundles these modules itself imports this one and the factories every page
 * starts, hands those to `register()`, and names a loader for each factory only some pages start
 * with `registerLoaders()`. Its bundler writes each loader's `import()` into a chunk of its own,
 * and an element that starts such a factory, markup a script inserts later included, waits the
 * same way until the loader has brought it.
 */
/* global __WIREKIT_AUTO_FACTORIES__ */
import { installGlobals, installRuntime } from './runtime.js';
import { installSharedTooltips } from './utils/shared-tooltips.js';
import { factoryLoader } from './utils/factory-loader.js';
import { factoryToLoad } from './utils/factory-to-load.js';
import { reportLateRegistration } from './utils/late-registration.js';

/**
 * The names this bundle has a module for, written by the build. A name outside it, such as a
 * factory of another WireKit bundle or of the page, is left to Alpine as it is.
 */
const known = new Set(typeof __WIREKIT_AUTO_FACTORIES__ === 'undefined' ? [] : __WIREKIT_AUTO_FACTORIES__);

/** @type {Map<string, Function>} */
const factories = new Map();

/** The Alpine the runtime went into, once it has. */
let alpine = null;

/**
 * @param {object} Alpine
 */
function install(Alpine) {
    if (alpine !== null) {
        return;
    }

    alpine = Alpine;
    installRuntime(Alpine);
    // The trigger of a shared tooltip that is one element names no factory in an `x-data`, so the
    // tooltip's module loads on the first event on such a trigger. See utils/shared-tooltips.js.
    installSharedTooltips(typeof window === 'undefined' ? null : window, () => factories.get('wirekitTooltip')
        ?? (known.has('wirekitTooltip') ? load('wirekitTooltip').then(() => factories.get('wirekitTooltip')) : null));

    for (const [name, factory] of factories) {
        Alpine.data(name, factory);
    }

    // Every handler of an element returns while `_x_ignore` is set, and the walk does not enter
    // it, so an element whose factory is still on its way starts nothing until it is here.
    Alpine.interceptInit((el) => {
        const name = factoryToLoad(el.getAttribute?.('x-data') ?? null, known, factories);

        if (name === null) {
            return;
        }

        el._x_ignore = true;

        load(name).then(
            () => {
                delete el._x_ignore;

                if (el.isConnected) {
                    Alpine.initTree(el);
                }
            },
            (error) => {
                delete el._x_ignore;
                console.error(`[wirekit] the module of ${name} did not load, so this element stays as the server wrote it.`, error);
            },
        );
    });
}

/**
 * One factory's module from beside this one. The module's own imports are chunks named by their
 * content; the factory takes this module's `?v=`. The address is built in a variable: a bundler
 * rewrites a `new URL()` over a written-out address and `import.meta.url` into a file of its own
 * build, and an application that bundles these modules names its loaders instead.
 *
 * @param {string} name
 * @returns {Promise<{ default?: unknown }>}
 */
function importBeside(name) {
    const address = `factories/${name}.js${new URL(import.meta.url).search}`;

    return import(new URL(address, import.meta.url).href);
}

const loader = factoryLoader(importBeside, register);

/**
 * Load one factory, once, from the loader the application named for it or from beside this
 * module, and hand it to Alpine.
 *
 * @param {string} name
 * @returns {Promise<void>}
 */
function load(name) {
    return loader.load(name);
}

/**
 * Name, by their `x-data` names, the factories an element may start before they are here: each a
 * function that imports the factory's module from `dist/auto/factories/`, as an application does
 * that bundles these modules itself. Such an element waits until the loader has brought its
 * factory, and starts then.
 *
 * @param {Record<string, () => Promise<{ default?: unknown }>>} named
 */
export function registerLoaders(named) {
    loader.name(named);
}

/**
 * Hand over factories by their `x-data` names. Before Alpine starts they wait for it; after, they
 * go to Alpine at once, for an element a later render adds.
 *
 * @param {Record<string, Function>} named
 */
export function register(named) {
    for (const [name, factory] of Object.entries(named)) {
        factories.set(name, factory);

        if (alpine !== null) {
            alpine.data(name, factory);
        }
    }
}

// Primary path: install before Alpine.start() walks the page.
let reachedByInitEvent = false;

if (typeof window !== 'undefined') {
    // Now rather than with the runtime: Alpine reaches the page after this module when an app
    // bundles Livewire into a module script of its own, and a page may start no Alpine at all,
    // while a highlighter in a deferred script after this one runs before Alpine is there.
    installGlobals();

    document.addEventListener('alpine:init', () => {
        reachedByInitEvent = true;
        install(window.Alpine);
    }, { once: true });

    // Alpine may already be on the page: Livewire assigns it before it starts it, and a module
    // that runs late finds it walking. Installing now reaches every element Alpine has not walked
    // yet; one it walked before this module ran stays dead, and reportLateRegistration says so
    // once, for the components this bundle has a module for.
    if (window.Alpine?.version) {
        install(window.Alpine);
        reportLateRegistration('wirekit.auto.js', () => reachedByInitEvent, [...known]);
    }
}
