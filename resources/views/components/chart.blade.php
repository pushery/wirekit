{{-- optimistic-ui: n/a — client-only
     It renders a dataset the server already sent. --}}
{{-- Chart component — renders a chart container with Alpine.js lifecycle management.
     The inner mount element branches on the active adapter's rendersTo():
       - 'canvas' for raster libraries (Chart.js)
       - 'div'    for SVG libraries (ApexCharts)
     wire:ignore prevents Livewire's DOM morphing from destroying the chart state.
     role="img" marks the chart as a graphical element for screen readers. --}}
@php
    // The chart is a CLASS-based component (<x-wirekit-chart>, single hyphen) — the
    // Component class supplies the chart data and $height. Rendered anonymously as
    // <x-wirekit::chart> (double colon) there is no class, so fail with a clear,
    // actionable message instead of the cryptic "Undefined variable $height" the
    // view would otherwise throw further down. The class — and the direct
    // Blade-string render tests — always supply $height, so this guard only trips
    // the unsupported anonymous tag.
    if (! isset($height)) {
        throw new \RuntimeException(
            'WireKit: the chart is a class-based component — use <x-wirekit-chart …> '
            .'(single hyphen), not the anonymous <x-wirekit::chart …>. '
            .'See https://docs.wirekit.app/components/chart'
        );
    }

    // Extract caller's aria-label (if any) and render it explicitly so we can
    // supply a fallback; drop it from the bag to avoid emitting a duplicate
    // attribute when the bag is echoed below.
    //
    // The fallback goes through `__()` like every other built-in accessible name in
    // this package. It was the one hardcoded string: a reader on a Spanish site heard the
    // English word, and the only way out was publishing the view — which then drifts
    // on every update.
    $chartAriaLabel = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label', __('wirekit::Chart'));

    // A fallback name is a placeholder, not a description: "Chart" tells a reader that
    // something graphical is here and nothing about the data in it. The documentation
    // calls a descriptive label the minimum accessibility contract for a chart, and a
    // contract nothing checks is one that goes unmet unnoticed — so say it once, where
    // the developer is already looking.
    //
    // Debug only, and it never throws: a chart described by neighboring text (a figure
    // caption, a data table beside it) is a legitimate composition, and a fatal here
    // would break a page that is already accessible.
    //
    // Nor does it fire for a chart that is named another way or has nothing to say: one
    // named by `aria-labelledby` reads that name, and one hidden from assistive technology
    // with `aria-hidden="true"`, such as a decorative sparkline beside the figure it draws,
    // announces nothing at all.
    $chartIsNamedOrHidden = $attributes->has('aria-label')
        || filled($attributes->get('aria-labelledby'))
        || filter_var($attributes->get('aria-hidden'), FILTER_VALIDATE_BOOLEAN);

    if ((bool) config('app.debug') && ! $chartIsNamedOrHidden) {
        logger()->warning(
            'wirekit::chart: this chart renders to a canvas that assistive technology cannot read, and it '
            .'has no aria-label — so it announces only "Chart". Pass a label that summarizes what the data '
            .'shows — for example: Monthly revenue, January to December. Peaks in December. '
            .'See https://docs.wirekit.app/components/chart'
        );
    }

    // Merge caller-supplied inline `style` with the component's own hardcoded
    // style (size, display, overflow, position). Without this manual merge Blade would emit
    // two separate `style=""` attributes on the same element — only the first
    // wins in every browser, so the caller's overrides (e.g. max-width) would
    // silently disappear. We strip `style` from the bag, concatenate the
    // default style first, caller style second (caller wins on duplicate
    // properties because later declarations override earlier ones).
    //
    // overflow: hidden on the chart wrapper is non-negotiable — ApexCharts
    // SVG renders with overflow: visible by default, which lets smooth-line
    // interpolations overshoot the plot area and visibly escape the chart
    // container into surrounding page content. Clipping at the wrapper edge
    // contains the SVG without affecting ApexCharts' tooltip positioning
    // (tooltips are absolute-positioned inside the wrapper but their target
    // points stay within the plot area).
    //
    // No background of its own: the chart stands on the surface of its container, a card, a
    // footer or the page, as the drawing libraries do. The page color painted here would show
    // as a pale box on a card in any theme that lifts its cards off the page. A caller's `style`
    // can still give the chart one.
    /*
     * Wrapper width must be inline `width: 100%` — not the Tailwind
     * `w-full` utility. In every rendering context that doesn't load
     * the developer's Tailwind bundle (a docs-preview iframe-srcdoc,
     * or any tenant-isolated context with its own CSS scope) the
     * `.w-full` class doesn't match any rule, the wrapper collapses
     * to `width: auto`, and the chart inside resolves its 100%
     * against the auto-shrunk parent, drawing at a fraction of its
     * container's width. `min-width: 0`
     * cooperates with flex-grid contexts where children default to
     * `min-width: auto` (= content size). `display: block` belt-and-
     * suspenders against any "inline display" parent (where the
     * Tailwind utility names would be `inline‑flex` and `inline‑grid`,
     * spelled here with a non-breaking hyphen U+2011 so Tailwind v4's
     * content scanner doesn't extract these prose mentions as
     * generated classes — they're only mentioned as documentation
     * here, not actually emitted on any DOM element).
     */
    $callerStyle = (string) $attributes->get('style', '');

    // Inline mode renders the wrapper + inner mount as `<span>` elements so
    // the whole tree is phrasing content and stays legal inside a `<p>` —
    // critical for inline-sparkline usage in running prose where HTML5's
    // parser auto-closes the paragraph on the first `<div>` descendant.
    // The `<span>` shape uses `display: inline-block` so layout dimensions
    // (height, width) still apply.
    $wrapperTag = ($inline ?? false) ? 'span' : 'div';
    $defaultDisplay = ($inline ?? false) ? 'inline-block; vertical-align: middle' : 'block';
    // One value for the height, so a `;` in it carries no declaration of its own (Support\CssValue).
    $height = \Pushery\WireKit\Support\CssValue::prop($height, 'chart', 'height', '380px');
    $defaultStyle = "width: 100%; min-width: 0; display: {$defaultDisplay}; height: {$height}; overflow: hidden; position: relative;";
    $chartAttributes = $attributes->except(['aria-label', 'style']);

    // 'canvas' when the prop is missing, as it is in a Blade render that does not
    // go through the Component class.
    $resolvedMountElement = $mountElement ?? 'canvas';

    // The tip of a shortened axis label (utils/chart-label-tips.js), with the look of the tooltip's
    // panel as a block of its own. Only where ApexCharts draws: a chart on a canvas never shortens its
    // labels. `fixed`, so the `overflow: hidden` of this frame does not clip it.
    $labelTipClasses = ($resolvedMountElement === 'div' && ($labelTips ?? true))
        ? \Pushery\WireKit\WireKit::resolveClasses('chart', 'label-tip', implode(' ', [
            'fixed',
            'w-max',
            'z-[var(--z-wk-tooltip)]',
            'max-w-[var(--size-wk-tooltip-max)]',
            'px-[var(--padding-wk-x-sm)]',
            'py-[var(--padding-wk-y-xs)]',
            'bg-[var(--color-wk-tooltip-bg)]',
            'text-[color:var(--color-wk-tooltip-text)]',
            'text-[length:var(--text-wk-sm)]',
            'font-[family-name:var(--font-wk-sans)]',
            'rounded-[var(--radius-wk-sm)]',
            'shadow-[var(--shadow-wk-md)]',
        ]))
        : null;

    // Wire-streaming attributes — when wireStream is
    // set, the Alpine factory listens for matching x-on:<event>.window events
    // and appends the incoming `point` payload into the chart via the library's
    // imperative API. Three data-* attributes carry the configuration so the
    // factory can read them at init-time without an additional config-merge step.
    $wireStreamEvent = $wireStream ?? null;
    $wireStreamModeAttr = $wireStreamMode ?? 'strict';
    $wireStreamCapAttr = (int) ($wireStreamCap ?? 100);

    // Replay-button contract — docs sites surface a `↻ Replay` button on
    // previews whose root carries `data-replayable="true"`. Auto-opt-in
    // when wireStream is bound (every streaming chart is replay-worthy:
    // clicking replay resets the live ticker), otherwise honor the
    // explicit `replayable` prop. Caller-supplied `data-replayable`
    // attributes on `<x-wirekit-chart>` still pass through via the
    // attribute bag (we don't strip the key), and the first-class
    // prop is the recommended path.
    $emitReplayable = ($replayable ?? false) || $wireStreamEvent !== null;
    // Caller-supplied `data-replayable` (on `<x-wirekit-chart>` directly)
    // still flows through the attribute bag; pull it out so we can emit
    // it on the outer wrapper instead of the inner `x-data` element.
    $callerReplayable = $chartAttributes->get('data-replayable');
    $chartAttributes = $chartAttributes->except(['data-replayable']);
    // The marker below is a package contract, not a pass-through slot: a caller
    // who sets `data-wk-chart` themselves would otherwise put the attribute on
    // the tag twice, and a host reading it would get whichever the parser kept.
    $chartAttributes = $chartAttributes->except(['data-wk-chart']);
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on the element
    // that runs the chart, which would keep it: CallerRef::onRoot() hands it to the root above.
    // The replay wrapper, when there is one, is no root, so it does not stand in the way.
    $chartAttributes = \Pushery\WireKit\Support\CallerRef::onRoot($chartAttributes);
    $needsReplayWrapper = $emitReplayable || $callerReplayable !== null;

    // The list of the points' links and the data table render beside the drawing, outside its
    // `wire:ignore`. Each is an element of its own, so in a grid or a flex row of the caller's it
    // would take a place of its own beside the chart, the links as soon as one of them has the
    // focus. With either of them the chart renders inside one element that holds every part, the
    // replay wrapper where that renders anyway. An inline chart writes its links as spans in its
    // sentence and takes no table.
    $holdsCompanions = ! ($inline ?? false) && ($pointLinks !== [] || $tableMode !== null);
    $needsWrapper = $needsReplayWrapper || $holdsCompanions;

    // That element is then the chart's outermost one, the one its container lays out, so it takes
    // what places the component: the caller's `class`, and `wire:key`, `x-show` and the attributes
    // that come with them (Support\OuterAttributes). `style` stays on the chart, where its height
    // is, and so does everything that names or addresses it: `id`, the ARIA attributes, a `data-*`
    // attribute and the caller's `x-ref`.
    $wrapperAttributes = new \Illuminate\View\ComponentAttributeBag;

    if ($needsWrapper) {
        [$wrapperAttributes, $chartAttributes] = \Pushery\WireKit\Support\OuterAttributes::split($chartAttributes);
        $wrapperAttributes = $wrapperAttributes->merge($chartAttributes->only(['class'])->getAttributes());
        $chartAttributes = $chartAttributes->except(['class']);
    }

    // The display and the position written inline would win over every class, so a caller's
    // `hidden md:block` or `absolute` would never reach the chart. On the element that takes the
    // caller's class they are left out where that class sets them, and come back as utilities
    // that the caller's own class replaces (Support\UtilityClasses::yieldStyleToCaller). The
    // width stays inline: the parent sets the chart's width.
    [$frameStyle, $frameStyleClasses] = \Pushery\WireKit\Support\UtilityClasses::yieldStyleToCaller($chartAttributes, $defaultStyle);
    $mergedStyle = trim($frameStyle.' '.$callerStyle);
    [$wrapperStyle, $wrapperStyleClasses] = \Pushery\WireKit\Support\UtilityClasses::yieldStyleToCaller(
        $wrapperAttributes,
        'display: '.(($inline ?? false) ? 'inline-block' : 'block').'; width: 100%; min-width: 0;',
    );

    // The scripts a custom adapter names in `scripts()`. Both built-in adapters name none, so
    // the nonce is only resolved when there is a tag to put it on.
    $wkChartScripts = $adapterScripts ?? [];
    $wkChartScriptNonce = $wkChartScripts !== [] ? \Pushery\WireKit\WireKit::cspNonce() : null;

    // A long table hands its rows to the browser as text, so a chart of many points does not send
    // each of them as markup (Charts\ChartDataTable::MOST_ROWS_IN_THE_MARKUP).
    $wkRowsInTheBrowser = $tableMode !== null && \Pushery\WireKit\Charts\ChartDataTable::rowsInTheBrowser($tableModel);
    // The rows stand in a script element of type application/json, which a browser never runs; it
    // carries the page's nonce all the same, as every script element the kit writes does.
    $wkRowsNonce = $wkRowsInTheBrowser ? \Pushery\WireKit\WireKit::cspNonce() : null;
