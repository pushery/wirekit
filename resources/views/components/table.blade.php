{{-- optimistic-ui: n/a — query
     Sort is a query round trip, same as the header cell it contains. --}}
@props([
    'striped' => config('wirekit.components.table.striped', false),
    'hoverable' => config('wirekit.components.table.hoverable', false),
    'compact' => config('wirekit.components.table.compact', false),
    'responsive' => config('wirekit.components.table.responsive', true),
    // As wide as its columns, at most as wide as the space, and beyond that as without it. A
    // responsive table measures its columns against a container, and a container takes no width
    // from what it holds, so a wrapper that sizes itself by its content (`w-fit`, `inline-block`)
    // leaves the table no width at all. This is the way to the same layout from inside.
    'fit' => false,
    'stickyHeader' => false,
    // How tall the scroll-confined body may get before it scrolls. `stickyHeader` needs a
    // bounded height to mean anything at all — the wrapper already carries `overflow-x: auto`,
    // which makes it a scroll container on both axes, so a `sticky` heading measures itself
    // against a box that never scrolls vertically and therefore never sticks. The height is
    // the condition, not the decoration.
    //
    // The default is `24rem`. A viewport-relative value like `70vh` is what a table of unknown
    // length wants, because the limit then follows the screen and simply never applies to the
    // short case.
    //
    // Any CSS length, taken exactly as written. The value reaches the element as an inline
    // max-height rather than as a utility class, so it is not confined to the lengths a build
    // has already seen — `calc(100vh - 4rem)` arrives with its spaces intact. A length the
    // browser cannot parse is dropped like any other bad declaration, so an unusable value
    // leaves no max-height rather than a wrong one. The reasoning is with the code below.
    'stickyHeaderMax' => config('wirekit.components.table.sticky-header-max', '24rem'),
    'stickyColumn' => false, // freeze the first column while the rest scroll horizontally
    'stickyColumnBelow' => null, // sm | md | lg | xl | 2xl — freeze it only below that breakpoint
    // sm | md | lg | xl | 2xl — below that breakpoint every body row becomes a card and every
    // cell a line that names its column, so a wide table does not scroll sideways on a phone.
    'stackBelow' => null,
    // sm | md | lg | xl | 2xl | 3xl | 4xl | 5xl | 6xl | 7xl — the same, below a width of the table rather than of
    // the window, on the container scale of a column's `hideBelowContainer`: beside a sidebar or in
    // one column of a page the window is the wrong thing to measure. A responsive table only, since
    // its frame is what is measured.
    'stackBelowContainer' => null,
    'alpineSort' => false, // enable client-side Alpine sorting (no Livewire needed)
    // Accessible name for the responsive scroll wrapper, and the switch that makes it a
    // landmark. The wrapper is keyboard-reachable either way (WCAG 2.1.1 — `tabindex="0"` is
    // unconditional); the role only joins it once there is a name worth navigating to. A
    // fallback such as "Scrollable table" would make every table on a page answer to the same
    // rotor entry — axe reports that as `landmark-unique`. Name it after the data
    // ("Customer list"), never after the widget.
    'tableLabel' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('table', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $stickyHeader = BooleanProp::from($stickyHeader, false, 'table', 'stickyHeader');
    // Same contract for the four whose default is spelled as a `config()` fallback rather
    // than a literal. `responsive` is the sharp one: it defaults on, so `responsive="false"`
    // is a switch a developer reaches for deliberately, and without the cast the wrapper it
    // is meant to remove would stay.
    $responsive = BooleanProp::from($responsive, true, 'table', 'responsive');
    $fit = BooleanProp::from($fit, false, 'table', 'fit');
    $striped = BooleanProp::from($striped, false, 'table', 'striped');
    $hoverable = BooleanProp::from($hoverable, false, 'table', 'hoverable');
    $compact = BooleanProp::from($compact, false, 'table', 'compact');

    // The value reaches the element as an inline max-height rather than as a Tailwind class,
    // and that is the whole design of this prop rather than a shortcut. Two reasons, and
    // neither of them is a preference.
    //
    // Tailwind can only generate a utility for a value it has seen, and it sees source text.
    // A caller-supplied length exists in the caller's own Blade, so their build would generate
    // it — but this package's build cannot, and a class this package emits with no rule behind
    // it is a silently absent max-height. Worse, a utility written with a variable inside its
    // brackets makes the scanner read the expression itself as a class name, from the attribute
    // and from any comment describing it, and compile it into the stylesheet.
    //
    // An inline height has none of that: it needs no scanner, no safelist entry, and it takes
    // any single CSS length, `calc(100vh - 4rem)` included. A text that carries a declaration of
    // its own is reported and the height is the documented `24rem` (Support\CssValue).
    $stickyHeaderStyle = $stickyHeader
        ? 'max-height: '.\Pushery\WireKit\Support\CssValue::prop($stickyHeaderMax, 'table', 'stickyHeaderMax', '24rem').';'
        : null;
    $stickyColumn = BooleanProp::from($stickyColumn, false, 'table', 'stickyColumn');

    // `stickyColumnBelow` freezes the first column only below a breakpoint and turns the frozen
    // column on by itself. From that width up the table fills its box again, so a wide screen
    // wraps the cells instead of scrolling sideways past a column it does not need to hold. The
    // width classes are written out per breakpoint because Tailwind reads literal class names and
    // never an assembled one. An unknown value is reported through the strictness gate and, where
    // the gate does not throw, freezes the column at every width, as `stickyColumn` alone does.
    $stickyColumnBelow = filled($stickyColumnBelow) ? (string) $stickyColumnBelow : null;
    if ($stickyColumnBelow !== null) {
        $stickyColumn = true;
        if (! in_array($stickyColumnBelow, ['sm', 'md', 'lg', 'xl', '2xl'], true)) {
            WireKit::validateProp('table', 'stickyColumnBelow', $stickyColumnBelow, ['sm', 'md', 'lg', 'xl', '2xl']);
            $stickyColumnBelow = null;
        }
    }
    $stickyColumnWidth = match ($stickyColumnBelow) {
        'sm' => 'min-w-full w-max sm:w-full',
        'md' => 'min-w-full w-max md:w-full',
        'lg' => 'min-w-full w-max lg:w-full',
        'xl' => 'min-w-full w-max xl:w-full',
        '2xl' => 'min-w-full w-max 2xl:w-full',
        default => 'min-w-full w-max',
    };
    $alpineSort = BooleanProp::from($alpineSort, false, 'table', 'alpineSort');

    // `stackBelow` stacks the rows below a breakpoint (dist/wirekit.css, the stacked rows). An
    // unknown value is reported through the strictness gate and, where the gate does not throw,
    // leaves the table as a table.
    $stackBelow = filled($stackBelow) ? (string) $stackBelow : null;
    if ($stackBelow !== null && ! in_array($stackBelow, ['sm', 'md', 'lg', 'xl', '2xl'], true)) {
        WireKit::validateProp('table', 'stackBelow', $stackBelow, ['sm', 'md', 'lg', 'xl', '2xl']);
        $stackBelow = null;
    }

    // `stackBelowContainer` asks the width of the table's frame (`@container/wk-table`), which only
    // a responsive table has. Without the frame there is nothing to measure, so the prop is reported
    // and the table stays a table.
    $stackBelowContainer = filled($stackBelowContainer) ? (string) $stackBelowContainer : null;
    if ($stackBelowContainer !== null && ! in_array($stackBelowContainer, ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl'], true)) {
        WireKit::validateProp('table', 'stackBelowContainer', $stackBelowContainer, ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl']);
        $stackBelowContainer = null;
    }
    if ($stackBelowContainer !== null && ! $responsive) {
        \Pushery\WireKit\Support\StrictnessGate::reject('table', 'stackBelowContainer', $stackBelowContainer, 'a responsive table', '');
        $stackBelowContainer = null;
    }

    // With `fit` the frame takes the table's width, up to the space's. A stacked table fills the
    // space again below its breakpoint, where its rows stand as cards. Written out per breakpoint
    // because Tailwind reads literal class names.
    $fitFrameWidth = 'w-fit max-w-full'.match ($stackBelow) {
        'sm' => ' max-sm:w-full',
        'md' => ' max-md:w-full',
        'lg' => ' max-lg:w-full',
        'xl' => ' max-xl:w-full',
        '2xl' => ' max-2xl:w-full',
        default => '',
    }.match ($stackBelowContainer) {
        // The frame with `fit` sits inside the element that is the container, so it asks that one.
        'sm' => ' @max-sm/wk-table:w-full',
        'md' => ' @max-md/wk-table:w-full',
        'lg' => ' @max-lg/wk-table:w-full',
        'xl' => ' @max-xl/wk-table:w-full',
        '2xl' => ' @max-2xl/wk-table:w-full',
        '3xl' => ' @max-3xl/wk-table:w-full',
        '4xl' => ' @max-4xl/wk-table:w-full',
        '5xl' => ' @max-5xl/wk-table:w-full',
        '6xl' => ' @max-6xl/wk-table:w-full',
        '7xl' => ' @max-7xl/wk-table:w-full',
        default => '',
    };

    // The frame is a size container only while something reads its width. A size container
    // takes no width from what it holds, so as one the frame would collapse in a parent that
    // sizes itself to its content, such as a flex item without a width of its own; without
    // containment the table takes its width from its columns there. What reads the width:
    // `stackBelowContainer`; a column, a details row or a stand-in on the container scale, each
    // marked `data-wk-table-measures`, since their own classes may reach the page compacted; the
    // caption and a frozen column, which cap themselves at `100cqi`; container units written into
    // the slot, as the recipe that holds a control in view while the table scrolls sideways; and a
    // variant of the frame's container written into the slot, such as `@max-lg/wk-table:hidden`,
    // which asks the frame's width just as a unit does and matches nothing while the frame is no
    // container. Read once and shared with the plain-markup check below. It only looks for markers,
    // and a morph comment Livewire writes around a control structure is no marker.
    $rawSlot = (string) $slot;
    $measured = $stackBelowContainer !== null
        || $stickyColumn
        || str_contains($rawSlot, 'data-wk-table-measures')
        || str_contains($rawSlot, '<caption')
        || preg_match('/\dcq(?:i|w|b|h|min|max)\b/', $rawSlot) === 1
        || str_contains($rawSlot, '/wk-table:');
    $frameContainer = $measured ? '@container/wk-table ' : '';

    // A head with `sortable` and `column` sorts through the state only a table with `alpine-sort`
    // sets. The heads render before this view and cannot tell which table they land in, since a
    // slot a caller's own component passes on renders outside it, so the table finds them here, by
    // the marker each of them carries. A sorting table inside this one brings heads of its own.
    if (! $alpineSort && str_contains($rawSlot, 'data-wk-alpine-sort') && ! str_contains($rawSlot, 'wirekitTableSort(')) {
        \Pushery\WireKit\Support\StrictnessGate::warnSlotPartInAModeWithoutOne(
            'table',
            'a `table.th` with `sortable` and `column` sorts',
            'with `alpine-sort`',
            'Here its button does nothing. Give the table `alpine-sort`, or sort through Livewire with `sort-action`.'
        );
    }
    if (! $alpineSort && str_contains($rawSlot, 'data-wk-sort-stand-in="alpine"') && ! str_contains($rawSlot, 'wirekitTableSort(')) {
        \Pushery\WireKit\Support\StrictnessGate::warnSlotPartInAModeWithoutOne(
            'table',
            'a `table.stand-in` with `sortable` and `column` sorts',
            'with `alpine-sort`',
            'Here its button does nothing. Give the table `alpine-sort`, or sort through Livewire with `sort-action`.'
        );
    }

    // Base table classes — full width, collapse borders, use design tokens for typography
    $classes = WireKit::resolveClasses('table', 'base', implode(' ', [
        'wk-table',
        // A sticky-column table must be able to exceed its scroll container so the
        // frozen column has something to scroll past — `w-full` caps it at 100% and
        // the columns just compress (no horizontal scroll, sticky-column inert). Use
        // the natural content width (min 100%) so a wide table overflows + scrolls.
        // Without the responsive frame there is nothing to shrink to the columns, so `fit` lets
        // the table take its own width, at most its box's.
        $stickyColumn ? $stickyColumnWidth : ($fit && ! $responsive ? 'w-auto' : 'w-full'),
        // As a flex item the table would shrink to fit the scroller and never
        // overflow, which removes the scrolling the sentinels are watching for.
        // `flex-shrink` is inert outside a flex container, so it changes nothing in
        // the non-responsive branch.
        $responsive ? 'shrink-0' : '',
        'border-collapse',
        'text-start',
        'font-[family-name:var(--font-wk-sans)]',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);

    // Flag classes passed via data attributes so sub-components (row, td, th) can
    // react to them via CSS selectors. This keeps logic in one place and avoids
    // prop drilling through @aware across 6 different sub-components.
    $tableAttrs = [];
    if ($striped) {
        $tableAttrs[] = 'data-wk-striped';
    }
    if ($hoverable) {
        $tableAttrs[] = 'data-wk-hoverable';
    }
    if ($compact) {
        $tableAttrs[] = 'data-wk-compact';
    }
    if ($stickyHeader) {
        $tableAttrs[] = 'data-wk-sticky-header';
    }
    if ($stickyColumn) {
        // Note: this marker is a cross-surface contract, not just internal CSS
        // plumbing — docs.wirekit.app keys a preview-frame width rule (pin the
        // preview to the content column so the wide table scrolls instead of
        // growing the frame) and a scroll-demo regression check off
        // [data-wk-sticky-column]. Renaming or dropping it breaks those silently.
        $tableAttrs[] = 'data-wk-sticky-column';
    }

    // Dev-mode warn for plain-HTML descendants. <x-wirekit::table> only
    // styles the outer <table>; padding / dividers / stripe / hover live
    // on sub-components (.head, .body, .row, .th, .td). A slot that
    // renders raw <thead> / <tbody> / <tr> / <td> elements produces a
    // visually-broken table with no error — same gotcha as the card
    // composition pattern.
    //
    // Detection: scan the slot's rendered HTML for plain-HTML table
    // descendant tags. WireKit sub-components render as Blade attributes
    // (data-wk-table-*) that we can use to distinguish "wrapped via
    // <x-wirekit::table.head>" from "raw <thead>".
    //
    // The wirekit sub-components emit specific markers on their root:
    //   table.head  → <thead data-wk-table-head>
    //   table.body  → <tbody data-wk-table-body>
    //   table.row   → <tr data-wk-table-row>
    //   table.th    → <th data-wk-table-th>
    //   table.td    → <td data-wk-table-td>
    // (See resources/views/components/table/*.blade.php for emission.)
    //
    // Plain-HTML descendant detection: render the slot to string and read
    // every opening `<thead`, `<tbody`, `<tr`, `<th` or `<td` up to its own
    // `>`. One without a data-wk-table-* marker in that span is raw. The
    // sub-components write their marker before any attribute of the
    // caller's, so it always sits inside it. The span ends at the tag: a
    // window running on into the children would find the marker of the
    // first `table.th` inside a raw `<thead><tr>` and pass the rows it was
    // written to catch.
    //
    // A table nested in a cell has rows of its own, and they are not this
    // table's, so the markup of every nested table is taken out first,
    // innermost first. Should that replacement fail, the markup is read as it
    // stands. `$rawSlot` is the slot's markup, read above.
    //
    // The pattern reads a nested table's text in runs, and a bracket on its
    // own only where it neither opens nor closes a table, and keeps no way
    // back. A pattern that steps one character at a time keeps one for each,
    // and on a long table, a calendar's month of days among them, it can run
    // out of the regex engine's stack; the rows would then be read as this
    // table's.
    $hasPlainHtmlDescendants = false;
    if (config('app.debug') && $rawSlot !== '') {
        $ownMarkup = $rawSlot;
        do {
            $before = $ownMarkup;
            $ownMarkup = preg_replace('/<table\b[^>]*>(?:[^<]++|<(?!table\b|\/table>))*+<\/table>/i', '', $ownMarkup) ?? $before;
        } while ($ownMarkup !== $before);

        // The browser puts a `tbody` of its own around a row that stands outside every section,
        // which the server never sent, and Livewire's morph then compares two different trees.
        if (\Pushery\WireKit\Support\TableRows::standOutsideASection($ownMarkup)) {
            \Pushery\WireKit\Support\StrictnessGate::warnOncePerView('table', 'WireKit [table]: a `<tr>` in the slot stands outside `thead`, `tbody` and `tfoot`. The browser puts a `tbody` of its own around such rows, which the server did not send, and a Livewire update then loses rows. Write the rows, with the conditions and loops around them, in `table.body`.');
        }

        if (preg_match_all('/<(?:thead|tbody|tr|th|td)(?=[\s>\/])[^>]*>/i', $ownMarkup, $openingTags) > 0) {
            foreach ($openingTags[0] as $openingTag) {
                if (! str_contains($openingTag, 'data-wk-table-')) {
                    $hasPlainHtmlDescendants = true;
                    break;
                }
            }
        }
    }
    // A caller's `x-ref` belongs to the caller's component. A responsive table sits inside the
    // scroll-shadow root, which would keep it, so the name moves to `x-wk-ref` on the table and
    // the outermost element marks the boundary (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');

    // The table element runs an Alpine component of its own while it sorts, or while it carries
    // the debug warning about plain rows. An `x-model` on it would then take the value of a field
    // in a cell, so it is removed there (Support\UnboundModel).
    if ($alpineSort || $hasPlainHtmlDescendants) {
        \Pushery\WireKit\Support\UnboundModel::drop('table', $attributes);
    }

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // table, so they go on the outermost element (see Support\OuterAttributes). A responsive table
    // sits inside the scroll-shadow frame, so they move there; without the frame the table is
    // outermost and keeps them in its bag.
    [$outerAttributes, $withoutOuterAttributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    if ($responsive) {
        $attributes = $withoutOuterAttributes;
    } else {
        $outerAttributes = new \Illuminate\View\ComponentAttributeBag([]);
    }
@endphp

{{-- Wrap in responsive container for horizontal scroll on narrow screens.
     WCAG 2.1.1 (Keyboard): an `overflow-x-auto` region that actually scrolls
     must be keyboard-reachable, otherwise a keyboard / switch user cannot pan
     to the off-screen columns. The focusable region + accessible name therefore
     apply to every responsive wrapper, not only the sticky-header variant — a
     wide data table with no focusable cells would otherwise be unreachable. `min-w-0`
     lets the wrapper shrink below the table's intrinsic width inside a flex
     parent so the scroll engages instead of the table forcing document
     overflow. --}}
@if($responsive)
{{-- Without the scroll shadows, a table that scrolls sideways would say so with nothing
     but the scrollbar, and on a phone there is no scrollbar until you are already
     dragging: a reader sees a column cut off at the edge and no reason to believe more
     exists. The CSS (`wk-scroll-shadow-start` / `-end`) and the Alpine factory with its
     inline-axis sentinels do the work; this is the wiring. --}}
{{-- `w-full min-w-0`: the flex row inside the scroller has a max-content
     contribution its block ancestors inherit, and a wrapper without an
     explicit minimum resolves `min-width: auto` to that content width, so a wide
     table would push this whole wrapper past a phone-width column. --}}
{{-- `@container/wk-table` makes this frame the thing a column's `hide-below-container`
     measures against. Named, so the columns and a caller's `@…/wk-table:` variants find this
     frame past any container a caller sets inside a cell. A name hides the frame from no
     variant without one: inside the table such a variant asks the nearest container, which is
     this frame whenever it is one. --}}
{{-- The scroller's focus ring is drawn by this frame, on an `::after` laid over the table while
     the scroller has the keyboard focus. A ring the scroller drew itself, as an inset shadow,
     would be painted beneath its own cells: a header cell with a background would cover its top
     edge, a striped or footer row its bottom, a frozen first column its left, and a sticky head
     (`z-10`) its top while the rows scroll. An outline set inward is covered by the sticky head
     the same way. The overlay sits above the sticky head at the height the frozen header cell
     already takes over it, and exists only while the scroller has the focus. --}}
{{-- With `fit`, the frame below takes its width from the table, which a container cannot: an
     element with `container-type: inline-size` takes no width from what it holds. So this element
     is the container a column measures against, as wide as the space just as the frame is without
     `fit`, and the frame inside it, with the shadows and the focus ring, only as wide as the table.
     A caller's `wire:key`, `x-show` and transitions belong to the outermost element, here. --}}
@if($fit)
<div class="{{ $frameContainer }}w-full min-w-0" {{ $outerAttributes }}>
@endif
<div data-wk-ref-scope class="{{ $fit ? $fitFrameWidth : $frameContainer.'w-full' }} relative min-w-0 has-[>[data-wk-table-scroller]:focus-visible]:after:pointer-events-none has-[>[data-wk-table-scroller]:focus-visible]:after:absolute has-[>[data-wk-table-scroller]:focus-visible]:after:inset-0 has-[>[data-wk-table-scroller]:focus-visible]:after:z-20 has-[>[data-wk-table-scroller]:focus-visible]:after:rounded-[inherit] has-[>[data-wk-table-scroller]:focus-visible]:after:ring-[length:var(--ring-wk-width)] has-[>[data-wk-table-scroller]:focus-visible]:after:ring-inset has-[>[data-wk-table-scroller]:focus-visible]:after:ring-[var(--color-wk-ring)]" x-data="wirekitStickyPanelShadows()" @unless($fit) {{ $outerAttributes }} @endunless>
<div
    x-ref="scroller"
    {{-- The scroller is a tab stop, so it needs a focus state a keyboard user can see —
         it is the only handle for panning to columns that are off screen, and without a
         ring the caret lands on it with nothing to show for it. The frame above draws that
         ring, inside the box: an outset ring on an element that is itself a min-width-zero
         flex child adds width outside the border box, which is the one thing this wrapper
         spends its own comment above avoiding. `data-wk-table-scroller` is what the frame
         asks about. --}}
    {{-- Positioned, so the scroller is the containing block for anything a cell places
         absolutely. A visually hidden label is `position: absolute`, and against the wrapper
         outside the scroller it would be neither clipped nor scrolled: it would widen the
         wrapper and every ancestor on a phone. The shadows are siblings of the scroller and keep the
         wrapper as theirs, so they still hold still while the table moves. --}}
    {{-- The block axis scrolls only under a sticky header, the one case with a bounded height.
         Otherwise it is hidden rather than left alone: `overflow-x: auto` turns a `visible`
         block axis into `auto`, and the line boxes of the cells can leave a few pixels of
         overflow under a collapsed-border table. With any overflow on that axis the scroller
         can scroll vertically, and a swipe or a wheel that starts on a row moves it by those
         pixels instead of moving the page. --}}
    data-wk-table-scroller
    {{-- Paper does not scroll: on paper the scroller grows to every row. --}}
    data-wk-print-expand
    class="relative w-full min-w-0 overflow-x-auto wk-scrollbar focus-visible:outline-hidden {{ $stickyHeader ? 'overflow-y-auto' : 'overflow-y-hidden' }}"
    @if($stickyHeaderStyle) style="{{ $stickyHeaderStyle }}" @endif
    {{-- Reachability is unconditional; the landmark is opt-in. `filled()` rather than `??`,
         because `role="region"` with an empty name is not exposed as a landmark at all — an
         interpolated caller value over a record with no title yields exactly that. --}}
    tabindex="0"
    @if(filled($tableLabel)) role="region" aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($tableLabel) }}" @endif
>
{{-- The marks and the table stand in one flex row of their own. `flex` is load-bearing, not
     cosmetic: the marks are block elements, so in a block box they would stack above and below
     the table instead of sitting at its inline edges, and an IntersectionObserver watching them
     would answer a vertical question. The row is as tall as the rows, not as the frame: under a
     sticky header the scroller has a bounded height, and marks only as tall as that leave the
     scrollport once the rows scroll down, which switches both side shadows on over a table that
     fits. --}}
<div class="flex">
{{-- One real pixel each, canceled by a negative margin on the side facing the table.

     The pixel is what the observer needs. A zero-AREA target sitting exactly on the
     scrollport edge is not dependably "intersecting", so at full scroll the trailing
     hint would have no determinate off-state and could stay lit over the end of the
     table — the one moment the component promises it goes away. The margin keeps a
     table that does not overflow from paying for it in width, as the sidebar zones
     and the scope-switcher list do with `-mb-px` / `-mt-px`: 1px of width plus -1px
     of margin is zero net contribution on a `shrink-0` flex item. The observer gets
     its pixel and the reader none.

     The margin is logical, not physical. It has to land on the side facing the table
     so the pixel sits inside the scroll content instead of protruding past its edge,
     and in a table that reads from the right that side is the other one — which `-me-` / `-ms-`
     follow and `-mr-` / `-ml-` would not. --}}
<div x-ref="startSentinel" aria-hidden="true" class="w-px shrink-0 self-stretch -me-px"></div>
@endif
    <table data-wk-prose-skip
        {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
        @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @if(! $responsive) data-wk-ref-scope @endif @endif
        @foreach($tableAttrs as $attr) {{ $attr }} @endforeach
        {{-- Debug-only composition warning. It cannot be an inline console.warn:
             under Alpine's CSP build naming `console` throws while building the
             component, which takes down the very element being warned about.

             An element carries one Alpine component, so where the table is
             already sorting, the message rides along in that factory's config
             rather than claiming a second x-data. --}}
        @php
            $plainHtmlWarning = '[wirekit] table: plain thead/tbody/tr/th/td detected in slot — these inherit no styling (padding, row dividers, stripe, hover). Wrap your rows in the table.head / table.body / table.row / table.th / table.td sub-components. See https://docs.wirekit.app/components/table for the canonical composition.';
        @endphp
        {{-- A stacked table changes the display of its elements, and some browsers then stop
             exposing them as a table, so the roles are written out. `x-wk-table-labels` names each
             cell's column from the header above it; a table outside every Alpine scope gets one
             of its own for it, since a directive outside every scope is never installed. --}}
        @if($stackBelow !== null || $stackBelowContainer !== null)
            @if($stackBelow !== null) data-wk-table-stack="{{ $stackBelow }}" @endif
            @if($stackBelowContainer !== null) data-wk-table-stack-container="{{ $stackBelowContainer }}" @endif
            role="table"
            x-wk-table-labels
            @if(! $alpineSort && ! $hasPlainHtmlDescendants && ! $responsive) x-data @endif
        @endif
        @if($alpineSort)
            x-data="wirekitTableSort({ warning: {{ $hasPlainHtmlDescendants ? \Pushery\WireKit\Support\AlpinePayload::from($plainHtmlWarning) : 'null' }}, locale: {{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\IcuLocale::tag()) }} })"
        @elseif($hasPlainHtmlDescendants)
            x-data="wirekitDevWarning({ message: {{ \Pushery\WireKit\Support\AlpinePayload::from($plainHtmlWarning) }} })"
        @endif
    >
        {{ $slot }}
    </table>
@if($responsive)
{{-- `-ms-px` mirrors the start sentinel: the canceling margin faces the table, so
     this pixel is the last pixel of the scroll content rather than one past it, and
     a scroller at maximum scroll therefore has it fully in view. --}}
<div x-ref="endSentinel" aria-hidden="true" class="w-px shrink-0 self-stretch -ms-px"></div>
</div>
</div>
{{-- aria-hidden: the shadow is an affordance for the eye. A screen reader is told about
     the scroll region by the role and label on the scroller itself. --}}
{{-- With a frozen column nothing scrolls away past the start edge, and a shadow there would
     lie on the one column that never moves, showing through it at every row line. A column frozen
     only below a breakpoint loses the shadow only below that width, which the stylesheet reads
     from the attribute. --}}
@unless($stickyColumn && $stickyColumnBelow === null)
<div aria-hidden="true" x-cloak x-show="startShadow" x-transition.opacity class="wk-scroll-shadow-start" @if($stickyColumnBelow !== null) data-wk-shadow-off-below="{{ $stickyColumnBelow }}" @endif></div>
@endunless
<div aria-hidden="true" x-cloak x-show="endShadow" x-transition.opacity class="wk-scroll-shadow-end"></div>
</div>
@if($fit)
</div>
@endif
@endif
