{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
{{-- wirekit:spine-participant — this component joins the page-edge content spine. See docs/extending/spine-contract.md --}}
@props([
    'sticky' => false,
    'container' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('header', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $sticky = BooleanProp::from($sticky, false, 'header', 'sticky');
    $container = BooleanProp::from($container, false, 'header', 'container');

    // Header — top-level page header for app-shell layouts.
    //
    // Inline `display: flex; align-items: center` is the load-bearing layout
    // primitive: utility classes for decoration, inline style for layout that
    // has to hold in a page whose stylesheet does not come from a Tailwind
    // build that scanned this view. Without `display: flex` there, the slot
    // children stack vertically, and `<x-wirekit::spacer />` /
    // `margin-inline-start: auto` cannot push items to the far edge because the
    // container is not a flex parent.
    // `flex-wrap: wrap` keeps brand + nav cluster on a single row whenever they
    // fit, but lets them break to a second row on narrow viewports — without it
    // a long nav cluster (Dashboard / Projects / Team / Reports / Settings +
    // profile) collided with the brand on a 390px phone (the cluster's
    // `margin-inline-start: auto` pushed it on top of the brand instead of below it).
    // Desktop layout is unaffected: wrap only engages when content overflows.
    $headerStyle = 'display: flex; flex-wrap: wrap; align-items: center; width: 100%; gap: var(--gap-wk-md);';
    // `wk-header` marker: a developer prose wrapper that clamps its direct children
    // to a reading measure usually carves out WireKit components with
    // `> :not([class*="wk-"])`, and the marker is what keeps the header at the
    // parent's full width inside one.
    $classes = WireKit::resolveClasses('header', 'base', implode(' ', [
        'wk-header',
        // `w-full` keeps the header full-width inside docs.wirekit.app
        // flex-row preview wrapper (see footer.blade.php for full rationale).
        'w-full',
        // `flex-wrap` mirrors $headerStyle's inline rule, so a page with and a
        // page without the utility wrap the same way.
        // h-16 becomes a MIN-height once wrap engages (`min-h-16`) so a
        // wrapped second row doesn't squeeze its children's line-height.
        'flex flex-wrap items-center',
        // A brand with `truncate` among the children gives way before the row breaks, as it does
        // in a navbar: it enters the row at no width, so the row breaks into lines only for what
        // cannot shrink; beside a `spacer`, which grows too, it grows 999 times faster, up to the
        // width of its name and never past it; and below that it cuts the name (the brand carries
        // `min-w-0` itself).
        '[&>[data-wk-brand-truncate]]:basis-0 [&>[data-wk-brand-truncate]]:grow-[999] [&>[data-wk-brand-truncate]]:max-w-max',
        'min-h-16',
        // The bar writes in the text color of the surface it paints, so a part of the page that
        // sets its own colors gets both from its own tokens.
        'bg-[var(--color-wk-bg-elevated)]',
        'text-[color:var(--color-wk-text)]',
        'border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'px-[var(--padding-wk-x-lg)]',
        'py-[var(--padding-wk-y-sm)]',
        'gap-[var(--gap-wk-md)]',
    ]), $scope);

    // The chrome layer, not the shared sticky one. A popover opened in page content is a
    // teleported panel at --z-wk-dropdown (50), and at --z-wk-sticky (40) this bar would be
    // painted over — arithmetic, not a quirk. A panel anchored inside
    // this bar opens downward and never overlaps it, so nothing is lost; a modal is still
    // above, which is correct.
    // Sticks below a strip above the page (`--wk-strip-inset`, 0px without one), not under it.
    $stickyClasses = $sticky ? 'sticky top-[var(--wk-strip-inset,0px)] z-[var(--z-wk-chrome)]' : '';

    // When `:container="true"`, the inner wrapper takes 100% of the header
    // content area up to the 2xl container limit and centers itself with
    // auto margins. The flex + width / max-width / margin properties are
    // inlined for the same reason as the outer header.
    $innerStyle = 'display: flex; flex-wrap: wrap; align-items: center; width: 100%; max-width: var(--size-wk-container-2xl, 96rem); margin-inline: auto; gap: var(--gap-wk-md);';

    // An inline display wins over every class of the caller's, one under a breakpoint included:
    // where the caller's class reaches for a display, it is left out here and comes back as its
    // utility.
    [$headerStyle, $headerStyleClasses] = \Pushery\WireKit\Support\UtilityClasses::yieldStyleToCaller($attributes, $headerStyle);
@endphp

<header @if($sticky) data-wk-scroll-inset="top" @endif {{ $attributes->merge($headerStyle ? ['style' => $headerStyle] : [])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, $stickyClasses, $headerStyleClasses => $headerStyleClasses !== ''])) }}>
    @wirekitLast($container)
        <div class="flex flex-wrap items-center w-full max-w-[var(--size-wk-container-2xl,96rem)] mx-auto gap-[var(--gap-wk-md)] [&>[data-wk-brand-truncate]]:basis-0 [&>[data-wk-brand-truncate]]:grow-[999] [&>[data-wk-brand-truncate]]:max-w-max" style="{{ $innerStyle }}">
            {{ $slot }}
        </div>
    @else
        {{ $slot }}
    @endwirekitLast
</header>