@endphp
{{-- One tag per URL per response, keyed on the URL, so two charts on one page load the
     library once, and a second adapter on the same page still gets its own. `defer` runs the
     tags in the order the adapter lists them, after the document is parsed and before Livewire
     starts Alpine on DOMContentLoaded. `data-navigate-once` keeps `wire:navigate` from running
     a tag a second time. --}}
@foreach ($wkChartScripts as $wkChartScript)
    @once('wirekit-chart-script:'.$wkChartScript)
        <script src="{{ $wkChartScript }}" defer data-navigate-once="true"@if ($wkChartScriptNonce) nonce="{{ $wkChartScriptNonce }}"@endif></script>
    @endonce
@endforeach
@if ($needsWrapper)
    {{-- The element around every part of the chart. It carries `data-replayable="true"` for
         docs.wirekit.app's replay button when the chart is replayable, and it must be a
         different element than the chart's `x-data` scope: the replay path does
         `target.innerHTML = ''; target.innerHTML = saved; Alpine.initTree(target)`, and a
         target that carried `x-data` would keep its initialized scope, so the chart's `init()`,
         which draws the chart and its entrance, would never run again. Around a chart in a
         non-Alpine, non-`wire:ignore` element the whole chart is destroyed and drawn anew.
         Its display and width are written inline for the reason the chart's own are, and
         `min-width: 0` lets it shrink in a flex row as the chart does. --}}
    <{{ $wrapperTag }} data-wk-prose-skip
        @if ($needsReplayWrapper) data-replayable="true" @endif
        {{ $wrapperStyleClasses === '' ? $wrapperAttributes : $wrapperAttributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($wrapperAttributes, [$wrapperStyleClasses])) }}
        style="{{ $wrapperStyle }}"
    >
