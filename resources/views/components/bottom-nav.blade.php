{{-- optimistic-ui: n/a — client-only
     Which entry reads as active; the navigation itself is the entry's. --}}
@props([
    // What this bar navigates. Every page has more than one nav landmark once you
    // count the header, so an unnamed one is announced as "navigation" and the
    // reader has to go in to find out which.
    'label' => __('wirekit::Main'),
    // Hide the bar from `md` up, where a sidebar or a header does this job. A bar
    // pinned to the bottom of a 27-inch screen is a long way from the content it
    // belongs to.
    'mobileOnly' => true,
    // Let the bar track the current tab client-side: clicking an item marks it
    // active (Alpine), no page load. Off by default — a real app usually drives
    // `active` from its router. Handy for a self-contained demo. Read by each item
    // via @aware.
    'interactive' => false,
    // Keep the current entry with the address in a bar Livewire keeps across `wire:navigate`
    // visits with `@persist`, which it does not render again: after each visit the entry whose
    // link matches the page takes the current state and `aria-current`, in the browser
    // (`x-wk-current`, utils/current.js). Each entry's `data-active` follows as well. Not with `interactive`, which marks
    // the entry a click picks.
    'trackCurrent' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('bottom-nav', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $mobileOnly = BooleanProp::from($mobileOnly, true, 'bottom-nav', 'mobileOnly');
    $interactive = BooleanProp::from($interactive, false, 'bottom-nav', 'interactive');
    $trackCurrent = BooleanProp::from($trackCurrent, false, 'bottom-nav', 'trackCurrent');

    $isInteractive = filter_var($interactive, FILTER_VALIDATE_BOOLEAN);

    $classes = 'wk-bottom-nav '.WireKit::resolveClasses('bottom-nav', 'base', implode(' ', [
        // The layer token rather than its number, so a theme that moves the layer moves this too.
        'fixed inset-x-0 bottom-0 z-[var(--z-wk-sticky)]',
        'flex items-stretch justify-around',
        'border-t-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        // The bar writes in the text color of the surface it paints, so a part of the page that
        // sets its own colors gets both from its own tokens.
        'bg-[var(--color-wk-bg-elevated)]',
        'text-[color:var(--color-wk-text)]',
        'font-[family-name:var(--font-wk-sans)]',
        $mobileOnly ? 'md:hidden' : '',
    ]), $scope);

    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);
@endphp

{{-- A real <nav> landmark, so a screen-reader user can jump straight to it.

     The safe-area padding lives in dist/wirekit.css: on a phone with a home
     indicator, the bottom of the viewport is not the bottom of the usable screen,
     and a bar that ignores that puts its labels under the indicator. --}}
<nav
    @unless($attributes->has('aria-label') || $attributes->has('aria-labelledby')) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endunless
    data-wk-bottom-nav
    data-wk-scroll-inset="bottom"
    @if($isInteractive) x-data="{ active: null }" @endif
    @if(! $isInteractive && $trackCurrent) x-wk-current @endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    {{ $slot }}
</nav>
