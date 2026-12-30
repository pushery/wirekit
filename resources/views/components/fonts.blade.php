{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // A CSP nonce for the inline <style> below. Left out, it resolves itself from
    // the container binding or Vite — see WireKit::cspNonce(). Pass one explicitly
    // when the application mints a value per response and publishes it nowhere.
    'nonce' => null,
    // A family for this page in place of `wirekit.fonts.sans`, `.serif` or `.mono`: a key
    // from the registry, of that category. Null keeps the configured one. For a font that
    // changes per shop or per tenant without touching the config; list such families in
    // `wirekit.fonts.publish` so they are published and keep their preload.
    'sans' => null,
    'serif' => null,
    'mono' => null,
    // Where the stylesheets of the families load from. `auto` takes the published copy where
    // it exists and the package's route otherwise. `package` always takes the route, for a
    // document with an opaque origin, such as a frame with `sandbox` and no
    // `allow-same-origin` or its `srcdoc`: a browser fetches a font of `@font-face` in CORS
    // mode, and the route answers a font with `Access-Control-Allow-Origin`, where the
    // published copy carries what the web server sends. The default comes from
    // `wirekit.components.fonts.source`, so a host can switch a call it does not write.
    'source' => config('wirekit.components.fonts.source', 'auto'),
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('fonts', $attributes->getAttributes());

    $wkNonce = $nonce ?? \Pushery\WireKit\WireKit::cspNonce();

    // `package` links the route for every family. A value it does not take is reported where the
    // developer is and reads as `auto` in production. An application that serves every file of
    // the kit through the route (`wirekit.assets.route_only`) takes it for its fonts as well.
    $wkFromPackage = \Pushery\WireKit\Support\StrictnessGate::enforce('fonts', 'source', (string) $source, ['auto', 'package'], 'auto') === 'package'
        || \Pushery\WireKit\Support\AssetTags::routeOnly();

    use Pushery\WireKit\Fonts\FontCss;
    use Pushery\WireKit\Fonts\FontPreset;
    use Pushery\WireKit\Fonts\FontRegistry;
    use Pushery\WireKit\Support\AssetTags;

    $fontConfig = config('wirekit.fonts', []);

    // A family named on this call wins over the configured one for this page only. A typo or a
    // family of the wrong kind is reported where the developer is, and in production the page keeps
    // the configured family.
    //
    // `sans` is the body font, `--font-wk-sans`, which the text of every component reads, so it
    // takes a serif family as well, as the configured one may be: a shop whose text is set in a
    // serif names it here. `serif` and `mono` take their own category.
    $wkCategories = ['sans' => ['sans', 'serif'], 'serif' => ['serif'], 'mono' => ['mono']];

    foreach (['sans' => $sans, 'serif' => $serif, 'mono' => $mono] as $wkSlot => $wkKey) {
        if (! filled($wkKey)) {
            continue;
        }

        $wkAllowed = [];
        foreach ($wkCategories[$wkSlot] as $wkCategory) {
            $wkAllowed = [...$wkAllowed, ...array_keys(FontRegistry::category($wkCategory))];
        }

        // The fallback is the configured family, so a key that names nothing changes nothing.
        $wkKey = \Pushery\WireKit\Support\StrictnessGate::enforce('fonts', $wkSlot, (string) $wkKey, $wkAllowed, (string) ($fontConfig[$wkSlot] ?? ''));

        if (in_array(FontRegistry::get($wkKey)?->category, $wkCategories[$wkSlot], true)) {
            $fontConfig[$wkSlot] = $wkKey;
        }
    }

    // Resolve configured font presets (null if not configured)
    $sansPreset = ($fontConfig['sans'] ?? null)
        ? FontRegistry::get($fontConfig['sans'])
        : null;
    $serifPreset = ($fontConfig['serif'] ?? null)
        ? FontRegistry::get($fontConfig['serif'])
        : null;
    $monoPreset = ($fontConfig['mono'] ?? null)
        ? FontRegistry::get($fontConfig['mono'])
        : null;

    // Helper: is this font activated but not yet published?
    //
    // The published copy is the fast path — the web server hands it over without
    // touching PHP. A configured font that was never published must not emit
    // nothing, or the page would silently fall back to system fonts, looking right
    // locally, where someone ran the publish once by hand, and wrong in production
    // where nobody did.
    //
    // So an unpublished font falls back to the package route
    // (`/wirekit/fonts/...`), which reads straight from the installed package and
    // is therefore always correct after `composer update`. The inert HTML comment
    // stays as well, in every environment: the route means the page looks right,
    // and the comment is what tells a developer they are paying for PHP on every
    // font request instead of serving a static file.
    //
    // With `source="package"` the route is asked for, so the family is no unpublished one and
    // gets neither the comment nor the log line.
    $warnMissing = fn (?FontPreset $preset) => ! $wkFromPackage
        && $preset
        && ! file_exists(public_path($preset->publishedCssPath()));

    // The log line beside that comment, written here because this is where a page asks for the
    // font: a process that only boots the application renders no page and needs none. Once per
    // preset and hour, see WireKitServiceProvider::warnUnpublishedFont().
    foreach (['sans' => $sansPreset, 'serif' => $serifPreset, 'mono' => $monoPreset] as $wkSlot => $wkPreset) {
        if ($warnMissing($wkPreset)) {
            \Pushery\WireKit\WireKitServiceProvider::warnUnpublishedFont($wkSlot, (string) $fontConfig[$wkSlot]);
        }
    }

    // The configured font-display, and whether the published copy actually
    // carries it. A plain `vendor:publish` copies the stylesheet verbatim, so it
    // keeps the `swap` the package ships however the config reads — and nothing
    // about that fails: the font still loads, just not the way it was asked to.
    // The comment is the only thing that would ever say so on this path, and it
    // is the same shape the unpublished-font case already uses.
    $fontDisplay = FontCss::display();

    $displayMismatch = function (?FontPreset $preset) use ($fontDisplay, $wkFromPackage): bool {
        // The route writes the configured value itself, so a family linked from there has none.
        if (! $preset || $wkFromPackage) {
            return false;
        }

        $published = public_path($preset->publishedCssPath());

        return file_exists($published)
            && ! FontCss::matchesConfiguredDisplay((string) file_get_contents($published), $fontDisplay);
    };

    // The URL to load a preset's CSS from: the published copy when it exists,
    // otherwise the package route. Its version is a digest of the file's content,
    // so a `composer update` that changes the file gives it a new URL rather than
    // serving last month's CSS from a one-year immutable cache, and one file has
    // one URL on every server and after every publish.
    //
    // On the route the font-display joins that cache key, because the route
    // substitutes it while serving: same file, same digest, different bytes.
    // Without it the immutable cache would keep answering with the previous
    // choice for a year, and the config would look like it did nothing. The
    // published path needs no such suffix — there the value is baked into the
    // file, so a re-publish with another value changes its digest on its own.
    /*
     * The primary weight's URL, for a preload — or null when there is nothing safe to
     * preload.
     *
     * Without one the LCP web font is discovered two round trips deep: the browser fetches the
     * page, finds a `<link rel="stylesheet">`, fetches and parses that, and only then learns
     * there is a font to download. The body text paints in the fallback for the whole of that
     * second trip, and the swap is the layout shift the metric-matched face exists to soften
     * rather than remove.
     *
     * Read out of the stylesheet rather than assembled from the key: the file is named after
     * the family (`Inter-Regular.woff2`, `VT323-Regular.woff2`), not the preset key, and every
     * bundled family carries exactly one Regular face, in parts by script
     * (`Inter-Regular.latin.woff2`). Parsing the `src` the browser would parse anyway means the
     * two can never disagree.
     *
     * Only when published as a static file and linked from there. The route-served fallback
     * resolves through PHP with a cache-busting query, so a preload of it would be a second,
     * differently-keyed request for the same bytes — the opposite of the point.
     */
    $preloadHref = function (FontPreset $preset) use ($wkFromPackage): ?string {
        if ($wkFromPackage) {
            return null;
        }

        $publishedCss = public_path($preset->publishedCssPath());

        if (! file_exists($publishedCss)) {
            return null;
        }

        $css = (string) file_get_contents($publishedCss);

        // The Regular face's Latin part, the one a page in Latin script loads: the faces stand in
        // ascending weight order, each split into parts by script with its Latin part last, so
        // the first Latin part of a bundled stylesheet is the 400 weight's. A stylesheet without
        // parts names the whole file, and its first `src` is that weight's.
        if (preg_match("/src:\s*url\(['\"]?([^'\")]+\.latin\.woff2)['\"]?\)/", $css, $m) !== 1
            && preg_match("/src:\s*url\(['\"]?([^'\")]+\.woff2)['\"]?\)/", $css, $m) !== 1) {
            return null;
        }

        $file = dirname($preset->publishedCssPath()).'/'.basename($m[1]);

        return file_exists(public_path($file)) ? asset($file) : null;
    };

    $fontHref = function (FontPreset $preset) use ($fontDisplay, $wkFromPackage): string {
        $published = public_path($preset->publishedCssPath());

        if (! $wkFromPackage && file_exists($published)) {
            return asset($preset->publishedCssPath()).'?v='.AssetTags::version($published);
        }

        // The bundled file's own content, the version the route keeps for a year. A key that
        // changed per render would give every page a new URL, and that cache would never be reused.
        $source = $preset->sourceCssPath();
        $version = is_file($source) ? AssetTags::version($source) : '0';

        return url('wirekit/fonts/'.$preset->cssFile).'?v='.$version.'-'.$fontDisplay;
    };
@endphp

{{-- Font CSS files — only loaded for activated and published fonts --}}
@if($sansPreset)
    {{-- The body face, and only the body face. Preloading the serif and mono presets would
         fetch two fonts a given page may never use, which is the classic preload mistake: it
         costs bandwidth and, worse, competes with the one font the reader is actually waiting
         on. `crossorigin` is not optional even same-origin — a font preload without it is
         ignored and the font is fetched a second time. --}}
    {{-- Not on the response to a `wire:navigate`, which Livewire requests with this header.
         It merges that page's head into the one on screen, keeps stylesheets and scripts, and
         replaces every other head element with the new copy, a preload included. The browser
         would fetch the font a second time for a preload nothing reads, on every navigation,
         while the font the first page loaded is already in use. --}}
    @if(! request()->headers->has('X-Livewire-Navigate') && ($preloadSans = $preloadHref($sansPreset)))
        <link rel="preload" as="font" type="font/woff2" href="{{ $preloadSans }}" crossorigin>
    @endif
    <link rel="stylesheet"@if($wkNonce) nonce="{{ $wkNonce }}"@endif href="{{ $fontHref($sansPreset) }}">
    @if($warnMissing($sansPreset))
    <!-- WireKit: Font '{{ $fontConfig['sans'] }}' is served through PHP because it was never published. It works, but a static file is faster. Run: php artisan wirekit:publish-fonts -->
    @endif
    @if($displayMismatch($sansPreset))
    <!-- WireKit: Font '{{ $fontConfig['sans'] }}' was published with a different font-display than wirekit.fonts.display ('{{ $fontDisplay }}') asks for. A plain vendor:publish copies the file verbatim. Run: php artisan wirekit:publish-fonts --force -->
    @endif
@endif

@if($serifPreset)
    <link rel="stylesheet"@if($wkNonce) nonce="{{ $wkNonce }}"@endif href="{{ $fontHref($serifPreset) }}">
    @if($warnMissing($serifPreset))
    <!-- WireKit: Font '{{ $fontConfig['serif'] }}' is served through PHP because it was never published. It works, but a static file is faster. Run: php artisan wirekit:publish-fonts -->
    @endif
    @if($displayMismatch($serifPreset))
    <!-- WireKit: Font '{{ $fontConfig['serif'] }}' was published with a different font-display than wirekit.fonts.display ('{{ $fontDisplay }}') asks for. A plain vendor:publish copies the file verbatim. Run: php artisan wirekit:publish-fonts --force -->
    @endif
@endif

@if($monoPreset)
    <link rel="stylesheet"@if($wkNonce) nonce="{{ $wkNonce }}"@endif href="{{ $fontHref($monoPreset) }}">
    @if($warnMissing($monoPreset))
    <!-- WireKit: Font '{{ $fontConfig['mono'] }}' is served through PHP because it was never published. It works, but a static file is faster. Run: php artisan wirekit:publish-fonts -->
    @endif
    @if($displayMismatch($monoPreset))
    <!-- WireKit: Font '{{ $fontConfig['mono'] }}' was published with a different font-display than wirekit.fonts.display ('{{ $fontDisplay }}') asks for. A plain vendor:publish copies the file verbatim. Run: php artisan wirekit:publish-fonts --force -->
    @endif
@endif

@php
    // Metric-matched fallbacks for the developer's own fonts.
    //
    // Every bundled family ships one of these, generated from its metrics. A
    // self-hosted font of the developer's own, which is the setup the null font
    // values are for, gets one from the numbers configured for it.
    //
    // Only the four overrides are emitted, and nothing is invented: a family with
    // no configured numbers has no entry here, because a guessed `size-adjust`
    // moves the layout in the other direction and looks deliberate doing it.
    $customFallbacks = [];

    foreach ((array) ($fontConfig['fallbacks'] ?? []) as $family => $spec) {
        if (! is_array($spec)) {
            continue;
        }

        // Narrowed to what a CSS font-family name may contain, rather than escaped.
        //
        // This string reaches a `<style>` block, so the sink is CSS rather than HTML and
        // Blade's own escaping is the wrong tool — it would turn a quote into `&#039;`
        // and produce a rule the browser drops. Escaping would also leave the question
        // open; narrowing answers it: after this, a name cannot carry a quote, a brace
        // or a semicolon at all, so there is nothing left to break out of.
        //
        // The value comes from the application's own config and is not user input. That
        // is the argument for trusting it, and it is exactly the argument that stops
        // being true the day someone builds this array from a database.
        $locals = array_values(array_filter(array_map(
            static fn ($name): string => trim((string) preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $name)),
            (array) ($spec['local'] ?? [])
        )));

        if ($locals === []) {
            continue;
        }

        // The family name is narrowed exactly like the local names above, and for the same
        // reason — it reaches the same `<style>` block. Blade's `{{ }}` is worse than nothing
        // here: inside `<style>` the browser
        // does not decode HTML entities, so an escaped quote stays the literal `&#039;` and
        // breaks the rule, while `;`, `{` and `}` pass through untouched.
        $safeFamily = trim((string) preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $family));

        if ($safeFamily === '') {
            continue;
        }

        // The four overrides are CSS <percentage> or <number> values and nothing else, so
        // they are validated rather than filtered: a value that is not one is dropped, not
        // cleaned up into something that still ends up in the rule. `105%; } body {
        // display: none } @font-face {` is the shape this refuses.
        $overrides = array_filter([
            'size-adjust' => $spec['sizeAdjust'] ?? null,
            'ascent-override' => $spec['ascentOverride'] ?? null,
            'descent-override' => $spec['descentOverride'] ?? null,
            'line-gap-override' => $spec['lineGapOverride'] ?? null,
        ], static fn ($v): bool => $v !== null && $v !== ''
            && preg_match('/^-?(?:\d+\.?\d*|\.\d+)%?$/', (string) $v) === 1);

        $customFallbacks[] = [
            'family' => $safeFamily,
            'src' => implode(', ', array_map(static fn (string $n): string => "local('".$n."')", $locals)),
            'overrides' => $overrides,
        ];
    }