@endif
<{{ $wrapperTag }} data-wk-prose-skip
    x-data="{{ $alpineComponent }}({{ \Pushery\WireKit\Support\AlpinePayload::from($chartConfig) }})"
    {{-- The one stable signal that says "a chart renders here", carrying the
         active adapter's library identifier as its value. A host that defers a
         chart library until the first chart appears has nothing else to aim at:
         the component emits no `wk-*` class of its own, so before this the only
         handle was the Alpine factory's name — an implementation detail whose
         rename is not a breaking change from here, which makes a selector built
         on it stop matching without a word.

         It sits on this element and not on the replay wrapper, so counting
         `[data-wk-chart]` counts charts. `chart-mixed` renders through this same
         view, so it is marked by delegation rather than by a second copy. The
         debug placeholder — rendered when no adapter is configured and
         APP_DEBUG is on — deliberately does not carry it: no chart renders
         there, and a lazy-loader firing on it would fetch a chart library for
         a chart that was never configured. --}}
    data-wk-chart="{{ $chartLibrary }}"
    {{-- Where the ApexCharts adapter loads on demand, the chart names it, and the bundle holds the
         chart until it has loaded (Support\ApexAdapter). --}}
    @if ($alpineComponent === 'wirekitApexChart' && ($apexSource = \Pushery\WireKit\Support\ApexAdapter::source()) !== null) data-wk-apex-src="{{ $apexSource }}" @endif
    @if ($wireStreamEvent)
        data-wire-stream-event="{{ $wireStreamEvent }}"
        data-wire-stream-mode="{{ $wireStreamModeAttr }}"
        data-wire-stream-cap="{{ $wireStreamCapAttr }}"
    @endif
    {{-- Tailwind utilities still applied as a courtesy for developers
         whose CSS bundle does load `relative` / `w-full` (the inline
         style above is the source of truth for either class's behavior;
         these merely keep the rendered class= tidy for any styling that
         developers might want to override on top). They yield to the caller's
         class only where it lands here, without a wrapper around the chart. --}}
    {{ $chartAttributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($chartAttributes, [\Pushery\WireKit\WireKit::resolveClasses('chart', 'base', 'relative w-full'), $frameStyleClasses => $frameStyleClasses !== ''])) }}
    style="{{ $mergedStyle }}"
    wire:ignore
    @unless($chartAttributes->has('role')) role="img" @endunless
    aria-label="{{ $chartAriaLabel }}"
