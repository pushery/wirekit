{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    'scope' => null,
    /*
     * A second row under this one, carrying what `hide-below[-container]` took off the
     * remaining columns.
     *
     * It is a slot on this component rather than a sibling `table.details`. A sibling
     * component reads better at the call site and cannot work: the body's divider on the block
     * axis compiles to a `:where()` over every child but the last, with `border-bottom-width`,
     * so the line
     * between a record and its details belongs to the record row, and a sibling cannot reach
     * backwards to switch it off -- CSS has no previous-sibling combinator. One component
     * emitting both rows owns the border, the `:last-child` arithmetic and the stripe.
     */
    'detailsBelowContainer' => null,
    'detailsBelow' => null,
    'detailsColspan' => null,
    'detailsFor' => null,
])

{{-- The table's `stack-below`: a table that stacks its rows writes its roles out. --}}
@aware([
    'stackBelow' => null,
    'stackBelowContainer' => null,
])

@php
    // `@aware` takes a key from any ancestor that holds it; these are read from the family only
    // (Support\AwareProp).
    $stackBelow = \Pushery\WireKit\Support\AwareProp::read('stackBelow', ['table'], null);
    // A table that stacks by its own width writes the same roles out as one that stacks by the window's.
    $stackBelow = filled($stackBelow) ? $stackBelow : \Pushery\WireKit\Support\AwareProp::read('stackBelowContainer', ['table'], null);

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('table.row', $attributes->getAttributes());

    use Pushery\WireKit\WireKit;

    // `@aware` leaves the key in the bag, so a tag that also wrote it would render it as an attribute.
    $attributes = $attributes->except(['stackBelow', 'stack-below', 'stackBelowContainer', 'stack-below-container']);

    $hasDetails = \Pushery\WireKit\Support\SlotContent::given($details ?? null) && trim((string) $details) !== '';

    $detailsBelowContainer = filled($detailsBelowContainer) ? (string) $detailsBelowContainer : null;
    if ($detailsBelowContainer !== null && ! in_array($detailsBelowContainer, ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl'], true)) {
        WireKit::validateProp('table.row', 'detailsBelowContainer', $detailsBelowContainer, ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl']);
        $detailsBelowContainer = null;
    }

    $detailsBelow = filled($detailsBelow) ? (string) $detailsBelow : null;
    if ($detailsBelow !== null && ! in_array($detailsBelow, ['sm', 'md', 'lg', 'xl', '2xl'], true)) {
        WireKit::validateProp('table.row', 'detailsBelow', $detailsBelow, ['sm', 'md', 'lg', 'xl', '2xl']);
        $detailsBelow = null;
    }

    /*
     * The details row is the inverse of a column's `hide-below`: a column disappears below a
     * size, this appears there. Written out per size because Tailwind reads a literal class
     * name and never an assembled one -- the same reason `table/td.blade.php` spells its
     * ladder out. Every `hidden` comes with `--wk-table-row-display: none` under the same
     * variant: a stacked table gives each row its display from the unlayered stylesheet, which
     * outranks a utility, and reads that property first.
     */
    $detailsHiddenFromContainer = match ($detailsBelowContainer) {
        'sm' => '@sm/wk-table:hidden @sm/wk-table:[--wk-table-row-display:none]',
        'md' => '@md/wk-table:hidden @md/wk-table:[--wk-table-row-display:none]',
        'lg' => '@lg/wk-table:hidden @lg/wk-table:[--wk-table-row-display:none]',
        'xl' => '@xl/wk-table:hidden @xl/wk-table:[--wk-table-row-display:none]',
        '2xl' => '@2xl/wk-table:hidden @2xl/wk-table:[--wk-table-row-display:none]',
        '3xl' => '@3xl/wk-table:hidden @3xl/wk-table:[--wk-table-row-display:none]',
        '4xl' => '@4xl/wk-table:hidden @4xl/wk-table:[--wk-table-row-display:none]',
        '5xl' => '@5xl/wk-table:hidden @5xl/wk-table:[--wk-table-row-display:none]',
        '6xl' => '@6xl/wk-table:hidden @6xl/wk-table:[--wk-table-row-display:none]',
        '7xl' => '@7xl/wk-table:hidden @7xl/wk-table:[--wk-table-row-display:none]',
        default => '',
    };
    $detailsHiddenFromViewport = match ($detailsBelow) {
        'sm' => 'sm:hidden sm:[--wk-table-row-display:none]',
        'md' => 'md:hidden md:[--wk-table-row-display:none]',
        'lg' => 'lg:hidden lg:[--wk-table-row-display:none]',
        'xl' => 'xl:hidden xl:[--wk-table-row-display:none]',
        '2xl' => '2xl:hidden 2xl:[--wk-table-row-display:none]',
        default => '',
    };
    $detailsHiddenFrom = trim($detailsHiddenFromContainer.' '.$detailsHiddenFromViewport);

    /*
     * The two border corrections a details row needs, emitted here so no call site writes them.
     *
     * 1. While the details row is visible it continues its record, so the line between the two
     *    has to go -- and that line is the record's own `border-bottom` from the body's divider.
     * 2. While it is hidden, the divider's `:not(:last-child)` still counts it: a `display: none`
     *    row is a child like any other, so the last record is `:nth-last-child(2)` and keeps a
     *    bottom border with nothing under it. `nth-last-2` is exactly that row.
     *
     * Both are conditioned on the ladder rather than applied flat, so a row whose details are
     * always visible does not silently lose its separator at every width.
     */
    $detailsBorderFixContainer = match ($detailsBelowContainer) {
        'sm' => '@max-sm/wk-table:border-b-0 @sm/wk-table:nth-last-2:border-b-0',
        'md' => '@max-md/wk-table:border-b-0 @md/wk-table:nth-last-2:border-b-0',
        'lg' => '@max-lg/wk-table:border-b-0 @lg/wk-table:nth-last-2:border-b-0',
        'xl' => '@max-xl/wk-table:border-b-0 @xl/wk-table:nth-last-2:border-b-0',
        '2xl' => '@max-2xl/wk-table:border-b-0 @2xl/wk-table:nth-last-2:border-b-0',
        '3xl' => '@max-3xl/wk-table:border-b-0 @3xl/wk-table:nth-last-2:border-b-0',
        '4xl' => '@max-4xl/wk-table:border-b-0 @4xl/wk-table:nth-last-2:border-b-0',
        '5xl' => '@max-5xl/wk-table:border-b-0 @5xl/wk-table:nth-last-2:border-b-0',
        '6xl' => '@max-6xl/wk-table:border-b-0 @6xl/wk-table:nth-last-2:border-b-0',
        '7xl' => '@max-7xl/wk-table:border-b-0 @7xl/wk-table:nth-last-2:border-b-0',
        default => '',
    };
    $detailsBorderFixViewport = match ($detailsBelow) {
        'sm' => 'max-sm:border-b-0 sm:nth-last-2:border-b-0',
        'md' => 'max-md:border-b-0 md:nth-last-2:border-b-0',
        'lg' => 'max-lg:border-b-0 lg:nth-last-2:border-b-0',
        'xl' => 'max-xl:border-b-0 xl:nth-last-2:border-b-0',
        '2xl' => 'max-2xl:border-b-0 2xl:nth-last-2:border-b-0',
        default => '',
    };
    // Neither ladder given: the details row is visible at every width, so the separator between
    // the two halves of one record is always wrong, and the last record is always the
    // second-last child.
    $detailsBorderFixAlways = ($detailsBelowContainer === null && $detailsBelow === null)
        ? 'border-b-0 nth-last-2:border-b-0'
        : '';
    $detailsBorderFix = ! $hasDetails
        ? ''
        : trim($detailsBorderFixContainer.' '.$detailsBorderFixViewport.' '.$detailsBorderFixAlways);

    // Striped and hoverable are read by the stylesheet at the nearest table, through child
    // combinators, as is the tint of a details row behind a striped record, so a row carries
    // only its own classes however long its table is. Only the transition is the row's.
    $classes = WireKit::resolveClasses('table.row', 'base', implode(' ', [
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
    ]), $scope);

    $detailsClasses = WireKit::resolveClasses('table.row', 'details', implode(' ', [
        $detailsHiddenFrom,
    ]), $scope);

    // The span reaches the cell as PHP casts it, and a text that holds no number is reported.
    // A span no integer holds is written as none.
    \Pushery\WireKit\Support\NumericProp::check($detailsColspan, 'table.row', 'detailsColspan', whole: true);
    $detailsColspan = $detailsColspan === null ? null : \Pushery\WireKit\Support\NumericProp::cast($detailsColspan);
@endphp

<tr data-wk-table-row @if(filled($stackBelow)) role="row" @endif @if($detailsBelowContainer !== null) data-wk-table-measures @endif {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, $detailsBorderFix])) }}>
    {{ $slot }}
