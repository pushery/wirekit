/**
 * WireKit Full Bundle (IIFE).
 *
 * Contains all Alpine components including overlay components.
 * Bundles Floating UI and focus-trap — no user install needed.
 */
import { position } from './utils/floating.js';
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
import wirekitBranchSwitcher from './components/branch-switcher.js';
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
import { registeredNames, reportLateRegistration } from './utils/late-registration.js';
import wirekitStream from './components/stream.js';

/**
 * Register all Alpine.data() components.
 * Called via alpine:init (normal path) or immediately if Alpine already started
 * (fallback for late-loading scripts or non-Livewire setups).
 */
function registerComponents() {
    // The overlay root before anything else: every teleported panel targets it, and
    // `x-teleport` treats a selector that matches nothing as fatal — so it has to exist
    // before Alpine walks the DOM, not merely before the first panel opens.
    installOverlayRoot();

    // Alpine's collapse plugin, registered before any component.
    //
    // The disclosure components ask for `x-collapse` (`grep -rl x-collapse
    // resources/views` lists them). Without the plugin Alpine warns once per element
    // and the directive does nothing, so a region appears and vanishes at once
    // instead of animating.
    //
    // In a Livewire app the directive is there anyway: Livewire bundles the same
    // plugin and registers it (`Alpine.directive("collapse", …)` in its own dist).
    // Without Livewire, on `wirekit-alpine.js` in an Alpine-only app or `wirekit.js`
    // beside a bare Alpine, this registration is the only one. The components must
    // not depend on a peer happening to provide a plugin they ask for; the cost is
    // part of every bundle's size in `dist/README.md`, paid by every developer
    // including those who render no disclosure.
    //
    // `collapse(Alpine)`, not `Alpine.plugin(collapse)`, and the difference is
    // not style. Alpine's own `plugin(cb)` is `cb(alpine_default)` — it hands the
    // callback its own module singleton, ignoring the receiver. In the ESM
    // bundle, which is itself an installer a developer calls as
    // `Alpine.plugin(WireKit)` with an Alpine imported from their build, that
    // registers the directive on a different Alpine than the one running their
    // page. Calling the installer directly registers it on whichever Alpine is
    // actually in hand, which is the only one that can be right.
    collapse(Alpine);

    // Magics before components: a component's own expressions may use them.
    registerAncestorDataMagic(Alpine);
    registerScrollToMagic(Alpine);
    registerInlineStepMagic(Alpine);
    // A page turned under Livewire keeps the focus in its pager. See utils/pager-focus.js.
    registerPagerFocusMagics(Alpine);

    // `indeterminate` is a DOM property with no HTML attribute, so something has to
    // apply it after every render — not only the first. See utils/indeterminate.js.
    registerIndeterminateDirective(Alpine);
    // An amount field that groups its digits while it is typed, and whose value stays the
    // plain number. See utils/grouped-digits.js.
    registerGroupedDigitsDirective(Alpine);
    // An `x-ref` a caller writes on a component reaches the caller's `$refs`, not a
    // root the component renders. See utils/caller-ref.js.
    registerCallerRefDirective(Alpine);
    // An `x-model` a caller writes on a component whose field stands inside a root of the
    // component's own is read in the caller's scope. See utils/caller-model.js.
    registerCallerModelDirective(Alpine);
    // A key press that belongs to an input method's composition stops at the field. See
    // utils/ime.js.
    registerImeDirective(Alpine);
    registerFlashDirective(Alpine);
    // A result that appears after an action comes into view. See utils/scroll-into-view.js.
    registerScrollIntoViewDirective(Alpine);
    // A sticky element says when it rests at its line. See utils/stuck.js.
    registerStuckDirective(Alpine);
    // A button's wait is announced once it lasts. See utils/busy-announcer.js.
    registerAnnounceBusyDirective(Alpine);
    // A field's character count, counted in the browser. See utils/counter.js.
    registerCounterDirective(Alpine);
    // The cells of a table that stacks its rows, named by their columns. See utils/table-labels.js.
    registerTableLabelsDirective(Alpine);
    // A range of checkboxes picked with Shift held. See utils/range-select.js.
    registerRangeSelectDirective(Alpine);
    // Two taps on one element, as a touch screen and a mouse send them. See utils/double-tap.js.
    registerDoubleTapDirective(Alpine);
    // The tokens a button puts into an input, without a request. See utils/insert-token.js.
    registerInsertTokenDirective(Alpine);
    // A form that holds what its server does not have yet says so. See utils/unsaved.js.
    registerUnsavedDirective(Alpine);
    // A navigation Livewire keeps across a visit marks the page it arrived at. See utils/current.js.
    registerCurrentDirective(Alpine);
    // Keyboard shortcuts on the elements they act on, by area. See utils/shortcuts.js.
    registerShortcutDirective(Alpine);
    // Disclosure panels the browser find in page can open. See utils/findable.js.
    registerFindableDirective(Alpine);
    // A fitted text whose words a script writes keeps its copies in step. See utils/fit-text.js.
    registerFitTextDirective(Alpine);
    // A menu a button opens takes the focus to its first entry. See utils/focus-first.js.
    registerFocusFirstDirective(Alpine);
    // A control made of several parts fires `focus` and `blur` on its root as one field. See
    // utils/focus-unit.js.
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

    Alpine.data('wirekitChartJs', wirekitChartJs);
    Alpine.data('wirekitChartRows', wirekitChartRows);
    Alpine.data('wirekitDropdown', wirekitDropdown);
    Alpine.data('wirekitSubmenu', wirekitSubmenu);
    Alpine.data('wirekitTooltip', wirekitTooltip);
    Alpine.data('wirekitModal', wirekitModal);
    Alpine.data('wirekitModalTrigger', wirekitModalTrigger);
    Alpine.data('wirekitShortcuts', wirekitShortcuts);
    Alpine.data('wirekitLiveList', wirekitLiveList);
    Alpine.data('wirekitOwnValue', wirekitOwnValue);
    Alpine.data('wirekitCardStack', wirekitCardStack);
    Alpine.data('wirekitDrawer', wirekitDrawer);
    Alpine.data('wirekitToast', wirekitToast);
    Alpine.data('wirekitTreeView', wirekitTreeView);
    Alpine.data('wirekitHoverCard', wirekitHoverCard);
    Alpine.data('wirekitOtpInput', wirekitOtpInput);
    Alpine.data('wirekitTagsInput', wirekitTagsInput);
    Alpine.data('wirekitInput', wirekitInput);
    Alpine.data('wirekitNumberInput', wirekitNumberInput);
    Alpine.data('wirekitSidebarDisclosure', wirekitSidebarDisclosure);
    Alpine.data('wirekitAppRail', wirekitAppRail);
    Alpine.data('wirekitAppShell', wirekitAppShell);
    Alpine.data('wirekitSidebarRail', wirekitSidebarRail);
    Alpine.data('wirekitSidebarWidth', wirekitSidebarWidth);
    Alpine.data('wirekitSidebarDrawer', wirekitSidebarDrawer);
    Alpine.data('wirekitSidebarCollapseToggle', wirekitSidebarCollapseToggle);
    Alpine.data('wirekitNavbarScroll', wirekitNavbarScroll);
    Alpine.data('wirekitOverflowNav', wirekitOverflowNav);
    Alpine.data('wirekitCardDisclosure', wirekitCardDisclosure);
    Alpine.data('wirekitCollapsible', wirekitCollapsible);
    Alpine.data('wirekitTableReorder', wirekitTableReorder);
    Alpine.data('wirekitSidebarListbox', wirekitSidebarListbox);
    Alpine.data('wirekitWizard', wirekitWizard);
    Alpine.data('wirekitClipboardButton', wirekitClipboardButton);
    Alpine.data('wirekitReplayButton', wirekitReplayButton);
    Alpine.data('wirekitAccordion', wirekitAccordion);
    Alpine.data('wirekitBranchSwitcher', wirekitBranchSwitcher);
    Alpine.data('wirekitTreeViewNode', wirekitTreeViewNode);
    Alpine.data('wirekitScrollFade', wirekitScrollFade);
    Alpine.data('wirekitScrollToTop', wirekitScrollToTop);
    Alpine.data('wirekitDropdownTrigger', wirekitDropdownTrigger);
    Alpine.data('wirekitDropdownValues', wirekitDropdownValues);
    Alpine.data('wirekitCodeBlock', wirekitCodeBlock);
    Alpine.data('wirekitSlider', wirekitSlider);
    Alpine.data('wirekitPasswordInput', wirekitPasswordInput);
    Alpine.data('wirekitPhone', wirekitPhone);
    Alpine.data('wirekitSegmentedControl', wirekitSegmentedControl);
    Alpine.data('wirekitPricingTable', wirekitPricingTable);
    Alpine.data('wirekitSortable', wirekitSortable);
    Alpine.data('wirekitProgress', wirekitProgress);
    Alpine.data('wirekitPageProgress', wirekitPageProgress);
    Alpine.data('wirekitDateFormatHint', wirekitDateFormatHint);
    Alpine.data('wirekitDateRange', wirekitDateRange);
    Alpine.data('wirekitReadingProgress', wirekitReadingProgress);
    Alpine.data('wirekitFileUpload', wirekitFileUpload);
    Alpine.data('wirekitTablist', wirekitTablist);
    Alpine.data('wirekitTabs', wirekitTabs);
    Alpine.data('wirekitCountdown', wirekitCountdown);
    Alpine.data('wirekitReadingMeta', wirekitReadingMeta);
    Alpine.data('wirekitReadingBookmark', wirekitReadingBookmark);
    Alpine.data('wirekitDevWarning', wirekitDevWarning);
    Alpine.data('wirekitDataTableColumnMenu', wirekitDataTableColumnMenu);
    Alpine.data('wirekitInlineEdit', wirekitInlineEdit);
    Alpine.data('wirekitMultiSelect', wirekitMultiSelect);
    Alpine.data('wirekitRating', wirekitRating);
    Alpine.data('wirekitStrengthMeter', wirekitStrengthMeter);
    Alpine.data('wirekitTranslatableInput', wirekitTranslatableInput);
    Alpine.data('wirekitReaction', wirekitReaction);
    Alpine.data('wirekitCombobox', wirekitCombobox);
    Alpine.data('wirekitDismissible', wirekitDismissible);
    Alpine.data('wirekitRangeSlider', wirekitRangeSlider);
    Alpine.data('wirekitPopover', wirekitPopover);
    Alpine.data('wirekitScopeSwitcher', wirekitScopeSwitcher);
    Alpine.data('wirekitCommandPalette', wirekitCommandPalette);
    Alpine.data('wirekitCommandPaletteTrigger', wirekitCommandPaletteTrigger);
    Alpine.data('wirekitBulkSelection', wirekitBulkSelection);
    Alpine.data('wirekitContextMenu', wirekitContextMenu);
    Alpine.data('wirekitMenubar', wirekitMenubar);
    Alpine.data('wirekitNavigationMenu', wirekitNavigationMenu);
    Alpine.data('wirekitAlertDialog', wirekitAlertDialog);
    Alpine.data('wirekitExternalLinkQuestion', wirekitExternalLinkQuestion);
    Alpine.data('wirekitCaptcha', wirekitCaptcha);
    Alpine.data('wirekitTableSearch', wirekitTableSearch);
    Alpine.data('wirekitTableSort', wirekitTableSort);
    Alpine.data('wirekitCarousel', wirekitCarousel);
    Alpine.data('wirekitThemeController', wirekitThemeController);
    Alpine.data('wirekitFab', wirekitFab);
    Alpine.data('wirekitCalendar', wirekitCalendar);
    Alpine.data('wirekitDatetimePicker', wirekitDatetimePicker);
    Alpine.data('wirekitDatetimePickerMoment', wirekitDatetimePickerMoment);
    Alpine.data('wirekitDatetimePickerTime', wirekitDatetimePickerTime);
    Alpine.data('wirekitDatePicker', wirekitDatePicker);
    Alpine.data('wirekitTimePicker', wirekitTimePicker);
    Alpine.data('wirekitTour', wirekitTour);
    Alpine.data('wirekitResizableHandle', wirekitResizableHandle);
    Alpine.data('wirekitImageCompare', wirekitImageCompare);
    Alpine.data('wirekitImageHotspots', wirekitImageHotspots);
    Alpine.data('wirekitImageHotspotsEditor', wirekitImageHotspotsEditor);
    Alpine.data('wirekitImageEditor', wirekitImageEditor);
    Alpine.data('wirekitVideo', wirekitVideo);
    Alpine.data('wirekitLightbox', wirekitLightbox);
    Alpine.data('wirekitConversation', wirekitConversation);
    Alpine.data('wirekitAssistantMessage', wirekitAssistantMessage);
    Alpine.data('wirekitStatAnimate', wirekitStatAnimate);
    Alpine.data('wirekitAnimate', wirekitAnimate);
    Alpine.data('wirekitReadingSpine', wirekitReadingSpine);
    Alpine.data('wirekitReadingMinimap', wirekitReadingMinimap);
    Alpine.data('wirekitReadingToc', wirekitReadingToc);
    Alpine.data('wirekitEditor', wirekitEditor);
    Alpine.data('wirekitColorPicker', wirekitColorPicker);
    Alpine.data('wirekitNativeColor', wirekitNativeColor);
    Alpine.data('wirekitToggleButton', wirekitToggleButton);
    Alpine.data('wirekitFilterBuilder', wirekitFilterBuilder);
    Alpine.data('wirekitStatusMatrix', wirekitStatusMatrix);
    Alpine.data('wirekitNotificationCenter', wirekitNotificationCenter);
    Alpine.data('wirekitDataTable', wirekitDataTable);
    Alpine.data('wirekitEventCalendar', wirekitEventCalendar);
    Alpine.data('wirekitMap', wirekitMap);
    Alpine.data('wirekitStickyPanelShadows', wirekitStickyPanelShadows);
    Alpine.data('wirekitStream', wirekitStream);
}

