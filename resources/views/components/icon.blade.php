{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    'name' => null,
    'size' => null,
])

@php
    use Pushery\WireKit\Icons\IconResolver;
    use Pushery\WireKit\Support\BlazeRender;
    use Pushery\WireKit\Support\UtilityClasses;
    use Pushery\WireKit\WireKit;

    // Under Blaze, which an application may let compile this view into a function, no composer
    // runs for it, and it does the composers' work on its bag and on its two props here
    // (Support\BlazeRender).
    if (BlazeRender::active($attributes)) {
        BlazeRender::normalize($attributes);
        $name = BlazeRender::prop($name);
        $size = BlazeRender::prop($size);
    }

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('icon', $attributes->getAttributes());

    // Resolve the semantic alias to the actual Blade Icon identifier. An icon without a name, as a
    // row of data can hand one over, is reported and resolves to none, which draws the placeholder a
    // missing icon draws; an empty name draws it without a report.
    if (! is_string($name)) {
        \Pushery\WireKit\Support\StrictnessGate::reject('icon', 'name', get_debug_type($name), 'the name of an icon, such as "check"', '');
    }

    $resolved = is_string($name) ? app(IconResolver::class)->resolve($name) : '';

    // Check if blade-icons is installed (provides the svg() helper function).
    // Graceful degradation: if the package is missing, render an empty `<span>`
    // placeholder + emit a one-time framework log entry so the rest of the
    // page still loads. Throwing a hard RuntimeException would kill any
    // page that uses an icon — including pages that use icons transitively
    // through other WireKit components (button close-icons, dropdown
    // chevrons, modal close buttons). The placeholder keeps the layout
    // intact and the dev sees the warning in storage/logs/laravel.log.
    if (! function_exists('svg')) {
        if (! defined('WIREKIT_BLADE_ICONS_WARNED')) {
            define('WIREKIT_BLADE_ICONS_WARNED', true);
            try {
                logger()->warning(
                    '[WireKit] <x-wirekit::icon> requires blade-ui-kit/blade-icons. '.
                    'Run: composer require blade-ui-kit/blade-icons blade-ui-kit/blade-heroicons. '.
                    'Rendering an empty placeholder until installed.'
                );
            } catch (\Throwable $e) {
                // Logger may not be bootstrapped (e.g. early console). Silent fallback.
            }
        }
    }

    // Size map. null preserves the historical h-5 w-5 default — non-null
    // replaces it so the caller's size choice wins over the package default.
    $sizeMap = [
        'xs' => 'h-3 w-3',
        'sm' => 'h-4 w-4',
        'md' => 'h-5 w-5',
        'lg' => 'h-6 w-6',
        'xl' => 'h-8 w-8',
        // 3rem, for a feature tile or an empty-state glyph, so that size never
        // needs a hand-written `h-12 w-12` on an icon.
        '2xl' => 'h-12 w-12',
    ];

    if ($size === null) {
        $sizeClasses = 'h-5 w-5';
    } else {
        // An unknown size is reported through the strictness gate, and where the gate does not
        // throw, validateProp returns the first allowed value ('xs').
        // A float beyond the integer range ends a request as an array key on PHP 8.5: read as text.
        $size = \Pushery\WireKit\Support\NumericProp::key($size);
        $validated = isset($sizeMap[$size])
            ? $size
            // A size the map does not know renders at md, the size an icon without `size` takes,
            // rather than at the first key of the map.
            : \Pushery\WireKit\Support\StrictnessGate::enforce('icon', 'size', $size, array_keys($sizeMap), 'md');
        $sizeClasses = $sizeMap[$validated];
    }

    // A11y default: icons are decorative unless the caller provides an
    // aria-label / aria-labelledby / role="img". In that case we do not
    // add aria-hidden — the caller is declaring it informative.
    // If the caller explicitly sets aria-hidden (true or false), we respect
    // their choice and never override.
    $callerAriaHidden = $attributes->get('aria-hidden');
    $callerAriaLabel = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label');
    $callerAriaLabelledBy = $attributes->get('aria-labelledby');
    $callerRole = $attributes->get('role');

    $isInformative = $callerAriaLabel || $callerAriaLabelledBy || $callerRole === 'img';
    $shouldSetHidden = $callerAriaHidden === null && ! $isInformative;

    // The size classes are the icon's one class block, so a personalization of `icon` reaches them.
    $iconClasses = WireKit::resolveClasses('icon', 'base', $sizeClasses);

    // A height or width utility in the caller's `class` replaces the icon's own on that axis, and a
    // `size-*` both: `UtilityClasses::yieldToCaller()` below takes them out of the icon's classes.
    // A bound `:class` arrives as an array, which toCssClasses() reads like `@class` does.
    $callerClass = \Illuminate\Support\Arr::toCssClasses($attributes->get('class', ''));

    // An icon keeps its drawn size in a flex row, where it would otherwise shrink with its
    // neighbors, down to nothing when the row is short of space. Outside a flex container the
    // class has no effect. A `shrink` utility of the caller's replaces it, so an icon meant to
    // give way still can.
    if (! UtilityClasses::has($callerClass, '/^shrink(?:-|$)/')) {
        $iconClasses .= ' shrink-0';
    }

    $mergedAttributes = $attributes->class(\Pushery\WireKit\Support\CompactClasses::list(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$iconClasses])));
    if ($shouldSetHidden) {
        $mergedAttributes = $mergedAttributes->merge(['aria-hidden' => 'true']);
    }
@endphp

