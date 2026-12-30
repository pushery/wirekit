/**
 * The entries of a folding sidebar section, built the first time they are needed (`lazy`).
 *
 * A section the server draws closed with `lazy` holds its entries in a
 * `<template data-wk-lazy-entries>`, the first element of its panel. The browser parses a
 * template's content without making it part of the page: none of its elements is styled or laid
 * out, and no Alpine component in it starts. On a sidebar with many closed sections, whose every
 * row starts a tooltip, that is most of what the page's start spends on the sidebar.
 *
 * Built means: a copy of the template's content stands directly after the template, and the
 * template carries `_wkBuilt`. A section builds once, the first time it shows its entries, and
 * keeps them when it closes again. The template stays in the panel, because a Livewire render
 * compares the panel with the server's markup, which holds the template (see
 * keepLazyEntriesThroughRenders below).
 *
 * The flag is a property of the element rather than an attribute: a render makes every attribute
 * match the server's markup, so an attribute would be gone after the first render and the next
 * opening would build the entries a second time.
 *
 * `partials/disclosure-persist-seed.blade.php` builds the same way, before the first paint, for a
 * section the reader opened on an earlier visit. Its script is a copy, not an import, because it
 * runs while the page is still being parsed. Alpine has not started then, so `x-wk-current` marks
 * those entries as it starts.
 *
 * A section with `entries-src` holds no entries in the page at all: its template is empty and names
 * an address (`data-wk-entries-src`). The first build asks that address for the entries, and the
 * template is built as above once they have arrived (fetchEntries() below). The seed leaves such a
 * template alone, since there is nothing in it to build before the first paint.
 */

import { WK_CURRENT_SCOPE_ATTRIBUTE, markCurrent } from './current.js';
import { lazyPanelTemplate } from './lazy-panel.js';

/** The attribute of a template that holds no entries and names the address to ask for them. */
export const ENTRIES_SOURCE_ATTRIBUTE = 'data-wk-entries-src';

/** The element an answer that draws its entries in a sidebar holds them in (`partials/sidebar-zones`). */
const SIDEBAR_ROWS_SELECTOR = '[data-wk-sidebar-rows]';

/**
 * The template of a panel, where the panel is one of a lazy section: its first element, a
 * `<template data-wk-lazy-entries>`. Null otherwise.
 *
 * @param {Element|null|undefined} panel
 * @returns {HTMLTemplateElement|null}
 */
export function panelEntriesTemplate(panel) {
    const first = panel && panel.nodeType === 1 ? panel.firstElementChild : null;

    return first && first.tagName === 'TEMPLATE' && first.hasAttribute('data-wk-lazy-entries') ? first : null;
}

/**
 * The template of the section whose root element is `root`. The panel is a direct child of the
 * root, so a section nested in its entries, whose template is deeper, is never found here.
 *
 * @param {Element|null|undefined} root
 * @returns {HTMLTemplateElement|null}
 */
export function sectionEntriesTemplate(root) {
    if (! root || typeof root.children === 'undefined') {
        return null;
    }

    for (const child of Array.from(root.children)) {
        const template = panelEntriesTemplate(child);

        if (template) {
            return template;
        }
    }

    return null;
}

/**
 * Build the entries a template holds, once. Returns whether this call built them.
 *
 * In a navigation that follows the address (`track-current`, `x-wk-current`), the scope around
 * the section is marked again once the entries stand in the page. The copies carry the state of
 * the render the template came from, and the directive marked the page without them, since a
 * template's content is not part of the page: without this the page's own entry would open idle,
 * or the entry of a page the reader has since left would open as current.
 *
 * A template that names an address is asked for first (fetchEntries()), and this call reports that
 * it built nothing: the build follows when the answer arrives.
 *
 * @param {HTMLTemplateElement|null} template
 * @returns {boolean}
 */
export function buildLazyEntries(template) {
    if (! template || template._wkBuilt === true) {
        return false;
    }

    if (template.hasAttribute(ENTRIES_SOURCE_ATTRIBUTE) && template._wkFetched !== true) {
        fetchEntries(template);

        return false;
    }

    template._wkBuilt = true;
    template.after(template.content.cloneNode(true));

    const scope = typeof template.closest === 'function' ? template.closest(`[${WK_CURRENT_SCOPE_ATTRIBUTE}]`) : null;

    if (scope && typeof window !== 'undefined' && window.location) {
        markCurrent(scope, new URL(window.location.href));
    }

    return true;
}

