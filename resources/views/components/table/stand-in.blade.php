{{-- optimistic-ui: n/a — query. Presentational, unless it sorts: then the click is the
     sort of a column that gave way, a query round trip, as on `table.th`, and its result
     cannot be shown before the server answers. --}}
@props([
    // The table width below which the column this stands in for gives way: the same value as
    // that column's `hideBelowContainer`. sm … 7xl.
    'belowContainer' => null,
    // The window width from which it does, the same value as the column's
    // `hideBelowContainerFrom`: sm | md | lg | xl | 2xl.
    'from' => null,
    // For a column that gives way to the window instead, the same value as its `hideBelow`:
    // sm | md | lg | xl | 2xl.
    'below' => null,
    // The color and the size of the words, with the values a `text` takes: intent is
    // inherit | default | muted | subtle | accent | info | success | warning | danger, size is
    // inherit | xs | sm | base | lg | xl. Unset, the words take the cell's. A stand-in that only
    // mutes or shrinks its words needs no `text` inside it.
    'intent' => null,
    'size' => null,
    // On a line of its own under the cell's content; unset, it stands inline beside that content.
    // The display is written among the stand-in's own classes. A `class="block"` from the call site
    // keeps its name, and under compact classes the visibility classes then keep their long names
    // too, since they have to come after it in the cascade.
    'block' => false,
    // A stand-in of a column that sorts keeps it sortable while the column is gone: it is then a
    // button with an arrow, its state in its name, as the head of the column has it. With
    // `sortAction`, a Livewire call such as "sortBy('price')" and the order in `sortDirection`, or
    // with `sortable` and `column` in a table with `alpine-sort`. It belongs in the `standIns` slot
    // of a `table.th`, which stands below the head's own button.
    'sortable' => null,
    'column' => null,
    'sortAction' => null,
    'sortDirection' => null, // null | asc | desc
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\AlpinePayload;
    use Pushery\WireKit\Support\BlazeRender;
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\CompactClasses;
    use Pushery\WireKit\Support\StrictnessGate;
    use Pushery\WireKit\WireKit;

    // Under Blaze, which an application may let compile this view into a function, no composer
    // runs for it, and it does the composers' work on its bag here (Support\BlazeRender).
    if (BlazeRender::active($attributes)) {
        BlazeRender::normalize($attributes);
    }

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('table.stand-in', $attributes->getAttributes());

    $block = BooleanProp::from($block, false, 'table.stand-in', 'block');

    $belowContainer = filled($belowContainer) ? (string) $belowContainer : null;
    if ($belowContainer !== null && ! in_array($belowContainer, ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl'], true)) {
        WireKit::validateProp('table.stand-in', 'belowContainer', $belowContainer, ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl']);
        $belowContainer = null;
    }

    $from = filled($from) ? (string) $from : null;
    if ($from !== null && ! in_array($from, ['sm', 'md', 'lg', 'xl', '2xl'], true)) {
        WireKit::validateProp('table.stand-in', 'from', $from, ['sm', 'md', 'lg', 'xl', '2xl']);
        $from = null;
    }

    $below = filled($below) ? (string) $below : null;
    if ($below !== null && ! in_array($below, ['sm', 'md', 'lg', 'xl', '2xl'], true)) {
        WireKit::validateProp('table.stand-in', 'below', $below, ['sm', 'md', 'lg', 'xl', '2xl']);
        $below = null;
    }

    // `from` gates the container question, so it needs one. And a column that gives way to the
    // window or the table, whichever is narrower, is shown again only where both are wide, which
    // no pair of classes that each hide on their own can say: a stand-in takes one of the two.
    if ($from !== null && $belowContainer === null) {
        StrictnessGate::reject('table.stand-in', 'from', $from, 'a stand-in with belowContainer', '');
        $from = null;
    }

    if ($below !== null && $belowContainer !== null) {
        StrictnessGate::reject('table.stand-in', 'below', $below, 'a stand-in without belowContainer', '');
        $below = null;
    }

    // The words take the classes a `text` writes for the same value, as a cell's do, so a stand-in
    // and a `text` inside one read alike. Unset skips the check, since a long table renders a
    // stand-in in every row. An unknown value is reported through the strictness gate and, where
    // the gate does not throw, takes `inherit`, the first value it allows.
    $intent = filled($intent) ? (string) $intent : 'inherit';
    $intentClass = match ($intent === 'inherit' ? 'inherit' : WireKit::validateProp('table.stand-in', 'intent', $intent, ['inherit', 'default', 'muted', 'subtle', 'accent', 'info', 'success', 'warning', 'danger'])) {
        'default' => 'text-[color:var(--color-wk-text)]',
        'muted' => 'text-[color:var(--color-wk-text-muted)]',
        'subtle' => 'text-[color:var(--color-wk-text-subtle)]',
        'accent' => 'text-[color:var(--color-wk-accent-text)]',
        'info' => 'text-[color:var(--color-wk-info-text)]',
        'success' => 'text-[color:var(--color-wk-success-text)]',
        'warning' => 'text-[color:var(--color-wk-warning-text)]',
        'danger' => 'text-[color:var(--color-wk-danger-text)]',
        default => '',
    };
    $size = filled($size) ? (string) $size : 'inherit';
    $sizeClass = match ($size === 'inherit' ? 'inherit' : WireKit::validateProp('table.stand-in', 'size', $size, ['inherit', 'xs', 'sm', 'base', 'lg', 'xl'])) {
        'xs' => 'text-[length:var(--text-wk-xs,0.75rem)]',
        'sm' => 'text-[length:var(--text-wk-sm)]',
        'base' => 'text-[length:var(--text-wk-md)]',
        'lg' => 'text-[length:var(--text-wk-lg)]',
        'xl' => 'text-[length:var(--text-wk-xl,1.25rem)]',
        default => '',
    };

    // Shown exactly where the column is hidden, so its value is on screen once at every width:
    // each condition below hides the stand-in where the column shows. Written out per size,
    // because Tailwind reads a literal class name and never an assembled one.
    $classes = implode(' ', array_filter([
        match ($belowContainer) {
            'sm' => '@sm/wk-table:hidden',
            'md' => '@md/wk-table:hidden',
            'lg' => '@lg/wk-table:hidden',
            'xl' => '@xl/wk-table:hidden',
            '2xl' => '@2xl/wk-table:hidden',
            '3xl' => '@3xl/wk-table:hidden',
            '4xl' => '@4xl/wk-table:hidden',
            '5xl' => '@5xl/wk-table:hidden',
            '6xl' => '@6xl/wk-table:hidden',
            '7xl' => '@7xl/wk-table:hidden',
            default => '',
        },
        match ($from) {
            'sm' => 'max-sm:hidden',
            'md' => 'max-md:hidden',
            'lg' => 'max-lg:hidden',
            'xl' => 'max-xl:hidden',
            '2xl' => 'max-2xl:hidden',
            default => '',
        },
        match ($below) {
            'sm' => 'sm:hidden',
            'md' => 'md:hidden',
            'lg' => 'lg:hidden',
            'xl' => 'xl:hidden',
            '2xl' => '2xl:hidden',
            default => '',
        },
    ]));

    // `sortable` with `column` sorts in the browser, and `sortAction` through Livewire, unless
    // `sortable` is switched off.
    $sortable = $sortable === null ? null : BooleanProp::from($sortable, false, 'table.stand-in', 'sortable');
    $column = filled($column) ? (string) $column : null;
    $sortAction = filled($sortAction) ? (string) $sortAction : null;
    $sortsInBrowser = $sortable === true && $column !== null;
    $sortsThroughLivewire = ! $sortsInBrowser && $sortable !== false && $sortAction !== null;

    // The button is markup around the words, empty for a stand-in that does not sort, which then
    // renders its words alone.
    $buttonStart = $buttonEnd = '';
    $wrapperAttributes = $attributes;

    if ($sortsInBrowser || $sortsThroughLivewire) {
        $sortDirection = filled($sortDirection) ? \Pushery\WireKit\Support\NumericProp::text($sortDirection) : null;
        if ($sortDirection !== null && WireKit::validateProp('table.stand-in', 'sortDirection', $sortDirection, ['asc', 'desc']) !== $sortDirection) {
            $sortDirection = null;
        }

        // Livewire asks for a confirmation on the element that runs the action.
        $confirmAttributes = $attributes->whereStartsWith('wire:confirm');
        $wrapperAttributes = $attributes->except(array_keys($confirmAttributes->getAttributes()));

        // The box of the button of a head, with its focus ring and its hover color, so the two
        // read and press alike. `wk-table-sort` gives it the touch height of that button.
        $buttonClasses = CompactClasses::map('inline-flex items-center gap-[var(--gap-wk-xs)] px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-md)] [table[data-wk-compact]>*>tr>th_&]:py-[var(--padding-wk-y-sm)] hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)] rounded-[var(--radius-wk-sm)] cursor-pointer wk-table-sort'.($block ? ' w-full' : ''));

        $arrow = static fn (string $classes, string $path, string $attributes = ''): string => '<svg'.$attributes.' aria-hidden="true" class="'.e(CompactClasses::map($classes)).'" viewBox="0 0 12 12" fill="currentColor"><path d="'.$path.'"/></svg>';
        $ascending = 'M6 3L2 8h8L6 3z';
        $descending = 'M6 9L2 4h8L6 9z';
        $unsorted = 'M6 2L3 5h6L6 2zM6 10L3 7h6L6 10z';

        // The state stands in the name after a space, so a screen reader reads it as a word of its
        // own. In the browser the words follow the order the table holds.
        if ($sortsInBrowser) {
            $read = '$data.getSortDirection && $data.getSortDirection('.AlpinePayload::string($column).')';
            $binding = ' data-wk-sort-stand-in="alpine" @click="'.e('$data.sortBy && $data.sortBy('.AlpinePayload::string($column).')').'"';
            $arrows = $arrow('h-3 w-3', $ascending, ' x-show="'.e($read." === 'asc'").'" x-cloak')
                .$arrow('h-3 w-3', $descending, ' x-show="'.e($read." === 'desc'").'" x-cloak')
                .$arrow('h-3 w-3 opacity-40', $unsorted, ' x-show="'.e('! ('.$read.')').'"');
            $stateBinding = ' x-text="'.e($read." === 'asc' ? ".AlpinePayload::string(' '.__('wirekit::(sorted ascending)'))
                .' : '.$read." === 'desc' ? ".AlpinePayload::string(' '.__('wirekit::(sorted descending)'))
                .' : '.AlpinePayload::string(' '.__('wirekit::(not sorted)'))).'"';
            $state = __('wirekit::(not sorted)');
        } else {
            $binding = ' data-wk-sort-stand-in="livewire" wire:click="'.e($sortAction).'"';
            $arrows = match ($sortDirection) {
                'asc' => $arrow('h-3 w-3', $ascending),
                'desc' => $arrow('h-3 w-3', $descending),
                default => $arrow('h-3 w-3 opacity-40', $unsorted),
            };
            $stateBinding = '';
            $state = match ($sortDirection) {
                'asc' => __('wirekit::(sorted ascending)'),
                'desc' => __('wirekit::(sorted descending)'),
                default => __('wirekit::(not sorted)'),
            };
        }

        $buttonStart = '<button type="button"'.$binding.($confirmAttributes->isEmpty() ? '' : ' '.$confirmAttributes->toHtml()).' class="'.e($buttonClasses).'">';
        $buttonEnd = $arrows.'<span class="'.e(CompactClasses::map('sr-only')).'"'.$stateBinding.'> '.e($state).'</span></button>';
    }
@endphp

{{-- The span draws nothing of its own, so its class block starts empty and a personalization
     adds to it. The visibility stays outside the block: a personalization that replaced it would
     otherwise show the value twice or not at all. So do the line of its own, the color and the
     size, which this stand-in was asked for, not the look of every stand-in.
     The only attribute of its own is `data-wk-table-measures`, on the container scale: the table
     looks for it in its slot to make its frame a size container, since the classes that ask the
     frame's width may reach the page compacted. A stand-in that gives way to the window asks
     nothing of the frame and writes none. A stand-in that sorts holds its button inside the same
     span, which keeps the visibility, the caller's attributes and its place. --}}
<span @if($belowContainer !== null)data-wk-table-measures @endif{{ $wrapperAttributes->class(array_filter(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($wrapperAttributes, [WireKit::resolveClasses('table.stand-in', 'base', '', $scope), $block ? 'block' : '', $classes, $sizeClass, $intentClass]))) }}>{!! $buttonStart !!}{{ $slot }}{!! $buttonEnd !!}</span>
