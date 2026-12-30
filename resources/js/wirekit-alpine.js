/**
 * WireKit Alpine Bundle (IIFE).
 *
 * Self-contained drop-in: bundles Alpine.js core + every WireKit Alpine
 * component, registers them all, then calls Alpine.start() automatically.
 *
 * When to use this bundle vs. wirekit.js / wirekit.core.js:
 *
 *   wirekit.js          — your app already runs Alpine and registers
 *                         WireKit components yourself (Laravel + Livewire
 *                         setups). Byo Alpine.
 *
 *   wirekit-alpine.js   — you want a self-contained drop that gives
 *                         you Alpine + every WireKit primitive in one
 *                         tag (docs site iframe srcdoc, isolated preview
 *                         surfaces, standalone landing pages).
 *
 *   wirekit.core.js     — charts and the before/after slider, no overlays.
 *
 * Pick exactly one — but loading this bundle onto a page that already has an
 * Alpine does not leave it inert. It registers every WireKit component on the
 * Alpine that is already running and does not start a second one, then logs a
 * console warning naming that choice; the `hostAlpine` block below says why the
 * registrations cannot be skipped instead.
 *
 * The gzip size of every artifact lives in one place, the size table in
 * `dist/README.md`, which is checked against the real bytes; a second copy
 * here would drift on the next build.
 */

import Alpine from 'alpinejs';
import { registerAncestorDataMagic } from './utils/ancestor-data.js';
import { registerScrollToMagic } from './utils/scroll-to.js';
import { registerInlineStepMagic } from './utils/inline-direction.js';
import { registerPagerFocusMagics } from './utils/pager-focus.js';
import { registerIndeterminateDirective } from './utils/indeterminate.js';
import { registerGroupedDigitsDirective } from './utils/grouped-digits.js';
import { registerCallerRefDirective } from './utils/caller-ref.js';
import { registerCallerModelDirective } from './utils/caller-model.js';
import { registerImeDirective } from './utils/ime.js';
import { registerFlashDirective } from './utils/flash.js';
import { registerScrollIntoViewDirective } from './utils/scroll-into-view.js';
import { registerStuckDirective } from './utils/stuck.js';
import { registerAnnounceBusyDirective } from './utils/busy-announcer.js';
import { registerCounterDirective } from './utils/counter.js';
import { registerTableLabelsDirective } from './utils/table-labels.js';
import { registerDoubleTapDirective } from './utils/double-tap.js';
import { registerRangeSelectDirective } from './utils/range-select.js';
import { registerInsertTokenDirective } from './utils/insert-token.js';
import { registerUnsavedDirective } from './utils/unsaved.js';
import { registerCurrentDirective } from './utils/current.js';
import { defineShortcut, registerShortcutDirective } from './utils/shortcuts.js';
import { wirekitCodeJoins } from './utils/code-joins.js';
import { position } from './utils/floating.js';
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
import { installSharedTooltips } from './utils/shared-tooltips.js';
import { installCartRemovalFocus } from './utils/cart-removal-focus.js';
import { installSubmitOnce } from './utils/submit-once.js';
import { installPrintInLight } from './utils/print-in-light.js';
import { installCanceledTransitionHandler } from './utils/canceled-transition.js';
import collapse from '@alpinejs/collapse';
import { installOverlayRoot } from './utils/overlay-root.js';

