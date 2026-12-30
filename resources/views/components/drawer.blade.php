{{-- optimistic-ui: n/a — client-only
     Its state is open state. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'name' => null,
    'position' => config('wirekit.components.drawer.position', 'end'),
    'size' => config('wirekit.components.drawer.size', 'md'),
    // Below this breakpoint (`sm` to `2xl`) the panel fills the screen, as a phone shows a cart or a
    // menu: the whole width for a side drawer, the whole height for a top or bottom one, with no
    // strip of backdrop beside it. Above it the panel keeps its size.
    'fullBelow' => null,
    'dismissible' => config('wirekit.components.drawer.dismissible', true),
    // Whether the reader is asked before closing the drawer by Escape, a click beside it or its
    // close button while its fields hold changes, as a modal asks. A close the page makes and a
    // Cancel control never ask. `discardQuestion` replaces the question.
    'confirmDiscard' => config('wirekit.components.drawer.confirm-discard', true),
    'discardQuestion' => null,
    // Whether opening locks the page's scroll. False for an overlay that lives inside a page
    // region, such as a preview, where the page around it has to keep scrolling.
    'lockScroll' => true,
    'describedby' => null,
    // An explicit accessible name, for a drawer composed without `drawer.header`.
    //
    // Without it such a drawer announces as a bare "dialog": `aria-labelledby` points at
    // an id the header would have bound at runtime, and a caller `aria-label` lands on
    // the outer x-data wrapper — which carries no role — while the element that is the
    // dialog keeps the unresolvable reference. WCAG 2.1 4.1.2, Level A.
    //
    // A prop rather than server-side detection of the header: the header binds its id
    // through Alpine (`x-bind:id`), so it is not in the rendered slot for the parent to
    // find. This also means the name survives with JavaScript disabled.
    'label' => null,
    'scope' => null,
    // Whether the drawer waits out of the page until it first opens. The default comes from the
    // configuration (`components.drawer.lazy`).
    'lazy' => config('wirekit.components.drawer.lazy', false),
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('drawer', $attributes->getAttributes());

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:keydown.escape.window']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `dismissible="false"` would otherwise mean the opposite of what the call site reads as. The
    // prop's default is spelled as a `config()` fallback rather than a literal, which is
    // the only reason the coverage guard did not see it. It defaults on, so turning it off
    // is the direction a developer chooses deliberately — and Escape and the backdrop both
    // kept closing the drawer, which is the whole of what the prop suppresses. Same shape,
    // same fix as the modal beside it.
    $dismissible = BooleanProp::from($dismissible, true, 'drawer', 'dismissible');
    $confirmDiscard = BooleanProp::from($confirmDiscard, true, 'drawer', 'confirmDiscard');
    $lockScroll = BooleanProp::from($lockScroll, true, 'drawer', 'lockScroll');

    // Only a drawer the reader can close asks before it closes.
    $discardQuestionText = $dismissible && $confirmDiscard
        ? (filled($discardQuestion) ? $discardQuestion : __('wirekit::Discard your changes?'))
        : null;

    // `size` and `position` are resolved by a `match` with a `default` arm below, and a
    // default arm is silent by construction: `size="xl"` rendered `md` and
    // `position="diagonal"` rendered `right`, in every environment, with nothing anywhere
    // to read. `warnUnknownProps` cannot see it either — it flags unknown prop keys, and
    // both of these are declared props carrying an out-of-set value.
    //
    // The gate supplies the signal. By default it throws in a console or test run with
    // APP_DEBUG on, logs an error and continues in a request with APP_DEBUG on, and logs a
    // warning and continues with APP_DEBUG off. Where it continues it hands back the prop's
    // default, `md` / `end` unless `config/wirekit.php` sets another.
    $size = WireKit::validateProp('drawer', 'size', (string) $size, ['sm', 'md', 'lg']);

    // `start` and `end` name the edge where the lines of the page begin and the one across from it,
    // and follow the direction of the page; `left` and `right` name a physical edge.
    $position = WireKit::validateProp('drawer', 'position', (string) $position, ['left', 'right', 'top', 'bottom', 'start', 'end']);

    $fullBelow = filled($fullBelow) ? (string) $fullBelow : null;
    if ($fullBelow !== null && ! in_array($fullBelow, ['sm', 'md', 'lg', 'xl', '2xl'], true)) {
        WireKit::validateProp('drawer', 'fullBelow', $fullBelow, ['sm', 'md', 'lg', 'xl', '2xl']);
        $fullBelow = null;
    }

    // Title ID for aria-labelledby — links dialog to its header
    // Counted, not random, when there is no name. The same dialog renders the same id on the next
    // round trip, so Livewire's morph keeps the heading instead of replacing it, and a heading
    // re-rendered on its own still carries the id the dialog's aria-labelledby names.
    $titleId = $name !== null ? 'wk-drawer-title-' . $name : \Pushery\WireKit\Support\DomId::unique(null, 'wk-drawer-title-');

    // The dialog's id, which a `drawer.trigger` naming this drawer points `aria-controls` at while
    // the drawer is open. Only a named drawer has one, since a trigger can address a drawer only by
    // name. A second drawer of the same name on the page takes a suffix and keeps its own id.
    $dialogId = filled($name) ? \Pushery\WireKit\Support\DomId::distinct('wk-drawer-dialog-'.$name) : null;

    // Backdrop classes — semi-transparent overlay behind the drawer
    // A caller-supplied `aria-label` names the dialog, not the wrapper it was landing on.
    // `{{ $attributes }}` sits on the roleless outer element, so `<x-wirekit::drawer
    // aria-label="…">` rendered a name on something no assistive technology reads as a
    // dialog — WCAG 4.1.2. It is pulled out here and applied to the panel below, where
    // `label` already goes; the two are the same intent spelled two ways, so `label` wins
    // when both are given rather than emitting a conflicting pair.
    $callerLabel = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label');
    $attributes = $attributes->except(['aria-label']);

    // The rest of the caller's `aria-*` belongs on the dialog as well: on the roleless wrapper an
    // `aria-labelledby` names nothing and an `aria-describedby` describes nothing. The caller's
    // reference names the dialog ahead of every other name, as in the accessible name computation,
    // and the caller's description joins the dialog's own in one attribute.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && trim($callerLabelledBy) !== '' ? trim($callerLabelledBy) : null;
    $callerDescribedBy = trim((string) \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-describedby'));
    $dialogAriaAttributes = $attributes->filter(fn ($value, string $key): bool => str_starts_with($key, 'aria-') && ! in_array($key, ['aria-labelledby', 'aria-describedby'], true));
    $attributes = $attributes->filter(fn ($value, string $key): bool => ! str_starts_with($key, 'aria-'));
    $dialogDescribedBy = trim(((string) $describedby).' '.$callerDescribedBy);

    // The drawer's name comes from `label`, from `aria-label` or from the title in its header, whose
    // id the panel's aria-labelledby names; only `drawer.header` puts that id on an element. Without
    // any of them the reference points at nothing, which per ARIA leaves the dialog with no name.
    // Reported through strict validation, as a modal reports it: an exception in a test or a console
    // run, a log line in a request.
    if (! filled($label) && ! filled($callerLabel) && $callerLabelledBy === null && ! str_contains((string) $slot, 'data-wk-drawer-title')) {
        WireKit::validateProp('drawer', 'label', '', [
            'a non-empty label, or an <x-wirekit::drawer.header> to name the dialog',
        ]);
    }

    $backdropClasses = 'wk-overlay-fixed wk-overlay-layer-drawer '.WireKit::resolveClasses('drawer', 'backdrop', implode(' ', [
        'fixed inset-0',
        'z-[var(--z-wk-drawer)]',
        'bg-[var(--color-wk-overlay)]',
    ]), $scope);

    // Panel classes — the drawer surface
    $panelClasses = 'wk-drawer-panel wk-overlay-layer-drawer wk-scrollbar '.WireKit::resolveClasses('drawer', 'panel', implode(' ', [
        // `wk-drawer-panel` carries the same geometry from the shipped stylesheet, so the
        // panel is a drawer even where no build scanned this package. The utilities stay:
        // with a build both say the same thing, and a `scope` override still wins.
        'fixed',
        'z-[var(--z-wk-drawer)]',
        'bg-[var(--color-wk-bg-elevated)]',
        'border-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border)]',
        'shadow-[var(--shadow-wk-lg)]',
        'overflow-y-auto',
        'flex flex-col',
        // A typed token with no break point, an email address or a URL, breaks rather than being
        // cut off at the panel's edge. Inherited by everything inside; `break-word` leaves every
        // min-content width alone, so a table or a flex row in the content keeps the layout it had.
        '[overflow-wrap:break-word]',
    ]), $scope);

    // Position classes — inset positioning per side
    $positionClasses = match ($position) {
        'left' => 'wk-drawer-panel-left inset-y-0 left-0',
        'right' => 'wk-drawer-panel-right inset-y-0 right-0',
        'top' => 'wk-drawer-panel-top inset-x-0 top-0',
        'bottom' => 'wk-drawer-panel-bottom inset-x-0 bottom-0',
        'start' => 'wk-drawer-panel-start inset-y-0 start-0',
        'end' => 'wk-drawer-panel-end inset-y-0 end-0',
        default => 'wk-drawer-panel-right inset-y-0 right-0',
    };

    // Size classes — width for left/right, height for top/bottom
    $isHorizontal = in_array($position, ['left', 'right', 'start', 'end'], true);
    $sizeClass = match (true) {
        $isHorizontal && $size === 'sm' => 'wk-drawer-panel-w-sm w-[var(--size-wk-drawer-sm)]',
        $isHorizontal && $size === 'md' => 'wk-drawer-panel-w-md w-[var(--size-wk-drawer-md)]',
        $isHorizontal && $size === 'lg' => 'wk-drawer-panel-w-lg w-[var(--size-wk-drawer-lg)]',
        ! $isHorizontal && $size === 'sm' => 'wk-drawer-panel-h-sm h-[var(--size-wk-drawer-sm)]',
        ! $isHorizontal && $size === 'md' => 'wk-drawer-panel-h-md h-[var(--size-wk-drawer-md)]',
        ! $isHorizontal && $size === 'lg' => 'wk-drawer-panel-h-lg h-[var(--size-wk-drawer-lg)]',
        default => $isHorizontal ? 'wk-drawer-panel-w-md w-[var(--size-wk-drawer-md)]' : 'wk-drawer-panel-h-md h-[var(--size-wk-drawer-md)]',
    };

    // Clamp to the viewport so the panel never exceeds the screen on small
    // devices. The drawer size tokens (sm 20rem / md 28rem / lg 40rem) are
    // wider than a 390px phone, so a `right`/`left` drawer at md or lg bled
    // past the screen edge on mobile (content clipped, no backdrop strip).
    // `max-w`/`max-h` keep the slide-in transition intact (translate-*-full
    // is relative to the element's own, now-clamped, size) while leaving a
    // strip of backdrop (`--size-wk-drawer-inset`) so the overlay still reads as a sheet.
    $sizeClass .= $isHorizontal
        // `dvh`/`dvw`, not `vh`/`vw`. `vh` is defined against the large viewport — toolbars
        // retracted — which is the whole reason `dvh` exists. Clamping to `100vh - 3rem`
        // reserved the inset against a height the user cannot see while Safari's toolbars are
        // shown, and the toolbar delta on iOS is larger than 48px: for a top or bottom
        // drawer the promised backdrop strip was not merely thinner, it was negative, and
        // the panel's non-scrolling edge (a top drawer's footer, a bottom drawer's header
        // and close button) ended up outside the visible viewport where it cannot be
        // reached — the body scrolls internally, but those are `shrink-0` siblings.
        //
        // The same repo already states this rule twice and follows it, in app-shell and
        // sticky-panel. No browser test can catch it: headless Playwright has no dynamic
        // browser chrome, so `100vh === 100dvh` in every run of the mobile sweep.
        ? ' max-w-[calc(100dvw-var(--size-wk-drawer-inset))]'
        : ' max-h-[calc(100dvh-var(--size-wk-drawer-inset))]';

    // `fullBelow` lifts that clamp below its breakpoint. The shipped stylesheet carries the rule
    // (`wk-drawer-panel-full-below-*`), since the panel's geometry there is unlayered and outranks
    // any utility a build adds. Written out per breakpoint, as the stylesheet names them.
    $sizeClass .= match ($fullBelow) {
        'sm' => ' wk-drawer-panel-full-below-sm',
        'md' => ' wk-drawer-panel-full-below-md',
        'lg' => ' wk-drawer-panel-full-below-lg',
        'xl' => ' wk-drawer-panel-full-below-xl',
        '2xl' => ' wk-drawer-panel-full-below-2xl',
        default => '',
    };

    // Slide transition classes — direction depends on position. A translation is physical, so an
    // edge that follows the direction of the page slides from the other side on a page read from the right.
    // The transition puts them on the panel by name while it runs, so its attributes write them
    // through CompactClasses, as a class attribute is written: with compact classes on, they come
    // from the same stylesheet as the panel's own classes, in Tailwind's order.
    $enterStart = match ($position) {
        'left' => '-translate-x-full',
        'right' => 'translate-x-full',
        'start' => '-translate-x-full rtl:translate-x-full',
        'end' => 'translate-x-full rtl:-translate-x-full',
        'top' => '-translate-y-full',
        'bottom' => 'translate-y-full',
        default => 'translate-x-full',
    };
    $enterEnd = match ($position) {
        'left', 'right', 'start', 'end' => 'translate-x-0',
        'top', 'bottom' => 'translate-y-0',
        default => 'translate-x-0',
    };

    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);

    // The drawer is teleported, so nothing of it shows where it is written. Its root generates no
    // box, which a flex or grid container would otherwise count as an empty item with a gap of
    // its own beside it.
    $attributes = $attributes->class(\Pushery\WireKit\Support\CompactClasses::list(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['contents'])));
    // A lazy drawer holds the teleport of its panel in a template of its own among the children of
    // its root, which the browser keeps out of the page until the factory builds it as the panel
    // first opens (utils/lazy-panel.js, show() in utils/overlay.js). The wrapper is an echo, since a
    // conditional around a tag's two ends would leave Livewire's markers inside the template.
    $lazy = BooleanProp::from($lazy, BooleanProp::from(config('wirekit.components.drawer.lazy', false)), 'drawer', 'lazy');
    $lazyPanelOpen = $lazy ? new \Illuminate\Support\HtmlString('<template data-wk-lazy-panel>') : '';
    $lazyPanelClose = $lazy ? new \Illuminate\Support\HtmlString('</template>') : '';
@endphp

{{-- Drawer component — slides in from the edge of the screen.

     ESC handling: the JS component uses `focus-trap` with `escapeDeactivates`,
     which listens on the document once the trap is active. The trap is armed
     after the panel has settled, so a window-level ESC listener covers the time
     before that: it catches the event regardless of focus location and closes
     through `dismissByReader('escape')` (which closes, deactivates the focus trap
     and announces `wirekit:drawer-dismissed`). It is guarded against re-entry, so the extra
     call is safe when focus-trap catches the key too, and the announcement is
     made once. Both leave alone an Escape that an element inside the panel
     already handled, such as a menu or a list that closed on it, and so does
     the listener of a drawer another overlay covers. Only registered when the
     drawer is dismissible — non-dismissible drawers must never close on ESC. --}}
<div
    @if($lazy) data-wk-lazy-panel-host @endif
    x-data="wirekitDrawer({ name: {{ \Pushery\WireKit\Support\AlpinePayload::string($name) }}, dismissible: {{ $dismissible ? 'true' : 'false' }}, lockScroll: {{ $lockScroll ? 'true' : 'false' }}, discardQuestion: {{ $discardQuestionText !== null ? \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\SlotContent::textOf($discardQuestionText)) : 'null' }} })"
    @if($dismissible) x-on:keydown.escape.window="onWindowEscape($event)" @endif
    {{ $attributes }}
>
    {{-- Drawer overlay and panel — teleported to the overlay root --}}
    {{ $lazyPanelOpen }}<template x-teleport="#wk-overlay-root">
        <div x-show="isOpen" x-cloak>
            {{-- Backdrop.
                 Leave transition intentionally omitted: pest-plugin-browser's
                 `assertDontSee()` is synchronous (no auto-wait), and any fade-out
                 (even 150ms) races against the assertion. Instant close is also
                 better here on its own merits: a dialog that lingers on the way out
                 delays the thing the reader asked for, and the close is not the
                 moment to be decorative. --}}
            <div
                x-show="isOpen"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                class="{{ $backdropClasses }}"
                @if($dismissible) x-on:click="handleBackdropClick()" @endif
                aria-hidden="true"
            ></div>

            {{-- Drawer panel — leave transition intentionally omitted
                 for the same reason as the backdrop above. --}}
            <div
                x-ref="panel"
                x-show="isOpen"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="{{ \Pushery\WireKit\Support\CompactClasses::map($enterStart) }}"
                x-transition:enter-end="{{ \Pushery\WireKit\Support\CompactClasses::map($enterEnd) }}"
                @if($dialogId !== null) id="{{ $dialogId }}" @endif
                role="dialog"
                {{-- Dynamic aria-modal so a stacked drawer-over-modal (or
                     nested drawer) pair only marks the topmost as modal. --}}
                :aria-modal="isTopmost ? 'true' : 'false'"
                aria-modal="true"
                @if($callerLabelledBy !== null)
                    aria-labelledby="{{ $callerLabelledBy }}"
                @elseif($label || $callerLabel)
                    aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) ?: $callerLabel }}"
                @else
                    aria-labelledby="{{ $titleId }}"
                @endif
                @if($dialogDescribedBy !== '') aria-describedby="{{ $dialogDescribedBy }}" @endif
                {{ $dialogAriaAttributes }}
                class="{{ $panelClasses }} {{ $positionClasses }} {{ $sizeClass }}"
                {{-- A click in the panel is not stopped. The backdrop is a sibling of the panel,
                     not an ancestor, so the click cannot close the drawer, and it has to reach
                     the document: a listener the page delegates there hears it there, and so
                     does the `click.outside` of a menu inside the panel. --}}
                wire:ignore.self
                {{-- The theme marker for the panel itself, the surface that paints the drawer's
                     background. A theme reaching only the body inside it dresses a layer the panel
                     already covers. --}}
                data-wk-drawer-panel
                data-wk-title-id="{{ $titleId }}"
            >
                {{ $slot }}
            </div>
        </div>
    </template>{{ $lazyPanelClose }}

    {{-- The dialog the question about discarded changes is asked in, when the drawer asks one. --}}
    @wirekitLast($discardQuestionText !== null)
        @include('wirekit::components.partials.discard-question', ['question' => $discardQuestionText, 'lockScroll' => $lockScroll, 'scope' => $scope])
    @endwirekitLast
</div>
