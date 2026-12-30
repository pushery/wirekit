{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
{{-- WireKit Liquid Glass Extension — the first thing in the layout <body>.

     Not in <head>: the component emits an <svg>, and the HTML parser has no "in head"
     insertion mode for one, so it terminates that section and switches to the body — and
     every metadata tag after it, a canonical link, the Open Graph block, a layout's
     @stack('meta'), is reparented into the body, where a crawler does not look. The page
     still renders, so nothing on screen shows it.

     The wrong placement is deliberately not written out as a phrase: a guard scans these
     surfaces for it, and quoting it would trip the guard from the very comment that fixes it.
     Loads glass CSS, JS, and injects SVG filter definitions for Tier 2.

     Wrapped in @once, and that is a correctness requirement rather than tidiness:
     the filter carries an id, so a second render puts a duplicate id in the
     document. That is invalid HTML, and `getElementById` — which is what a CSS
     `url(#…)` reference resolves through — returns the first match, so the extra
     copies are dead weight that only makes the page harder to reason about.

     It became reachable when the documentation page started rendering the
     component per preview (each sandbox render needs its own filter) on a site
     whose layout already included it: four filters, six stylesheet links. @once
     keeps both cases correct — the standalone preview still gets its filter, and
     a layout that already provides one is not duplicated. --}}
@once
@php
    // The nonce, resolved the same way `fonts` and the asset directives resolve it.
    //
    // This component emits its own external assets (the chart emits only the ones a custom
    // adapter names), so each carries the nonce. Under a
    // `script-src 'strict-dynamic' 'nonce-…'` policy, the shape a nonce-based policy takes,
    // a `<script src>` without the nonce is not executed, and the Tier-2 runtime would be
    // missing with nothing in the page to say why. The stylesheet is the same question one
    // severity down: `style-src` with a nonce rejects an unnonced `<link rel="stylesheet">`
    // and the surface renders unstyled.
    $wkGlassNonce = \Pushery\WireKit\WireKit::cspNonce();

    // Each URL names the published file by a digest of its content, as every other asset of the
    // kit does: a file published again, by `wirekit:glass install --force` after an update or by
    // hand, is a new URL, so no browser or edge keeps serving the copy it replaced. A copy edited
    // by hand is named by its own content. Where nothing is published the URL carries no version.
    $wkGlassUrl = static function (string $file): string {
        $path = public_path('vendor/wirekit/glass/'.$file);
        $url = asset('vendor/wirekit/glass/'.$file);

        return is_file($path) ? $url.'?v='.\Pushery\WireKit\Support\AssetTags::version($path) : $url;
    };
@endphp
<link rel="stylesheet"@if($wkGlassNonce) nonce="{{ $wkGlassNonce }}"@endif href="{{ $wkGlassUrl('wirekit-glass.css') }}">
<script @if($wkGlassNonce)nonce="{{ $wkGlassNonce }}"@endif src="{{ $wkGlassUrl('wirekit-glass.js') }}" defer></script>

{{-- The filter block takes no room: its size is the SVG's own attributes and its position a
     class, never an inline style, which a `style-src` policy drops. --}}
<svg xmlns="http://www.w3.org/2000/svg"
     width="0" height="0"
     class="absolute overflow-hidden"
     aria-hidden="true">
    <defs>
        <filter id="wk-glass-refract"
                x="-10%" y="-10%" width="120%" height="120%"
                color-interpolation-filters="sRGB">
            <feTurbulence type="fractalNoise"
                         baseFrequency="0.015 0.015"
                         numOctaves="1"
                         seed="2"
                         result="noise"/>
            {{-- scale 60. A much lower scale displaces the backdrop without bending
                 it: a dotted grid behind the surface stays regular. At 60 the dots are
                 drawn into short arcs and still read as a pattern; much higher and
                 they dissolve into swirls and the pattern is lost. 60 is what the page
                 promises — "watch the dotted pattern bend behind the box". The
                 strength lives in the scale: a higher `baseFrequency` bends less, not
                 more. --}}
            <feDisplacementMap in="SourceGraphic"
                              in2="noise"
                              scale="60"
                              xChannelSelector="R"
                              yChannelSelector="G"/>
        </filter>
    </defs>
</svg>
@endonce
