{{-- optimistic-ui: n/a — client-only
     Its state is scroll position. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'threshold' => 1.5,
    'size' => config('wirekit.components.scroll-to-top.size', 'md'),
    // A corner: `bottom-end` (the default), `bottom-start`, `top-end` and `top-start` by the
    // direction of the page, `bottom-right`, `bottom-left`, `top-right` and `top-left` by the
    // screen. From left to right `bottom-end` is `bottom-right`.
    'position' => 'bottom-end',
    // Over a floating action button in the same bottom corner: centered on it, one gap above it.
    // Ignored in a top corner, where there is no button below to stand on.
    'aboveFab' => false,
    'forceVisible' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('scroll-to-top', $attributes->getAttributes());

    // An unknown value of one of these props is reported (Support\StrictnessGate) and renders as
    // the default; a bound `null` or empty string is the default without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('scroll-to-top', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);
    $position = \Pushery\WireKit\WireKit::validateProp('scroll-to-top', 'position', \Pushery\WireKit\Support\NumericProp::text($position ?: 'bottom-end'), ['bottom-end', 'bottom-start', 'top-end', 'top-start', 'bottom-right', 'bottom-left', 'top-right', 'top-left']);

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables and
    // `autofocus="false"` focuses — the opposite of what the call site says, with no error
    // either way. Strip such flags when their value reads as false, before the bag is printed.
    $attributes = \Pushery\WireKit\Support\BooleanProp::stripFalseHtmlFlags($attributes);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['@click']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $forceVisible = BooleanProp::from($forceVisible, false, 'scroll-to-top', 'forceVisible');
    $aboveFab = BooleanProp::from($aboveFab, false, 'scroll-to-top', 'aboveFab');

    // Scroll-to-top button — appears after scrolling past a configurable
    // viewport multiplier (default: 1.5x viewport height). Uses Alpine.js
    // scroll listener with requestAnimationFrame for smooth performance.
    $buttonClasses = 'wk-touch-target '.WireKit::resolveClasses('scroll-to-top', 'base', implode(' ', [
        'fixed z-[var(--z-wk-sticky)]',
        // Expands the tap area to 44×44 on coarse pointers without changing the
        // painted box, as on theme-controller and code-block. The class must not
        // force `position: relative` onto a host that is `fixed` by design, which
        // would throw the button off-screen.
        'inline-flex items-center justify-center',
        'rounded-full',
        'bg-[var(--color-wk-accent)]',
        'text-[color:var(--color-wk-accent-fg)]',
        'shadow-[var(--shadow-wk-lg)]',
        'cursor-pointer',
        'transition-all',
        'duration-[var(--transition-wk-duration)]',
        'ease-[var(--transition-wk-easing)]',
        'hover:bg-[var(--color-wk-accent-hover)]',
        'focus-visible:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        'focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
    ]), $scope);

    // Size classes: icon and button dimensions
    $sizeClasses = match ($size) {
        'sm' => 'h-[var(--size-wk-sm)] w-[var(--size-wk-sm)]',
        'lg' => 'h-[var(--size-wk-lg)] w-[var(--size-wk-lg)]',
        default => 'h-[var(--size-wk-md)] w-[var(--size-wk-md)]',
    };

    $iconSize = match ($size) {
        'sm' => 'h-3.5 w-3.5',
        'lg' => 'h-6 w-6',
        default => 'h-5 w-5',
    };

    // Position: four corners + custom via attributes.
    //
    // The two bottom corners carry `env(safe-area-inset-bottom, 0px)`; the top two do
    // not need it. On a notched iPhone the home-indicator inset is 34px, and without it the
    // lower half of the button's 44px coarse-pointer hit area would lie inside the gesture
    // strip, where a swipe-up gesture eats the taps. `.wk-fab` carries the same expression.
    //
    // `env()` is 0 in headless Playwright, so no browser test can see this either way.
    // Written out in full, twice, and not assembled from a variable.
    //
    // Tailwind scans this file as text, so a class assembled by string concatenation is
    // extracted with the PHP in it: the utility prefix, the opening bracket, a variable
    // reference and the closing bracket all become one candidate, and Tailwind emits a
    // rule for that nonsense selector while the class the component actually renders gets
    // none. The drift audit's reverse pass caught exactly that and named the expression as
    // an untraceable compiled selector.
    //
    // (And it caught it a second time, in the comment that first explained it — writing
    // the offending shape out verbatim re-emits the dead rule. Hence the prose.)
    //
    // Underscores rather than spaces for the same class of reason: an arbitrary value
    // containing a literal space is never compiled, so the offset silently falls back to
    // `auto`.
    //
    // The two bottom corners carry `env(safe-area-inset-bottom, 0px)`; the top two do not
    // need it. On a notched iPhone the home-indicator inset is 34px and this button sat
    // 16px up, so the lower half of its 44px coarse-pointer hit area lay inside the
    // gesture strip — where, in the library's own words, "the bottom row of a swipe-up
    // gesture eats the taps". `.wk-fab` already ships this expression.
    //
    // `--wk-scrollbar-inset` is a gutter at the end of the line. A corner named by the line takes
    // it at its end in either reading direction. A corner named by the screen takes it on the
    // side the end of the line is on: the right on a page that reads from the left, the left on
    // one that reads from the right, which is what each physical side's `rtl:` twin says.
    $positionClasses = match ($position) {
        'bottom-left' => 'bottom-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-bottom,0px))] left-[var(--padding-wk-x-lg)] rtl:left-[calc(var(--padding-wk-x-lg)_+_var(--wk-scrollbar-inset,0px))]',
        'top-right' => 'top-[var(--padding-wk-x-lg)] right-[calc(var(--padding-wk-x-lg)_+_var(--wk-scrollbar-inset,0px))] rtl:right-[var(--padding-wk-x-lg)]',
        'top-left' => 'top-[var(--padding-wk-x-lg)] left-[var(--padding-wk-x-lg)] rtl:left-[calc(var(--padding-wk-x-lg)_+_var(--wk-scrollbar-inset,0px))]',
        'bottom-right' => 'bottom-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-bottom,0px))] right-[calc(var(--padding-wk-x-lg)_+_var(--wk-scrollbar-inset,0px))] rtl:right-[var(--padding-wk-x-lg)]',
        'bottom-start' => 'bottom-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-bottom,0px))] start-[var(--padding-wk-x-lg)]',
        'top-end' => 'top-[var(--padding-wk-x-lg)] end-[calc(var(--padding-wk-x-lg)_+_var(--wk-scrollbar-inset,0px))]',
        'top-start' => 'top-[var(--padding-wk-x-lg)] start-[var(--padding-wk-x-lg)]',
        default => 'bottom-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-bottom,0px))] end-[calc(var(--padding-wk-x-lg)_+_var(--wk-scrollbar-inset,0px))]',
    };

    // Over a floating action button in the same corner, every term read from the tokens the
    // button reads (`.wk-fab` and fab/button.blade.php): its edge offset, the host's
    // `--wk-fab-lift`, its size, which steps down on a phone, and one gap. The inline edge is the
    // floating action button's own, on the same logical side it sits on (`end` and `start`), moved
    // in by half the difference of the two sizes, so this button stands centered on it in either
    // reading direction. Each side carries the button's `rtl:` twin as well, with the device's inset
    // of the other edge. One class per side and size, written out for the Tailwind scan.
    $stackedSize = null;

    if ($aboveFab && in_array($position, ['bottom-end', 'bottom-start', 'bottom-right', 'bottom-left'], true)) {
        $centeredOnFab = match ($size) {
            'sm' => [
                'start-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-left,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-sm))_/_2)] rtl:start-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-right,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-sm))_/_2)]',
                'end-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-right,0px)_+_var(--wk-scrollbar-inset,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-sm))_/_2)] rtl:end-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-left,0px)_+_var(--wk-scrollbar-inset,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-sm))_/_2)]',
            ],
            'lg' => [
                'start-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-left,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-lg))_/_2)] rtl:start-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-right,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-lg))_/_2)]',
                'end-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-right,0px)_+_var(--wk-scrollbar-inset,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-lg))_/_2)] rtl:end-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-left,0px)_+_var(--wk-scrollbar-inset,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-lg))_/_2)]',
            ],
            default => [
                'start-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-left,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-md))_/_2)] rtl:start-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-right,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-md))_/_2)]',
                'end-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-right,0px)_+_var(--wk-scrollbar-inset,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-md))_/_2)] rtl:end-[calc(var(--padding-wk-x-lg)_+_env(safe-area-inset-left,0px)_+_var(--wk-scrollbar-inset,0px)_+_(var(--size-wk-fab)_-_var(--size-wk-md))_/_2)]',
            ],
        };

        $positionClasses = 'bottom-[calc(var(--padding-wk-x-lg)_+_var(--wk-fab-lift,0px)_+_var(--size-wk-fab)_+_var(--gap-wk-sm)_+_env(safe-area-inset-bottom,0px))] '
            .(in_array($position, ['bottom-left', 'bottom-start'], true) ? $centeredOnFab[0] : $centeredOnFab[1]);

        // The size of this button over the floating action button. Its component carries it to the
        // root, where `.wk-fab-clearance` reads it to keep the end of a long page out from under
        // the pair.
        $stackedSize = match ($size) {
            'sm' => 'sm',
            'lg' => 'lg',
            default => 'md',
        };
    }

    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);

    // The button shows and hides itself with an `x-show` of its own, so a caller's `x-show` or
    // `wire:show` cannot sit on it as well: the parser drops a second attribute of one name, and
    // a bound `wire:show` would toggle the button against the threshold instead of with it. They
    // go on a wrapper that generates no box, with the rest of what is about the whole component
    // (Support\OuterAttributes), and the button still waits for its threshold inside.
    [$outerAttributes, $innerAttributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);
    $showScope = \Pushery\WireKit\Support\OuterAttributes::shows($outerAttributes);

    if ($showScope) {
        $attributes = $innerAttributes;
    }
@endphp

{{-- Alpine: listens to scroll events and shows button after threshold.
     Uses requestAnimationFrame to avoid jank on frequent scroll events. The wrapper is a span,
     the kind of element a button is, and holds the button alone: under `display: contents` any
     whitespace inside it would be text in the sentence around it. --}}
@if($showScope)
<span class="contents" {{ $outerAttributes }}>@endif
<button
    type="button"
    {{-- The scroll watching lives in resources/js/components/scroll-to-top.js.
         It cannot live here: three methods and two arrow functions, none of
         which Alpine's CSP build parses — under a strict policy the button
         never appeared, because nothing was listening to make it. --}}
    x-data="wirekitScrollToTop({ forceVisible: {{ $forceVisible ? 'true' : 'false' }}, threshold: {{ \Pushery\WireKit\Support\NumericProp::from($threshold, 0, 'scroll-to-top', 'threshold') }} })"
    x-show="visible"
    @unless($forceVisible) x-cloak @endunless
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0 translate-y-2"
    x-transition:enter-end="opacity-100 translate-y-0"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100 translate-y-0"
    x-transition:leave-end="opacity-0 translate-y-2"
    @click="scrollToTop()"
    {{-- Fixed in a corner: the page keeps an element that takes the focus out from under it
         (WCAG 2.4.11, resources/js/utils/scroll-inset.js). Hidden below its threshold, it
         covers nothing. --}}
    @if(str_starts_with($position, 'top')) data-wk-scroll-inset="top" @else data-wk-scroll-inset="bottom" @endif
    {{-- Over a floating action button it stands on `--wk-fab-lift` too, and the band a page may
         lift both by leaves it out. --}}
    @if($stackedSize !== null) data-wk-above-fab="{{ $stackedSize }}" data-wk-fab-lifted @endif
    {{-- aria-label via merge so a caller can override the default — a
         hardcoded attribute plus a separate $attributes bag renders a
         duplicate aria-label that the browser ignores (first wins).
         The default goes through the catalog: this button's only child is an
         aria-hidden glyph, so this string is its accessible name, and a merge
         default a German app never overrides is announced in English. --}}
    {{ $attributes->except('type')->merge(['aria-label' => __('wirekit::Scroll to top')])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$buttonClasses, $sizeClasses, $positionClasses])) }}
>
    {{-- Chevron up icon — decorative, label is on the button --}}
    <svg aria-hidden="true" class="{{ $iconSize }}" viewBox="0 0 20 20" fill="currentColor">
        <path fill-rule="evenodd" d="M10 17a.75.75 0 01-.75-.75V5.612L5.29 9.77a.75.75 0 01-1.08-1.04l5.25-5.5a.75.75 0 011.08 0l5.25 5.5a.75.75 0 11-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0110 17z" clip-rule="evenodd"/>
    </svg>
</button>@if($showScope)
</span>@endif