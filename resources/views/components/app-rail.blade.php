{{-- optimistic-ui: n/a — client-only
     Its state is whether the rail shows its labels. That is not a value a server owns,
     so there is nothing to anticipate and nothing to roll back. --}}
@props([
    // How an item names itself.
    //   tooltip — icon only; the label is the link's accessible name and appears on
    //             hover/focus in a tooltip. The narrowest form, and the default.
    //   below   — a caption under the icon. Wider, and it removes the hover
    //             dependency, which matters on touch where hover does not exist.
    //   inline  — the label beside the icon, in a wide rail. This is the shape a
    //             single-column application wants when the rail is the navigation.
    'labels' => 'tooltip',
    // Adds a toggle that widens the rail to `inline` labels and back, persisting the
    // choice. Orthogonal to `labels`: the toggle switches between the width `labels`
    // selects and the expanded width, so `labels="below"` plus `expandable` gives
    // captions that become full labels.
    'expandable' => false,
    // Initial state on a first visit, before storage answers. Left unset, the cookie
    // driver below is allowed to answer it instead — which is the whole point of that
    // driver, so an explicit value here wins and turns the seeding off.
    'expanded' => null,
    // The state on a first visit, before the store has anything to say. It is the third case
    // the persistence has always been missing: an explicit `expanded` wins and turns the seeding
    // off, a stored value decides when there is one, and with neither the component fell back to
    // a hard `false`. An application whose rail should start open and follow the reader
    // afterwards could not say so — the nearest thing was rebuilding the kit's own cookie read
    // in a layout, superglobal fallback and all.
    //
    // Both drivers answer this the same way, which is the half that makes it one idea rather
    // than two. The cookie driver seeds the first render from here; the local driver renders
    // from here and then hands this same value to the store read as its fallback, so an empty
    // localStorage keeps it instead of collapsing to `false`.
    //
    // Default `false`.
    'defaultExpanded' => null,
    // Storage key. Null keeps the choice for the session only.
    'persist' => null,
    // Where the choice is remembered: 'local' (default) or 'cookie'.
    //
    // No server can read localStorage, so a rail that remembers being expanded would render
    // collapsed and widen itself after the first paint, moving the content column.
    // A small nonced script after the column closes that gap: it reads the stored flag
    // while the parser is still working and swaps the width class before anything is painted.
    // The script carries `WireKit::cspNonce()`, the same answer `fonts.blade.php` gives for
    // its inline <style>, so a strict `script-src 'self'` policy with a nonce runs it. Where a
    // policy refuses it anyway, the column falls back to exactly the behavior described above.
    //
    // A cookie is the only store Blade and Alpine both read, so this driver mirrors the
    // flag there and the first render is already right. Opt-in on purpose: writing a cookie
    // where a developer asked for localStorage is a behavior change, and a cookie is
    // something an application has to be able to account for.
    'persistDriver' => 'local',
    // The surface. Each tone re-points the `--color-wk-rail-*` roles in
    // dist/wirekit.css; every class below reads only those, so a tone is a change of
    // variables rather than a parallel set of utilities. Override the roles in your
    // own CSS to reskin one tone, or the `:root` defaults to reskin them all.
    'tone' => 'default',
    // Shape. `flush` is the edge-to-edge chrome column with a single inline-end
    // edge. `panel` is the floating rounded strip that sits on the page with a gap
    // around it — the shape that pairs with the app-shell's own `panel` prop.
    // (The component tag is deliberately not written here. Blade is a text preprocessor
    // and does not know it is inside a PHP comment: an `x-wirekit::` tag in one gets
    // compiled, and the compiled component construct lands in the middle of this array.
    // The failure reads "unexpected token" at a line that has nothing to do with it.)
    'variant' => 'flush',
    // How the current module is marked. `pill` fills the item's own box. `edge` draws
    // a bar on the inline-end edge of the rail, pointing at the column it selects —
    // which reads better when the rail is very narrow and a filled box would dominate.
    'indicator' => 'pill',
    // Accessible name for the navigation landmark. A console shell has two <nav>
    // landmarks side by side, and a screen-reader user moving between landmarks
    // cannot tell them apart unless each says what it is. Passing aria-label or
    // aria-labelledby directly wins over this default and suppresses it, so the
    // element never carries two conflicting names.
    'label' => __('wirekit::Modules'),
    // Keep the current entry with the address in a rail Livewire keeps across `wire:navigate`
    // visits with `@persist`, which it does not render again: after each visit the entry whose
    // link matches the page takes the current state and `aria-current`, in the browser
    // (`x-wk-current`, utils/current.js). `app-rail.item` reads it from here.
    'trackCurrent' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('app-rail', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `expandable="false"` would otherwise turn the toggle on. Normalize against each
    // prop's own default so a cast never engages a mode that was meant off.
    $expandable = BooleanProp::from($expandable, false, 'app-rail', 'expandable');
    // An expandable rail's foot holds rows of its own beside the toggle where a footer is given.
    $footHoldsRows = $expandable && \Pushery\WireKit\Support\SlotContent::given($footer ?? null);
    $trackCurrent = BooleanProp::from($trackCurrent, false, 'app-rail', 'trackCurrent');
    $persistDriver = WireKit::validateProp('app-rail', 'persistDriver', $persistDriver, ['local', 'cookie']);

    // Whether the caller set `expanded`, taken before anything below answers it. The factory and
    // the seed script both need it: an explicit value wins over the store, and reading the
    // store anyway would open or close a pinned rail a frame after the server render.
    $expandedPinned = $expanded !== null;

    // The server half of the cookie driver. Which store is asked, and in what order, is
    // `PersistedCookie`'s to say: the sidebar reads the same kind of flag, and one read keeps
    // the two agreeing. Under a long-lived server the rail would otherwise render collapsed
    // and widen a frame later, which is why the order matters at all.
    if ($expanded === null && $persistDriver === 'cookie' && $persist !== null) {
        $expanded = \Pushery\WireKit\Support\PersistedCookie::flag($persist);
    }

    // The seeding above only fires when the store has something. Where it does not, this is the
    // answer — and it is the prop's whole reason: `false` was not a decision, it was the absence
    // of one.
    $defaultExpanded = BooleanProp::from($defaultExpanded, false, 'app-rail', 'defaultExpanded');
    $expanded = BooleanProp::from($expanded, $defaultExpanded, 'app-rail', 'expanded');

    // What the first paint shows, and every part of it follows from this one value: the width,
    // `data-expanded`, the labeling mode and the names. At or above the shell's breakpoint the
    // factory opens a rail that can expand exactly when this says so, so the markup and the
    // running component agree from the first frame. Below it the rail stands in a closed drawer,
    // where the first paint is not seen. A part that waited for Alpine would paint a rail
    // remembered open at its open width with its contents laid out narrow.
    $presentsExpanded = $expandable && $expanded;

    $labels = WireKit::validateProp('app-rail', 'labels', $labels, ['tooltip', 'below', 'inline']);
    $tone = WireKit::validateProp('app-rail', 'tone', $tone, ['default', 'muted', 'inverse', 'accent']);
    $variant = WireKit::validateProp('app-rail', 'variant', $variant, ['flush', 'panel']);
    $indicator = WireKit::validateProp('app-rail', 'indicator', $indicator, ['pill', 'edge']);

    // The resting width, one per labeling mode. Set on the nav itself rather than on
    // the shell's column: the column is `w-auto`, so this measurement is the single
    // place a rail width is decided and the column follows it — including while the
    // expand transition is mid-flight.
    //
    // The width is the token and nothing else, including beside an inset content panel. Its
    // horizontal rules have to reach the panel instead of stopping short of the seam, but a
    // column widened by the shell's gap would put every glyph in the stack off the column's
    // own center. So the rules overflow the column, and the column keeps the one width every
    // other rail has. See dist/wirekit.css.
    $restingWidth = match ($labels) {
        // `--size-wk-rail-labeled` without its literal: the fallback said 4.75rem against a
        // declared 5.5rem, so the labeled rail would have come out three quarters of a rem
        // narrow. `--wk-rail-gutter` keeps its fallback — that one is component-local and 0px
        // is the deliberate "not set" value, which is a different kind of fallback entirely.
        'below' => 'w-[calc(var(--size-wk-rail-labeled)_+_var(--wk-rail-gutter,0px))]',
        'inline' => 'w-[calc(var(--size-wk-rail-expanded,15rem)_+_var(--wk-rail-gutter,0px))]',
        default => 'w-[calc(var(--size-wk-rail,3.25rem)_+_var(--wk-rail-gutter,0px))]',
    };

    // The expanded width, as one string, so the `:class` below and the static branch cannot
    // drift apart — they did once, and the winner was Tailwind's emission order.
    $expandedWidth = 'w-[calc(var(--size-wk-rail-expanded,15rem)_+_var(--wk-rail-gutter,0px))]';

    $navLabelAttrs = ($attributes->has('aria-label') || $attributes->has('aria-labelledby'))
        ? []
        : ['aria-label' => $label !== null ? \Pushery\WireKit\Support\SlotContent::textOf($label) : null];

    // `h-full` is not cosmetic. The inline-end edge is drawn on this element, so a nav
    // sized to its content ends the separator wherever the last module happens to
    // fall — the sidebar learned this in the browser, where 200px of line in a 340px
    // column read as a rendering fault rather than as a short list.
    $surface = $variant === 'panel'
        ? [
            'rounded-[var(--radius-wk-shell-panel)]',
            'border-[length:var(--border-wk-width)]',
            'border-[var(--color-wk-rail-border)]',
            // The gap that makes it float. A calc height rather than `h-full`, so the panel
            // keeps the same gap top and bottom instead of running off the shell.
            //
            // The utility is deliberately not quoted in this sentence. Tailwind scans this
            // file as text and does not know it is inside a comment, so a bracketed token
            // written in prose is compiled into a real rule — which then shows up as a
            // compiled selector no source emits, i.e. as drift caused by the note
            // explaining the code. The drift suite's own docblock records this happening
            // once already.
            'm-[var(--space-wk-sm,0.5rem)]',
            'h-[calc(100%-2*var(--space-wk-sm,0.5rem))]',
        ]
        : [
            'border-e-[length:var(--border-wk-width)]',
            'border-[var(--color-wk-rail-border)]',
            'h-full',
        ];

    $classes = WireKit::resolveClasses('app-rail', 'base', implode(' ', [
        'wk-rail',
        // Publishes what this column pads its children by, so the concentric-radius rule and
        // a bleeding chrome band can both read it instead of hardcoding the token.
        '[--wk-nav-pad:var(--padding-wk-y-sm)]',
        'flex shrink-0 flex-col',
        'bg-[var(--color-wk-rail-bg)]',
        'text-[color:var(--color-wk-rail-text)]',
        'font-[family-name:var(--font-wk-sans)]',
        ...$surface,
    ]), $scope);

    // The expand toggle. Resolvable rather than a local, for the reason the sidebar's
    // own toggle records: as a local it could not be themed, moved or replaced, and
    // the only way to restyle the one chrome control in the component was a selector
    // against the vendor's child order.
    $toggleClasses = WireKit::resolveClasses('app-rail', 'toggle', implode(' ', [
        'inline-flex shrink-0 items-center justify-center',
        'h-[var(--size-wk-sm,2rem)] w-[var(--size-wk-sm,2rem)]',
        'rounded-[var(--radius-wk-md)]',
        'text-[color:var(--color-wk-rail-muted)]',
        'hover:bg-[var(--color-wk-rail-hover-bg)]',
        // The foreground on the fill, not the one on the column. On a tone whose hover
        // inverts, these are different colors, and reading the column's would paint the
        // glyph in the same color as the surface behind it.
        'hover:text-[color:var(--color-wk-rail-hover-fg)]',
        'focus-visible:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-rail-ring)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
        'cursor-pointer',
    ]), $scope);
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes, holdsParts: true);
@endphp

<nav
    data-wk-rail
    @if($trackCurrent) x-wk-current @endif
    {{-- The state the rail paints in, present before Alpine runs and equal to what the binding
         below sets on arrival: an open rail is an `inline` rail with its names, and a closed one
         rests in its own mode, with names in the modes that show them. The binding then owns
         the attributes, and on an expandable rail the words wait for the column to stop moving
         after every toggle. --}}
    data-labels="{{ $presentsExpanded ? 'inline' : $labels }}"
    @if($presentsExpanded) data-expanded @endif
    @if($presentsExpanded || $labels !== 'tooltip') data-wk-names @endif
    data-variant="{{ $variant }}"
    data-indicator="{{ $indicator }}"
    @if($tone !== 'default') data-wk-tone="{{ $tone }}" @endif
    {{-- Every rail runs the component, expandable or not, because one of its widths is decided
         in the page for all of them. Below the shell's breakpoint a rail that has a drawer to
         itself shows its names there, and only the page knows what else went into the drawer.
         An expandable rail adds the toggle, the stored preference and the announcements; a rail
         that cannot expand gets none of those and otherwise rests exactly where `labels` puts it.

         The state lives in resources/js/components/app-rail.js. It cannot live in
         an inline object literal here: Alpine's CSP build cannot declare methods
         that way, so under a strict policy the toggle would render and do nothing.
         `persist` and the driver go through AlpinePayload, which writes a plain
         JavaScript literal (Js::from would write JSON.parse(…), and JSON is a global
         the CSP evaluator cannot resolve); the booleans are written as `true` and
         `false` directly. --}}
    x-data="wirekitAppRail({ expandable: {{ $expandable ? 'true' : 'false' }}, persistDriver: {{ \Pushery\WireKit\Support\AlpinePayload::string($persistDriver) }}, expanded: {{ $expanded ? 'true' : 'false' }}, pinned: {{ $expandedPinned ? 'true' : 'false' }}, persist: {{ $persist === null ? 'null' : \Pushery\WireKit\Support\AlpinePayload::from($persist) }} })"
    :data-expanded="expanded ? '' : null"
    {{-- One attribute drives every per-mode style below, and that is deliberate.
         Items react through `group-data-[labels=…]/wk-rail:` variants; if the live
         expanded state were a second attribute those variants also had to answer
         to, an expanded `labels="below"` rail would carry two utilities of equal
         specificity for the same property — flex-direction, label visibility, main-
         axis alignment — and the winner would be decided by Tailwind's emission
         order rather than by state. Rewriting the mode instead means the expanded
         rail simply is an inline-label rail, and there is nothing to arbitrate.
         The static attribute below stays for the paint before Alpine initializes. --}}
    :data-wk-ready="ready ? '' : null"
    {{-- Two markers, because the mode and the words need two different moments.

         `data-labels` rewrites the mode AT once, and it has to: it also decides where an
         item's icon sits. Held back to the end of the transition, the icon would stay
         centered while the column grew and then snap to the start edge, a worse artifact
         than the one this is meant to remove.

         `data-wk-names` is the words alone, and those wait. Put into the layout at the
         width the animation happens to be passing through, a name wraps there and unwraps
         as the column catches up. Two concerns, two markers — the sidebar already splits
         them the same way, and this file did not. --}}
    :data-labels="expanded ? 'inline' : {{ \Pushery\WireKit\Support\AlpinePayload::string($labels) }}"
    {{-- Present whenever names belong in the layout: always in a mode that shows them,
         and in `tooltip` only once the column has finished widening. The mode above flips
         at once; this waits. --}}
    :data-wk-names="(wide || {{ \Pushery\WireKit\Support\AlpinePayload::string($labels) }} !== 'tooltip') ? '' : null"
    {{-- Only where there is something to swap. An `inline` rail rests at the expanded width
         already, and an object naming one class twice keeps only its last entry, which removed
         the width the moment the rail presented expanded. --}}
    @if($restingWidth !== $expandedWidth)
        {{-- Object syntax, not a ternary. A ternary hands Alpine one class to add, and Alpine
             only ever removes what it added itself — so the static initial width emitted below
             survived every toggle, leaving two width utilities on the element and a rail that
             never actually changed size. The object form names both classes, so the one whose
             condition is false is removed regardless of who put it there. Alpine removes a class
             by its name, so both carry the names the static width is written with
             (Support\CompactClasses). --}}
        :class="{ [{{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\CompactClasses::map($expandedWidth)) }}]: expanded, [{{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\CompactClasses::map($restingWidth)) }}]: ! expanded }"
    @endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [
        $classes,
        'group/wk-rail',
        // The width belongs to the static branch only. With `expandable` the same
        // property is driven by the `:class` above, and emitting BOTH widths would leave two
        // utilities of equal specificity on one element — the winner decided by Tailwind's
        // emission order rather than by state, which is the exact failure sidebar.item
        // documents for its active foreground.
        // …but withholding the width from an expandable rail ENTIRELY makes the column flicker
        // into place on load. Until Alpine boots,
        // `:class` has not run, so the element carries no width at all: it lays out at content
        // width and then snaps to its real one. Emitting the width of the INITIAL state fixes
        // the first paint without reintroducing the conflict above — Alpine's `:class` swaps
        // the two, so exactly one width utility is ever in the list. The state is known here:
        // it is the same `$expanded` the Alpine component is seeded with a few lines up.
        //
        // ONE array key, deliberately. Written as two entries — a resting one for the static
        // branch and an initial one for the expandable branch — the keys COLLIDE whenever both
        // resolve to the same class string, and the later entry silently wins. That is not
        // hypothetical: it stripped the width off every non-expandable rail, because the second
        // entry re-keyed the resting width to `$expandable`, which is false there.
        //
        // A persisted rail can still move once, and that is not fixable from the server: the
        // stored choice lives in the browser of the reader and only Alpine can read it.
        ($presentsExpanded ? $expandedWidth : $restingWidth) => true,
        // Gated on `data-wk-ready`, which Alpine sets one frame after init. Ungated, a cold
        // load animates the ARRIVAL of the stylesheet rather than any state change: the column
        // lays out unstyled, the CSS lands, and the browser tweens between the two.
        // One class per entry: the drift inventory reads this form and reported the combined
        // one as untraceable, which would have meant allowlisting two classes that are right
        // here in the source.
        'data-[wk-ready]:transition-[width]' => $expandable,
        'data-[wk-ready]:duration-[var(--transition-wk-duration)]' => $expandable,
    ]))->merge($navLabelAttrs) }}
