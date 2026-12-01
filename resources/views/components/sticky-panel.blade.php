{{-- optimistic-ui: n/a — client-only
     Its state is scroll shadows. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    // Distance from the viewport top when pinned (any CSS length). Also drives the
    // default max-height: calc(100dvh - 2*offset), leaving the offset above + below.
    'offset' => '2rem',
    // Explicit max-height override (CSS length); null = the calc above.
    'maxHeight' => null,
    // The panel's width ceiling, not a fixed width. It fills the column it is
    // given and stops growing here — so a two-column desktop layout gets exactly
    // this, and a stacked mobile layout gets the full width instead of a narrow
    // card floating in a wide space. `width: <this>; max-width: 100%` would cap
    // the wrong end: that ceiling only bites when the container is narrower, and
    // the case that actually happens is the container being wider.
    'width' => '20rem',
    // Tailwind breakpoint at/above which the panel sticks. Below it, mobileBehavior applies.
    'hideBelow' => 'md',
    // Below the breakpoint: 'inline' (un-stick, render in flow) or 'hide' (display:none).
    'mobileBehavior' => 'inline',
    // Accessible name for the panel and for its scrollable body — and the switch that makes
    // that body a landmark. It fell back to "Panel content", so two panels on one page were two
    // rotor entries with the same name (axe: `landmark-unique`). Unnamed, the body keeps
    // `tabindex="0"` and no role: reachable per WCAG 2.1.1, deliberately not a destination.
    'label' => null,
    // Show top/bottom overflow shadows on the body. They render as overlays above
    // the content (.wk-scroll-shadow-top/-bottom + an IntersectionObserver over
    // edge sentinels), so hovered rows/buttons never cover them. For a plain-CSS
    // variant on your own containers, the .wk-scroll-shadow utility still exists.
    'scrollShadow' => true,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('sticky-panel', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $scrollShadow = BooleanProp::from($scrollShadow, true, 'sticky-panel', 'scrollShadow');

    $hideBelowValue = match ($hideBelow) {
        'sm', 'md', 'lg', 'xl' => $hideBelow,
        default => WireKit::validateProp('sticky-panel', 'hideBelow', $hideBelow, ['sm', 'md', 'lg', 'xl']),
    };
    $mobileBehaviorValue = match ($mobileBehavior) {
        'inline', 'hide' => $mobileBehavior,
        default => WireKit::validateProp('sticky-panel', 'mobileBehavior', $mobileBehavior, ['inline', 'hide']),
    };

    // `position: sticky` engages only at/above the breakpoint (literal classes so
    // Tailwind scans them); below it the <aside> falls back to static (mobile inline).
    $stickyClass = match ($hideBelowValue) {
        'sm' => 'sm:sticky',
        'lg' => 'lg:sticky',
        'xl' => 'xl:sticky',
        default => 'md:sticky',
    };

    // The width ceiling belongs to the stuck layout only. Below the breakpoint
    // the panel un-sticks and renders in normal flow, where a ceiling meant for
    // a side column would leave a narrow card sitting in a wide space, beside
    // wider siblings.
    //
    // Literal classes rather than an interpolated prefix, for the same reason
    // the sticky class above is literal: Tailwind scans source text, and a class
    // it never sees in the source is a class it never generates.
    $maxWidthClass = match ($hideBelowValue) {
        'sm' => 'sm:max-w-[var(--wk-sticky-panel-w)]',
        'lg' => 'lg:max-w-[var(--wk-sticky-panel-w)]',
        'xl' => 'xl:max-w-[var(--wk-sticky-panel-w)]',
        default => 'md:max-w-[var(--wk-sticky-panel-w)]',
    };
    // 'hide' mode: collapse the panel entirely below the breakpoint.
    $hideClass = $mobileBehaviorValue === 'hide'
        ? match ($hideBelowValue) {
            'sm' => 'max-sm:hidden',
            'lg' => 'max-lg:hidden',
            'xl' => 'max-xl:hidden',
            default => 'max-md:hidden',
        }
        : '';

    // dvh (dynamic viewport height) smooths the iOS/Android address-bar collapse jump.
    // One value each, so a `;` in them carries no declaration of its own (Support\CssValue).
    $offset = \Pushery\WireKit\Support\CssValue::prop($offset, 'sticky-panel', 'offset', '2rem');
    $width = \Pushery\WireKit\Support\CssValue::prop($width, 'sticky-panel', 'width', '20rem');
    $maxHeight = \Pushery\WireKit\Support\CssValue::prop($maxHeight, 'sticky-panel', 'maxHeight');
    $resolvedMaxHeight = $maxHeight ?? "calc(100dvh - 2 * {$offset})";

    $asideClasses = WireKit::resolveClasses('sticky-panel', 'aside', implode(' ', [
        'self-start',
        $stickyClass,
        $maxWidthClass,
        $hideClass,
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    // Flex column (not a fixed 3-row grid) so an absent header / footer collapses
    // cleanly and the body always fills the remaining height + scrolls.
    $componentClasses = WireKit::resolveClasses('sticky-panel', 'component', implode(' ', [
        'flex flex-col overflow-hidden',
        // The panel writes in the text color of the surface it paints, so a part of the page that
        // sets its own colors gets both from its own tokens.
        'bg-[var(--color-wk-bg-elevated)]',
        'text-[color:var(--color-wk-text)]',
        'border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'rounded-[var(--radius-wk-lg)]',
        'shadow-[var(--shadow-wk-md)]',
    ]), $scope);
@endphp

{{-- `<aside>` is a `complementary` landmark, unconditionally and whether or not it has a
     name. Two unnamed panels on one page are therefore two anonymous landmarks with the
     same built-in name, which is what axe reports as `landmark-unique` — and a landmark a
     reader cannot tell from its neighbor is worse than no landmark, because it appears in
     the landmark list and leads nowhere identifiable.

     So the landmark is opt-in, exactly as notification-center's list is: with a `label` this
     is an `<aside>` with a name, without one a plain `<div>` that looks and behaves
     identically. `filled()` rather than a truthiness check — an interpolated caller value can
     arrive as an empty string, and an `<aside aria-label="">` is an anonymous landmark
     wearing an attribute. --}}
<{{ filled($label) ? 'aside' : 'div' }} data-wk-prose-skip
    {{ $attributes->merge(['style' => 'top: '.($offset).'; width: 100%; --wk-sticky-panel-w: '.($width).';'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$asideClasses])) }}
    @if(filled($label)) @unless($attributes->has('aria-label') || $attributes->has('aria-labelledby')) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endunless @endif
>
    {{-- Paper does not scroll: on paper the panel and its body grow to all they hold. --}}
    <div data-wk-print-expand class="{{ $componentClasses }}" style="max-height: {{ $resolvedMaxHeight }};">
        @if(\Pushery\WireKit\Support\SlotContent::given($header ?? null))
            {{-- Non-scrolling header, pinned to the top of the panel. --}}
            <div class="shrink-0 px-[var(--padding-wk-x-md)] py-[var(--padding-wk-x-md)] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
                {{ $header }}
            </div>
        @endif

        @if($scrollShadow)
            {{-- Scrollable body with overlay scroll shadows. The shadows are absolute
                 siblings painted above the content (.wk-scroll-shadow-top/-bottom) —
                 the earlier background-based approach sat under children, so a hovered
                 row/button at a scroll edge covered the affordance. An
                 IntersectionObserver over the two 1px edge sentinels drives each
                 side's visibility (a sentinel out of the scrollport = more content
                 that way); x-cloak keeps the overlays hidden without JS. The body
                 itself stays a keyboard-reachable region (WCAG 2.1.1) with
                 overscroll-contain. --}}
            {{-- The wrapper is itself a flex column so the scroller's height resolves
                 through the flex chain (flex-1 min-h-0 at every level). A plain
                 wrapper + h-full scroller does not constrain: a percentage height
                 can't resolve against a flex-grown (indefinite) parent, so the
                 scroller silently grew to its content and never scrolled. --}}
            <div class="relative flex flex-col flex-1 min-h-0" x-data="wirekitStickyPanelShadows()">
                <div
                    x-ref="scroller"
                    data-wk-print-expand
                    {{-- Reachability unconditional, landmark opt-in — and both branches of this
                         `@if($scrollShadow)` carry the same shape, so `:scroll-shadow="false"`
                         behaves like the default. --}}
                    tabindex="0"
                    @if(filled($label)) role="region" aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endif
                    class="relative flex-1 min-h-0 overflow-y-auto overscroll-contain wk-scrollbar px-[var(--padding-wk-x-md)] py-[var(--padding-wk-x-md)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] focus-visible:ring-inset"
                >
                    <div x-ref="topSentinel" aria-hidden="true" class="h-px"></div>
                    {{ $slot }}
                    <div x-ref="bottomSentinel" aria-hidden="true" class="h-px"></div>
                </div>
                <div aria-hidden="true" x-cloak x-show="topShadow" x-transition.opacity class="wk-scroll-shadow-top"></div>
                <div aria-hidden="true" x-cloak x-show="bottomShadow" x-transition.opacity class="wk-scroll-shadow-bottom"></div>
            </div>
        @else
            {{-- Scrollable body, no shadow affordance (:scrollShadow="false"). --}}
            <div
                data-wk-print-expand
                tabindex="0"
                @if(filled($label)) role="region" aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endif
                class="relative flex-1 min-h-0 overflow-y-auto overscroll-contain wk-scrollbar px-[var(--padding-wk-x-md)] py-[var(--padding-wk-x-md)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] focus-visible:ring-inset"
            >
                {{ $slot }}
            </div>
        @endif

        @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($footer ?? null))
            {{-- Non-scrolling footer, pinned to the bottom of the panel. --}}
            <div class="shrink-0 px-[var(--padding-wk-x-md)] py-[var(--padding-wk-x-md)] border-t-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
                {{ $footer }}
            </div>
        @endwirekitLast
    </div>
</{{ filled($label) ? 'aside' : 'div' }}>