import wirekitChartJs from './components/chart.js';
import wirekitChartRows from './components/chart-rows.js';
import wirekitDropdown from './components/dropdown.js';
import wirekitSubmenu from './components/submenu.js';
import wirekitTooltip from './components/tooltip.js';
import wirekitModal from './components/modal.js';
import wirekitModalTrigger from './components/modal-trigger.js';
import wirekitShortcuts from './components/shortcuts.js';
import wirekitLiveList from './components/live-list.js';
import wirekitOwnValue from './components/own-value.js';
import wirekitCardStack from './components/card-stack.js';
import wirekitDrawer from './components/drawer.js';
import wirekitToast from './components/toast.js';
import wirekitTreeView from './components/tree-view.js';
import wirekitHoverCard from './components/hover-card.js';
import wirekitOtpInput from './components/otp-input.js';
import wirekitTagsInput from './components/tags-input.js';
import wirekitInput from './components/input.js';
import wirekitNumberInput from './components/number-input.js';
import wirekitSidebarDisclosure from './components/sidebar-disclosure.js';
import wirekitAppRail from './components/app-rail.js';
import wirekitAppShell from './components/app-shell.js';
import wirekitSidebarRail from './components/sidebar-rail.js';
import wirekitSidebarWidth from './components/sidebar-width.js';
import wirekitSidebarDrawer from './components/sidebar-drawer.js';
import wirekitSidebarCollapseToggle from './components/sidebar-collapse-toggle.js';
import wirekitNavbarScroll from './components/navbar-scroll.js';
import wirekitOverflowNav from './components/overflow-nav.js';
import wirekitCardDisclosure from './components/card-disclosure.js';
import wirekitCollapsible from './components/collapsible.js';
import wirekitTableReorder from './components/table-reorder.js';
import wirekitSidebarListbox from './components/sidebar-listbox.js';
import wirekitWizard from './components/wizard.js';
import wirekitClipboardButton from './components/clipboard-button.js';
import wirekitReplayButton from './components/replay-button.js';
import wirekitAccordion from './components/accordion.js';
import wirekitTreeViewNode from './components/tree-view-node.js';
import wirekitScrollFade from './components/scroll-fade.js';
import wirekitScrollToTop from './components/scroll-to-top.js';
import wirekitDropdownTrigger from './components/dropdown-trigger.js';
import wirekitDropdownValues from './components/dropdown-values.js';
import wirekitCodeBlock from './components/code-block.js';
import wirekitSlider from './components/slider.js';
import wirekitPasswordInput from './components/password-input.js';
import wirekitPhone from './components/phone.js';
import wirekitSegmentedControl from './components/segmented-control.js';
import wirekitBranchSwitcher from './components/branch-switcher.js';
import wirekitPricingTable from './components/pricing-table.js';
import wirekitSortable from './components/sortable.js';
import wirekitProgress from './components/progress.js';
import wirekitPageProgress from './components/page-progress.js';
import wirekitDateFormatHint from './components/date-format-hint.js';
import wirekitDateRange from './components/date-range.js';
import wirekitReadingProgress from './components/reading-progress.js';
import wirekitFileUpload from './components/file-upload.js';
import wirekitTablist from './components/tablist.js';
import wirekitTabs from './components/tabs.js';
import wirekitCountdown from './components/countdown.js';
import wirekitReadingMeta from './components/reading-meta.js';
import wirekitReadingBookmark from './components/reading-bookmark.js';
import wirekitDevWarning from './components/dev-warning.js';
import wirekitDataTableColumnMenu from './components/data-table-column-menu.js';
import wirekitInlineEdit from './components/inline-edit.js';
import wirekitMultiSelect from './components/multi-select.js';
import wirekitCombobox from './components/combobox.js';
import wirekitDismissible from './components/dismissible.js';
import wirekitRating from './components/rating.js';
import wirekitStrengthMeter from './components/strength-meter.js';
import wirekitTranslatableInput from './components/translatable-input.js';
import wirekitReaction from './components/reaction.js';
import wirekitRangeSlider from './components/range-slider.js';
import wirekitPopover from './components/popover.js';
import wirekitScopeSwitcher from './components/scope-switcher.js';
import wirekitCommandPalette from './components/command-palette.js';
import wirekitCommandPaletteTrigger from './components/command-palette-trigger.js';
import wirekitBulkSelection from './components/bulk-selection.js';
import wirekitContextMenu from './components/context-menu.js';
import wirekitMenubar from './components/menubar.js';
import wirekitNavigationMenu from './components/navigation-menu.js';
import wirekitAlertDialog from './components/alert-dialog.js';
import wirekitCarousel from './components/carousel.js';
import wirekitThemeController from './components/theme-controller.js';
import wirekitFab from './components/fab.js';
import wirekitCalendar from './components/calendar.js';
import wirekitDatetimePicker from './components/datetime-picker.js';
import wirekitDatetimePickerMoment from './components/datetime-picker-moment.js';
import wirekitDatetimePickerTime from './components/datetime-picker-time.js';
import wirekitDatePicker from './components/date-picker.js';
import wirekitTimePicker from './components/time-picker.js';
import wirekitExternalLinkQuestion from './components/external-link-question.js';
import wirekitCaptcha from './components/captcha.js';
import wirekitTableSearch from './components/table-search.js';
import wirekitTableSort from './components/table-sort.js';
import wirekitTour from './components/tour.js';
import wirekitResizableHandle from './components/resizable.js';
import wirekitImageCompare from './components/image-compare.js';
import wirekitImageHotspots from './components/image-hotspots.js';
import wirekitImageHotspotsEditor from './components/image-hotspots-editor.js';
import wirekitImageEditor from './components/image-editor.js';
import wirekitVideo from './components/video.js';
import wirekitLightbox from './components/lightbox.js';
import wirekitConversation from './components/conversation.js';
import wirekitAssistantMessage from './components/assistant-message.js';
import wirekitStatAnimate from './components/stat-animate.js';
import wirekitAnimate from './components/animate.js';
import wirekitReadingSpine from './components/reading-spine.js';
import wirekitReadingMinimap from './components/reading-minimap.js';
import wirekitReadingToc from './components/reading-toc.js';
import wirekitEditor from './components/editor.js';
import wirekitColorPicker from './components/color-picker.js';
import wirekitNativeColor from './components/native-color.js';
import wirekitToggleButton from './components/toggle-button.js';
import wirekitFilterBuilder from './components/filter-builder.js';
import wirekitStatusMatrix from './components/status-matrix.js';
import wirekitNotificationCenter from './components/notification-center.js';
import wirekitDataTable from './components/data-table.js';
import wirekitEventCalendar from './components/event-calendar.js';
import wirekitMap from './components/map.js';
import wirekitStickyPanelShadows from './components/sticky-panel.js';
import wirekitStream from './components/stream.js';