{{-- Render the SVG icon via blade-icons, or a placeholder when blade-icons
     isn't installed yet. The placeholder preserves layout (same h/w as the
     real icon would have) and draws no glyph. It keeps the SVG branch's accessibility
     decision: hidden when decorative, named and role="img" when the caller named it.

     Blade-heroicons' raw SVG source files carry `aria-hidden="true"` baked
     into the root element — useful as a sensible default for decorative
     icons, but a screen-reader-skipping a11y bug when the developer marks
     an icon informative via `aria-label` / `aria-labelledby` / `role="img"`.
     We post-process the rendered SVG: strip any source-baked aria-hidden,
     then re-inject our resolved choice (or none, for informative icons).
     This guarantees the rendered SVG carries AT most one aria-hidden
     attribute, matching the developer's declared intent. --}}
@php
    // The render is attempted here, not inside the @if below, because it can fail in a
    // way the condition cannot see.
    //
    // The condition covered two of the three ways an icon goes missing: blade-icons not
    // installed at all, and an alias that resolved to '' because it is unknown. The third
    // is an alias that resolves perfectly onto a set nobody registered — `inbox` becomes
    // `heroicon-m-inbox` from a static preset table that never checks whether the glyph
    // exists. With blade-icons present and blade-heroicons absent, that name reaches svg(),
    // finds neither the set nor a fallback, and throws SvgNotFound. Nothing caught it, so
    // the page 500s — and icons render transitively through buttons, dropdowns and modals,
    // which is every page. The message is `Svg by name "heroicon-m-inbox" from set "default"
    // not found.`
    //
    // Catching SvgNotFound rather than pre-checking the registry is deliberate. svg() only
    // throws after exhausting the per-set fallback and the global one, so a developer who
    // configured either still gets their fallback icon; a registry check here would have
    // replaced it with this placeholder and called that a fix.
    $svgHtml = null;
    if (function_exists('svg') && $resolved !== '') {
        try {
            // BladeUI\Icons\Svg implements Htmlable, not __toString — use toHtml().
            $svgHtml = svg($resolved, $mergedAttributes->getAttributes())->toHtml();
        } catch (\BladeUI\Icons\Exceptions\SvgNotFound $e) {
            // Symmetric with the unknown-alias path in IconResolver, and for the same
            // reason: a console or test context should break loudly, because there the
            // missing package is a build problem somebody can fix now. An HTTP request
            // degrades, because taking the page down teaches the reader nothing.
            if (\Pushery\WireKit\Support\StrictnessGate::shouldThrowOnInvalid()) {
                throw $e;
            }

            \Pushery\WireKit\Icons\IconSetPackages::reportMissingSetOnce((string) $name, $resolved);
        }
    }
@endphp
@if ($svgHtml !== null)
@php
    // Strip every aria-hidden attribute from the outer <svg ...> open tag.
    // The blade-heroicons source bakes `aria-hidden="true"` into the SVG
    // root; our $mergedAttributes may also have injected one; we leave
    // neither in place and reapply our resolved choice on the line below.
    // Operating on the opening tag only (regex anchored at <svg…>) — never
    // touches nested SVG content (paths, <use>, embedded text labels).
    $svgHtml = preg_replace_callback(
        '/<svg\b([^>]*)>/i',
        function (array $m): string {
            // Drop every aria-hidden="..." occurrence inside the opening
            // tag's attribute list (preserving inter-attribute whitespace
            // collapsed to a single space).
            $cleaned = preg_replace('/\s*aria-hidden="[^"]*"/i', '', $m[1]);
            $cleaned = preg_replace('/\s+/', ' ', (string) $cleaned);

            return '<svg'.$cleaned.'>';
        },
        $svgHtml,
        1
    );
    // Reapply our resolved aria-hidden — only when:
    //   - we decided the icon is decorative (shouldSetHidden=true), or
    //   - the caller explicitly set aria-hidden (true or false) — we
    //     respect their literal value, including aria-hidden="false".
    $resolvedAriaHidden = null;
    if ($shouldSetHidden) {
        $resolvedAriaHidden = 'true';
    } elseif ($callerAriaHidden !== null) {
        $resolvedAriaHidden = (string) $callerAriaHidden;
    }
    if ($resolvedAriaHidden !== null) {
        $svgHtml = preg_replace(
            '/<svg\b/',
            '<svg aria-hidden="'.htmlspecialchars($resolvedAriaHidden, ENT_QUOTES).'"',
            $svgHtml,
            1
        );
    }

    // The directive stands against the echo below: Blade keeps a line break written after an
    // echo, and after the closing tag it is a space in the text that follows an inline icon,
    // `Saved ✓ .` rather than `Saved ✓.`.
@endphp
{!! $svgHtml !!}@else
    @php
        // The placeholder takes the SVG branch's decision, never a harder one. A decorative icon
        // already carries aria-hidden from the merge above. A named one has to stay in the
        // accessibility tree: forcing aria-hidden here removed the name wherever no SVG could
        // render, so an icon-only button lost its only accessible name. A name on a span is valid
        // only with a role, so it becomes an image unless the caller chose a role of its own.
        $placeholderAttributes = ['data-wk-icon-missing' => $name];
        if ($isInformative && $callerRole === null) {
            $placeholderAttributes['role'] = 'img';
        }

        // The span takes its width and height only as an inline block, and a display written
        // inline would win over a caller's `block` or `hidden`: it yields to a display the caller's
        // class sets.
        [$placeholderStyle, $placeholderDisplay] = \Pushery\WireKit\Support\UtilityClasses::yieldStyleToCaller($attributes, 'display:inline-block;');

        // The closing tag below stands against the directive: a line break after it would be a
        // space in the text that follows an inline icon.
    @endphp
    <span {{ $mergedAttributes->merge($placeholderAttributes + ($placeholderStyle !== '' ? ['style' => $placeholderStyle] : []))->class(\Pushery\WireKit\Support\CompactClasses::list(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$placeholderDisplay => $placeholderDisplay !== '']))) }}></span>@endif