</tr>

@if($hasDetails)
    {{-- `headers` points at the record's row-header cell, so a screen reader reaching this row
         is told which record it continues. Without it the row is an orphan announcing values
         with no subject. --}}
    {{-- The key is derived, not declared, and the defect it prevents is silent. Livewire pairs
         an unkeyed sibling by position, which is right exactly as long as every record emits one
         details row, always immediately behind itself. A row that carries details beside a row
         that does not breaks that, and both rows still render: only their pairing would be
         wrong, so nothing is red and the screen shows one record's details under another's name.

         A details row belongs to exactly one record, and that record's key is already in the bag,
         so there is nothing for a call site to declare.

         And only that one attribute crosses. Forwarding `$attributes` wholesale would put the
         record row's `class` on this row and overwrite the details classes below, and a `@class`
         on the record would silently start applying to both. --}}
    <tr data-wk-table-details
        @if(filled($attributes->get('wire:key'))) {{ \Pushery\WireKit\Support\MorphKey::attribute($attributes->get('wire:key').'-details') }} @endif
        class="{{ $detailsClasses }}">
        {{-- The marker is what `table`'s debug check reads to tell this cell from a raw `<td>`.
             It follows `data-wk-prose-skip`, which prose reads only as the first attribute. --}}
        <td
            data-wk-table-details-cell
            @if($detailsColspan !== null) colspan="{{ $detailsColspan }}" @endif
            @if(filled($detailsFor)) headers="{{ $detailsFor }}" @endif
            class="px-[var(--padding-wk-x-md)] pb-[var(--padding-wk-y-md)] pt-0 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]"
        >{{ $details }}</td>
    </tr>
@endif