@endphp

@foreach($customFallbacks as $fallback)
    {{-- Registers a local system font under "<family> Fallback" with the metrics
         of the developer's own face, so the text painted before the swap
         occupies the same box as the text painted after it. --}}
    <style @if($wkNonce)nonce="{{ $wkNonce }}"@endif>
        @font-face {
            font-family: '{{ $fallback['family'] }} Fallback';
            src: {!! $fallback['src'] !!};
            @foreach($fallback['overrides'] as $property => $value)
            {{ $property }}: {{ $value }};
            @endforeach
        }
    </style>
@endforeach

{{-- CSS Custom Properties — one declaration per configured category, and nothing
     for the others.

     A stand-in stack for an unconfigured category would compete with what
     `dist/wirekit.css` ships for the same token. Both are unlayered `:root` at the
     same specificity, so whichever came second would win, and placing this component
     after `@wirekitStyles` (which the integration page's ordering leads to) would
     replace the shipped stack with the stand-in, with nothing thrown and identical
     HTML either way. A declaration whose only job is to restate the shipped default
     has no job, so an unconfigured category emits nothing and the stylesheet's own
     value stands, from any position.

     The nonce is what keeps this block alive once an application drops
     'unsafe-inline' from style-src: from CSP Level 2 on, a nonce anywhere in a
     directive makes the browser ignore 'unsafe-inline' in that same directive, so
     there is no gradual transition — the block is either nonced or discarded. The
     discard is silent: the page renders and the typography falls back to the
     system font, which passes every HTML comparison and every header assertion. --}}
<style @if($wkNonce)nonce="{{ $wkNonce }}"@endif>
    :root {
        @if($sansPreset)--font-wk-sans: {!! $sansPreset->fontFamily() !!};@endif
        {{-- The icon nudge `dist/wirekit.css` ships is measured for Inter. Another sans sets its
             letters at another height, so its icons go back to the center of the line, as
             `wirekit:install --font` and the theme presets with a font of their own do. --}}
        @if($sansPreset && $sansPreset->key !== 'inter')--font-wk-icon-nudge: 0px;@endif
        {{-- Serif is the exception, and it is a fact about the stylesheet rather
             than a choice: `dist/wirekit.css` declares `--font-wk-sans` and
             `--font-wk-mono` and not `--font-wk-serif`. Omitting the other two
             lets a better value stand; omitting this one would leave the token
             undefined and drop every serif surface to the browser default. --}}
        --font-wk-serif: {!! $serifPreset ? $serifPreset->fontFamily() : 'ui-serif, Georgia, serif' !!};
        @if($monoPreset)--font-wk-mono: {!! $monoPreset->fontFamily() !!};@endif
    }
</style>