/**
 * The address a template names, resolved against the page, where it lies on the page's own origin.
 * Null for an empty value, for one that is no address, and for an address on another origin.
 *
 * @param {string|null} value
 * @returns {string|null}
 */
export function ownAddress(value) {
    if (typeof value !== 'string' || value.trim() === '' || typeof window === 'undefined' || ! window.location) {
        return null;
    }

    const base = typeof document !== 'undefined' && document.baseURI ? document.baseURI : window.location.href;
    let address;

    try {
        address = new URL(value.trim(), base);
    } catch {
        return null;
    }

    return address.origin === window.location.origin ? address.href : null;
}

/**
 * Ask the address a template names for the section's entries, one request at a time. The answer
 * becomes the template's content, and the template is built as one that held the entries from the
 * start, which marks them in a navigation that follows the address. While the answer is on its way,
 * the panel carries `aria-busy`.
 *
 * Only an address on the page's own origin is asked, and only its own answer is taken. Alpine starts
 * the components among the entries once they stand in the page, so the answer runs as code of the
 * page. The request follows no redirect and is made in the `same-origin` mode, so the browser refuses
 * a redirect as a network error: an answer from another origin never stands in the page, and neither
 * does the login page an application sends a reader whose session has ended. An answer that fails
 * leaves the template as it was, and the next showing asks again. An answer to an address the
 * template no longer names, after a render changed it, is dropped, and the address the template
 * names then is asked, where a build came while the answer was on its way.
 *
 * @param {HTMLTemplateElement} template
 */
function fetchEntries(template) {
    // A build that finds a request on its way asks again once its answer is in, if that answer
    // builds nothing: a render that changed the address while the old answer was on its way would
    // otherwise leave the open section empty, since that answer is dropped.
    if (template._wkFetching === true) {
        template._wkAskAgain = true;

        return;
    }

    if (typeof fetch !== 'function') {
        return;
    }

    const source = template.getAttribute(ENTRIES_SOURCE_ATTRIBUTE);
    const address = ownAddress(source);

    if (address === null) {
        return;
    }

    template._wkFetching = true;
    const panel = template.parentElement;
    panel?.setAttribute('aria-busy', 'true');

    fetch(address, { mode: 'same-origin', redirect: 'error', credentials: 'same-origin', headers: { Accept: 'text/html' } })
        .then((answer) => (answer.ok ? answer.text() : null))
        .then((html) => {
            if (typeof html === 'string' && template.getAttribute(ENTRIES_SOURCE_ATTRIBUTE) === source) {
                template.content.replaceChildren(...entriesOf(html));
                template._wkFetched = true;
            }
        })
        .catch(() => null)
        .finally(() => {
            const askAgain = template._wkAskAgain === true;
            template._wkFetching = false;
            template._wkAskAgain = false;
            panel?.removeAttribute('aria-busy');

            if ((template._wkFetched === true || askAgain) && template.isConnected !== false) {
                buildLazyEntries(template);
            }
        });
}

/**
 * The entries an answer holds: the rows of the first sidebar in it, where the answer draws them in
 * one, otherwise the whole answer. It is parsed as a document of its own, in which nothing runs, and
 * its scripts are left out: the seed of a section among the entries corrects a first paint that has
 * passed, and that section applies its stored state as it starts.
 *
 * @param {string} html
 * @returns {Node[]}
 */
function entriesOf(html) {
    const answer = new DOMParser().parseFromString(html, 'text/html');

    for (const script of Array.from(answer.querySelectorAll('script'))) {
        script.remove();
    }

    const rows = answer.querySelector(SIDEBAR_ROWS_SELECTOR) ?? answer.body;

    return rows ? Array.from(rows.childNodes) : [];
}

let morphHookInstalled = false;

/**
 * Keep the entries of lazy sections, and the panels of lazy overlays (`lazy-panel.js`), in step
 * with Livewire's renders: one hook per page, installed by the first of them that starts.
 *
 * The server cannot know that a reader opened a section or an overlay, so its markup always holds
 * the template and nothing built from it, and a morph never walks into a template's content.
 * Before the morph compares the element that holds such a template, the hook gives the template in
 * the page the server's new content, for a build that comes later, and, where the page built it,
 * puts the same copy into the server's markup after its template. The morph then updates the built
 * copy as it updates any other element, instead of removing it. For a panel that copy is the
 * `<template x-teleport>`, and the morph carries its update on to the teleported panel.
 *
 * Entries that came from an address are not in the server's markup either, and are kept by the
 * address the template names (keepFetchedThroughRender() below).
 */
