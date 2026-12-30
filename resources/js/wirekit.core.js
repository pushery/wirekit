/**
 * WireKit Core Bundle (IIFE).
 *
 * For projects that only use the core form components, charts and the before/after slider. It
 * contains:
 *
 * - the chart and image-compare components, the chart-rows scope that writes the rows of a long
 *   chart table, the sticky-panel-shadows scope that shows a shadow at each edge a wide one
 *   continues past, and the wait for the ApexCharts adapter where that loads on demand;
 * - the scopes of a toggle-button that flips itself, of the native-color readout beside a color
 *   field and of the date-range fields of a date picker;
 * - the `x-wk-indeterminate`, `x-wk-grouped-digits`, `x-wk-findable`, `x-wk-focus-first` and
 *   `x-wk-focus-unit` directives the zero-JS form and disclosure primitives need, the `x-wk-ref`
 *   directive that files the ref a caller writes on a component under the caller's own component,
 *   and the `x-wk-fit-text` directive that keeps a fitted text's copies in step with words a
 *   script writes;
 * - what serves the whole page: the reason under a field the browser holds invalid, the memory
 *   for a field Livewire emptied after a successful action, the list of a lazy select, the hint
 *   on a moment of a time window, the server's state on a toggle, a checkbox or a radio that
 *   sends an action of its own, the status region for an alert a Livewire render adds, the
 *   scroll inset that keeps a focused element clear of a bar pinned to an edge, the mark that
 *   keeps the focus ring on a radio the arrow keys reach in WebKit, `wirekit:focus-invalid`,
 *   which takes the focus to the first field a response rejected, `wirekit:focus`, which takes
 *   it to the element a response names, `data-wk-submit-once`, which sends a form once, and the
 *   light colors a dark page prints in.
 *
 * No overlay components, but it does install the overlay root — see the call in
 * registerCoreComponents(). A missing teleport target throws and takes the page
 * down, where an unregistered component is merely inert, so the empty container
 * is here to make the wrong bundle choice survivable.
 *
 * Keep this list in step with what registerCoreComponents() below actually
 * registers: this docblock and the bundle table in dist/README.md are the two
 * places a developer looks to find out what "the smallest bundle" contains.
 */
import wirekitChartJs from './components/chart.js';
import wirekitChartRows from './components/chart-rows.js';
import wirekitStickyPanelShadows from './components/sticky-panel.js';
import wirekitImageCompare from './components/image-compare.js';
import wirekitDateRange from './components/date-range.js';
import wirekitNativeColor from './components/native-color.js';
import wirekitToggleButton from './components/toggle-button.js';
import { registerIndeterminateDirective } from './utils/indeterminate.js';
import { registerGroupedDigitsDirective } from './utils/grouped-digits.js';
import { registerCallerRefDirective } from './utils/caller-ref.js';
import { registerFindableDirective } from './utils/findable.js';
import { registerFitTextDirective } from './utils/fit-text.js';
import { registerFocusFirstDirective } from './utils/focus-first.js';
import { registerFocusUnitDirective } from './utils/focus-unit.js';
import { registerClearedFieldMemory } from './utils/cleared-field.js';
import { registerFieldValidity } from './utils/field-validity.js';
import { installAlertArrival } from './utils/alert-arrival.js';
import { installArrowFocus } from './utils/arrow-focus.js';
import { installScrollInset } from './utils/scroll-inset.js';
import { installFocusInvalid } from './utils/focus-invalid.js';
import { installLazySelectOptions } from './utils/lazy-select-options.js';
import { installTimeWindowHints } from './utils/time-window-hints.js';
import { installFocusTarget } from './utils/focus-target.js';
import { installChoicesFollowTheServer } from './utils/choices-follow-the-server.js';
import { installApexOnDemand } from './utils/apex-on-demand.js';
import { installSubmitOnce } from './utils/submit-once.js';
import { installPrintInLight } from './utils/print-in-light.js';
import { registeredNames, reportLateRegistration } from './utils/late-registration.js';
import { installOverlayRoot } from './utils/overlay-root.js';

