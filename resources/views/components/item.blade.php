{{-- optimistic-ui: n/a — navigation
     The only element of its own that answers the reader is the link of a row with `href`, which
     leaves the page rather than changing state. The controls in its `actions` slot are the
     developer's and carry their own treatment. --}}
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
    // An address makes the row a link. The title is the link, and the area it answers reaches
    // over the whole row, so a click anywhere on the row follows it, except on the actions: they
    // stay controls of their own, so a row that links may still hold a button or a menu.
    // `wire:navigate`, `wire:current`, `target`, `rel`, `download`, `hreflang`, `referrerpolicy`
    // and `ping` go on the link, every other attribute stays on the row.
    'href' => null,
    // Marks the row the reader is on in a list of rows that link: it takes the fill of a chosen
    // entry, and its link says so to a screen reader with `aria-current`. Read only on a row with
    // `href`, since a row without a link has nothing a screen reader could hear it on.
    'active' => false,
    // What the active row is to a screen reader: `page` for the page itself, the default,
    // `location` for a row that leads the section the page lies in, `true` for neither. The fill
    // is the same for all three.
    'current' => 'page',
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

    // Echoed into the tag, the URL is written escaped once (Support\UrlProp).
    $href = \Pushery\WireKit\Support\UrlProp::text($href);
    $linksTo = $href !== null;

    $active = \Pushery\WireKit\Support\BooleanProp::from($active, false, 'item', 'active');
    $ariaCurrent = WireKit::validateProp('item', 'current', (string) $current, ['page', 'location', 'true']);

    // A chosen row says so through its link, so `active` is read only on a row that links. On any
    // other row the fill would mark a state that nothing announces.
    if ($active && ! $linksTo && config('app.debug')) {
        logger()->debug('WireKit item: `active` is set on an item without `href`, so the row is not marked.');
    }
    $active = $active && $linksTo;

    // The title of a row that links is its link, and a `<label>` may not stand inside a link: it
    // is interactive content of its own. So `for` is read only on a row without `href`.
    if ($linksTo && filled($for)) {
        if (config('app.debug')) {
            logger()->debug('WireKit item: `for` is ignored on an item with `href`, whose title is its link.');
        }
        $for = null;
    }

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

    // The link of a row names it with its title and describes it with the line under the title,
    // so a screen reader reads the row as it looks. That needs an id on the description, counted
    // rather than random so it survives a Livewire morph.
    if ($linksTo && $hasDescription && $descriptionId === null) {
        $descriptionId = \Pushery\WireKit\Support\DomId::unique(null, 'wk-item-description-');
    }

    // On a row that links, the attributes of a link go on the link and every other one stays on
    // the row: `class`, `id` and `wire:key` style and address the row, `wire:navigate` and
    // `target` belong to the link.
    $isLinkAttribute = static fn (mixed $value, string|int $key): bool => is_string($key)
        && (str_starts_with($key, 'wire:navigate')
            || str_starts_with($key, 'wire:current')
            || in_array($key, ['target', 'rel', 'download', 'hreflang', 'referrerpolicy', 'ping'], true));
    $linkAttributes = $linksTo ? $attributes->filter($isLinkAttribute) : new ComponentAttributeBag;
    $rowAttributes = $linksTo
        ? $attributes->filter(static fn (mixed $value, string|int $key): bool => ! $isLinkAttribute($value, $key))
        : $attributes;

    // A link that opens a new tab gets `noopener noreferrer` beside the caller's own `rel`, which
    // is written apart from the bag: merged as a default, a caller's `rel="prev"` would win and
    // drop it. Its new tab is said to a screen reader inside the link, as an echo, so Livewire
    // writes no morph markers into the link.
    $opensNewTab = $linksTo && str_contains((string) $linkAttributes->get('target', ''), '_blank');
    $rel = trim((string) $linkAttributes->get('rel', ''));
    if ($opensNewTab && ! str_contains($rel, 'noopener')) {
        $rel = trim($rel.' noopener noreferrer');
    }
    $newTabHint = $opensNewTab
        ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'">'.e(__('wirekit::(opens in new tab)')).'</span>')
        : '';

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
        // A row that links keeps it in every case, since its fill and its ring need room around
        // the text.
        $inGroup || $surface === 'outline' || $linksTo ? 'px-[var(--padding-wk-x-lg)] py-[var(--padding-wk-y-lg)]' : '',
    ]), $scope);

    /*
     * A row that links. Its link reaches over the row from inside the title, so the row is the box
     * the link's area is positioned in, and the row draws what the reader sees of the link: the
     * kit's focus ring, inside the row's edge so a row of a group keeps it clear of the rows
     * beside it, and the quiet fill of a hovered entry while the pointer is over the link. Over a
     * control in the actions, which stand above the link's area, the row stays as it is.
     *
     * A chosen row takes the fill of a chosen entry, keyed on its own marker: a variant outweighs
     * the elevated background of an item that stands alone, which a second background utility of
     * the same weight would not reliably do. It does not react to the pointer, being where the
     * reader already is.
     */
    $interactiveClasses = ! $linksTo ? '' : WireKit::resolveClasses('item', 'interactive', implode(' ', array_filter([
        'relative',
        'has-[[data-wk-item-link]:focus-visible]:ring-[length:var(--ring-wk-width)]',
        'has-[[data-wk-item-link]:focus-visible]:ring-inset',
        'has-[[data-wk-item-link]:focus-visible]:ring-[var(--color-wk-ring)]',
        'not-[[data-wk-item-active]]:hover:has-[[data-wk-item-link]:hover]:bg-[var(--color-wk-bg-hover)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
        // The fill and the ring follow the corners the row stands in: those of the item's own
        // frame when it stands alone, those of the group's frame on its first and last row. A
        // `ghost` item alone has no frame, so its fill takes the corners of an entry.
        match (true) {
            $inGroup => 'first:rounded-t-[var(--radius-wk-lg)] last:rounded-b-[var(--radius-wk-lg)]',
            $surface === 'ghost' => 'rounded-[var(--radius-wk-md)]',
            default => '',
        },
    ])), $scope);

    $activeClasses = ! $linksTo ? '' : WireKit::resolveClasses('item', 'active', 'data-[wk-item-active]:bg-[var(--color-wk-bg-active)]', $scope);

    // The link itself keeps the look of the title it stands in, and its area reaches over the row.
    // Its focus shows as the row's ring, so the link draws no outline of its own.
    $linkClasses = WireKit::resolveClasses('item', 'link', implode(' ', [
        '[color:inherit] no-underline',
        'after:absolute after:inset-0',
        'focus-visible:outline-hidden',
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
        // On a row that links, positioned after the link's area, so they paint above it and a
        // click on a control reaches the control instead of the link.
        $linksTo ? 'relative' : '',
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
        'class' => \Pushery\WireKit\Support\CompactClasses::list($titleClasses),
    ], static fn (?string $value): bool => $value !== null));

    // A link with no text has no name a screen reader could announce.
    if ($linksTo && ! $titleFromSlot && blank($title) && config('app.debug')) {
        logger()->debug('WireKit item: an item with `href` has no title, so its link has no name.');
    }

    $tag = $inGroup ? 'li' : 'div';
@endphp

<{{ $tag }} data-wk-prose-skip data-wk-item {{ $rowAttributes->merge($active ? ['data-wk-item-active' => ''] : [])->class(UtilityClasses::yieldToCaller($rowAttributes, [$classes, $surfaceClasses, $interactiveClasses, $activeClasses])) }}>
    <div data-wk-item-row class="{{ $rowClasses }}">
        @if($hasMedia)
            <div data-wk-item-media class="{{ $mediaClasses }}">{{ $media }}</div>
        @endif
        <div data-wk-item-content class="{{ $contentClasses }}">
            @if($linksTo)
                <{{ $titleTag }} data-wk-prose-skip {{ $titleAttributes }}><a data-wk-prose-skip data-wk-item-link href="{{ $href }}" @if($active) aria-current="{{ $ariaCurrent }}" @endif @if($hasDescription && $descriptionId !== null) aria-describedby="{{ $descriptionId }}" @endif @if($rel !== '') rel="{{ $rel }}" @endif {{ $linkAttributes->except('rel')->class($linkClasses) }}>{{ $titleFromSlot ? $slot : $title }}{{ $newTabHint }}</a></{{ $titleTag }}>
            @elseif($labelInside)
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
