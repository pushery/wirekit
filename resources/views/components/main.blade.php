{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
{{-- wirekit:spine-participant — this component joins the page-edge content spine. See docs/extending/spine-contract.md --}}
@props([
    'container' => false,
    'padding' => config('wirekit.components.main.padding', 'lg'),
    // cap the content width by default so dashboards don't stretch
    // edge-to-edge on 1900px+ monitors. The default is the '2xl' tier,
    // one above the container component's default 'xl'. Opt out with
    // max="none" to preserve the pre-2.3.0 unbounded behavior.
    // Reads from config to allow per-app overrides.
    'max' => null,
    // Lays the content out as a column: the region becomes a flex column, and so does the
    // wrapper that holds capped content, which then fills the height of the region. A child
    // with `grow` takes the height the others leave free, which keeps a footer at the bottom
    // of a short page. Like a stack, the column stretches its children to its width.
    'column' => false,
    'scope' => null,
    // First-class id prop — pairs with the wirekit::skip-link helper.
    // When set, the main element also becomes programmatically focusable
    // (tabindex="-1") so the skip-link's fragment navigation moves
    // keyboard focus into the landmark (browser default would only scroll).
    'id' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $container = BooleanProp::from($container, false, 'main', 'container');
    $column = BooleanProp::from($column, false, 'main', 'column');

    // warn on unknown prop keys in dev.
    WireKit::warnUnknownProps('main', $attributes->getAttributes());

    // Main — primary content area in app-shell layouts.
    // `wk-main` marker — load-bearing against developer prose
    // `max-width: 75ch` clamps (see footer.blade.php for the full
    // rationale).
    // The area scrolls, and Chromium stops a keyboard on a scroller that holds nothing focusable:
    // `wk-focus-ring-inset` draws the kit's ring there, inside the edge the area reaches, and it
    // stands outside the personalized list so a block cannot take the ring away.
    $classes = 'wk-scrollbar wk-focus-ring-inset '.WireKit::resolveClasses('main', 'base', implode(' ', [
        'wk-main',
        'flex-1',
        'relative overflow-y-auto',
    ]), $scope);

    // Horizontal padding uses the same `--padding-wk-x-{size}` tokens as
    // `<x-wirekit::header>`, so a sibling Header + Main pair (the canonical
    // app-shell layout) shares one vertical alignment line. Vertical padding
    // stays on the generic `--space-wk-{size}` scale for breathing room.
    $paddingClasses = match (WireKit::validateProp('main', 'padding', $padding, ['none', 'sm', 'md', 'lg', 'xl'])) {
        'none' => '',
        'sm' => 'px-[var(--padding-wk-x-sm)] py-[var(--space-wk-sm,0.5rem)]',
        'md' => 'px-[var(--padding-wk-x-md)] py-[var(--space-wk-md,1rem)]',
        'lg' => 'px-[var(--padding-wk-x-lg)] py-[var(--space-wk-lg,1.5rem)]',
        'xl' => 'px-[var(--padding-wk-x-xl)] py-[var(--space-wk-xl,2.5rem)]',
    };

    // Resolve max-width tier. `null` reads config (default `2xl`);
    // explicit `none` (or empty string) skips the cap wrapper entirely
    // for back-compat. Anything else maps to a `--size-wk-container-*`
    // token via the same scale as `<x-wirekit::container>`.
    $resolvedMax = $max ?? config('wirekit.components.main.max', '2xl');
    // Validated before the match, so an unknown value renders what the first allowed value
    // renders (no cap) instead of emitting the value's key as a class. The empty string is the
    // back-compat spelling of `none` and is not in the list, so it skips the validator.
    $maxClass = match ($resolvedMax === '' ? '' : WireKit::validateProp('main', 'max', (string) $resolvedMax, ['none', 'sm', 'md', 'lg', 'xl', '2xl', 'full'])) {
        'none', '' => null,
        'sm' => 'max-w-[var(--size-wk-container-sm)]',
        'md' => 'max-w-[var(--size-wk-container-md)]',
        'lg' => 'max-w-[var(--size-wk-container-lg)]',
        'xl' => 'max-w-[var(--size-wk-container-xl)]',
        '2xl' => 'max-w-[var(--size-wk-container-2xl,96rem)]',
        'full' => 'max-w-full',
    };

    // With `column`, the region and the wrapper that holds capped content are flex columns.
    // The region's classes stand outside the personalized list, as the focus ring does, so a
    // block that replaces the base classes keeps them, and a caller's own display or direction
    // class replaces the matching one. The wrapper's `grow` fills the region's height, so a
    // child of the wrapper has free height to take.
    $wrapperClasses = implode(' ', array_filter([
        $maxClass ?? 'max-w-[var(--size-wk-container-2xl,96rem)]',
        'mx-auto w-full',
        $column ? 'flex flex-col grow' : null,
    ]));
@endphp

{{-- `data-wk-print-expand`: paper does not scroll, so on paper this box grows to all it holds. --}}
<main
    data-wk-print-expand
    @if($id !== null) id="{{ $id }}" tabindex="-1" @endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, $paddingClasses, 'flex flex-col' => $column])) }}
>
    @wirekitLast($container || $maxClass !== null)
        <div class="{{ $wrapperClasses }}">
            {{ $slot }}
        </div>
    @else
        {{ $slot }}
    @endwirekitLast
</main>