export function keepLazyEntriesThroughRenders() {
    if (morphHookInstalled || typeof window === 'undefined' || typeof window.Livewire?.hook !== 'function') {
        return;
    }

    morphHookInstalled = true;

    window.Livewire.hook('morph.updating', ({ el, toEl }) => {
        keepBuiltThroughRender(panelEntriesTemplate(el), panelEntriesTemplate(toEl));

        // The root of a lazy overlay names itself, so any other element costs one attribute read.
        if (el?.nodeType === 1 && el.hasAttribute('data-wk-lazy-panel-host')) {
            keepBuiltThroughRender(lazyPanelTemplate(el), lazyPanelTemplate(toEl));
        }
    });
}

/**
 * One template in the page and its counterpart in the server's markup, as the hook above keeps
 * them. A pair with a missing half is left alone.
 *
 * @param {HTMLTemplateElement|null} template  the template in the page
 * @param {HTMLTemplateElement|null} incoming  the template in the server's markup
 */
function keepBuiltThroughRender(template, incoming) {
    if (! template || ! incoming) {
        return;
    }

    if (template.hasAttribute(ENTRIES_SOURCE_ATTRIBUTE) || incoming.hasAttribute(ENTRIES_SOURCE_ATTRIBUTE)) {
        keepFetchedThroughRender(template, incoming);

        return;
    }

    const fresh = incoming.content.cloneNode(true);
    keepNestedComponents(fresh, template.content);
    template.content.replaceChildren(fresh);

    // The bare roots stay in this copy: the morph keeps a nested component the page holds.
    if (template._wkBuilt === true) {
        incoming.after(incoming.content.cloneNode(true));
    }
}

/**
 * A template that names an address on either side of a render. The server's markup never holds what
 * the page fetched, so a render that names the same address keeps the entries the page holds and,
 * where the page built them, gives the server's markup the same copy, which the morph then leaves in
 * place. A render that names another address, or none, starts the section over: the template takes
 * the server's content, the morph removes the entries built from the old answer, and a section whose
 * panel shows asks again once the render is done, since nothing else would show it again.
 *
 * @param {HTMLTemplateElement} template  the template in the page
 * @param {HTMLTemplateElement} incoming  the template in the server's markup
 */
function keepFetchedThroughRender(template, incoming) {
    if (incoming.getAttribute(ENTRIES_SOURCE_ATTRIBUTE) === template.getAttribute(ENTRIES_SOURCE_ATTRIBUTE)) {
        if (template._wkBuilt === true) {
            incoming.after(template.content.cloneNode(true));
        }

        return;
    }

    template.content.replaceChildren(incoming.content.cloneNode(true));
    template._wkFetched = false;
    template._wkBuilt = false;

    const panel = template.parentElement;

    if (panel && panel.style?.display !== 'none' && typeof queueMicrotask === 'function') {
        queueMicrotask(() => {
            if (template.isConnected !== false) {
                buildLazyEntries(template);
            }
        });
    }
}

/**
 * A render draws each Livewire component nested in the rendered one as a bare root, the root tag
 * with its `wire:id` and without its `wire:snapshot`, because the morph keeps the component the
 * page holds. A template's content is not on the page, so a bare root there would be built as an
 * empty element Livewire cannot start. Each one is replaced by the component as the template held
 * it, which starts when the entries are built.
 *
 * @param {DocumentFragment} fresh     the server's new entries, changed in place
 * @param {DocumentFragment} previous  the entries the template holds
 */
function keepNestedComponents(fresh, previous) {
    const held = Array.from(previous.querySelectorAll('[wire\\:id]'));

    for (const bare of Array.from(fresh.querySelectorAll('[wire\\:id]:not([wire\\:snapshot])'))) {
        const id = bare.getAttribute('wire:id');
        const kept = held.find((component) => component.getAttribute('wire:id') === id);

        if (kept) {
            bare.replaceWith(kept.cloneNode(true));
        }
    }
}