>
    {{--
        Inner mount element — hidden from assistive tech; the parent div
        carries the semantic role. The Alpine factory references this via
        x-ref="canvas" or x-ref="mount" depending on which library is active.

        Inline `width: 100%; height: 100%;` on the SVG-mount div instead of
        Tailwind utilities, so the mount takes the wrapper's height in a page
        whose stylesheet does not come from a Tailwind build that scanned this
        view. A mount at 0px tall makes ApexCharts' `height: '100%'` fall back
        to its own default height, and the chart overflows its wrapper. The
        Chart.js canvas mount is sized from the wrapper's clientHeight by the
        adapter's `responsive: true; maintainAspectRatio: false;`; it carries
        the same inline style for consistency.
    --}}
    @wirekitLast ($resolvedMountElement === 'div')
        <{{ $wrapperTag }} data-wk-prose-skip x-ref="mount" aria-hidden="true" style="width: 100%; height: 100%; display: block;"></{{ $wrapperTag }}>
        @if ($labelTipClasses !== null)
            {{-- The full text of an axis label ApexCharts shortened, written by the script while the
                 pointer is on the label. Inside the chart's image, which assistive technology reads
                 by its name: the data table carries every label in full. `wk-tooltip-panel` gives it
                 the edge the stylesheet draws a tooltip with in forced colors. --}}
            <{{ $wrapperTag }} data-wk-prose-skip x-ref="labelTip" data-wk-chart-label-tip hidden aria-hidden="true" class="wk-tooltip-panel {{ $labelTipClasses }}"></{{ $wrapperTag }}>
        @endif
    @else
        <canvas x-ref="canvas" aria-hidden="true" style="width: 100%; height: 100%;"></canvas>
    @endwirekitLast
