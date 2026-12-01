{{-- optimistic-ui: n/a — sub-component
     The column of a sidebar, not a component of its own: its `<nav>`, in the selection,
     collapsible or plain form, and the seeds that read it right after it. `sidebar.blade.php`
     includes it once, in the drawer's panel with `drawer` and on its own without, so each of its
     branches holds its whole element. Every variable is the sidebar's own, and nothing here has
     a value a server owns. --}}
@if($selectionMode)
    {{-- Selection mode — the WAI-ARIA listbox contract.

         Not a `<nav>`, deliberately. A landmark announces "navigation" and invites a
         screen-reader user to jump into it as a set of destinations; this column is one
         control holding choices, and the two are different promises. The accessible name
         still comes from the same `$navLabelAttrs`, so a caller's own `aria-label` wins
         exactly as it does for the navigating column.

         `tabindex="0"` on the container and nothing focusable inside it is the whole
         pattern: one tab stop, and the arrows move a marker rather than focus. That is
         also why the rows below carry ids — `aria-activedescendant` points at one. --}}
    <div
        x-data="wirekitSidebarListbox({ value: {{ \Pushery\WireKit\Support\AlpinePayload::from($selected) }} })"
        x-init="initListbox()"
        role="listbox"
        tabindex="0"
        x-bind:aria-activedescendant="activeId"
        x-on:keydown.down.prevent="moveActive(1)"
        x-on:keydown.up.prevent="moveActive(-1)"
        x-on:keydown.home.prevent="moveToFirst()"
        x-on:keydown.end.prevent="moveToLast()"
        x-on:keydown.enter.prevent="selectActive()"
        x-on:keydown.space.prevent="selectActive()"
        {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, 'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]']))->merge($navLabelAttrs) }}
    >
        @include('wirekit::components.partials.sidebar-zones')
    </div>