/**
 * Detect a pre-existing Alpine instance. Loading wirekit-alpine.js when
 * the developer's app also loaded its own Alpine means two Alpines would
 * walk the same DOM, which produces a runtime warning that is hard to
 * debug — so this bundle does not start its own. It registers every
 * component on the Alpine that is already running and says so in the
 * console; the `hostAlpine` block below carries why the registrations
 * cannot be skipped instead.
 */
function alreadyHasAlpine() {
    return typeof window !== 'undefined'
        && typeof window.Alpine !== 'undefined'
        && typeof window.Alpine.version === 'string';
}

/**
 * The Alpine that will actually walk this page — the host's if it brought one, ours if not.
 *
 * Two Alpines must not both start, but the registrations still have to happen: a page whose
 * running Alpine walks markup full of `x-data="wirekitDropdown()"` that nothing registered
 * renders perfectly and does nothing, with one "is not defined" error per component, each
 * ending that component's init.
 *
 * Registering on the host is what a self-contained bundle owes a page that already has an
 * Alpine: cooperate with the one that is running rather than compete with it and lose.
 */
const hostAlpine = alreadyHasAlpine() ? window.Alpine : null;

/** Where every registration below goes. */
const target = hostAlpine ?? Alpine;

// The overlay root goes in first, and outside the branch below: it is plain DOM and
// has nothing to do with which Alpine won. The markup teleports to `#wk-overlay-root`,
// and `x-teleport` on a selector that matches nothing warns and then throws inside
// Alpine's init walk, so one missing container would take the whole page's Alpine
// down with it.
//
// Cheap when it is redundant (one div), and the difference between a working page and
// a broken one when it is not.
installOverlayRoot();

// The panel placement `combobox` and the column menu of `data-table` ask for: both are in this
// bundle, and without it the combobox list stays where the overlay root holds it, away from its
// field. Set when the bundle runs, as on the full bundle. See utils/floating.js.
window.wirekitPosition = position;

// A shortcut that works out what it does registers here, as on the full bundle. See
// utils/shortcuts.js.
window.wirekitShortcut = defineShortcut;

// The highlight.js plugin that keeps the joins of code that wraps, as on the full bundle. See
// utils/code-joins.js.
window.wirekitCodeJoins = wirekitCodeJoins;

    // Alpine's collapse plugin, registered before any component.
    //
    // The disclosure components ask for `x-collapse` (`grep -rl x-collapse
    // resources/views` lists them). Without the plugin Alpine warns once per element
    // and the directive does nothing, so a region appears and vanishes at once
    // instead of animating.
    //
    // The cost is part of every bundle's size in `dist/README.md`, paid by
    // developers who render no disclosure as well. The docs promise the animation,
    // so not paying it would ship a promise that is not true.
    // `collapse(Alpine)`, not `Alpine.plugin(collapse)`, and the difference is not
    // style. Alpine's own `plugin(cb)` is `cb(alpine_default)` — it hands the
    // callback its own module singleton and ignores the receiver. This bundle starts
    // its own Alpine, or registers on the host's when a page already runs one, so
    // going through `plugin` could register the directive on an Alpine that is not
    // the one running the page. Calling the installer directly registers it on the
    // Alpine in hand.
    // On the running Alpine — `target`, not the imported one. A directive registered on a
    // module singleton the page never starts reaches no element: with a host Alpine present,
    // every disclosure would lose its animation, and nothing would say so.
    collapse(target);