</{{ $wrapperTag }}>
{{-- The data half of the chart, outside the `wire:ignore` above on purpose. The morph leaves
     the chart root alone, attributes included, so new labels and series from a Livewire update
     never reached a drawn chart. This element is updated like any other, and the factory
     follows its attribute and updates the chart in place, with no rebuild and no entrance
     animation. The chart's name travels with its data, because a name that summarizes the data
     changes with it and the root that carries it is ignored as well. A `template` renders nothing. --}}
<template data-wk-chart-data="{{ \Pushery\WireKit\Support\AlpinePayload::json($chartData + ['ariaLabel' => $chartAriaLabel]) }}"></template>
{{-- The links of the data points that lead somewhere. A point drawn on a canvas, or inside the
     chart's image, cannot take the focus, so a keyboard reaches them here and a screen reader reads
     them after the chart's name. The list stays out of sight until a link in it has the focus, and
     then stands under the chart, as a skip link does. Outside the `wire:ignore` above, so a
     Livewire update reaches it with the data. In an inline chart, which can stand in a sentence,
     the list is spans, the only elements a paragraph can hold. --}}
@if ($pointLinks !== [] && ! ($inline ?? false))
    {{-- The wrapper shows and spaces the list; the list keeps the inline reset every list of the
         kit carries, which would hold its own margin at zero, and says it is a list, which WebKit
         stops announcing once the markers are gone. --}}
    <div data-wk-prose-skip class="wk-chart-links sr-only start-0 focus-within:not-sr-only focus-within:mt-[var(--space-wk-xs)]">
        <ul data-wk-prose-skip role="list" aria-label="{{ __('wirekit::Data points') }}" class="flex flex-wrap gap-x-[var(--gap-wk-md)] gap-y-[var(--gap-wk-xs)] list-none" style="list-style: none; margin: 0; padding: 0;">
            @foreach ($pointLinks as $link)
                <li data-wk-prose-skip class="m-0 p-0"><a data-wk-prose-skip href="{{ $link['url'] }}" @if ($link['navigate']) wire:navigate @endif class="wk-focus-ring rounded-[var(--radius-wk-sm)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)] underline underline-offset-2">{{ $link['text'] }}</a></li>
            @endforeach
        </ul>
    </div>
