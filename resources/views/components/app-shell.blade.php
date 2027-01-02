{{-- optimistic-ui: n/a — client-only
     Layout state — which panes are open at this viewport. --}}
@props([
    'scope' => null,
    // Viewport-fixer mode. Default (false) keeps a minimum of the viewport height,
    // less any strip above the page — the shell grows with its content and the page
    // scrolls as a document. When true, the root is
    // pinned to the viewport height (100dvh, less any strip above the page) so the inner sidebar + main
    // regions scroll internally (brand pinned top, account menu pinned bottom) — the
    // classic fixed-height admin-shell case. `dvh` (not `vh`) so the mobile browser
    // toolbar collapse is handled.
    'viewport' => false,
    // Whether the in-flow sidebar column keeps its top and inline-start inset.
    // True (default) is the card layout: the sidebar sits as a panel inside a
    // padded column. False is the full-bleed navigation column — the sidebar meets
    // the top and the inline-start edge of the shell with nothing between.
    //
    // A prop because the two utilities that produce the inset sit on the <aside>, and
    // the attribute bag lands on the root element — so as literals they would be
    // unreachable from a call site by any means except a CSS rule targeting the
    // vendor's own marker class and out-specifying Tailwind by emission order.
    // Pair it with the sidebar's own `variant="flush"`: this removes the gap around
    // the column, that removes the card inside it. (Named without its tag on
    // purpose — a component tag written inside this comment block is compiled by
    // Blade, not ignored, and takes the whole component down with a 500.)
    'sidebarInset' => true,
    // Where the header slot renders. `shell` (default) spans the full width above
    // the sidebar row. `content` puts it inside the content column, so the sidebar
    // runs the full height and the topbar begins beside it — the other common admin
    // layout, without hiding the header slot at lg and hand-placing a topbar in the
    // default slot.
    //
    // A `sticky` header sticks to the nearest scroll container around it. In `content` mode
    // that is the content column, which hides its overflow; while the shell flows with the
    // page, the stylesheet clips it with `overflow: clip`, which makes no scroll container, so
    // the header sticks to the page as it does in `shell` mode (`shellFlows()` in the shell's
    // script). In a shell the page gives a height of its own the main region scrolls inside the
    // column, and the header stands above it without moving.
    //
    // With `viewport` the main region is the scroller too, and the header sits above it without
    // moving at all, so it needs no sticky. Reaching for `sticky` there is harmless and does
    // nothing.
    //
    // (The component tag for that region is deliberately not written here. Blade is a text
    // preprocessor and does not know it is inside a PHP comment — an `x-wirekit::` tag in
    // one gets compiled, and the compiled component construct lands in the middle of this
    // array. The failure is "Undefined variable $component", which points at the render
    // rather than at the sentence that caused it.)
    'headerPlacement' => 'shell',
    // The content column as an inset rounded surface, floating on the shell's own
    // background rather than meeting it edge to edge. The shape three of the reference
    // consoles use: the chrome (rail, second column, top rule) is one surface and the
    // content sits on it like a sheet, its inline-start corners rounded.
    //
    // lg only, and that is not a shortcut. Below the breakpoint the navigation is an
    // off-canvas drawer and the content is the whole viewport — a rounded inset there
    // would spend horizontal room a phone does not have on a decoration nothing is
    // beside.
    'panel' => false,
    // The shell's own chrome surface. `default` leaves the shell on --color-wk-bg. The other
    // tones point the root at
    // the same `--color-wk-rail-*` roles the rail and a toned sidebar read, so a shell, its
    // rail and its second column become one continuous chrome surface with the content panel
    // sitting on top of it. A flush sidebar inside a toned shell follows automatically — it
    // paints nothing of its own, so the chrome is its surface, and its contents are remapped
    // with it.
    //
    // It is the same token set on purpose: three components that must agree about a
    // color should not each own a copy of it.
    'tone' => 'default',
    // The edge the navigation drawer slides in from below `lg`. `start` is the edge a line of
    // text begins at, so the drawer follows the page's direction; `end` is the opposite edge.
    // Above the breakpoint nothing changes: the column stands where the sidebar puts it.
    //
    // The toggle that opens the drawer belongs at the same edge of the header, so the panel
    // arrives where the reader's thumb already is, and the drawer's own close button sits on
    // the toggle's spot at that edge. There is no swipe to open it: the system's back gesture
    // already starts at the edge of a phone's screen.
    'mobileSide' => 'start',
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('app-shell', $attributes->getAttributes());

    // An unknown `headerPlacement` is reported (Support\StrictnessGate) and renders as `shell`; a
    // bound `null` or empty string is `shell` without a word.
    $headerPlacement = \Pushery\WireKit\WireKit::validateProp('app-shell', 'headerPlacement', \Pushery\WireKit\Support\NumericProp::text($headerPlacement ?: 'shell'), ['shell', 'content']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `viewport="false"` would otherwise flip the mode on. Normalize against the
    // prop's own default so a cast never engages a mode that was meant off.
    $viewport = BooleanProp::from($viewport, false, 'app-shell', 'viewport');
    $sidebarInset = BooleanProp::from($sidebarInset, true, 'app-shell', 'sidebarInset');
    $panel = BooleanProp::from($panel, false, 'app-shell', 'panel');

    // No `accent`, for the same reason the sidebar's scale stops there: a toned shell's
    // chrome shows through any flush navigation column standing on it, so that column's
    // ordinary contents follow the chrome's tokens — and the accent tone's hover and active
    // states invert, which a generic component cannot follow because it paints its foreground
    // and its hover surface from two tokens it cannot switch together.
    //
    // `accent` remains available on the rail, whose items switch both at once. That is also
    // how every reference console is built: the colored surface is the rail, and the chrome
    // around it is neutral or dark.
    $tone = WireKit::validateProp('app-shell', 'tone', $tone, ['default', 'muted', 'inverse']);

    // An unknown `mobileSide` is reported and renders as `start`; a bound `null` or empty string
    // is `start` without a word, as for `headerPlacement`.
    $mobileSide = WireKit::validateProp('app-shell', 'mobileSide', \Pushery\WireKit\Support\NumericProp::text($mobileSide ?: 'start'), ['start', 'end']);

    // Where the drawer stands below `lg`, as a logical edge: `start` is the right edge on a page
    // read from the right. Above the breakpoint the column is in the flow, and a zero offset on it
    // moves nothing.
    $drawerEdge = match ($mobileSide) {
        'end' => 'end-0',
        default => 'start-0',
    };

    // Where the closed drawer is parked: one width past its own edge. A logical edge alone is not
    // enough, because a translate is physical, so the direction flips under `rtl`. The flip only
    // applies below `lg`. Tailwind writes the `rtl` rules after the breakpoint's, so an unscoped
    // one would win over `lg:translate-x-0` and push the in-flow column off a wide screen on a
    // page read from the right.
    $drawerParked = match ($mobileSide) {
        'end' => 'translate-x-full max-lg:rtl:-translate-x-full',
        default => '-translate-x-full max-lg:rtl:translate-x-full',
    };

    // The ground of the drawer without a rail, and the colors of its close button, whole class
    // names so Tailwind reads them. A toned shell's drawer takes the chrome's ground, as the drawer
    // with a rail does; an untoned one keeps the elevated surface and the page's colors.
    $drawerSurface = $tone === 'default'
        ? 'max-lg:bg-[var(--color-wk-bg-elevated)]'
        : 'max-lg:bg-[var(--color-wk-rail-bg,var(--color-wk-bg-elevated))]';
    $drawerCloseColors = $tone === 'default'
        ? 'text-[color:var(--color-wk-text-muted)] hover:bg-[var(--color-wk-bg-hover)] hover:text-[color:var(--color-wk-text)] focus-visible:ring-[var(--color-wk-ring)]'
        : 'text-[color:var(--color-wk-rail-muted)] hover:bg-[var(--color-wk-rail-hover-bg)] hover:text-[color:var(--color-wk-rail-hover-fg)] focus-visible:ring-[var(--color-wk-rail-ring)]';

    // The inset, as two utilities behind a name. Only at lg+:
    // on mobile the sidebar is an off-canvas overlay anchored flush from the top, so
    // an inset there would leave a strip of backdrop above it.
    $asideInset = $sidebarInset
        ? 'lg:mt-[var(--space-wk-md,1rem)] lg:ms-[var(--padding-wk-x-lg)]'
        : '';

    // App Shell — orchestrates header + sidebar + main layout.
    // A flex column holding a flex row of sidebar and main content area.
    // Default to `w-full` so the shell fills its parent in any layout
    // wrapper (raw page, docs preview, sandbox iframe). Without it, a
    // bare block-level `display:flex` div collapses to its intrinsic
    // content width inside prose / preview ancestors — making the
    // header + main visually too narrow with a wide gutter on the right.
    // Height: the screen's height as a minimum (default, document-scroll) vs exactly the viewport's
    // (viewport-fixer). Only in the fixed-height mode does the inner
    // `flex flex-1 overflow-hidden` row get a bounded height to distribute, so the
    // sidebar/main internal scroll regions engage without a manual
    // `style="height: ..."` override.
    $classes = WireKit::resolveClasses('app-shell', 'base', implode(' ', [
        'flex flex-col w-full',
        // Both heights give back what a strip above the page takes (`--wk-strip-inset`, 0px
        // without one). In the viewport mode that is the difference between the account at the
        // foot of the sidebar and a foot one strip-height below the edge of the screen; in the
        // document mode it keeps a short page from scrolling by exactly the strip.
        //
        // `--wk-shell-height` comes first and is unset by default. It is the one name an
        // application sets to give the shell a different height in some context, a bounded
        // preview box or an embedded frame, instead of matching these utilities by their escaped
        // class names, which change whenever the expression does.
        $viewport
            ? 'h-[var(--wk-shell-height,calc(100dvh-var(--wk-strip-inset,0px)))] overflow-hidden'
            : 'min-h-[var(--wk-shell-height,calc(100vh-var(--wk-strip-inset,0px)))]',
        // An untoned shell keeps the plain literal rather than routing through the role
        // token with a fallback. The two resolve to the same color, and that is exactly
        // why: a shell nobody toned must not depend on a variable a developer might
        // repoint for their rail.
        $tone === 'default' ? 'bg-[var(--color-wk-bg)]' : 'bg-[var(--color-wk-rail-bg)]',
        $tone === 'default' ? 'text-[color:var(--color-wk-text)]' : 'text-[color:var(--color-wk-rail-text)]',
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    // The content column's surface when `panel` is set. It paints --color-wk-bg
    // explicitly rather than inheriting, because the whole point is that it differs
    // from the chrome behind it — on an untoned shell the two match and the radius
    // simply is not seen, which is the correct outcome for a shell that asked for a
    // panel it has no contrast for.
    //
    // `overflow-hidden` is what makes the radius actually clip its content. Overlays are
    // unaffected: dropdown, tooltip, modal and drawer all teleport to the overlay root,
    // so nothing that opens from the first row is cut off.
    $contentPanelClasses = $panel
        ? implode(' ', [
            // An even inset on all four sides, and rounded on all four corners.
            //
            // Rounding only the inline-start corners and sitting flush against the chrome
            // does not hold up: a curve needs something to curve away from. With the panel's
            // top and bottom edges flush to the shell, the two rounded corners would open a
            // wedge of chrome beside the rail's straight edge — read, correctly, as a gap
            // rather than as a sheet. Closing that gap and giving
            // the panel a margin of its own are the same requirement seen twice.
            //
            // An even inset answers both at once. The space stops being a wedge that appears
            // at two corners and becomes a deliberate margin that is the same on every side —
            // which is what makes the panel read as a sheet lying on the chrome, the shape all
            // three reference consoles use.
            //
            // The same token the rail's own panel variant insets by, so a floating rail and a
            // floating content panel sit on one grid rather than two.
            'lg:m-[var(--space-wk-sm,0.5rem)]',
            'lg:rounded-[var(--radius-wk-shell-panel)]',
            'lg:overflow-hidden',
            // No border. With a real gap around it the tone difference is the boundary, and a
            // border would be a third line in a place that already has one too many: the flush
            // rail's own edge would sit 1px away from this one, doubling it.
            'bg-[var(--color-wk-bg)]',
            'text-[color:var(--color-wk-text)]',
        ])
        : '';

    // Who owns the gap beside the content panel.
    //
    // A `panel` shell lifts its content column off the chrome with a real gap, and the column
    // next to it is a navigation column whose horizontal rules are the same line as the
    // panel's own: level with it, drawn by the same component, reading the same height token.
    // With the gap between them that one line would stop short at the seam.
    //
    // So the gap moves inside the navigation column: the column grows by it, insets its own
    // contents by the same amount, and the panel gives up its inline-start margin. Nothing
    // moves — the modules and the panel sit where they would sit with the gap between them —
    // and the rule reaches the panel because the column does. The column treats that gap as
    // its own trailing space in any case, which is why it carries no trailing inset.
    //
    // Narrow on purpose. A `variant="panel"` rail is a floating card whose gap is the point,
    // and a shell whose panel-adjacent column is the sidebar is a shape this library ships no
    // example of — neither takes the gutter, and for both the panel keeps its margin. The
    // rail's variant is read from the rendered slot because that is the only
    // thing a shell can see of what it was handed.
    $navTakesPanelGutter = $panel
        && \Pushery\WireKit\Support\SlotContent::given($rail ?? null)
        && ! \Pushery\WireKit\Support\SlotContent::given($sidebar ?? null)
        && ! str_contains((string) $rail, 'data-variant="panel"');

    // A drawer nobody can open.
    //
    // Below `lg` this shell moves its navigation off-canvas — a decision the shell makes, not
    // one the developer asked for — and the panel is then reachable only through `sidebarOpen`.
    // If nothing in the slots sets that, the phone gets a shell with no navigation at all: every
    // control of it behind a panel with no handle. Nothing renders wrong, no error appears, and
    // the desktop layout it was built against is untouched, so it survives every look that is
    // not taken on a phone.
    //
    // The check reads the slots as strings because that is the only thing the shell can see:
    // slot content is captured before this view runs, so a `<x-wirekit::sidebar.toggle>`
    // anywhere inside them has already left its marker. A hand-wired opener counts too — what
    // matters is that something writes to `sidebarOpen`, not which component did it.
    //
    // Debug only, and it never throws: a shell whose navigation is genuinely elsewhere (a
    // bottom bar, a command palette) is a real composition, and a fatal here would break it.
    if ((bool) config('app.debug') && (\Pushery\WireKit\Support\SlotContent::given($sidebar ?? null) || \Pushery\WireKit\Support\SlotContent::given($rail ?? null))) {
        $slotsAsRendered = (string) ($header ?? '')
            .(string) ($slot ?? '')
            .(string) ($sidebar ?? '')
            .(string) ($rail ?? '');

        if (! str_contains($slotsAsRendered, 'data-wk-sidebar-toggle') && ! str_contains($slotsAsRendered, 'sidebarOpen')) {
            logger()->warning(
                'wirekit::app-shell: this shell turns its navigation into an off-canvas drawer below the '
                .'lg breakpoint, and nothing in its slots opens that drawer — so on a phone the navigation '
                .'is unreachable. Add <x-wirekit::sidebar.toggle class="lg:hidden" /> to the header slot, '
                .'or set `sidebarOpen` from a control of your own.'
            );
        }
    }
    // The drawer's id, so the toggle's `aria-controls` has something to name.
    //
    // `DomId::unique` and not `Str::random`: a random id is minted afresh on every render,
    // and inside a Livewire morph or a `wire:poll` region that means the two halves stop
    // naming each other while both remain perfectly well-formed.
    //
    // The counted fallback is unique by construction, so two shells on one page still get
    // two ids.
    $drawerId = \Pushery\WireKit\Support\DomId::unique(null, 'wk-shell-nav-');

    // What the drawer bindings fall back to while the panel is not a dialog.
    //
    // `null` is the obvious answer and it is a destructive one. Alpine does not read a null
    // binding as "leave the attribute as the server wrote it" — `bindAttribute` tests the
    // value against `[null, undefined, false]` and calls `removeAttribute`, and the only
    // names it spares are `aria-pressed`, `aria-checked`, `aria-expanded` and
    // `aria-selected`.
    //
    // On the single-column shell those bindings and the slot's own attribute bag land on the
    // same aside. With a `null` fallback, `x-slot:sidebar role="complementary" aria-label="Section
    // navigation"` would be written correctly by the server and deleted the moment Alpine
    // initialized — above the breakpoint always, below it whenever the drawer is closed. Markup
    // that is right in view-source and gone by the first paint is the worst version of this: the
    // seam looks like it works, and the only reader who finds out is the one using it.
    //
    // The console branch does not share the problem and needs no such fallback: there the
    // bindings sit on the drawer group and the bags on the two aside elements inside it, so the
    // two never write the same attribute.
    //
    // Resolved into the expression as a literal rather than seeded as a scope key, because
    // both routes into that scope are closed. The factory returns a fixed object and drops
    // any key it does not name, so an unknown one leaves the identifier undefined and the
    // binding throws where it should have fallen back. And an `x-data` of its own on the
    // aside would make IT the closest root — which is where `x-ref` registers, while `$refs`
    // walks upward only — so `$refs.drawer` would go undefined in the factory and the focus
    // trap would silently never arm.
    //
    // `role` and `aria-label` only. `aria-modal` and `tabindex` keep their null fallback on
    // purpose: both describe the dialog state itself rather than the column, and an authored
    // `tabindex` on a layout column is a tab stop that leads nowhere.
    $sidebarSlotAttributes = \Pushery\WireKit\Support\SlotAttributes::of($sidebar ?? null);

    // Read through the helper, never as `$sidebar->attributes`. A slot does not always
    // arrive as an object carrying a bag — that is the whole reason `SlotAttributes` exists,
    // and where it does not, the direct property read is a fatal rather than an empty value.
    // The three call sites further down already go through it for the same reason.
    $sidebarAuthoredRole = $sidebarSlotAttributes->get('role');
    $sidebarAuthoredLabel = $sidebarSlotAttributes->get('aria-label');

    // Anything that is not a non-empty string keeps the literal `null` — a valueless `role`
    // arrives as `true` and is not a role name, and a bound
    // `:role="null"` never reaches the markup either.
    //
    // Through `AlpinePayload::string()` with no quotes around it. This is a caller-supplied
    // value entering an expression Alpine evaluates as JavaScript, which is the one position
    // where hand-quoting it is an injection hole rather than a style choice: `{{ }}` escapes
    // the quote and the browser decodes it back before Alpine ever reads the attribute.
    $sidebarDrawerRoleFallback = is_string($sidebarAuthoredRole) && $sidebarAuthoredRole !== ''
        ? \Pushery\WireKit\Support\AlpinePayload::string($sidebarAuthoredRole)
        : 'null';

    $sidebarDrawerLabelFallback = is_string($sidebarAuthoredLabel) && $sidebarAuthoredLabel !== ''
        ? \Pushery\WireKit\Support\AlpinePayload::string($sidebarAuthoredLabel)
        : 'null';
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);
@endphp

<div
    x-data="wirekitAppShell({ drawerId: {{ \Pushery\WireKit\Support\AlpinePayload::from($drawerId) }} })"
    {{-- The stable way to find this shell from a test or a developer's own script.
         Its three siblings below are conditional, and the `x-data` expression above is
         not an identity: it changes whenever the shell's state moves, while the shell
         renders the same. Most components carry such a hook. --}}
    data-wk-app-shell
    {{-- A shell that fills the screen scrolls its columns inside itself; on paper it and every
         column in it grow to their content (`data-wk-print-expand`, the print block). --}}
    data-wk-print-expand
    {{-- A shell that fills the screen keeps its chrome out of a notch, a camera island and a
         home indicator; the rule that reads this lives in the shipped stylesheet. --}}
    @if($viewport) data-wk-viewport @endif
    @if($tone !== 'default') data-wk-tone="{{ $tone }}" @endif
    @if($panel) data-wk-panel @endif
    @if($navTakesPanelGutter) data-wk-nav-gutter @endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, 'relative max-lg:overflow-x-clip'])) }}