>
    @if(\Pushery\WireKit\Support\SlotContent::given($brand ?? null))
        {{-- The rail's segment of the shell's top rule. `shrink-0` so a long module
             list can never steal height from it. `data-wk-rail-brand` lets a shell's drawer
             stand it beside its close button rather than below it. --}}
        <div class="shrink-0" data-wk-rail-brand {{ \Pushery\WireKit\Support\ZoneBand::attributes($brand ?? null) }}>
            {{ $brand }}
        </div>
    @endif

    {{-- The module list. `min-h-0` is the whole trick and leaving it out is the
         mistake this zone exists to prevent: a flex item's automatic minimum size is
         its content, so without it the middle refuses to shrink, the column grows past
         the rail, and the brand and footer scroll away with the list. The symptom
         reads as "the scroll region is missing" when in fact everything scrolled.

         No tabindex/role/label of its own: it is a direct child of the <nav> landmark,
         which carries its own accessible name, and every module inside it is a
         focusable <a>. Landmark navigation reaches the region and Tab reaches its
         contents, so an extra stop would announce nothing new — the same shape the
         sidebar's own scroller is exempt under. --}}
    <div
        data-wk-rail-scroller
        class="wk-scrollbar relative flex min-h-0 flex-1 flex-col gap-[var(--space-wk-nav-gap)] overflow-y-auto py-[var(--padding-wk-y-sm)] ps-[var(--wk-rail-inset-start,var(--padding-wk-y-sm))] pe-[var(--wk-rail-inset-end,var(--padding-wk-y-sm))]"
    >
        {{ $slot }}
    </div>

    @if(\Pushery\WireKit\Support\SlotContent::given($footer ?? null) || $expandable)
        {{-- The bottom block: account, help, search — the cluster every one of these rails
             puts there — and, last of all, the expand toggle.

             The toggle is at the bottom. Directly under the brand mark it would take the most
             valuable row in the whole column, where the eye lands first, and expanded it would
             take the row where the workspace name belongs. A control that changes the column's
             width is chrome, and chrome goes where chrome goes.

             It shares this block with the footer rather than getting its own, so the rail
             keeps one separator line at the bottom instead of two. The block is emitted when
             either exists, so an expandable rail with no footer still has somewhere to put
             it, and a rail with neither has no empty band. --}}
        {{-- The foot says on itself that it holds the toggle and rows of its own, so the stylesheet
             reads the foot rather than looking inside it. --}}
        <div class="wk-shell-foot shrink-0 relative border-t-[length:var(--border-wk-width)] border-[var(--color-wk-rail-border)] py-[var(--padding-wk-y-sm)] ps-[var(--wk-rail-inset-start,var(--padding-wk-y-sm))] pe-[var(--wk-rail-inset-end,var(--padding-wk-y-sm))] flex flex-col gap-[var(--space-wk-nav-gap)]" @if($expandable) data-wk-shell-foot-collapse @endif @if($footHoldsRows) data-wk-shell-foot-with-rows @endif>
            @if(\Pushery\WireKit\Support\SlotContent::given($footer ?? null))
                {{-- The room for the toggle only exists while the rail is wide and the toggle
                     has moved onto this row, so the two belong to the same condition.

                     On the last row only. On the whole column every footer row would
                     shrink to make space for a control that stands beside one of them,
                     which reads as a second, narrower list rather than as the same list
                     with a button at the end.

                     The row ends before the toggle rather than running under it. The
                     stylesheet reads the rail's state and caps the last row at the width the
                     toggle leaves (`[data-wk-rail-foot-rows]` in dist/wirekit.css), so no
                     rail writes a class for a state it may never take. --}}
                <div @if($expandable) data-wk-rail-foot-rows @endif class="flex flex-col gap-[var(--space-wk-nav-gap)]">
                    {{ $footer }}
                </div>
            @endif

            @if($expandable)
                <div @class([
                    'flex',
                    // Not below `lg`. There the rail is the left strip of an off-canvas
                    // drawer, and expanding it would widen that drawer past the device, with
                    // part of the module column out of reach and nothing to scroll to.
                    // The factory refuses the state at this width regardless, so leaving the
                    // control here would present a button that does nothing.
                    'max-lg:hidden',
                    // Centered while the rail is narrow, pushed to the trailing edge once it
                    // is wide — where a collapse control is expected, and clear of the names.
                    'justify-center group-data-[expanded]/wk-rail:justify-end',
                    // Expanded, it stops being a ROW of its own and sits at the end of the
                    // last footer row instead. A control that changes the width of the column was
                    // spending a full navigation row on itself — the most expensive way to
                    // present the least important thing in the column.
                    //
                    // Only when a footer exists: with nothing else in this block, taking the
                    // toggle out of flow leaves the block with no content to give it height,
                    // and the button hangs outside a collapsed band.
                    //
                    // Its end is the inset of the footer, the edge the rows end at, so the room
                    // the last row leaves is the size of the toggle and the gap of the list in
                    // every shell, also where a panel sets that inset to another width.
                    'group-data-[expanded]/wk-rail:absolute group-data-[expanded]/wk-rail:bottom-[var(--padding-wk-y-sm)] group-data-[expanded]/wk-rail:end-[var(--wk-rail-inset-end,var(--padding-wk-y-sm))]' => \Pushery\WireKit\Support\SlotContent::given($footer ?? null),
                ])>
                    {{-- Same reason as the sidebar's control: the chevron alone is a guess
                         until you click it, and the name that answers it was reachable only
                         by assistive technology. Bound rather than passed, because it
                         changes with the state; the binding resolves against the rail's own
                         Alpine scope, which this markup already reads for `:aria-expanded`. --}}
                    <x-wirekit::tooltip placement="end" :focusable-trigger="false" data-wk-sidebar-collapse-host>
                        <x-slot:content>
                            <span x-text="expanded
                                ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Collapse rail')) }}
                                : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Expand rail')) }}">{{ $expanded ? __('wirekit::Collapse rail') : __('wirekit::Expand rail') }}</span>
                        </x-slot:content>
                    <button
                        type="button"
                        x-on:click="toggle()"
                        {{-- Static as well as bound: before Alpine runs, this button holds
                             nothing but a decorative <svg>, so a screen reader — and any
                             server-side accessibility check, permanently — meets a nameless
                             control. `$expanded` is the same normalized value the factory is
                             seeded with a few lines up, so the two states agree, and Alpine
                             owns both attributes from init onward. --}}
                        {{-- Same stable hook as the sidebar's collapse control, and the same
                             reason: `aria-label` is translated and `aria-expanded` is shared with
                             every disclosure on the page, so nothing here named this button. --}}
                        data-wk-sidebar-collapse
                        aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                        aria-label="{{ $expanded ? __('wirekit::Collapse rail') : __('wirekit::Expand rail') }}"
                        :aria-expanded="expanded ? 'true' : 'false'"
                        :aria-label="expanded ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Collapse rail')) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Expand rail')) }}"
                        class="wk-touch-target {{ $toggleClasses }}"
                    >
                        {{-- The sidebar's glyph, so the controls that fold the two columns of a
                             shell read as one button. The rail stands at the start of the line. --}}
                        @include('wirekit::components.partials.sidebar-collapse-glyph', [
                            'side' => 'start',
                            'glyphCollapsedExpr' => '! expanded',
                            'glyphCollapsedNow' => ! $presentsExpanded,
                        ])
                    </button>
                    </x-wirekit::tooltip>
                </div>
            @endif
        </div>
    @endif
</nav>

{{-- Immediately after the column, so `document.currentScript.previousElementSibling` is this
     rail and nothing else. Only for the `local` driver: the cookie driver has already been
     answered by the server above, and re-answering it here would be a second source for one
     value. Only when the state was not pinned by the caller either — an explicit `expanded`
     turns the seeding off by design, and storage must not override it. --}}
@if($persist !== null && $persistDriver === 'local' && $expandable && ! $expandedPinned)
    @include('wirekit::components.partials.nav-persist-seed', [
        'seedKey' => $persist,
        'seedOn' => $expanded,
        'seedClassOn' => $expandedWidth,
        'seedClassOff' => $restingWidth,
        // The rail only expands above the shell's own breakpoint, and the factory gates on
        // exactly this. Ungated, a phone would widen for one frame and narrow again.
        'seedMinWidth' => '64rem',
        // The markers of each state, as the column above writes them for the server's answer.
        'seedAttrsOn' => ['data-expanded' => '', 'data-labels' => 'inline', 'data-wk-names' => ''],
        'seedAttrsOff' => ['data-expanded' => null, 'data-labels' => $labels, 'data-wk-names' => $labels !== 'tooltip' ? '' : null],
    ])
@endif