// Image compare has no Floating UI / focus-trap deps so it ships in the
// lighter "core" bundle too — a landing-page staple that form-heavy apps
// on the core bundle shouldn't have to upgrade to the full bundle for.
function registerCoreComponents() {
    // `indeterminate` is a DOM property with no HTML attribute, so something has
    // to apply it after every render — not only the first. See
    // utils/indeterminate.js.
    //
    // It belongs in this bundle and not only the full one. Checkbox is a form
    // primitive with no overlay dependency, and the docblock above sells this
    // bundle to projects that use the form components; without the directive a
    // checkbox rendered with `indeterminate` reads as "none selected" while
    // something is selected. Alpine treats an unregistered directive as a no-op
    // and says nothing, so the failure is silent on exactly the bundle chosen
    // for being small. It costs one directive and no dependency.
    registerIndeterminateDirective(Alpine);
    // An amount field that groups its digits while it is typed, and whose value stays the
    // plain number. See utils/grouped-digits.js.
    registerGroupedDigitsDirective(Alpine);
    // An `x-ref` a caller writes on a component reaches the caller's `$refs`, not a
    // root the component renders. See utils/caller-ref.js.
    registerCallerRefDirective(Alpine);
    // Disclosure panels the browser find in page can open. See utils/findable.js.
    registerFindableDirective(Alpine);
    // A fitted text whose words a script writes keeps its copies in step. See utils/fit-text.js.
    registerFitTextDirective(Alpine);
    // A menu a button opens takes the focus to its first entry. See utils/focus-first.js.
    registerFocusFirstDirective(Alpine);
    // A control made of several parts fires `focus` and `blur` on its root as one field: the two
    // dates of a range and a row of swatches are form primitives without a script of their own.
    // See utils/focus-unit.js.
    registerFocusUnitDirective(Alpine);
    // A field Livewire emptied after a successful action is not the reader's mistake.
    // See utils/cleared-field.js.
    registerClearedFieldMemory();
    // A field the browser holds invalid says why under the red it turns. See utils/field-validity.js.
    registerFieldValidity();
    // An alert a Livewire render adds is announced. See utils/alert-arrival.js.
    installAlertArrival();
    // A surface pinned to an edge keeps a focused element and a fragment's target clear of it.
    // See utils/scroll-inset.js.
    installScrollInset();
    // A radio the arrow keys reach keeps its focus ring in WebKit. See utils/arrow-focus.js.
    installArrowFocus();
    // `wirekit:focus-invalid` takes the focus to the first rejected field, opening what hides it.
    // See utils/focus-invalid.js.
    installFocusInvalid();
    // A lazy select builds its list the first time it is used, and keeps it through Livewire's
    // renders. See utils/lazy-select-options.js.
    installLazySelectOptions();
    // A moment of a time window says whether it has passed when it is pointed at.
    // See utils/time-window-hints.js.
    installTimeWindowHints();
    // `wirekit:focus` takes the focus to the element a response names, opening what hides it.
    // See utils/focus-target.js.
    installFocusTarget();
    // A toggle, a checkbox or a radio that sends an action of its own shows the server's state
    // once its component's request has ended, refused or not. See utils/choices-follow-the-server.js.
    installChoicesFollowTheServer();
    // A chart drawn with ApexCharts that names the adapter waits for it, which loads where a
    // chart starts while `wirekit.scripts.apex` is `on-demand`. See utils/apex-on-demand.js.
    installApexOnDemand(Alpine);
    // A form with `data-wk-submit-once` sends itself once until the page changes. See
    // utils/submit-once.js.
    installSubmitOnce();
    // A dark page prints in its light colors, its dark parts included, and gets its modes back
    // after printing. See utils/print-in-light.js.
    installPrintInLight();

    Alpine.data('wirekitChartJs', wirekitChartJs);
    Alpine.data('wirekitChartRows', wirekitChartRows);
    // The frame of a chart's data table shows a shadow at each edge the table continues past, so
    // the bundle that carries the chart carries the frame's scope as well.
    Alpine.data('wirekitStickyPanelShadows', wirekitStickyPanelShadows);
    Alpine.data('wirekitImageCompare', wirekitImageCompare);
    // Three form primitives keep a value of their own beside a field the server renders: the
    // two dates of a range bound each other, a native color field shows its color as text, and
    // a toggle button that flips itself holds its pressed state. Each reads it from the page
    // rather than from `x-data`, which takes a script of its own on this bundle too.
    Alpine.data('wirekitDateRange', wirekitDateRange);
    Alpine.data('wirekitNativeColor', wirekitNativeColor);
    Alpine.data('wirekitToggleButton', wirekitToggleButton);

    /*
     * The teleport target, on the bundle that teleports nothing.
     *
     * Nothing core registers uses it, and that is exactly the failure. `x-teleport` throws
     * when its selector matches nothing, and a throw during Alpine's walk takes the whole
     * page down — not the one component. So a developer who picks "the smallest bundle" and
     * then writes a `<x-wirekit::dropdown>` would get a blank page rather than a dropdown that
     * does not open and `wirekitDropdown is not defined` in the console.
     *
     * The two failures are not comparable. An unregistered `x-data` is a no-op: the markup
     * renders, nothing initializes, and the developer sees a control that does not respond.
     * A missing teleport target is fatal, and the stack trace points at Alpine rather than at
     * the bundle choice that caused it.
     *
     * `installOverlayRoot` is idempotent and costs one empty `<div>`, which is a small price
     * for turning a page-killing throw into an inert component. It is also the argument the
     * helper's own docblock already makes for building it from JavaScript at all: "built here
     * it cannot be missing."
     */
    installOverlayRoot();
}

let reachedByInitEvent = false;
document.addEventListener('alpine:init', () => {
    reachedByInitEvent = true;
    registerCoreComponents();
});

// Fallback for late-loading scripts / non-Livewire setups where Alpine started
// before this module was parsed. It still reaches DOM Alpine has not walked yet, so
// it stays — but it cannot repair what Alpine already walked, and staying silent
// about that is what left developers reading "<name> is not defined" for a property
// they never wrote.
if (window.Alpine?.version) {
    const names = registeredNames(window.Alpine, registerCoreComponents);
    reportLateRegistration('wirekit.core.js', () => reachedByInitEvent, names);
}