@elseif($collapsible)
    {{-- Collapsible rail. The `collapsed` state lives here; `group/wk-sidebar` +
         the `data-collapsed` marker let descendant labels/indicators react via
         pure CSS (`group-data-[collapsed]/wk-sidebar:*`) — no per-item Alpine.
         The collapsed width reads --size-wk-rail, the same token the app-rail uses,
         so the two columns stay interchangeable in a shell. It is derived from the
         icon and the paddings rather than written as a round number: a collapsed row
         centers its icon and an expanded row aligns it to the leading padding, and
         those coincide only when the column is exactly as wide as its content. A
         round literal such as 3.5rem is a quarter-rem wider than icon + padding,
         which centering would halve into a 1.5px sideways jump on every expand. --}}
    <nav
        {{-- The rail's folded state lives in resources/js/components/sidebar-rail.js.
             It cannot live here: an inline object literal cannot declare methods
             under Alpine's CSP build, so the fold button would do nothing under a
             strict policy. The key and the driver go through AlpinePayload, which
             writes a plain JavaScript literal. Js::from would write JSON.parse(…)
             for anything but a scalar, and JSON is a global the CSP evaluator
             cannot resolve. --}}
        x-data="wirekitSidebarRail({ collapsed: {{ $collapsed ? 'true' : 'false' }}, pinned: {{ $collapsedPinned ? 'true' : 'false' }}, persist: {{ $persist === null ? 'null' : \Pushery\WireKit\Support\AlpinePayload::from($persist) }}, persistDriver: {{ \Pushery\WireKit\Support\AlpinePayload::from($persistDriver) }} })"
        {{-- Emitted statically as well as bound, for the same reason the width below is.
             Until Alpine boots, `:data-collapsed` has not run — and every descendant rule
             of the folded column keys off `group-data-[collapsed]/wk-sidebar:*`. Without
             this a column that was asked to start collapsed would render at the right width
             with its contents laid out for the wrong one, until the first frame. Alpine's binding then owns the
             attribute: it sets '' or null on every toggle, so the two never disagree. --}}
        @if($collapsed) data-collapsed @endif
        :data-collapsed="collapsed ? '' : null"
        {{-- Read by exactly the rules that hide text, and by nothing else. While the column
             is widening back the names stay out of the layout, so they are never set at a
             width they will not keep, which would make the rows jump and settle. --}}
        :data-settling="settling ? '' : null"
        {{-- Read by one rule: the label fade-in. It marks the moment the names come back
             into flow after an expand, which is the only moment that animation is about.
             A page that loads with the column already open never carries it. --}}
        :data-just-expanded="justExpanded ? '' : null"
        {{-- Object syntax, not a ternary, and the difference is load-bearing. A ternary hands
             Alpine one class to add, and Alpine only ever removes what it added itself — so the
             static width below would survive every toggle and a collapsed column would stay at
             16rem with two width utilities on it. The object form names both classes, so Alpine removes the
             one whose condition is false no matter who put it there. --}}
        :class="{ 'w-[var(--size-wk-rail,3.25rem)]': collapsed, 'w-[var(--wk-sidebar-w,16rem)]': ! collapsed }"
        {{-- The row gap the collapse control needs. Without it the button's hover surface
             would end exactly where the adjacent item's began — two gray rectangles sharing an
             edge, which reads as one smudged block rather than as two controls. --}}
        :data-wk-ready="ready ? '' : null"
        {{-- The width transition is gated on `data-wk-ready`, which Alpine sets one frame after
             init. Ungated, a cold load animates the arrival of the stylesheet: the column lays
             out unstyled, the CSS lands, and the browser tweens from one to the other — a column
             unfolding on a page where nothing was toggled. Only ever visible without a cache. --}}
        {{-- The initial width is emitted statically as well as through the `:class` above.
             Until Alpine boots, `:class` has not run, so without this the column carries no
             width at all — it lays out at content width and snaps to its real one a frame
             later, a visible flicker. Alpine's `:class` swaps
             the two widths, so exactly one width utility is ever in the list and the
             equal-specificity conflict never arises. The stored choice lives in the reader's
             browser, so this static class is the seed rather than the memory — the nonced
             script emitted after this column reconciles the two before the first paint, so an
             open column never shows collapsed first. --}}
        {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, $collapsed ? 'w-[var(--size-wk-rail,3.25rem)]' : 'w-[var(--wk-sidebar-w,16rem)]', 'group/wk-sidebar data-[wk-ready]:transition-[width] data-[wk-ready]:duration-[var(--transition-wk-duration)]']))->merge($navLabelAttrs) }}
    >
        @include('wirekit::components.partials.sidebar-zones')
        {{-- Without a footer zone the control is still the column's last row. With one it
             rides on that band instead, rendered by `sidebar-zones` — a control that changes
             the column's width would otherwise spend a whole navigation row on itself, the
             most expensive way to present the least important thing in the column. The app
             rail places its expander the same way. --}}
        @if($toggle !== 'none' && ! \Pushery\WireKit\Support\SlotContent::given($footer ?? null))
            {{-- The wrapper claims the leftover height, the padding holds the distance. Two
                 elements because the two jobs are the same CSS property on one — see the note
                 in the class list above. The wrapper paints nothing, so the gap between the
                 last row's hover surface and the button's is real and empty. --}}
            <div class="mt-auto flex flex-col">
                @include('wirekit::components.partials.sidebar-collapse-toggle')
            </div>
        @endif
        @wirekitLast($resizable)
            @include('wirekit::components.partials.sidebar-width-handle')
        @endwirekitLast
    </nav>
    {{-- Immediately after the column, so `document.currentScript.previousElementSibling` is
         this sidebar and nothing else. Only for the `local` driver: the cookie driver was
         already answered by the server above, and re-answering it here would be a second
         source for one value. Nor when the page set `collapsed`: that value wins over the store. --}}
    @if($persist !== null && $persistDriver === 'local' && ! $collapsedPinned)
        @include('wirekit::components.partials.nav-persist-seed', [
            'seedKey' => $persist,
            'seedOn' => $collapsed,
            'seedClassOn' => 'w-[var(--size-wk-rail,3.25rem)]',
            'seedClassOff' => 'w-[var(--wk-sidebar-w,16rem)]',
            // The marker every rule of the folded column reads, with the width it belongs to.
            'seedAttrsOn' => ['data-collapsed' => ''],
            'seedAttrsOff' => ['data-collapsed' => null],
            // No gate. The factory re-decides on viewport only for a column in the shell's
            // drawer, and the drawer is closed while the page loads, so the seeded width is
            // never seen there. A gate would instead shift every sidebar outside a shell on a
            // phone for a frame, where the factory collapses at every width.
            'seedMinWidth' => null,
        ])
    @endif
    @if($resizable && $persist !== null && $persistDriver === 'local')
        @include('wirekit::components.partials.sidebar-width-seed')
    @endif
@else
    {{-- <nav> carries a default aria-label so AT distinguishes it from the main
         nav; a developer-supplied aria-label / aria-labelledby / `label` prop overrides it. --}}
    <nav {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes]))->merge($navLabelAttrs) }}>
        @include('wirekit::components.partials.sidebar-zones')
        @wirekitLast($resizable)
            @include('wirekit::components.partials.sidebar-width-handle')
        @endwirekitLast
    </nav>
    @if($resizable && $persist !== null && $persistDriver === 'local')
        @include('wirekit::components.partials.sidebar-width-seed')
    @endif
@endif