>
    @if($headerPlacement === 'shell')
        @isset($header)
            {{ $header }}
        @endisset
    @endif

    {{-- The containing block of the overlay layer below is the shell itself, `relative` on
         its root, not this row. Without one the drawer and its backdrop would measure
         themselves against whatever ancestor happens to be one: the viewport in a full-page
         app, but any element with `contain`, `transform`, `filter` or `perspective` when the
         shell is embedded. Owning the context makes the two coincide everywhere.

         The shell rather than the row, because the open drawer covers the shell's header too.
         Its close button then stands on the spot of the menu button that opened it, and
         nothing beside the drawer is left to use while it is open. This row's `overflow-hidden`
         does not clip the drawer, whose containing block is above it; the root clips it on the
         inline axis below the breakpoint, so a drawer parked past its edge paints nothing. --}}
    <div data-wk-print-expand class="flex flex-1 overflow-hidden">
        @if(\Pushery\WireKit\Support\SlotContent::given($sidebar ?? null) || \Pushery\WireKit\Support\SlotContent::given($rail ?? null))
            {{-- Mobile backdrop.

                 The scrim paints from --color-wk-overlay, like every other backdrop in the
                 library (modal, drawer, alert-dialog, command-palette, tour, lightbox), so a
                 theme that sets the token — Retro Terminal to 0.8, the dark block to 0.7 —
                 dims the shell's own navigation exactly as it dims every other overlay. --}}
            <div
                x-ref="drawerBackdrop"
                x-show="sidebarOpen"
                x-on:click="sidebarOpen = false"
                x-transition:enter="transition ease-out duration-[var(--transition-wk-duration)]"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-[var(--transition-wk-duration)]"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="absolute inset-0 z-[calc(var(--z-wk-sticky)+1)] bg-[var(--color-wk-overlay)] lg:hidden"
                aria-hidden="true"
                x-cloak
            ></div>
        @endif

        @if(\Pushery\WireKit\Support\SlotContent::given($rail ?? null))
            {{-- The console layout: a module rail, then the module's own navigation.

                 The two columns travel as one off-canvas panel below the breakpoint, and
                 that is the whole reason this branch exists rather than a second copy of
                 the aside above. Sliding them independently gives two panels that overlap
                 at different offsets during the transition and land as a seam; grouping
                 them makes the drawer a single object whose width is simply the sum of its
                 columns. Above the breakpoint the group is `contents`, so the two asides
                 become direct flex children of the shell row again and nothing about the
                 desktop layout goes through this wrapper at all. --}}
            <div
                {{-- `max-lg:bg-…`: a drawer is an opaque sheet. The rail paints its own surface;
                     the navigation column beside it is `variant="flush"`, which means "no surface
                     of my own": right standing next to content, where the shell's own background
                     is what shows, and wrong sliding over a page, where the page's text would
                     show through the menu.
                     On the group rather than on the column, because the group is the drawer:
                     one sheet whose width is the sum of its columns, and one surface under
                     both of them. It reads the rail's role so a toned shell keeps its chrome
                     color rather than showing a light panel beside a dark rail; on the
                     default theme that role and the elevated surface are the same value.
                     `max-lg` only: above the breakpoint this wrapper is `display: contents`
                     and paints nothing at all, which is exactly right — there is no drawer
                     there to be opaque.
                     The single-column branch below carries the same background for the same
                     reason. --}}
                class="wk-app-shell-nav max-lg:bg-[var(--color-wk-rail-bg,var(--color-wk-bg-elevated))] absolute inset-y-0 {{ $drawerEdge }} z-[calc(var(--z-wk-sticky)+2)] flex transform transition-[translate,transform,visibility] duration-[var(--transition-wk-duration)] lg:contents"
                {{-- Whether the rail has this drawer to itself. Only this template knows what else went
                     into it, and the rail has to: alone, it shows its names here, because a strip of
                     unnamed icons on a screen with no hover is no navigation at all. Beside a module
                     column it keeps its narrow form, which is what fits a phone there. --}}
                @unless(\Pushery\WireKit\Support\SlotContent::given($sidebar ?? null)) data-wk-rail-only @endunless
                {{-- `invisible` when closed does two things at once, as on the single-column
                     form. A drawer parked at -100% is
                     only off-SCREEN while something clips it, and `position: fixed`/absolute
                     is clipped by its containing block only while no ancestor has become
                     one — `contain: layout`, a transform or a filter each make an ancestor
                     exactly that, and then -100% means "left of that box", which paints in
                     full wherever that box sits. The second: a translated drawer is still
                     focusable and still in the accessibility tree, so keyboard users would
                     tab into a menu they cannot see.
                     `visibility` is in the transition list so the slide-OUT is still seen —
                     when either end of the interpolation is `visible`, that value holds for
                     the whole duration. --}}
                x-bind:class="sidebarOpen ? 'translate-x-0 visible' : {{ \Pushery\WireKit\Support\AlpinePayload::string($drawerParked.' invisible lg:visible') }}"
                {{-- Dialog semantics, and only where it is a dialog. Below the breakpoint
                     this element slides over the page behind a backdrop; at and above it,
                     it is layout — `display: contents` for the group, an ordinary column
                     for the single aside — and a `role` there would announce a dialog
                     nobody opened.
                     That is why the width is asked of `matchMedia` in the factory instead
                     of being expressed as a `lg:` class: `role` and `aria-modal` are
                     attributes, and an attribute has one value at a time however wide the
                     window is.
                     The backdrop blocks pointers from the page behind it and not the
                     keyboard, so without them focus would walk on through the controls the
                     backdrop covers, where nobody can see it. --}}
                x-ref="drawer"
                {{-- The hook the shipped stylesheet keeps this panel's foot above a home
                     indicator with, in a shell that fills the screen. --}}
                data-wk-shell-drawer
                {{-- The edge it opens from, which the factory reads to put the close button on
                     the spot of the menu button. --}}
                data-wk-drawer-side="{{ $mobileSide }}"
                {{-- Written by the server, not bound through Alpine. The id is known at
                     render time, so a binding would only make it appear once Alpine has
                     initialized — and until then the toggle's `aria-controls` names an
                     element that does not exist. The factory still carries the same value
                     so the toggle can read it from scope. --}}
                id="{{ $drawerId }}"
                :role="isDrawer && sidebarOpen ? 'dialog' : null"
                :aria-modal="isDrawer && sidebarOpen ? 'true' : null"
                :aria-label="isDrawer && sidebarOpen ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Navigation')) }} : null"
                {{-- `tabindex="-1"` while it is a dialog, and it is not decoration: it is what
                     lets the panel receive focus. `focus-trap` looks for a tabbable element at
                     activation and falls back to the container when it finds none, and a
                     container without a tabindex cannot take focus, so the trap would report
                     itself active while `document.activeElement` is still `<body>`.
                     Only while it is a drawer: a `tabindex` on an ordinary layout column adds a
                     stop to the tab order that leads nowhere. --}}
                :tabindex="isDrawer && sidebarOpen ? '-1' : null"
                x-cloak
            >
                {{-- The drawer's own close control. First in the panel, so first in its tab order,
                     which is where a dialog's close belongs, and where focus lands when it opens.

                     It stands on the spot of the menu button that opened the drawer: the drawer
                     covers the shell from its top edge, header included, and the factory measures
                     the menu button when the drawer opens and hands its box to this row and to the
                     drawer's top inset. One control in one place opens and closes the navigation,
                     and a second tap lands on the close button rather than on whatever the drawer
                     drew in that corner, such as the rail's brand link. Without a menu button of
                     the shell's own, the row is one shell bar high at the top of the drawer, with a
                     shell bar's inline inset. The column at the button's edge starts below it, or
                     stands its head row beside it, and a column beside that one starts at the top
                     (the band rules in dist/wirekit.css), so nothing of theirs sits under the button.
                     The row spans the drawer and lets pointers through to what stands beside the
                     button; only the button takes them.

                     The colors are the rail's roles, because the surface under it is the rail's.
                     Gone at the breakpoint, where this panel is layout and has nothing to close. --}}
                <div data-wk-drawer-close-row @class(['pointer-events-none absolute inset-x-0 top-[var(--wk-drawer-close-top,0px)] flex h-[var(--wk-drawer-close-h,var(--size-wk-shell-bar,3.5rem))] items-center px-[var(--padding-wk-x-lg)] lg:hidden', 'ps-[var(--wk-drawer-close-inset,var(--padding-wk-x-lg))]' => $mobileSide !== 'end', 'pe-[var(--wk-drawer-close-inset,var(--padding-wk-x-lg))] justify-end' => $mobileSide === 'end'])>
                    <button
                        type="button"
                        data-wk-drawer-close
                        x-on:click="sidebarOpen = false"
                        aria-label="{{ __('wirekit::Close') }}"
                        class="wk-touch-target pointer-events-auto inline-flex items-center justify-center p-[var(--space-wk-sm)] rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-rail-muted)] hover:bg-[var(--color-wk-rail-hover-bg)] hover:text-[color:var(--color-wk-rail-hover-fg)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-rail-ring)] transition-colors cursor-pointer"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                {{-- `role="presentation"` by default, and the slot's own attributes can take it
                     back. Both of these columns are layout: the landmark is the `<nav>` inside
                     them, which already carries its own name. Left as bare `<aside>` elements
                     they would be two implicit `complementary` regions with no accessible name,
                     and axe would report `landmark-unique` on any application that follows the
                     console blueprint — not on a misuse of it, on the documented composition.

                     A default label was the other candidate and is worse: it satisfies the rule
                     by turning one redundant landmark into two named redundant landmarks, and a
                     screen-reader user then has two more regions to skip past that describe
                     nothing but the layout.

                     The attribute bag is what makes this a seam rather than a decision imposed
                     on every application: `<x-slot:rail role="complementary" aria-label="…">`
                     restores a real landmark where one is genuinely wanted. --}}
                <aside {{ \Pushery\WireKit\Support\SlotAttributes::of($rail)->merge(['role' => 'presentation'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller(\Pushery\WireKit\Support\SlotAttributes::of($rail), ['wk-app-shell-rail flex shrink-0'])) }}>
                    {{ $rail }}
                </aside>
                @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($sidebar ?? null))
                    {{-- The width below is the drawer width; at lg the shared
                         `aside.wk-app-shell-aside` rule in dist/wirekit.css takes over and
                         tracks the inner sidebar's own width, including its collapsed rail.
                         `max-lg:[&>*]:…` because below the breakpoint the sidebar is part of
                         a drawer, and a drawer is not a card: the `card` variant is
                         deliberately as tall as its content and rounded, which is right for
                         a padded column and reads as a floating sheet dropped on the page
                         when it slides in over one. For the same reason it draws no border
                         there: the drawer is the sheet. --}}
                    <aside {{ \Pushery\WireKit\Support\SlotAttributes::of($sidebar)->merge(['role' => 'presentation'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller(\Pushery\WireKit\Support\SlotAttributes::of($sidebar), ['wk-app-shell-aside max-lg:[&>*]:h-full max-lg:[&>*]:rounded-none max-lg:[&>*]:border-0 w-[var(--size-wk-sidebar-drawer)] shrink-0'])) }}>
                        {{ $sidebar }}
                    </aside>
                @endwirekitLast
            </div>
        @elseif(\Pushery\WireKit\Support\SlotContent::given($sidebar ?? null))

            {{-- Sidebar — `lg:mt-{md}` adds breathing room between the header
                 divider and the sidebar's inner card. Stays unset on mobile
                 (the off-canvas overlay anchors flush from the top) and
                 only applies once the sidebar is in its in-flow column
                 position at lg+. --}}
            <aside
                {{-- `invisible` when closed, and it does two things at once.
                     A drawer parked at -100% is only off-SCREEN while something
                     clips it, and `position: fixed` is clipped by the viewport
                     only while no ancestor is its containing block. `contain:
                     layout` makes an ancestor exactly that (so does a transform
                     or a filter), and then -100% means 256px left of that box —
                     which paints, in full, wherever that box happens to sit.
                     The second: a
                     translated drawer is still focusable and still in the
                     accessibility tree, so keyboard users tab into a menu they
                     cannot see. `visibility: hidden` removes it from both.
                     `visibility` is in the transition list so the slide-OUT is
                     still seen: when either end of the interpolation is
                     `visible`, that value holds for the whole duration. --}}
                x-bind:class="sidebarOpen ? 'translate-x-0 visible' : {{ \Pushery\WireKit\Support\AlpinePayload::string($drawerParked.' invisible lg:visible') }}"
                {{-- Dialog semantics, and only where it is a dialog. Below the breakpoint
                     this element slides over the page behind a backdrop; at and above it,
                     it is layout — `display: contents` for the group, an ordinary column
                     for the single aside — and a `role` there would announce a dialog
                     nobody opened.
                     That is why the width is asked of `matchMedia` in the factory instead
                     of being expressed as a `lg:` class: `role` and `aria-modal` are
                     attributes, and an attribute has one value at a time however wide the
                     window is.
                     The backdrop blocks pointers from the page behind it and not the
                     keyboard, so without them focus would walk on through the controls the
                     backdrop covers, where nobody can see it. --}}
                x-ref="drawer"
                {{-- The hook the shipped stylesheet keeps this panel's foot above a home
                     indicator with, in a shell that fills the screen. --}}
                data-wk-shell-drawer
                {{-- The edge it opens from, which the factory reads to put the close button on
                     the spot of the menu button. --}}
                data-wk-drawer-side="{{ $mobileSide }}"
                {{-- Written by the server, not bound through Alpine. The id is known at
                     render time, so a binding would only make it appear once Alpine has
                     initialized — and until then the toggle's `aria-controls` names an
                     element that does not exist. The factory still carries the same value
                     so the toggle can read it from scope. --}}
                id="{{ $drawerId }}"
                {{-- The fallback is the slot's own value, not `null`, and that is the whole
                     difference between a seam and a seam that survives to the first paint.
                     This element carries the drawer bindings and the slot's attribute bag, so
                     a null here does not leave what the server wrote — Alpine removes the
                     attribute outright. `<x-slot:sidebar role="complementary" aria-label="…">`
                     would render correctly and be deleted at init, above the breakpoint and
                     with the drawer closed alike.
                     The drawer's own semantics still win while it is open: what covers the
                     page is a dialog, whatever the column beside the content was called. The
                     rest of the time the call site's landmark is what stands.
                     Both fallbacks are resolved in the PHP block at the top of this file, which
                     is also where the reason they are literals rather than scope keys is
                     written down. (Named in prose rather than by its directive on purpose:
                     Blade pairs the opening and closing words of that block across everything
                     between them, so either one written loose in a comment can swallow the
                     markup below it into a raw block.) --}}
                :role="isDrawer && sidebarOpen ? 'dialog' : {{ $sidebarDrawerRoleFallback }}"
                :aria-modal="isDrawer && sidebarOpen ? 'true' : null"
                :aria-label="isDrawer && sidebarOpen ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Navigation')) }} : {{ $sidebarDrawerLabelFallback }}"
                {{-- `tabindex="-1"` while it is a dialog, and it is not decoration: it is what
                     lets the panel receive focus. `focus-trap` looks for a tabbable element at
                     activation and falls back to the container when it finds none, and a
                     container without a tabindex cannot take focus, so the trap would report
                     itself active while `document.activeElement` is still `<body>`.
                     Only while it is a drawer: a `tabindex` on an ordinary layout column adds a
                     stop to the tab order that leads nowhere. --}}
                :tabindex="isDrawer && sidebarOpen ? '-1' : null"
                {{-- wk-app-shell-aside: on lg the dist/wirekit.css rule sizes this column
                     to the inner sidebar's width (var(--wk-sidebar-w,16rem)), and shrinks it
                     to the icon rail (`--size-wk-rail`) when the sidebar is data-collapsed, so the main
                     content reflows instead of leaving a gap. The drawer token stays the
                     mobile overlay width.
                     lg:transition-[width] animates the column in sync with the sidebar's own
                     transition-[width] (compositor cost is a one-shot deliberate toggle, mirroring
                     the sidebar — kept out of the shipped stylesheet). --}}
                {{-- `max-lg:[&>*]:…` — below the breakpoint the sidebar is a drawer,
                     and a drawer is not a card.
                     The `card` variant is deliberately as tall as its content and
                     rounded, which is right for a padded column and wrong for a
                     panel that slides in over the page, where it would read as a
                     floating card dropped on the content.
                     Scoped with `max-lg` so it touches the drawer only; above the
                     breakpoint the card treatment is untouched rather than
                     overridden and restored.

                     For the same reason the column draws no border in the drawer: the
                     drawer is the sheet, and a rule at the edge of the window, or a
                     line beside the backdrop with a strip of the sheet behind it when
                     the column is narrower than the drawer, separates nothing.

                     `max-lg:bg-…`: the aside is a transparent container, so a
                     sidebar whose own variant paints nothing would make a drawer
                     the page shows through. `variant="flush"` is exactly that: no
                     surface of its own, which is right above the breakpoint,
                     because flush means the shell's background is the column's.
                     Below it the panel slides over the content, and nothing is
                     behind it. The background belongs here rather than on the
                     sidebar, because the shell is what decides the column becomes
                     an overlay, and the sidebar cannot know. It sits under the
                     card variant's own surface, so that case renders identically.
                     A toned shell reads the rail's role, as the console branch does,
                     so a flush column keeps the tone's ground under its text. --}}
                {{-- The slot's own attributes reach this column too, so naming it or re-roling
                     it works the same way it does in the console branch above. What this one
                     does not get is a `presentation` default: there is only one column here, so
                     nothing collides, and a lone complementary region beside the content is a
                     reasonable thing for an application to have; a `presentation` default would
                     take that landmark away from every sidebar-only shell. --}}
                {{ \Pushery\WireKit\Support\SlotAttributes::of($sidebar)->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller(\Pushery\WireKit\Support\SlotAttributes::of($sidebar), ['wk-app-shell-aside '.$drawerSurface.' max-lg:[&>*]:h-full max-lg:[&>*]:rounded-none max-lg:[&>*]:border-0 absolute inset-y-0 '.$drawerEdge.' z-[calc(var(--z-wk-sticky)+2)] w-[var(--size-wk-sidebar-drawer)] transform transition-[translate,transform,visibility] duration-[var(--transition-wk-duration)] lg:relative lg:translate-x-0 lg:z-auto lg:transition-[width] '.$asideInset])) }}
                x-cloak
            >
                {{-- The drawer's own close control, for the reasons written on the console drawer
                     above: first in the panel, on the spot of the menu button that opened it, with
                     the column starting below it, or its head beside it.

                     Wrapped in a box that generates no box of its own, and the wrapper is not
                     decoration. This aside sizes and squares every direct child below the breakpoint,
                     a rule meant for the sidebar it holds. Placed there bare, the close row
                     would be stretched to the full height of the drawer and laid over the whole
                     column; a height or a radius on a box that is not generated does nothing.

                     The colors are those of the surface under it: the page's on the elevated one of an
                     untoned shell, the rail's roles on the chrome of a toned one. Beside the head of a
                     column that paints a surface of its own, the stylesheet gives the box, which
                     carries `data-wk-drawer-close-box` for that rule, the page's colors to hand down. --}}
                <div class="contents" data-wk-drawer-close-box>
                    <div data-wk-drawer-close-row @class(['pointer-events-none absolute inset-x-0 top-[var(--wk-drawer-close-top,0px)] flex h-[var(--wk-drawer-close-h,var(--size-wk-shell-bar,3.5rem))] items-center px-[var(--padding-wk-x-lg)] lg:hidden', 'ps-[var(--wk-drawer-close-inset,var(--padding-wk-x-lg))]' => $mobileSide !== 'end', 'pe-[var(--wk-drawer-close-inset,var(--padding-wk-x-lg))] justify-end' => $mobileSide === 'end'])>
                        <button
                            type="button"
                            data-wk-drawer-close
                            x-on:click="sidebarOpen = false"
                            aria-label="{{ __('wirekit::Close') }}"
                            class="wk-touch-target pointer-events-auto inline-flex items-center justify-center p-[var(--space-wk-sm)] rounded-[var(--radius-wk-sm)] {{ $drawerCloseColors }} focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] transition-colors cursor-pointer"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
                {{ $sidebar }}
            </aside>
        @endif

        @wirekitLast($headerPlacement === 'content')
            {{-- The content column owns its own topbar, so the sidebar beside it runs
                 the full height of the shell.

                 min-w-0 is load-bearing: a flex item's automatic minimum is its
                 content, so a wide table or a long unbroken string inside the slot
                 would push this column past the shell and squeeze the sidebar rather
                 than scrolling within itself. --}}
            <div data-wk-content-panel data-wk-print-expand class="{{ trim('flex min-w-0 flex-1 flex-col overflow-hidden '.$contentPanelClasses) }}">
                @isset($header)
                    {{ $header }}
                @endisset

                {{ $slot }}
            </div>
        @elseif($contentPanelClasses !== '')
            {{-- `panel` with the header above the columns still needs a surface to round,
                 and the default slot is not one — it is whatever the developer put there.
                 Wrapping it is the only way to give the content column an edge, and the
                 wrapper is `flex flex-col` so a `<x-wirekit::main>` inside still stretches
                 exactly as it does unwrapped. Emitted only when a panel was asked for, so
                 a shell that did not ask keeps its plain DOM. --}}
            <div data-wk-content-panel data-wk-print-expand class="{{ trim('flex min-w-0 flex-1 flex-col overflow-hidden '.$contentPanelClasses) }}">
                {{ $slot }}
            </div>
        @else
            {{ $slot }}
        @endwirekitLast
    </div>
</div>