// Primary path: register before Alpine.start() processes the DOM.
let reachedByInitEvent = false;
document.addEventListener('alpine:init', () => {
    reachedByInitEvent = true;
    registerComponents();
});

// Fallback: Alpine may already be on the page (non-Livewire setups, late script
// loading). Registering now still reaches DOM Alpine has not walked yet — a Livewire
// morph, anything appended later — and Alpine.data() is idempotent, so this stays.
// What it cannot do is repair markup Alpine already walked: those elements are dead
// and a re-walk does not revive them. reportLateRegistration says so once, and only
// when such markup is actually on the page.
if (window.Alpine?.version) {
    const names = registeredNames(window.Alpine, registerComponents);
    reportLateRegistration('wirekit.js', () => reachedByInitEvent, names);
}

// Positioning helper, exposed globally so a component can ask for it without depending on
// it. `combobox` and `data-table-column-menu` both guard with
// `typeof window.wirekitPosition !== 'function'` and skip the anchoring when it is absent —
// which is what happens on the core bundle, where Floating UI is deliberately not shipped.
// Imported directly, the dependency would follow the import into every bundle that carries
// either component and the smallest bundle would stop being small.
//
// Assigned unconditionally so it is available whether Alpine starts before or after this
// bundle loads.
window.wirekitPosition = position;

// A shortcut that works out what it does, such as `j` for the next link of a list, has no element
// for `x-wk-shortcut` to click: a page registers it here and gets its unregister back. Assigned
// when the bundle runs, so it is there before any component starts. See utils/shortcuts.js.
window.wirekitShortcut = defineShortcut;

// A highlighter that runs in the browser writes a code block anew from its text, and the joins that
// hold `->` or `--force` together on a wrapped line go with it: `hljs.addPlugin(window.wirekitCodeJoins)`
// puts them back. Assigned when the bundle runs, so a page's highlighter setup finds it. See
// utils/code-joins.js.
window.wirekitCodeJoins = wirekitCodeJoins;
