{{-- optimistic-ui: n/a — query. The wire:click this component emits is a sort: a
     query round trip, not a mutation. We cannot show its result before the server
     answers, because nobody knows the result — only the intent could be
     acknowledged, and that is a different state machine and deliberately out of
     scope. --}}
@props([
    'sortable' => false,
    'sortDirection' => null, // null | 'asc' | 'desc' — current sort state (Livewire mode)
    'column' => null, // column identifier for Alpine sort mode (pairs with table alpine-sort)
    // Livewire-sort mode only: the wire:click method call for a keyboard-operable
    // sort button, e.g. "sortBy('name')". When set, the header label + indicator
    // are wrapped in a <button wire:click> so the sort is reachable by keyboard
    // (WCAG 2.1.1) — the plain <th> click on a cursor-pointer cell is mouse-only.
    // Null keeps a static <span> (the developer supplies their own control
    // via $attributes). Ignored in
    // Alpine-sort mode (the `column` prop already renders its own button model).
    'sortAction' => null,
    // start | center | end, which follow the direction of the page, or left | right, which name a
    // physical side whatever the direction.
    'align' => 'start',
    'scope' => null,
    // HTML <th scope> attribute — 'col' (default) for a column header, 'row' for a
    // per-row header cell (WCAG 1.3.1: a row-header cell identifies its data row).
    // Distinct from the `scope` prop above, which is WireKit's token-scope override —
    // overloading that would break scoped theming for the 200+ components that share it.
    'headerScope' => 'col',
    // sm | md | lg | xl | 2xl — hide this column below that breakpoint; its cells take the same value.
    'hideBelow' => null,
    // Hide the column below a width of the table, not of the window.
    //
    // `hideBelow` asks the viewport, and beside a sidebar that is the wrong question: in an
    // app shell the table can have less room at a 1024px viewport than at 768px, because the
    // sidebar steps beside the content at `lg`, so a column that appears at `md` appears
    // exactly where the table has least room.
    //
    // The scale is the container scale and it is not the viewport one. Tailwind's container
    // sizes are their own ladder: `3xl` here is 48rem of table width, where `hide-below="md"`
    // is 48rem of window. Same numbers, different subject — so the two props are deliberately
    // not interchangeable and a call site should pick one.
    //
    // The container is named (`@container/wk-table` on the table's frame), so the column asks the
    // frame even where a cell holds a container of the caller's own. A name does not hide the
    // frame from a variant without one: inside the table such a variant asks the nearest
    // container, and that is the frame whenever the frame is one.
    'hideBelowContainer' => null,
    // The window width from which `hideBelowContainer` applies: sm | md | lg | xl | 2xl. Below it the
    // column keeps its place, and the table scrolls in its own frame. A list that may scroll on a
    // phone but not on a desk takes `hide-below-container="5xl"` with this at `xl`: the column gives
    // way only in a window of 80rem and up. `table.stand-in` shows what stands in for it, there.
    'hideBelowContainerFrom' => null,
    // Let a long header break instead of holding its column as wide as the longest word.
    //
    // A column header is `whitespace-nowrap` by default, and that is right for the usual
    // one-word head. It is wrong for a column whose name is long and whose content is not:
    // a permissions table with heads like "Nutzungsbedingungen" over icons that need 16px
    // holds each column at the width of its word, and the table runs past its frame rather
    // than the heads taking two lines.
    //
    // `wrap` breaks anywhere, which is what a long compound over a narrow icon column needs.
    // `wrap="words"` breaks only between words and evens the lines up: over a column of numbers
    // there is nothing to hold the column wider than a digit, and a head that may break anywhere
    // fell to that width ("Line / s", "to 2 / %"). Between words, the longest word is the floor.
    'wrap' => false,
    // Turn the label on its side, reading from bottom to top on one line.
    //
    // For a column whose name is long and whose values are a mark or a glyph, next to a column
    // that takes the rest of the width, such as a user list with one column per legal text.
    // `wrap` cannot help there, since
    // the wide column claims everything the heads give up and they fall to one letter per line.
    // A turned head is as wide as one line of text in any language, and the row grows instead.
    //
    // Every head in that row then stands on the row's floor (the stylesheet does that, from the
    // row), and a sort indicator stays upright under the label. A turned head is one line, so it
    // outranks `wrap`.
    'sideways' => false,
    // The type of the head: `header` (the default), the size and weight of a column head, or
    // `cell`, the size and weight of a body cell. A row header (`headerScope="row"`) is often a
    // value of its row, a product name or a budget, and reads as one with `cell`. It changes the
    // type alone: the scope, the alignment and the responsive hiding stay what the other props say.
    'variant' => 'header', // header | cell
    // The help of a column: the question mark a `label` shows beside a field, beside the head, with
    // this text in its tooltip. It stands beside a sort button and never inside it, so its click
    // opens the help without sorting, and the button's name stays the head.
    'help' => null,
    // The id of a hidden copy of `help`, which a field in each row of the column lists in its
    // `aria-describedby`. Without it the help is the tooltip alone.
    'helpId' => null,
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
    \Pushery\WireKit\WireKit::warnUnknownProps('table.th', $attributes->getAttributes());

    // An unknown `headerScope` is reported (Support\StrictnessGate) and renders as `col`; a bound
    // `null` or empty string is `col` without a word.
    $headerScope = \Pushery\WireKit\WireKit::validateProp('table.th', 'headerScope', \Pushery\WireKit\Support\NumericProp::text($headerScope ?: 'col'), ['col', 'row', 'colgroup', 'rowgroup']);

    // No `sortDirection`, or one of these. An unknown one is reported (Support\StrictnessGate) and
    // leaves the sortDirection unset, as no `sortDirection` does, rather than taking the first of
    // the list.
    $sortDirection = filled($sortDirection) ? \Pushery\WireKit\Support\NumericProp::text($sortDirection) : null;
    if ($sortDirection !== null && \Pushery\WireKit\WireKit::validateProp('table.th', 'sortDirection', $sortDirection, ['asc', 'desc']) !== $sortDirection) {
        $sortDirection = null;
    }

    // `true`, `false` or `words`. Another word is reported (Support\StrictnessGate) and wraps as
    // `true` does; a word such as `yes` or `0` reads as the switch it names.
    if (is_string($wrap) && trim($wrap) !== '' && \Pushery\WireKit\Support\BooleanProp::orNull($wrap) === null) {
        $wrap = \Pushery\WireKit\WireKit::validateProp('table.th', 'wrap', $wrap, ['true', 'false', 'words']);
    }

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // `@aware` leaves the key in the bag, so a tag that also wrote it would render it as an attribute.
    $attributes = $attributes->except(['stackBelow', 'stack-below', 'stackBelowContainer', 'stack-below-container']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $sortable = BooleanProp::from($sortable, false, 'table.th', 'sortable');
    $sideways = BooleanProp::from($sideways, false, 'table.th', 'sideways');

    // Alignment maps to text-* utilities. An unknown value is reported through the strictness gate
    // and, where the gate does not throw, aligns to the start of the line.
    $align = filled($align) ? WireKit::validateProp('table.th', 'align', (string) $align, ['start', 'center', 'end', 'left', 'right']) : 'start';

    $alignClass = match ($align) {
        'center' => 'text-center',
        'end' => 'text-end',
        'left' => 'text-left',
        'right' => 'text-right',
        default => 'text-start',
    };

    // The size and weight of a column head, or of a body cell with `variant="cell"`: the same two
    // utilities `table.td` sets. An unknown value is reported through the strictness gate and,
    // where the gate does not throw, keeps the head's type.
    $variant = filled($variant) ? WireKit::validateProp('table.th', 'variant', (string) $variant, ['header', 'cell']) : 'header';
    $typeClasses = $variant === 'cell'
        ? 'font-[number:var(--font-wk-body-weight)] text-[length:var(--text-wk-md)]'
        : 'font-[number:var(--font-wk-heading-weight)] text-[length:var(--text-wk-sm)]';

    // The same alignment as a flex justification, for the sort-action button: it is
    // `w-full` so its hit area covers the cell, and a full-width flex container
    // ignores the cell's text-align — the label would snap to the start of a numeric
    // column aligned to the end without this.
    $justifyClass = match ($align) {
        'center' => 'justify-center',
        'end', 'right' => 'justify-end',
        default => 'justify-start',
    };

    // A turned head lays the sort button out as a column: the label, then the indicator under
    // it, upright, so its arrow still points the way the order runs. Across the column the pair
    // follows `align`, as a label does in any head.
    $sortLayout = $sideways
        ? 'flex-col justify-end gap-[var(--gap-wk-xs)] '.match ($align) {
            'center' => 'items-center',
            'end', 'right' => 'items-end',
            default => 'items-start',
        }
        : 'items-center gap-[var(--gap-wk-xs)] '.$justifyClass;

    // The label itself. Only the text turns; the indicator beside it in the markup below is
    // outside this span, which is what keeps it upright.
    $label = $sideways
        ? new \Illuminate\Support\HtmlString('<span class="wk-sideways">'.$slot.'</span>')
        : $slot;

    // The column's help, named by the head as the page shows it. Its click goes no further than
    // the help: a head that sorts on a click of its own, a `wire:click` on the cell, would sort
    // otherwise. A click reports the column as the field it explains.
    $helpPartial = filled($help) ? [
        'helpText' => $help,
        'helpName' => \Pushery\WireKit\Support\SlotContent::plain($slot),
        'helpId' => filled($helpId) ? (string) $helpId : null,
        'helpField' => (string) ($column ?? ''),
        'helpStopsClick' => true,
    ] : null;

    // The stand-ins of columns that gave way stand below the head, never inside its sort button: a
    // stand-in that sorts is a button of its own, and a button inside a button is not HTML.
    $hasStandIns = \Pushery\WireKit\Support\SlotContent::given($standIns ?? null) && trim((string) $standIns) !== '';

    // A sort button fills its cell, so its box is the cell. With help, the button and the help are
    // two boxes on one line, placed by the cell's text-align like any head: the button takes the
    // start padding, the help stands one gap after it, as beside a field's label, and the cell
    // keeps its end padding past the help. On paper the button gives up its box and the print
    // rules pad the cell on both sides, which draws the same head. A turned head keeps its
    // full-width button and takes the help under it, across the cell where its label stands.
    $helpBeside = $helpPartial !== null && ! $sideways;
    $sortButtonBox = $helpBeside ? 'inline-flex align-middle' : 'flex w-full';
    $helpBesideBox = 'inline-flex align-middle ps-[var(--gap-wk-xs)]'.($hasStandIns ? ' pe-[var(--padding-wk-x-md)]' : '');
    $helpItems = match ($align) {
        'center' => 'items-center',
        'end', 'right' => 'items-end',
        default => 'items-start',
    };

    // Read before the class builder so a row header can drop the column-header look.
    $isRowHeader = $headerScope === 'row';

    // A row header labels its own data row (WCAG 1.3.1) and reads as a heading
    // for that row — not as a column header. The muted, nowrap column-header
    // treatment made a row header render small, greyed-out and clipped; it now
    // uses the regular text color and is allowed to wrap.
    // `words` is its own mode; any other value is the boolean it always was.
    $wrapWords = $wrap === 'words';
    $wrap = $wrapWords || BooleanProp::from($wrap, false);

    /*
     * `whitespace-normal` is emitted explicitly rather than by leaving `nowrap` off: two Tailwind
     * utilities for one property are decided by their order in the generated stylesheet, not by
     * the order in the attribute, so a developer's own `class="whitespace-normal"` does not
     * reliably win.
     *
     * `[overflow-wrap:anywhere]` comes with the wrap, the same pairing `button`'s `wrap-label`
     * ships and for the same reason: `whitespace-normal` only permits a break at a space or a
     * hyphen, and a long compound noun has neither. Without it the head stays exactly as wide
     * as its longest word.
     *
     * Deliberately not the `hyphens` utility. It depends on a dictionary the browser may not
     * have — Chromium ships hyphenation as a downloadable component on Linux. A break rule that works everywhere beats a
     * prettier one that is a different rule in CI than on a laptop.
     *
     * The utility is described rather than spelled: Tailwind scans raw files, so naming a
     * class in a comment would compile a utility nothing uses.
     */
    $scopeText = $isRowHeader
        ? 'text-[color:var(--color-wk-text)]'
        : 'text-[color:var(--color-wk-text-muted)] '.match (true) {
            $wrapWords => 'whitespace-normal wk-lines-balanced',
            $wrap => 'whitespace-normal [overflow-wrap:anywhere]',
            default => 'whitespace-nowrap',
        };

    // Whenever a sort <button> renders, the padding moves onto it instead of sitting
    // on the cell (see both buttons below). Left on the cell, it would leave the button
    // a target only as tall as its text inside a taller cell whose padding does nothing,
    // under the 24px WCAG 2.5.8 (AA) minimum.
    //
    // Padding on the button rather than duplicated onto it: growing the button with
    // `py` + a matching negative `my` reads like it should keep the row height, and
    // it does not. An inline-flex child grows the line box, so the cell's own padding
    // lands on top of the taller box. Moving the padding keeps the cell exactly as
    // tall and keeps the whole cell clickable.
    //
    // The gate is "does a button render", not "which sort mode is this": both modes
    // render one (Alpine-sort binds `@click`, Livewire-sort binds `wire:click`), so
    // the relocated padding always has something to land on. A gate on a narrower
    // condition would strip the padding from a header that renders no button, and
    // collapse it under the floor the relocation exists to reach.
    $padOnButton = $sortable && ($column !== null || $sortAction !== null);
    // With stand-ins the cell pads nothing, so each stand-in button reaches its edges as the button
    // of the head does. A label that is no button then pads itself.
    $padsLabel = $hasStandIns && ! $padOnButton;
    $cellPadding = match (true) {
        $padOnButton => $helpBeside && ! $hasStandIns ? 'pe-[var(--padding-wk-x-md)]' : '',
        $hasStandIns => '',
        default => 'px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-md)]',
    };

    // `hideBelow` takes a column off a narrow screen. The classes are written out per breakpoint
    // because Tailwind reads literal class names and never an assembled one, and a `max-*` variant
    // hides only below the breakpoint, so above it the cell keeps the display the table gives it
    // instead of one this component would have to restate. The header and every cell of the column
    // take the same value: a header hidden without its cells, or cells without their header, would
    // put every value under the wrong heading. An unknown value is reported through the strictness
    // gate and, where the gate does not throw, hides nothing.
    //
    // Every `hidden` here comes with `--wk-table-cell-display: none` under the same variant. A
    // stacked table gives each cell its display from the stylesheet, which is unlayered and so
    // outranks a utility, and that rule reads the property before it falls back to its own display.
    $hideBelow = filled($hideBelow) ? (string) $hideBelow : null;
    if ($hideBelow !== null && ! in_array($hideBelow, ['sm', 'md', 'lg', 'xl', '2xl'], true)) {
        WireKit::validateProp('table.th', 'hideBelow', $hideBelow, ['sm', 'md', 'lg', 'xl', '2xl']);
        $hideBelow = null;
    }
    $hideClasses = match ($hideBelow) {
        'sm' => 'max-sm:hidden max-sm:[--wk-table-cell-display:none]',
        'md' => 'max-md:hidden max-md:[--wk-table-cell-display:none]',
        'lg' => 'max-lg:hidden max-lg:[--wk-table-cell-display:none]',
        'xl' => 'max-xl:hidden max-xl:[--wk-table-cell-display:none]',
        '2xl' => 'max-2xl:hidden max-2xl:[--wk-table-cell-display:none]',
        default => '',
    };

    /*
     * The container variant, written out per size for the same reason the viewport one is:
     * Tailwind reads a literal class name and never an assembled one.
     *
     * Appended rather than replacing: a column may legitimately answer both questions, and
     * `hidden` from either one wins on its own.
     */
    $hideBelowContainer = filled($hideBelowContainer) ? (string) $hideBelowContainer : null;
    if ($hideBelowContainer !== null && ! in_array($hideBelowContainer, ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl'], true)) {
        WireKit::validateProp('table.th', 'hideBelowContainer', $hideBelowContainer, ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl']);
        $hideBelowContainer = null;
    }
    /*
     * From a window width up only: the container question asked behind a viewport one, every pair
     * written out for the same reason. Without `hideBelowContainer` there is nothing to ask it of,
     * and the prop is reported.
     */
    $hideBelowContainerFrom = filled($hideBelowContainerFrom) ? (string) $hideBelowContainerFrom : null;
    if ($hideBelowContainerFrom !== null && ! in_array($hideBelowContainerFrom, ['sm', 'md', 'lg', 'xl', '2xl'], true)) {
        WireKit::validateProp('table.th', 'hideBelowContainerFrom', $hideBelowContainerFrom, ['sm', 'md', 'lg', 'xl', '2xl']);
        $hideBelowContainerFrom = null;
    }
    if ($hideBelowContainerFrom !== null && $hideBelowContainer === null) {
        \Pushery\WireKit\Support\StrictnessGate::reject('table.th', 'hideBelowContainerFrom', $hideBelowContainerFrom, 'a header with hideBelowContainer', '');
        $hideBelowContainerFrom = null;
    }
    $hideClasses = trim($hideClasses.' '.($hideBelowContainerFrom === null ? match ($hideBelowContainer) {
        'sm' => '@max-sm/wk-table:hidden @max-sm/wk-table:[--wk-table-cell-display:none]',
        'md' => '@max-md/wk-table:hidden @max-md/wk-table:[--wk-table-cell-display:none]',
        'lg' => '@max-lg/wk-table:hidden @max-lg/wk-table:[--wk-table-cell-display:none]',
        'xl' => '@max-xl/wk-table:hidden @max-xl/wk-table:[--wk-table-cell-display:none]',
        '2xl' => '@max-2xl/wk-table:hidden @max-2xl/wk-table:[--wk-table-cell-display:none]',
        '3xl' => '@max-3xl/wk-table:hidden @max-3xl/wk-table:[--wk-table-cell-display:none]',
        '4xl' => '@max-4xl/wk-table:hidden @max-4xl/wk-table:[--wk-table-cell-display:none]',
        '5xl' => '@max-5xl/wk-table:hidden @max-5xl/wk-table:[--wk-table-cell-display:none]',
        '6xl' => '@max-6xl/wk-table:hidden @max-6xl/wk-table:[--wk-table-cell-display:none]',
        '7xl' => '@max-7xl/wk-table:hidden @max-7xl/wk-table:[--wk-table-cell-display:none]',
        default => '',
    } : match ($hideBelowContainerFrom.' '.$hideBelowContainer) {
        'sm sm' => 'sm:@max-sm/wk-table:hidden sm:@max-sm/wk-table:[--wk-table-cell-display:none]',
        'sm md' => 'sm:@max-md/wk-table:hidden sm:@max-md/wk-table:[--wk-table-cell-display:none]',
        'sm lg' => 'sm:@max-lg/wk-table:hidden sm:@max-lg/wk-table:[--wk-table-cell-display:none]',
        'sm xl' => 'sm:@max-xl/wk-table:hidden sm:@max-xl/wk-table:[--wk-table-cell-display:none]',
        'sm 2xl' => 'sm:@max-2xl/wk-table:hidden sm:@max-2xl/wk-table:[--wk-table-cell-display:none]',
        'sm 3xl' => 'sm:@max-3xl/wk-table:hidden sm:@max-3xl/wk-table:[--wk-table-cell-display:none]',
        'sm 4xl' => 'sm:@max-4xl/wk-table:hidden sm:@max-4xl/wk-table:[--wk-table-cell-display:none]',
        'sm 5xl' => 'sm:@max-5xl/wk-table:hidden sm:@max-5xl/wk-table:[--wk-table-cell-display:none]',
        'sm 6xl' => 'sm:@max-6xl/wk-table:hidden sm:@max-6xl/wk-table:[--wk-table-cell-display:none]',
        'sm 7xl' => 'sm:@max-7xl/wk-table:hidden sm:@max-7xl/wk-table:[--wk-table-cell-display:none]',
        'md sm' => 'md:@max-sm/wk-table:hidden md:@max-sm/wk-table:[--wk-table-cell-display:none]',
        'md md' => 'md:@max-md/wk-table:hidden md:@max-md/wk-table:[--wk-table-cell-display:none]',
        'md lg' => 'md:@max-lg/wk-table:hidden md:@max-lg/wk-table:[--wk-table-cell-display:none]',
        'md xl' => 'md:@max-xl/wk-table:hidden md:@max-xl/wk-table:[--wk-table-cell-display:none]',
        'md 2xl' => 'md:@max-2xl/wk-table:hidden md:@max-2xl/wk-table:[--wk-table-cell-display:none]',
        'md 3xl' => 'md:@max-3xl/wk-table:hidden md:@max-3xl/wk-table:[--wk-table-cell-display:none]',
        'md 4xl' => 'md:@max-4xl/wk-table:hidden md:@max-4xl/wk-table:[--wk-table-cell-display:none]',
        'md 5xl' => 'md:@max-5xl/wk-table:hidden md:@max-5xl/wk-table:[--wk-table-cell-display:none]',
        'md 6xl' => 'md:@max-6xl/wk-table:hidden md:@max-6xl/wk-table:[--wk-table-cell-display:none]',
        'md 7xl' => 'md:@max-7xl/wk-table:hidden md:@max-7xl/wk-table:[--wk-table-cell-display:none]',
        'lg sm' => 'lg:@max-sm/wk-table:hidden lg:@max-sm/wk-table:[--wk-table-cell-display:none]',
        'lg md' => 'lg:@max-md/wk-table:hidden lg:@max-md/wk-table:[--wk-table-cell-display:none]',
        'lg lg' => 'lg:@max-lg/wk-table:hidden lg:@max-lg/wk-table:[--wk-table-cell-display:none]',
        'lg xl' => 'lg:@max-xl/wk-table:hidden lg:@max-xl/wk-table:[--wk-table-cell-display:none]',
        'lg 2xl' => 'lg:@max-2xl/wk-table:hidden lg:@max-2xl/wk-table:[--wk-table-cell-display:none]',
        'lg 3xl' => 'lg:@max-3xl/wk-table:hidden lg:@max-3xl/wk-table:[--wk-table-cell-display:none]',
        'lg 4xl' => 'lg:@max-4xl/wk-table:hidden lg:@max-4xl/wk-table:[--wk-table-cell-display:none]',
        'lg 5xl' => 'lg:@max-5xl/wk-table:hidden lg:@max-5xl/wk-table:[--wk-table-cell-display:none]',
        'lg 6xl' => 'lg:@max-6xl/wk-table:hidden lg:@max-6xl/wk-table:[--wk-table-cell-display:none]',
        'lg 7xl' => 'lg:@max-7xl/wk-table:hidden lg:@max-7xl/wk-table:[--wk-table-cell-display:none]',
        'xl sm' => 'xl:@max-sm/wk-table:hidden xl:@max-sm/wk-table:[--wk-table-cell-display:none]',
        'xl md' => 'xl:@max-md/wk-table:hidden xl:@max-md/wk-table:[--wk-table-cell-display:none]',
        'xl lg' => 'xl:@max-lg/wk-table:hidden xl:@max-lg/wk-table:[--wk-table-cell-display:none]',
        'xl xl' => 'xl:@max-xl/wk-table:hidden xl:@max-xl/wk-table:[--wk-table-cell-display:none]',
        'xl 2xl' => 'xl:@max-2xl/wk-table:hidden xl:@max-2xl/wk-table:[--wk-table-cell-display:none]',
        'xl 3xl' => 'xl:@max-3xl/wk-table:hidden xl:@max-3xl/wk-table:[--wk-table-cell-display:none]',
        'xl 4xl' => 'xl:@max-4xl/wk-table:hidden xl:@max-4xl/wk-table:[--wk-table-cell-display:none]',
        'xl 5xl' => 'xl:@max-5xl/wk-table:hidden xl:@max-5xl/wk-table:[--wk-table-cell-display:none]',
        'xl 6xl' => 'xl:@max-6xl/wk-table:hidden xl:@max-6xl/wk-table:[--wk-table-cell-display:none]',
        'xl 7xl' => 'xl:@max-7xl/wk-table:hidden xl:@max-7xl/wk-table:[--wk-table-cell-display:none]',
        '2xl sm' => '2xl:@max-sm/wk-table:hidden 2xl:@max-sm/wk-table:[--wk-table-cell-display:none]',
        '2xl md' => '2xl:@max-md/wk-table:hidden 2xl:@max-md/wk-table:[--wk-table-cell-display:none]',
        '2xl lg' => '2xl:@max-lg/wk-table:hidden 2xl:@max-lg/wk-table:[--wk-table-cell-display:none]',
        '2xl xl' => '2xl:@max-xl/wk-table:hidden 2xl:@max-xl/wk-table:[--wk-table-cell-display:none]',
        '2xl 2xl' => '2xl:@max-2xl/wk-table:hidden 2xl:@max-2xl/wk-table:[--wk-table-cell-display:none]',
        '2xl 3xl' => '2xl:@max-3xl/wk-table:hidden 2xl:@max-3xl/wk-table:[--wk-table-cell-display:none]',
        '2xl 4xl' => '2xl:@max-4xl/wk-table:hidden 2xl:@max-4xl/wk-table:[--wk-table-cell-display:none]',
        '2xl 5xl' => '2xl:@max-5xl/wk-table:hidden 2xl:@max-5xl/wk-table:[--wk-table-cell-display:none]',
        '2xl 6xl' => '2xl:@max-6xl/wk-table:hidden 2xl:@max-6xl/wk-table:[--wk-table-cell-display:none]',
        '2xl 7xl' => '2xl:@max-7xl/wk-table:hidden 2xl:@max-7xl/wk-table:[--wk-table-cell-display:none]',
        default => '',
    }));

    // Base th styling — heading weight, scope-aware text, compact-aware padding
    // via table[data-wk-compact] selector
    $classes = WireKit::resolveClasses('table.th', 'base', implode(' ', [
        $cellPadding,
        $typeClasses,
        $scopeText,
        $alignClass,
        $hideClasses,
        // Each switch is read at the nearest table, through child combinators: a table in one of
        // this table's cells is a descendant of it as well, and keeps its own switches. The parser
        // always puts a row in a section and a cell in a row, so the path is exact.
        // Compact variant: reduce vertical padding
        $padOnButton || $hasStandIns ? '' : '[table[data-wk-compact]>*>tr>&]:py-[var(--padding-wk-y-sm)]',
        // The frozen first column is not written here: the stylesheet freezes the first cell of
        // every row of a table with `sticky-column`, gives the head's the layer above the sticky
        // header and the subtle surface, caps the column and lets its label wrap.
        // Sortable headers get the hover color; the pointer cursor goes wherever the
        // click target actually is. `$padOnButton` rather than `$sortAction` alone: with a
        // button present the button is the target and carries its own cursor-pointer, and
        // it fills the cell, so repeating the pointer on the <th> would either duplicate it
        // or — where the button did not reach the cell edges — advertise a pointer over a
        // dead zone. A sortable header with no button (Livewire-sort without `sortAction`,
        // where the developer supplies the control) keeps the pointer on the cell.
        $padOnButton ? 'select-none hover:text-[color:var(--color-wk-text)]' : '',
    ]), $scope);

    // ARIA: sortable columns expose their current sort state.
    //
    // `$sortable` alone is not a sortable column. Both operable shapes need something to
    // sort by — Alpine mode needs `column`, Livewire mode needs `sortAction` — and with
    // neither the header would render `aria-sort="none"`, a cursor-pointer and a hover state
    // while emitting no button at all. That is the precise combination WCAG 2.1.1 is about:
    // the cell announces a sort order and a keyboard or switch user can hear it and never
    // change it, while the pointer affordance says they should be able to.
    //
    // `$padOnButton` already computes exactly this condition for a layout reason; it is
    // reused rather than recomputed so the two cannot drift apart.
    $ariaSort = match ($sortDirection) {
        'asc' => 'ascending',
        'desc' => 'descending',
        default => $padOnButton ? 'none' : null,
    };

    // A stand-in that sorts in the default slot of a head that sorts stands inside its button, and
    // the browser cannot nest the two.
    if ($padOnButton && config('app.debug') && str_contains((string) $slot, 'data-wk-sort-stand-in')) {
        \Pushery\WireKit\Support\StrictnessGate::warnOncePerView('table.th', 'WireKit [table.th]: a `table.stand-in` that sorts stands in the default slot of a head that sorts, a button inside the button of that head, which HTML cannot nest. Write it in the `standIns` slot of the head, which stands below its button.');
    }

    // The box around a label that pads itself, and the box of the stand-ins, as markup that is
    // empty without stand-ins, so a head without them adds no element.
    $labelBoxOpen = $padsLabel ? '<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('block px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-md)] [table[data-wk-compact]>*>tr>th>&]:py-[var(--padding-wk-y-sm)]')).'">' : '';
    $labelBoxClose = $padsLabel ? '</span>' : '';
    // Each stand-in on a line of its own, its button as wide as the cell and its label where the
    // column is aligned.
    $standInsBox = $hasStandIns
        ? '<span data-wk-th-stand-ins class="'.e(\Pushery\WireKit\Support\CompactClasses::map(trim('flex flex-col [&_button]:w-full '.match ($align) {
            'center' => '[&_button]:justify-center',
            'end', 'right' => '[&_button]:justify-end',
            default => '',
        }))).'">'.$standIns.'</span>'
        : '';

    // With help or stand-ins inside it, a head's name from content would end in their words, which a
    // screen reader then reads with every cell of the column.
    $headName = $helpPartial !== null || $hasStandIns ? \Pushery\WireKit\Support\SlotContent::plain($slot) : '';
@endphp

<th
    scope="{{ $headerScope }}"
    data-wk-table-th
    {{-- The table reads this marker to know that something inside measures its frame. --}}
    @if($hideBelowContainer !== null) data-wk-table-measures @endif
    {{-- Stacked, each cell of the column is named by this header, by its words as the page
         shows them, without the state a sort button adds for a screen reader alone. --}}
    @if(filled($stackBelow))
        role="{{ $headerScope === 'row' || $headerScope === 'rowgroup' ? 'rowheader' : 'columnheader' }}"
        data-wk-th-label="{{ \Pushery\WireKit\Support\SlotContent::plain($slot) }}"
    @endif
    {{-- A head names the cells of its column, and with help or stand-ins inside it its name from
         content would end in theirs, which a screen reader then reads with every cell. Named by its
         own words instead, unless the caller names it. --}}
    @if($headName !== '' && ! $attributes->has('aria-label') && ! $attributes->has('aria-labelledby'))
        aria-label="{{ $headName }}"
    @endif
    @if($column) data-wk-sort-column="{{ $column }}" @endif
    @if($sortable && $column)
        {{-- Alpine sort mode: bind aria-sort to parent wirekitTableSort state. The click
             lives on the <button> below, not here — a cursor-pointer cell with an @click
             is mouse-only, and this cell announces its sort state, so a keyboard or switch
             user could hear the order and never be able to change it (WCAG 2.1.1).

             Only a table with `alpine-sort` sets that state, so every expression of this
             mode reads it through `$data` and calls it only where it is there: a bare name
             that finds no scope throws inside any Alpine scope around the table, a Livewire
             component's included. Without it the head reads as unsorted. The marker lets a
             table without `alpine-sort` find the head in its slot and report it. --}}
        data-wk-alpine-sort
        :aria-sort="$data.getSortDirection && $data.getSortDirection({{ \Pushery\WireKit\Support\AlpinePayload::string($column) }}) === 'asc' ? 'ascending' : $data.getSortDirection && $data.getSortDirection({{ \Pushery\WireKit\Support\AlpinePayload::string($column) }}) === 'desc' ? 'descending' : 'none'"
    @elseif($ariaSort)
        aria-sort="{{ $ariaSort }}"
    @endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    @wirekitLast($sortable && $column)
        {{-- Alpine sort mode. The click sits on a real <button>, the same shape the
             Livewire-sort branch below uses, so the sort is operable by keyboard and by
             switch — a native button activates on Enter and Space with no key handler of
             our own, which is why this is a button rather than a tabindex + @keydown on
             the cell. It carries the cell's relocated padding so its box is the cell (the
             24px AA target on both axes, no inert cell area); `w-full` plus a justify
             matching the column alignment keeps the label exactly where the text-align
             put it; and the focus ring is inset because the table's scroll wrapper
             (`overflow-x-auto`, which computes `overflow-y: auto`) would clip an outset
             ring on the header row. The direction indicator stays reactive via x-show.
             `wk-table-sort` gives it the 44px height floor of a button on a coarse pointer
             and inside `data-wk-touch`, which a plain button with this padding never reaches. --}}
        <button
            type="button"
            @click="$data.sortBy && $data.sortBy({{ \Pushery\WireKit\Support\AlpinePayload::string($column) }})"
            class="{{ $sortButtonBox }} {{ $sortLayout }} {{ $helpBeside ? 'ps-[var(--padding-wk-x-md)]' : 'px-[var(--padding-wk-x-md)]' }} py-[var(--padding-wk-y-md)] [table[data-wk-compact]>*>tr>th>&]:py-[var(--padding-wk-y-sm)] hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)] rounded-[var(--radius-wk-sm)] cursor-pointer wk-table-sort"
        >
            {{ $label }}
            <svg x-show="$data.getSortDirection && $data.getSortDirection({{ \Pushery\WireKit\Support\AlpinePayload::string($column) }}) === 'asc'" x-cloak aria-hidden="true" class="h-3 w-3" viewBox="0 0 12 12" fill="currentColor"><path d="M6 3L2 8h8L6 3z"/></svg>
            <svg x-show="$data.getSortDirection && $data.getSortDirection({{ \Pushery\WireKit\Support\AlpinePayload::string($column) }}) === 'desc'" x-cloak aria-hidden="true" class="h-3 w-3" viewBox="0 0 12 12" fill="currentColor"><path d="M6 9L2 4h8L6 9z"/></svg>
            <svg x-show="! ($data.getSortDirection && $data.getSortDirection({{ \Pushery\WireKit\Support\AlpinePayload::string($column) }}))" aria-hidden="true" class="h-3 w-3 opacity-40" viewBox="0 0 12 12" fill="currentColor"><path d="M6 2L3 5h6L6 2zM6 10L3 7h6L6 10z"/></svg>
        </button>@if($helpBeside)<span class="{{ $helpBesideBox }}">@include('wirekit::components.partials.field-help', $helpPartial)</span>@elseif($helpPartial !== null)<span class="flex {{ $justifyClass }} px-[var(--padding-wk-x-md)] pb-[var(--padding-wk-y-md)]">@include('wirekit::components.partials.field-help', $helpPartial)</span>@endif
    {!! $standInsBox !!}@elseif($sortable)
        {{-- Livewire sort mode. With `sortAction`, the label + indicator sit in a
             keyboard-operable <button wire:click> (WCAG 2.1.1 — the cursor-pointer
             cell alone is mouse-only); the button carries the focus ring, aria-sort
             stays on the <th>. Without it, the label renders in a static <span>.
             The direction indicator is shared between both shapes. --}}
        @php
            $sortIndicator = match ($sortDirection) {
                'asc' => '<svg aria-hidden="true" class="'.e(\Pushery\WireKit\Support\CompactClasses::map('h-3 w-3')).'" viewBox="0 0 12 12" fill="currentColor"><path d="M6 3L2 8h8L6 3z"/></svg>',
                'desc' => '<svg aria-hidden="true" class="'.e(\Pushery\WireKit\Support\CompactClasses::map('h-3 w-3')).'" viewBox="0 0 12 12" fill="currentColor"><path d="M6 9L2 4h8L6 9z"/></svg>',
                default => '<svg aria-hidden="true" class="'.e(\Pushery\WireKit\Support\CompactClasses::map('h-3 w-3 opacity-40')).'" viewBox="0 0 12 12" fill="currentColor"><path d="M6 2L3 5h6L6 2zM6 10L3 7h6L6 10z"/></svg>',
            };
        @endphp
        @if($sortAction)
            {{-- The button carries the cell's padding (the `$padOnButton` branch
                 above drops it from the <th>), so its box is the cell: the target
                 reaches the 24px AA minimum on both axes and no part of the cell is
                 inert. `w-full` + a justify matching the column's alignment keeps
                 the label exactly where the text-align put it.

                 ring-inset because the box now reaches the cell's edges, and the
                 table's scroll wrapper (`overflow-x-auto`, which computes
                 `overflow-y: auto`) would clip an outset ring on the header row.

                 `wk-table-sort` takes the touch height floor, as in the Alpine branch above. --}}
            <button
                type="button"
                wire:click="{{ $sortAction }}"
                class="{{ $sortButtonBox }} {{ $sortLayout }} {{ $helpBeside ? 'ps-[var(--padding-wk-x-md)]' : 'px-[var(--padding-wk-x-md)]' }} py-[var(--padding-wk-y-md)] [table[data-wk-compact]>*>tr>th>&]:py-[var(--padding-wk-y-sm)] hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)] rounded-[var(--radius-wk-sm)] cursor-pointer wk-table-sort"
            >
                {{ $label }}
                {!! $sortIndicator !!}
            </button>@if($helpBeside)<span class="{{ $helpBesideBox }}">@include('wirekit::components.partials.field-help', $helpPartial)</span>@elseif($helpPartial !== null)<span class="flex {{ $justifyClass }} px-[var(--padding-wk-x-md)] pb-[var(--padding-wk-y-md)]">@include('wirekit::components.partials.field-help', $helpPartial)</span>@endif
        @else
            {!! $labelBoxOpen !!}<span class="{{ $sideways ? 'inline-flex flex-col items-center gap-[var(--gap-wk-xs)]' : 'inline-flex items-center gap-[var(--gap-wk-xs)]' }}">
                {{ $label }}
                {!! $sortIndicator !!}
                @wirekitLast($helpPartial !== null)
                    @include('wirekit::components.partials.field-help', $helpPartial)
                @endwirekitLast
            </span>{!! $labelBoxClose !!}
        @endif
    {!! $standInsBox !!}@elseif($helpPartial !== null)
        {{-- The head and its help as one unit, which the cell's text-align places; a turned head
             takes the help under its label. --}}
        {!! $labelBoxOpen !!}<span class="inline-flex gap-[var(--gap-wk-xs)] {{ $sideways ? 'flex-col align-bottom '.$helpItems : 'items-center align-middle' }}">
            {{ $label }}
            @include('wirekit::components.partials.field-help', $helpPartial)
        </span>{!! $labelBoxClose !!}
    {!! $standInsBox !!}@else
        {!! $labelBoxOpen !!}{{ $label }}{!! $labelBoxClose !!}
    {!! $standInsBox !!}@endwirekitLast
</th>
