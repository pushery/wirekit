{{-- optimistic-ui: n/a — client-only
     Its state is scroll position. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'target' => null,
    'itemSelector' => 'a, h2, h3, [data-minimap-item]',
    'width' => '60px',
    'side' => 'right',
    'draggable' => true,
    'hideBelow' => 'lg',
    'scope' => null,
    // rendered-mode — rendered mode (literal scaled-down page preview)
    'mode' => 'stripes',         // 'stripes' (default, back-compat) | 'rendered'
    'renderTarget' => null,      // CSS selector for the source to draw (defaults to `target`)
    // stripe-mode visual: 'line' (default, thin 2px stripes per item) | 'block' (taller skeleton-style gray rectangles whose height tracks each source item's natural height — gives the minimap a content-texture instead of a sparse list of lines)
    'itemStyle' => 'line',
    // rendered-mode Extensions
    'hoverPreview' => false,     // E1 — magnified popover near cursor
    'showBookmarks' => true,     // E2 — bookmark marker (auto-wires if a reading-bookmark sibling is present)
    'headingAnchors' => false,   // E3 — clickable mini-anchors on the outboard edge
    'headingLevels' => '2,3',    // E3 — CSV of heading levels to surface as anchors
    'autoFadeIdle' => true,      // E4 — fade to --reading-minimap-idle-opacity after 3s idle
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('reading-minimap', $attributes->getAttributes());

    // An unknown `hideBelow` is reported (Support\StrictnessGate) and renders as `lg`; a bound
    // `null` or empty string is `lg` without a word.
    $hideBelow = \Pushery\WireKit\WireKit::validateProp('reading-minimap', 'hideBelow', \Pushery\WireKit\Support\NumericProp::text($hideBelow ?: 'lg'), ['lg', 'sm', 'md', 'xl', 'none']);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['@mousemove.passive']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $draggable = BooleanProp::from($draggable, true, 'reading-minimap', 'draggable');
    $hoverPreview = BooleanProp::from($hoverPreview, false, 'reading-minimap', 'hoverPreview');
    $showBookmarks = BooleanProp::from($showBookmarks, true, 'reading-minimap', 'showBookmarks');
    $headingAnchors = BooleanProp::from($headingAnchors, false, 'reading-minimap', 'headingAnchors');
    $autoFadeIdle = BooleanProp::from($autoFadeIdle, true, 'reading-minimap', 'autoFadeIdle');

    // Reading-minimap — every-item density overview of a scrollable container.
    // Sibling primitive to reading-spine in the reading-* family.
    //
    // Two rendering modes:
    //
    //   mode="stripes" (default) — one colored stripe per matched item.
    //     Lightweight, no iframe, suitable for any developer.
    //
    //   mode="rendered" — abstract content-texture canvas (code-editor-style
    //     minimap). Walks the source DOM via TreeWalker,
    //     draws per-line rectangles on a DPR-aware canvas at minimap
    //     scale. Visually mirrors the source page's content rhythm so
    //     developers read "where am I in this specific layout" rather
    //     than "what's the abstract content distribution".
    //
    // Four optional extensions layer on top of either mode:
    //   - hoverPreview   — magnified popover near cursor
    //   - showBookmarks  — marker from a reading-bookmark sibling
    //   - headingAnchors — clickable mini-labels on the outboard edge
    //   - autoFadeIdle   — fade after 3s of inactivity

    // Validate the side prop: `start` and `end` follow the direction of the page, `left` and
    // `right` name a physical edge.
    $sideValue = match ($side) {
        'left', 'right', 'start', 'end' => $side,
        default => WireKit::validateProp(
            'reading-minimap',
            'side',
            $side,
            ['left', 'right', 'start', 'end']
        ),
    };

    // Validate the mode prop (stripes | rendered).
    $modeValue = match ($mode) {
        'stripes', 'rendered' => $mode,
        default => WireKit::validateProp(
            'reading-minimap',
            'mode',
            $mode,
            ['stripes', 'rendered']
        ),
    };

    $itemStyleValue = match ($itemStyle) {
        'line', 'block' => $itemStyle,
        default => WireKit::validateProp(
            'reading-minimap',
            'itemStyle',
            $itemStyle,
            ['line', 'block']
        ),
    };

    // hideBelow — Tailwind responsive prefix that toggles display.
    // Mobile (< breakpoint) never sees the minimap — it's a desktop
    // affordance; fingers don't have hover and the column would crowd
    // narrow viewports. 'none' opts out for developers who want to manage
    // visibility themselves.
    $hideBelowClass = match ($hideBelow) {
        'sm' => 'hidden sm:block',
        'md' => 'hidden md:block',
        'lg' => 'hidden lg:block',
        'xl' => 'hidden xl:block',
        'none' => '',
        default => 'hidden lg:block',
    };

    // Position class — the edge of the host.
    $positionClass = match ($sideValue) {
        'left' => 'left-0',
        'start' => 'start-0',
        'end' => 'end-0',
        default => 'right-0',
    };

    $rootClass = 'wk-reading-minimap '.WireKit::resolveClasses('reading-minimap', 'base', implode(' ', [
        'absolute top-0 bottom-0 z-[var(--z-wk-sticky)]',
        $positionClass,
        $hideBelowClass,
    ]), $scope);

    // headingLevels — CSV → int[] for the plugin.
    $headingLevelsArray = collect(explode(',', (string) $headingLevels))
        ->map(fn ($v) => (int) trim($v))
        ->filter(fn ($v) => $v >= 1 && $v <= 6)
        ->values()
        ->all();

    // AlpinePayload, not json_encode: `target`, `itemSelector` and `renderTarget` are
    // developer-supplied CSS selectors, so a heading id such as `#überschrift` is
    // ordinary input here. A plain encode escapes it as `\u00fc`, which some CSP
    // tokenizers do not decode — the selector would arrive as `#u00fcberschrift`, match
    // nothing, and the minimap would render empty in silence.
    $alpineOptions = \Pushery\WireKit\Support\AlpinePayload::from([
        // The hover-preview iframe's title. Not exposed (aria-hidden + tabindex="-1"),
        // but still a user-visible string, and resources/js has no translator.
        'hoverPreviewLabel' => __('wirekit::Hover preview'),
        'target' => $target,
        'itemSelector' => $itemSelector,
        'side' => $sideValue,
        'draggable' => filter_var($draggable, FILTER_VALIDATE_BOOL),
        // rendered-mode — rendered mode + extensions
        'mode' => $modeValue,
        'itemStyle' => $itemStyleValue,
        'renderTarget' => $renderTarget,
        'hoverPreview' => filter_var($hoverPreview, FILTER_VALIDATE_BOOL),
        'showBookmarks' => filter_var($showBookmarks, FILTER_VALIDATE_BOOL),
        'headingAnchors' => filter_var($headingAnchors, FILTER_VALIDATE_BOOL),
        'headingLevels' => $headingLevelsArray,
        'autoFadeIdle' => filter_var($autoFadeIdle, FILTER_VALIDATE_BOOL),
    ]);

    $autoFadeFlag = filter_var($autoFadeIdle, FILTER_VALIDATE_BOOL) ? 'true' : 'false';

    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);

    // One value for the style, so a `;` in it carries no declaration of its own (Support\CssValue).
    $width = \Pushery\WireKit\Support\CssValue::prop($width, 'reading-minimap', 'width', '60px');
@endphp

{{-- The root deliberately carries no `aria-hidden`. Every purely visual part
     of the minimap — the rendered-canvas container, the stripe column, the
     viewport rectangle, the bookmark marker, the tooltip and the hover
     preview — is marked `aria-hidden="true"` individually instead.
     The heading-anchor <nav> is the one part with real semantics (a named
     landmark holding focusable links), and it has to live inside this element
     because it reads its list and its click handler from this Alpine scope.
     `aria-hidden` on the root swallowed it: a keyboard user could still tab
     onto those links while assistive technology could neither name nor
     announce them — the pairing axe reports as `aria-hidden-focus`, and the
     one shape of aria-hidden that is always wrong. Marking the visual parts
     one by one keeps the noise out of the accessibility tree without hiding
     an interactive control that a mouse user can reach. --}}
<div
    x-data="wirekitReadingMinimap({{ $alpineOptions }})"
    data-side="{{ $sideValue }}"
    {{-- `start` and `end` become the physical side they stand on once the script has read the
         direction of the page, and the stylesheet's side rules work in that side. --}}
    x-bind:data-side="side"
    data-mode="{{ $modeValue }}"
    data-item-style="{{ $itemStyleValue }}"
    data-auto-fade="{{ $autoFadeFlag }}"
    {{-- Idle-state attribute toggled by the controller (E4). Starts false. --}}
    x-bind:data-idle="idle ? 'true' : 'false'"
    {{-- Which side of the minimap the heading anchors paint on. Outboard by default; the
         controller moves them inside when the outboard side has no room, which is every
         minimap pinned against the viewport edge. --}}
    x-bind:data-anchors="anchorsInboard ? 'inboard' : 'outboard'"
    {{-- Inside, where the page's text leaves the labels no room beside the minimap: they then show
         while the pointer is over the minimap or an anchor has the focus. --}}
    x-bind:data-anchors-tucked="anchorsTucked ? 'true' : 'false'"
    {{-- Catch mousemove on the wrapper rather than on each <li> stripe.
         The viewport-overlay rectangle (z-index: 1) sits on top of the
         stripes, so a listener on <li> never fires while the cursor is
         over the overlay — which is most of the column once scroll
         position is non-zero. The wrapper itself has `pointer-events:
         none` (so it isn't a hit target), but mousemove events that
         fire on its descendants (stripes, overlay) bubble up through
         it and trigger this listener. trackTooltip() short-circuits
         when no tooltipText is set, so the global capture is cheap. --}}
    @mousemove.passive="trackTooltip($event)"
    {{ $attributes->merge(['style' => 'width: '.($width).';'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$rootClass])) }}
>
    {{-- Rendered-mode canvas — constructed only after the IntersectionObserver
         fires the first intersection callback. `aria-hidden` keeps it out of
         the SR tree. The canvas takes no pointer events, so a click reaches
         the wrapper, which translates it to parent-window scroll via the
         Alpine click handler. --}}
    @if ($modeValue === 'rendered')
        {{-- `wire:ignore`: the canvas inside is the script's alone. A Livewire update that left
             the article as it was took it out with the rest of what the server's markup does not
             carry, and only a change in the article builds it again. --}}
        <div
            class="wk-reading-minimap__rendered"
            x-ref="renderedContainer"
            aria-hidden="true"
            data-test="reading-minimap-rendered"
            wire:ignore
        ></div>
    @endif

    {{-- Stripe column — one stripe per matched item. In `rendered` mode the
         CSS rule `[data-mode="rendered"] .wk-reading-minimap__stripes`
         sets `display: none`, so this template is rendered but invisible.
         Kept in the DOM because the stripe state machine (active index,
         tooltip) still runs and may be re-enabled at runtime via a
         debug toggle from the host application. --}}
    <ol data-wk-prose-skip class="wk-reading-minimap__stripes relative h-full p-0 m-0 list-none" aria-hidden="true" style="list-style: none; margin: 0; padding: 0;">
        <template x-for="(item, idx) in items" :key="idx">
            <li data-wk-prose-skip
                class="wk-reading-minimap__stripe absolute start-0 end-0 cursor-pointer"
                :class="idx === activeIndex ? 'wk-reading-minimap__stripe--active' : ''"
                {{-- `top` percentage = source position; `height` per item
                     respects --reading-minimap-stripe-height in line-mode
                     (default thin 2px) and `item.heightFraction * 100%` in
                     block-mode (per-item proportional to source item's
                     natural height, giving a skeleton-style content
                     texture rather than a sparse list of equal-height
                     lines). The controller populates item.heightFraction
                     when itemStyle === 'block'. --}}
                :style="stripeStyle(item)"
                @click="scrollToItem(item)"
                @mouseenter="showTooltip(item, $event)"
                @mouseleave="hideTooltip()"
            ></li>
        </template>
    </ol>

    {{-- Viewport overlay rectangle — translucent box showing the host's
         visible region. Drag-pan when draggable is true, for a mouse or a pen: a
         finger scrolls the page natively, so the overlay allows vertical panning
         rather than blocking it. Painted above the canvas (z-index: 1 in CSS) so it
         stays visible in rendered mode. --}}
    <div
        class="wk-reading-minimap__viewport absolute start-0 end-0 pointer-events-auto"
        aria-hidden="true"
        :style="viewportStyle()"
        @if (filter_var($draggable, FILTER_VALIDATE_BOOL))
            @pointerdown="startDrag($event)"
            @pointermove.passive="moveDrag($event)"
            @pointerup="endDrag($event)"
            @pointercancel="endDrag($event)"
            style="touch-action: pan-y;"
        @endif
    ></div>

    {{-- Bookmark marker. Renders only when a saved bookmark
         exists; controller writes the `top` percentage inline. --}}
    @if (filter_var($showBookmarks, FILTER_VALIDATE_BOOL))
        <div
            class="wk-reading-minimap__bookmark-marker"
            aria-hidden="true"
            x-show="bookmarkPct !== null"
            x-cloak
            :style="bookmarkStyle()"
            data-test="reading-minimap-bookmark-marker"
        ></div>
    @endif

    {{-- Heading anchors. Real <a> elements in a named <nav>:
         the only part of the minimap that reaches assistive technology, which
         is why the wrapper above does not hide its whole subtree. --}}
    @if (filter_var($headingAnchors, FILTER_VALIDATE_BOOL))
        <nav
            class="wk-reading-minimap__anchors"
            {{-- A different name from `reading-toc`, which uses "Page sections". Both are
                 <nav>, so both are navigation landmarks — and a page that renders the table of
                 contents alongside this minimap with its heading anchors on would otherwise
                 publish two landmarks with one name. In a screen reader's landmark rotor they are
                 indistinguishable, which is the shape this package already avoids for
                 `role="region"` and axe reports as `landmark-unique`.

                 A separate catalog key rather than a new prop: a prop is public API surface and
                 pulls a docs row, a props-table update and a catalog key along behind it. And the two names are
                 not synonyms anyway — these anchors are a shortcut column, not the page's
                 section list. --}}
            aria-label="{{ __('wirekit::Section shortcuts') }}"
            data-test="reading-minimap-anchors"
        >
            <template x-for="(anchor, idx) in headingAnchorsList" :key="anchor.id">
                {{-- `lang` only where the heading's language differs from the minimap's: a heading
                     of an English article on a German page is read as English (WCAG 3.1.2). --}}
                <a data-wk-prose-skip
                    class="wk-reading-minimap__anchor"
                    :href="anchorHref(anchor)"
                    :lang="anchor.lang"
                    :style="anchorStyle(anchor)"
                    :data-collapsed="anchor.collapsed ? 'true' : 'false'"
                    {{-- A collapsed anchor is painted at `opacity: 0` until the
                         minimap is hovered, so leaving it in the tab order puts
                         focus on something invisible with nothing to show for it
                         (WCAG 2.4.7 / 2.4.11). The condition lives in the
                         attribute's value rather than around the attribute, the
                         same shape `map.blade.php` uses for its non-scrolling
                         variant. Nothing is lost: an anchor collapses only when
                         it would land within 16 px of the anchor before it, that
                         neighbor stays focusable and scrolls to the same band,
                         and every heading remains reachable in the document
                         itself — the minimap is a pointer-side shortcut over
                         content that is already there. --}}
                    :tabindex="anchor.collapsed ? '-1' : '0'"
                    x-text="anchor.label"
                    @click="scrollToAnchor(anchor, $event)"
                ></a>
            </template>
        </nav>
    @endif

    {{-- Tooltip — shows hovered item's label in stripe mode. Hidden on touch.
         `transform: translateY(-50%)` vertically centers the tooltip on the
         `top` coordinate (= cursor's Y inside the wrapper). Without it,
         `top: Npx` would place the tooltip's top edge at the cursor and
         the text would visually sit ~half-tooltip-height below the cursor.
         Centering gives a "pointer-at-the-tooltip-arrow" feel even though
         there's no literal arrow. --}}
    <div
        class="wk-reading-minimap__tooltip wk-tooltip-panel absolute pointer-events-none px-2 py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-xs)] rounded-[var(--radius-wk-sm)] bg-[var(--color-wk-tooltip-bg)] text-[color:var(--color-wk-tooltip-text)] truncate max-w-[16rem]"
        aria-hidden="true"
        :class="tooltipText ? '' : 'hidden'"
        :style="tooltipStyle()"
        x-text="tooltipText"
    ></div>

    {{-- Hover preview popover. Position-fixed; controller
         writes top/left + data-visible on pointermove. Its frame, its position and whether it
         shows are the script's as well, so a Livewire update leaves it alone (`wire:ignore`). --}}
    @wirekitLast (filter_var($hoverPreview, FILTER_VALIDATE_BOOL))
        <div
            class="wk-reading-minimap__preview"
            x-ref="hoverPreview"
            aria-hidden="true"
            data-test="reading-minimap-preview"
            wire:ignore
        ></div>
    @endwirekitLast
</div>
