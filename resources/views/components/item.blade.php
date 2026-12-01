{{-- optimistic-ui: n/a — presentational
     Renders no control of its own. The controls in its `actions` slot are the developer's and
     carry their own treatment. --}}
@props([
    // The row's title. The default slot says the same thing and wins when both are given,
    // because a slot can carry markup a prop cannot: a badge beside a name.
    'title' => null,
    // A line of supporting text under the title. A `description` slot takes the same place when
    // the text needs markup.
    'description' => null,
    // Render the title as a heading of this level, 1 to 6. Null, the default, keeps the title out
    // of the document outline: a list of thirty members would otherwise add thirty headings to the
    // page. A row that is a section of its own, a danger zone, sets it.
    'level' => null,
    // The id of the form control in `actions` that the title names. The title then renders as a
    // `<label for>`: the visible text is the control's accessible name, and a click on the title
    // reaches the control. For a form control only, since a label in front of a button would
    // press the button on every click on the title.
    'for' => null,
    // The ids of the title and the description, for a control or a region that points at them.
    // With `for` they default to `{for}-title` and `{for}-description`, so a toggle names its
    // description with `aria-describedby` and no id has to be made up. Without it neither is
    // written unless it is given.
    'titleId' => null,
    'descriptionId' => null,
    // Put the actions on a line of their own under the text below this width of the item,
    // whatever they hold. Without it a labeled button moves there below the item's own `sm`,
    // and a toggle, a badge, a value, a menu or an icon button stays at the end of the row.
    //
    // The width is the item's own, not the window's: an item in a modal or a sidebar is as
    // narrow as that column, which a viewport breakpoint would call wide. The scale is
    // Tailwind's container ladder, which shares its names with the viewport one and not its
    // meanings: `sm` here is 24rem of item.
    'stackBelow' => null,
    // `outline` draws a frame with rounded corners on the elevated background. `ghost` draws
    // neither and keeps no padding either, so an item in a form or a card body lines up with what
    // stands beside it. In an `item.group` the group draws the surface for all of its rows, each
    // row keeps its padding, and this prop has no effect.
    'surface' => config('wirekit.components.item.surface', 'outline'),
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list auto-derived from
    // this component's @props. Fully qualified: this view's imports may live in a later @php
    // block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('item', $attributes->getAttributes());

    use Illuminate\View\ComponentAttributeBag;
    use Illuminate\View\ComponentSlot;
    use Pushery\WireKit\Support\AwareProp;
    use Pushery\WireKit\Support\SlotContent;
    use Pushery\WireKit\Support\UtilityClasses;
    use Pushery\WireKit\WireKit;

    // In a group the item is one of the group's list items and draws no surface of its own. It
    // asks the component stack for the group rather than a value the group would hand down, so
    // an item inside another family's list is never taken for a row of a group.
    $inGroup = AwareProp::within(['item.group']) === true;

    $surface = WireKit::validateProp('item', 'surface', (string) $surface, ['outline', 'ghost']);

    // Read as the text a check compares: a float that is no number, NAN or INF, is written as its
    // name rather than cast, which PHP 8.5 warns about, and is then refused like any other value.
    $level = filled($level) ? \Pushery\WireKit\Support\NumericProp::text($level) : null;
    if ($level !== null && ! in_array($level, ['1', '2', '3', '4', '5', '6'], true)) {
        WireKit::validateProp('item', 'level', $level, ['1', '2', '3', '4', '5', '6']);
        $level = null;
    }

    $for = filled($for) ? (string) $for : null;
    $titleId = filled($titleId) ? (string) $titleId : ($for !== null ? $for.'-title' : null);
    $descriptionId = filled($descriptionId) ? (string) $descriptionId : ($for !== null ? $for.'-description' : null);

    $stackBelow = filled($stackBelow) ? (string) $stackBelow : null;
    if ($stackBelow !== null && ! in_array($stackBelow, ['sm', 'md', 'lg', 'xl', '2xl', '3xl'], true)) {
        WireKit::validateProp('item', 'stackBelow', $stackBelow, ['sm', 'md', 'lg', 'xl', '2xl', '3xl']);
        $stackBelow = null;
    }

    // Whether the title and the description come from their slots, asked as `hasActualContent()`:
    // `filled()` counts the comment markers Livewire writes around an `@if` as content, so a
    // conditional `actions` slot would leave the title rendering those instead of the prop.
    $titleFromSlot = $slot->hasActualContent();
    $hasDescription = $description instanceof ComponentSlot
        ? $description->hasActualContent()
        : filled($description);
    $hasMedia = SlotContent::given($media ?? null);
    $hasActions = SlotContent::given($actions ?? null);

    /*
     * The row is a grid of the parts it has. An empty column would still take a gap, so a part
     * that is missing has no column at all. Media and actions sit centered on the text beside
     * them, and the text column takes the rest of the width and may shrink below its content,
     * so a long title wraps instead of pushing the actions off the row.
     *
     * Below 24rem of item the stylesheet moves a labeled button to a line of its own under the
     * text (`[data-wk-item-row]` in dist/wirekit.css), because whether the actions hold one is a
     * question only a selector can answer. `stack-below` does the same for every action, below
     * the width it names, through the classes written out below: Tailwind reads a literal class
     * name and never an assembled one.
     */
    [$columns, $areas] = match (true) {
        $hasMedia && $hasActions => ['grid-cols-[auto_minmax(0,1fr)_auto]', "[grid-template-areas:'media_content_actions']"],
        $hasMedia => ['grid-cols-[auto_minmax(0,1fr)]', "[grid-template-areas:'media_content']"],
        $hasActions => ['grid-cols-[minmax(0,1fr)_auto]', "[grid-template-areas:'content_actions']"],
        default => ['grid-cols-[minmax(0,1fr)]', "[grid-template-areas:'content']"],
    };

    $stackRowClasses = ! $hasActions || $stackBelow === null ? '' : match ($stackBelow.($hasMedia ? '+media' : '')) {
        'sm+media' => "@max-sm/wk-item:grid-cols-[auto_minmax(0,1fr)] @max-sm/wk-item:[grid-template-areas:'media_content'_'._actions']",
        'md+media' => "@max-md/wk-item:grid-cols-[auto_minmax(0,1fr)] @max-md/wk-item:[grid-template-areas:'media_content'_'._actions']",
        'lg+media' => "@max-lg/wk-item:grid-cols-[auto_minmax(0,1fr)] @max-lg/wk-item:[grid-template-areas:'media_content'_'._actions']",
        'xl+media' => "@max-xl/wk-item:grid-cols-[auto_minmax(0,1fr)] @max-xl/wk-item:[grid-template-areas:'media_content'_'._actions']",
        '2xl+media' => "@max-2xl/wk-item:grid-cols-[auto_minmax(0,1fr)] @max-2xl/wk-item:[grid-template-areas:'media_content'_'._actions']",
        '3xl+media' => "@max-3xl/wk-item:grid-cols-[auto_minmax(0,1fr)] @max-3xl/wk-item:[grid-template-areas:'media_content'_'._actions']",
        'sm' => "@max-sm/wk-item:grid-cols-[minmax(0,1fr)] @max-sm/wk-item:[grid-template-areas:'content'_'actions']",
        'md' => "@max-md/wk-item:grid-cols-[minmax(0,1fr)] @max-md/wk-item:[grid-template-areas:'content'_'actions']",
        'lg' => "@max-lg/wk-item:grid-cols-[minmax(0,1fr)] @max-lg/wk-item:[grid-template-areas:'content'_'actions']",
        'xl' => "@max-xl/wk-item:grid-cols-[minmax(0,1fr)] @max-xl/wk-item:[grid-template-areas:'content'_'actions']",
        '2xl' => "@max-2xl/wk-item:grid-cols-[minmax(0,1fr)] @max-2xl/wk-item:[grid-template-areas:'content'_'actions']",
        '3xl' => "@max-3xl/wk-item:grid-cols-[minmax(0,1fr)] @max-3xl/wk-item:[grid-template-areas:'content'_'actions']",
        default => '',
    };

    $stackActionsClasses = ! $hasActions ? '' : match ($stackBelow) {
        'sm' => '@max-sm/wk-item:justify-start',
        'md' => '@max-md/wk-item:justify-start',
        'lg' => '@max-lg/wk-item:justify-start',
        'xl' => '@max-xl/wk-item:justify-start',
        '2xl' => '@max-2xl/wk-item:justify-start',
        '3xl' => '@max-3xl/wk-item:justify-start',
        default => '',
    };

    $classes = WireKit::resolveClasses('item', 'base', implode(' ', [
        // The container is named so the row asks this item's width: an item in a narrow sidebar
        // on a wide screen is as narrow as one on a phone.
        '@container/wk-item',
        // An inline-size container takes no width from its content, so in a row that sizes its
        // children by their content it would shrink to nothing; the item takes the width it is
        // given instead.
        'w-full',
        // A typed token with no break point, an email address or a URL, breaks rather than
        // running out of the row. Inherited by everything inside; `break-word` leaves every
        // min-content width alone, so a control in the actions keeps its own.
        '[overflow-wrap:break-word]',
        'text-[color:var(--color-wk-text)]',
        // A row of a group and an item with a frame keep their distance from the edge. A `ghost`
        // item alone has no edge to keep it from: in a form it lines up with the fields above it.
        $inGroup || $surface === 'outline' ? 'px-[var(--padding-wk-x-lg)] py-[var(--padding-wk-y-lg)]' : '',
    ]), $scope);

    // The surface of an item that stands alone. In a group the group draws it, once for all of
    // its rows, with a rule between them.
    $surfaceClasses = $inGroup || $surface === 'ghost' ? '' : WireKit::resolveClasses('item', 'surface', implode(' ', [
        'bg-[var(--color-wk-bg-elevated)]',
        'border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'rounded-[var(--radius-wk-lg)]',
    ]), $scope);

    // The stylesheet's touch floor reaches the row through its `data-wk-item-row` marker: on a
    // touch screen a small button is as tall as the touch target, and the row takes the same height.
    $rowClasses = WireKit::resolveClasses('item', 'row', implode(' ', array_filter([
        'grid items-center',
        $columns,
        $areas,
        'gap-x-[var(--gap-wk-md)] gap-y-[var(--gap-wk-sm)]',
        // As tall as a small button with no description, so a row with a button in it and a row
        // without one stand as high as each other.
        'min-h-[var(--size-wk-sm)]',
        $stackRowClasses,
    ])), $scope);

    $mediaClasses = WireKit::resolveClasses('item', 'media', '[grid-area:media] flex items-center', $scope);

    // `min-w-0`: a grid item defaults to `min-width: auto`, so a long unbroken word would push
    // the column past the row instead of wrapping inside it.
    $contentClasses = WireKit::resolveClasses('item', 'content', '[grid-area:content] min-w-0', $scope);

    $actionsClasses = WireKit::resolveClasses('item', 'actions', implode(' ', array_filter([
        '[grid-area:actions]',
        // Wraps inside itself too: two buttons beside a title on a phone would otherwise put
        // the second one past the edge.
        'flex flex-wrap items-center justify-end gap-[var(--gap-wk-sm)]',
        $stackActionsClasses,
    ])), $scope);

    $titleClasses = WireKit::resolveClasses('item', 'title', 'block text-[length:var(--text-wk-sm)] font-medium text-[color:var(--color-wk-text)]', $scope);

    /*
     * The title's element. A heading with `level`, a label with `for`, and with both a label
     * inside the heading, because a label holds phrasing content and a heading is not that.
     * Neither, it is a block that adds nothing to the outline.
     */
    $labelInside = $for !== null && $level !== null;
    $titleTag = match (true) {
        $level !== null => 'h'.$level,
        $for !== null => 'label',
        default => 'div',
    };
    $titleAttributes = new ComponentAttributeBag(array_filter([
        'id' => $titleId,
        'for' => $titleTag === 'label' ? $for : null,
        'class' => $titleClasses,
    ], static fn (?string $value): bool => $value !== null));

    $tag = $inGroup ? 'li' : 'div';
@endphp

<{{ $tag }} data-wk-prose-skip data-wk-item {{ $attributes->class(UtilityClasses::yieldToCaller($attributes, [$classes, $surfaceClasses])) }}>
    <div data-wk-item-row class="{{ $rowClasses }}">
        @if($hasMedia)
            <div data-wk-item-media class="{{ $mediaClasses }}">{{ $media }}</div>
        @endif
        <div data-wk-item-content class="{{ $contentClasses }}">
            @if($labelInside)
                <{{ $titleTag }} data-wk-prose-skip {{ $titleAttributes }}><label for="{{ $for }}">{{ $titleFromSlot ? $slot : $title }}</label></{{ $titleTag }}>
            @else
                <{{ $titleTag }} data-wk-prose-skip {{ $titleAttributes }}>{{ $titleFromSlot ? $slot : $title }}</{{ $titleTag }}>
            @endif
            @wirekitLast($hasDescription)
                {{-- `mt` from the space ladder, the family a margin reads, at its tight end: the
                     sentence belongs to the title above it. --}}
                <x-wirekit::text size="sm" intent="muted" :id="$descriptionId" class="mt-[var(--space-wk-xs)]" :scope="$scope">{{ $description }}</x-wirekit::text>
            @endwirekitLast
        </div>
        @wirekitLast($hasActions)
            <div data-wk-item-actions class="{{ $actionsClasses }}">{{ $actions }}</div>
        @endwirekitLast
    </div>
</{{ $tag }}>