@elseif ($pointLinks !== [])
    <span data-wk-prose-skip role="list" class="wk-chart-links sr-only start-0 focus-within:not-sr-only focus-within:inline-flex flex-wrap gap-x-[var(--gap-wk-md)]" aria-label="{{ __('wirekit::Data points') }}">
        @foreach ($pointLinks as $link)
            <span data-wk-prose-skip role="listitem"><a data-wk-prose-skip href="{{ $link['url'] }}" @if ($link['navigate']) wire:navigate @endif class="wk-focus-ring rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text)] underline underline-offset-2">{{ $link['text'] }}</a></span>
        @endforeach
    </span>
@endif
{{-- The chart's data as a table (`table`, Charts\ChartDataTable), outside the `wire:ignore`
     above, so a Livewire update reaches it with the data. `disclosure` puts it behind a summary any
     reader can open, a keyboard included; `screen-reader` keeps it out of sight, read after the
     chart's name. Its frame scrolls a table with more datasets than the width holds, so it is a tab
     stop with a ring, and it is positioned: the table's hidden caption is placed against it, and
     scrolls and clips with the table rather than with the page around the chart.

     A long table carries its rows as text in the `script` beside it, and `wirekitChartRows` writes
     them into the table: behind the summary when the reader first opens it, out of sight once the
     page has loaded. The factory stands on every table, a short one included, because a Livewire
     update can bring a long table to a chart that rendered a short one, and the summary's own
     attributes are not updated. --}}
@if ($tableMode === 'disclosure')
    {{-- `wire:ignore.self`: the browser sets `open` when a reader opens the summary, the server's
         markup never carries it, and a morph would take it away on the next update and close the
         table under the reader. The rows inside still follow the data. The summary's line is the
         minimum target height, whatever line height the page around it sets, and it stays a list
         item so it keeps its marker. --}}
    <details data-wk-prose-skip data-wk-chart-table wire:ignore.self x-data="wirekitChartRows" class="mt-[var(--space-wk-xs)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]">
        <summary data-wk-prose-skip class="wk-focus-ring w-fit cursor-pointer rounded-[var(--radius-wk-sm)] leading-[var(--size-wk-target-min)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)]">{{ __('wirekit::Chart data') }}</summary>
        {{-- A table wider than the chart scrolls, and a shadow stands at each edge it continues past,
             the shadows of a table that scrolls sideways: cut off at a column, it would read as the
             whole table, and a phone shows no scrollbar until the reader drags. They are read from
             the scroll position, as a code block's are. --}}
        <div class="relative mt-[var(--space-wk-xs)]" x-data="wirekitStickyPanelShadows({ inline: 'position' })">
            <div data-wk-prose-skip tabindex="0" x-ref="scroller" class="wk-scrollbar relative overflow-x-auto rounded-[var(--radius-wk-sm)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]">
                @include('wirekit::components.partials.chart-data-table', ['wkTable' => $tableModel, 'wkCaption' => $chartAriaLabel, 'wkRowsInTheBrowser' => $wkRowsInTheBrowser])
            </div>
            <div aria-hidden="true" x-cloak x-show="startShadow" x-transition.opacity class="wk-scroll-shadow-start"></div>
            <div aria-hidden="true" x-cloak x-show="endShadow" x-transition.opacity class="wk-scroll-shadow-end"></div>
        </div>
        @wirekitLast($wkRowsInTheBrowser)
            <script type="application/json" data-wk-chart-rows @if($wkRowsNonce)nonce="{{ $wkRowsNonce }}"@endif>{!! \Pushery\WireKit\Charts\ChartDataTable::rowsJson($tableModel) !!}</script>
        @endwirekitLast
    </details>
@elseif ($tableMode === 'screen-reader')
    <div data-wk-prose-skip data-wk-chart-table x-data="wirekitChartRows" class="sr-only start-0">
        @include('wirekit::components.partials.chart-data-table', ['wkTable' => $tableModel, 'wkCaption' => $chartAriaLabel, 'wkRowsInTheBrowser' => $wkRowsInTheBrowser])
        @wirekitLast($wkRowsInTheBrowser)
            <script type="application/json" data-wk-chart-rows @if($wkRowsNonce)nonce="{{ $wkRowsNonce }}"@endif>{!! \Pushery\WireKit\Charts\ChartDataTable::rowsJson($tableModel) !!}</script>
        @endwirekitLast
    </div>
@endif
@if ($needsWrapper)
    </{{ $wrapperTag }}>
@endif