if (hostAlpine) {
    // Not an error, and not silent either. The page works after this — but the reason a
    // developer reaches for this bundle is usually the CSP guarantee, and that guarantee is
    // about which Alpine build evaluates expressions. The one now running is the host's, so
    // the guarantee is the host's to keep, not this bundle's to promise.
    console.warn(
        '[wirekit-alpine] An Alpine is already on this page (Livewire ships one), so WireKit '
        + 'registered its components on THAT Alpine instead of starting a second one. Two '
        + 'Alpines cannot share a DOM.\n'
        + 'Everything works — but if you chose this bundle for its CSP build, note that the '
        + 'Alpine now evaluating your expressions is the page\'s own, not this one. Load '
        + 'dist/wirekit.js against your existing Alpine to make that explicit.',
    );
}

{
    // Magics before components: a component's own expressions may use them.
    registerAncestorDataMagic(target);
    registerScrollToMagic(target);
    registerInlineStepMagic(target);
    // A page turned under Livewire keeps the focus in its pager. See utils/pager-focus.js.
    registerPagerFocusMagics(target);

    // `indeterminate` is a DOM property with no HTML attribute, so something has to
    // apply it after every render — not only the first. See utils/indeterminate.js.
    registerIndeterminateDirective(target);
    // An amount field that groups its digits while it is typed, and whose value stays the
    // plain number. See utils/grouped-digits.js.
    registerGroupedDigitsDirective(target);
    // An `x-ref` a caller writes on a component reaches the caller's `$refs`, not a
    // root the component renders. See utils/caller-ref.js.
    registerCallerRefDirective(target);
    // An `x-model` a caller writes on a component whose field stands inside a root of the
    // component's own is read in the caller's scope. See utils/caller-model.js.
    registerCallerModelDirective(target);
    // A key press that belongs to an input method's composition stops at the field. See
    // utils/ime.js.
    registerImeDirective(target);
    registerFlashDirective(target);
    // A result that appears after an action comes into view. See utils/scroll-into-view.js.
    registerScrollIntoViewDirective(target);
    // A sticky element says when it rests at its line. See utils/stuck.js.
    registerStuckDirective(target);
    // A button's wait is announced once it lasts. See utils/busy-announcer.js.
    registerAnnounceBusyDirective(target);
    // A field's character count, counted in the browser. See utils/counter.js.
    registerCounterDirective(target);
    // The cells of a table that stacks its rows, named by their columns. See utils/table-labels.js.
    registerTableLabelsDirective(target);
    // A range of checkboxes picked with Shift held. See utils/range-select.js.
    registerRangeSelectDirective(target);
    // Two taps on one element, as a touch screen and a mouse send them. See utils/double-tap.js.
    registerDoubleTapDirective(target);
    // The tokens a button puts into an input, without a request. See utils/insert-token.js.
    registerInsertTokenDirective(target);
    // A form that holds what its server does not have yet says so. See utils/unsaved.js.
    registerUnsavedDirective(target);
    // A navigation Livewire keeps across a visit marks the page it arrived at. See utils/current.js.
    registerCurrentDirective(target);
    // Keyboard shortcuts on the elements they act on, by area. See utils/shortcuts.js.
    registerShortcutDirective(target);
    // Disclosure panels the browser find in page can open. See utils/findable.js.
    registerFindableDirective(target);
    // A fitted text whose words a script writes keeps its copies in step. See utils/fit-text.js.
    registerFitTextDirective(target);
    // A menu a button opens takes the focus to its first entry. See utils/focus-first.js.
    registerFocusFirstDirective(target);
    // A control made of several parts fires `focus` and `blur` on its root as one field. See
    // utils/focus-unit.js.
    registerFocusUnitDirective(target);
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
    installApexOnDemand(target);
    // The focus goes on to the next control once a cart line the reader removed has left the
    // page. See utils/cart-removal-focus.js.
    installCartRemovalFocus();
    // A form with `data-wk-submit-once` sends itself once until the page changes. See
    // utils/submit-once.js.
    installSubmitOnce();
    // A dark page prints in its light colors, its dark parts included, and gets its modes back
    // after printing. See utils/print-in-light.js.
    installPrintInLight();
    // A panel opened again while it closes reports no unhandled rejection: Alpine handles the
    // hide it cancels a frame late. See utils/canceled-transition.js.
    installCanceledTransitionHandler();
    // The trigger of a shared tooltip that is one element, with no component of its own, is
    // driven from the document through the tooltip factory. See utils/shared-tooltips.js.
    installSharedTooltips(typeof window === 'undefined' ? null : window, () => wirekitTooltip);

    target.data('wirekitChartJs', wirekitChartJs);
    target.data('wirekitChartRows', wirekitChartRows);
    target.data('wirekitDropdown', wirekitDropdown);
    target.data('wirekitSubmenu', wirekitSubmenu);
    target.data('wirekitTooltip', wirekitTooltip);
    target.data('wirekitModal', wirekitModal);
    target.data('wirekitModalTrigger', wirekitModalTrigger);
    target.data('wirekitShortcuts', wirekitShortcuts);
    target.data('wirekitLiveList', wirekitLiveList);
    target.data('wirekitOwnValue', wirekitOwnValue);
    target.data('wirekitCardStack', wirekitCardStack);
    target.data('wirekitDrawer', wirekitDrawer);
    target.data('wirekitToast', wirekitToast);
    target.data('wirekitTreeView', wirekitTreeView);
    target.data('wirekitHoverCard', wirekitHoverCard);
    target.data('wirekitOtpInput', wirekitOtpInput);
    target.data('wirekitTagsInput', wirekitTagsInput);
    target.data('wirekitInput', wirekitInput);
    target.data('wirekitNumberInput', wirekitNumberInput);
    target.data('wirekitSidebarDisclosure', wirekitSidebarDisclosure);
    target.data('wirekitAppRail', wirekitAppRail);
    target.data('wirekitAppShell', wirekitAppShell);
    target.data('wirekitSidebarRail', wirekitSidebarRail);
    target.data('wirekitSidebarWidth', wirekitSidebarWidth);
    target.data('wirekitSidebarDrawer', wirekitSidebarDrawer);
    target.data('wirekitSidebarCollapseToggle', wirekitSidebarCollapseToggle);
    target.data('wirekitNavbarScroll', wirekitNavbarScroll);
    target.data('wirekitOverflowNav', wirekitOverflowNav);
    target.data('wirekitCardDisclosure', wirekitCardDisclosure);
    target.data('wirekitCollapsible', wirekitCollapsible);
    target.data('wirekitTableReorder', wirekitTableReorder);
    target.data('wirekitSidebarListbox', wirekitSidebarListbox);
    target.data('wirekitWizard', wirekitWizard);
    target.data('wirekitClipboardButton', wirekitClipboardButton);
    target.data('wirekitReplayButton', wirekitReplayButton);
    target.data('wirekitAccordion', wirekitAccordion);
    target.data('wirekitTreeViewNode', wirekitTreeViewNode);
    target.data('wirekitScrollFade', wirekitScrollFade);
    target.data('wirekitScrollToTop', wirekitScrollToTop);
    target.data('wirekitDropdownTrigger', wirekitDropdownTrigger);
    target.data('wirekitDropdownValues', wirekitDropdownValues);
    target.data('wirekitCodeBlock', wirekitCodeBlock);
    target.data('wirekitSlider', wirekitSlider);
    target.data('wirekitPasswordInput', wirekitPasswordInput);
    target.data('wirekitPhone', wirekitPhone);
    target.data('wirekitSegmentedControl', wirekitSegmentedControl);
    target.data('wirekitBranchSwitcher', wirekitBranchSwitcher);
    target.data('wirekitPricingTable', wirekitPricingTable);
    target.data('wirekitSortable', wirekitSortable);
    target.data('wirekitProgress', wirekitProgress);
    target.data('wirekitPageProgress', wirekitPageProgress);
    target.data('wirekitDateFormatHint', wirekitDateFormatHint);
    target.data('wirekitDateRange', wirekitDateRange);
    target.data('wirekitReadingProgress', wirekitReadingProgress);
    target.data('wirekitFileUpload', wirekitFileUpload);
    target.data('wirekitTablist', wirekitTablist);
    target.data('wirekitTabs', wirekitTabs);
    target.data('wirekitCountdown', wirekitCountdown);
    target.data('wirekitReadingMeta', wirekitReadingMeta);
    target.data('wirekitReadingBookmark', wirekitReadingBookmark);
    target.data('wirekitDevWarning', wirekitDevWarning);
    target.data('wirekitDataTableColumnMenu', wirekitDataTableColumnMenu);
    target.data('wirekitInlineEdit', wirekitInlineEdit);
    target.data('wirekitMultiSelect', wirekitMultiSelect);
    target.data('wirekitRating', wirekitRating);
    target.data('wirekitStrengthMeter', wirekitStrengthMeter);
    target.data('wirekitTranslatableInput', wirekitTranslatableInput);
    target.data('wirekitReaction', wirekitReaction);
    target.data('wirekitCombobox', wirekitCombobox);
    target.data('wirekitDismissible', wirekitDismissible);
    target.data('wirekitRangeSlider', wirekitRangeSlider);
    target.data('wirekitPopover', wirekitPopover);
    target.data('wirekitScopeSwitcher', wirekitScopeSwitcher);
    target.data('wirekitCommandPalette', wirekitCommandPalette);
    target.data('wirekitCommandPaletteTrigger', wirekitCommandPaletteTrigger);
    target.data('wirekitBulkSelection', wirekitBulkSelection);
    target.data('wirekitContextMenu', wirekitContextMenu);
    target.data('wirekitMenubar', wirekitMenubar);
    target.data('wirekitNavigationMenu', wirekitNavigationMenu);
    target.data('wirekitAlertDialog', wirekitAlertDialog);
    target.data('wirekitCarousel', wirekitCarousel);
    target.data('wirekitThemeController', wirekitThemeController);
    target.data('wirekitFab', wirekitFab);
    target.data('wirekitCalendar', wirekitCalendar);
    target.data('wirekitDatetimePicker', wirekitDatetimePicker);
    target.data('wirekitDatetimePickerMoment', wirekitDatetimePickerMoment);
    target.data('wirekitDatetimePickerTime', wirekitDatetimePickerTime);
    target.data('wirekitDatePicker', wirekitDatePicker);
    target.data('wirekitTimePicker', wirekitTimePicker);
    target.data('wirekitExternalLinkQuestion', wirekitExternalLinkQuestion);
    target.data('wirekitCaptcha', wirekitCaptcha);
    target.data('wirekitTableSearch', wirekitTableSearch);
    target.data('wirekitTableSort', wirekitTableSort);
    target.data('wirekitTour', wirekitTour);
    target.data('wirekitResizableHandle', wirekitResizableHandle);
    target.data('wirekitImageCompare', wirekitImageCompare);
    target.data('wirekitImageHotspots', wirekitImageHotspots);
    target.data('wirekitImageHotspotsEditor', wirekitImageHotspotsEditor);
    target.data('wirekitImageEditor', wirekitImageEditor);
    target.data('wirekitVideo', wirekitVideo);
    target.data('wirekitLightbox', wirekitLightbox);
    target.data('wirekitConversation', wirekitConversation);
    target.data('wirekitAssistantMessage', wirekitAssistantMessage);
    target.data('wirekitStatAnimate', wirekitStatAnimate);
    target.data('wirekitAnimate', wirekitAnimate);
    target.data('wirekitReadingSpine', wirekitReadingSpine);
    target.data('wirekitReadingMinimap', wirekitReadingMinimap);
    target.data('wirekitReadingToc', wirekitReadingToc);
    target.data('wirekitEditor', wirekitEditor);
    target.data('wirekitColorPicker', wirekitColorPicker);
    target.data('wirekitNativeColor', wirekitNativeColor);
    target.data('wirekitToggleButton', wirekitToggleButton);
    target.data('wirekitFilterBuilder', wirekitFilterBuilder);
    target.data('wirekitStatusMatrix', wirekitStatusMatrix);
    target.data('wirekitNotificationCenter', wirekitNotificationCenter);
    target.data('wirekitDataTable', wirekitDataTable);
    target.data('wirekitEventCalendar', wirekitEventCalendar);
    target.data('wirekitMap', wirekitMap);
    target.data('wirekitStickyPanelShadows', wirekitStickyPanelShadows);
    target.data('wirekitStream', wirekitStream);

    // Expose Alpine on window so developers (and the docs site's replay
    // button) can call Alpine.initTree(element) for re-mounting.
    //
    // Only when this bundle's Alpine is the one running. With a host Alpine present it is
    // already on `window` and already started, and overwriting it would hand the page a
    // second, unstarted instance under the name everything else reads.
    if (! hostAlpine) {
        window.Alpine = Alpine;

        Alpine.start();
    }
}
