/**
 * How the per-page bundle (`resources/js/wirekit.auto.js`) comes by a factory it has to load.
 *
 * An application that bundles the per-page modules itself names a loader for a factory with
 * `registerLoaders()`: a function that imports the factory's module, which its bundler writes into
 * a chunk of its own. A factory without one comes from the module beside the bundle, as a page
 * `@wirekitScripts` wrote loads it. Each factory loads once, and a module that did not arrive is
 * tried again by the next element that starts it.
 */

/**
 * @param {(name: string) => Promise<{ default?: unknown }>} beside imports a factory's module from beside the bundle
 * @param {(named: Record<string, Function>) => void} register hands a loaded factory to Alpine
 */
export function factoryLoader(beside, register) {
    /** @type {Map<string, () => Promise<{ default?: unknown }>>} */
    const loaders = new Map();
    /** @type {Map<string, Promise<void>>} */
    const loading = new Map();

    return {
        /**
         * Name the loaders, by the names the components write into `x-data`. A value that is not a
         * function names nothing.
         *
         * @param {Record<string, () => Promise<{ default?: unknown }>>} named
         */
        name(named) {
            for (const [name, loader] of Object.entries(named ?? {})) {
                if (typeof loader === 'function') {
                    loaders.set(name, loader);
                }
            }
        },

        /**
         * Load one factory's module, once, and hand its default export to Alpine. A module without a
         * factory as its default export is refused, and nothing is handed over.
         *
         * @param {string} name
         * @returns {Promise<void>}
         */
        load(name) {
            if (! loading.has(name)) {
                const loader = loaders.get(name);

                loading.set(name, Promise.resolve()
                    .then(() => (loader ? loader() : beside(name)))
                    .then(
                        (module) => {
                            if (typeof module?.default !== 'function') {
                                throw new Error(`the module loaded for ${name} has no factory as its default export`);
                            }

                            register({ [name]: module.default });
                        },
                        // A module that did not arrive, a chunk lost to the network for one, is
                        // tried again by the next element that starts it: a page that keeps its
                        // scripts across visits, as `wire:navigate` does, would otherwise go without
                        // the component until a full reload. A module without a factory stays
                        // refused, since loading it again finds the same module.
                        (error) => {
                            loading.delete(name);

                            throw error;
                        },
                    ));
            }

            return loading.get(name);
        },
    };
}
