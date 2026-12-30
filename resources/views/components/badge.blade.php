{{-- optimistic-ui: n/a — passthrough
     Same as alert; the dismissible variant only hides itself. --}}
@props([
    'intent' => config('wirekit.components.badge.intent', 'neutral'),
    'size' => config('wirekit.components.badge.size', 'md'),
    // Surface treatment within the chosen intent:
    //   'soft'    — tinted background + intent text (default; back-compat — the
    //               lifted chip with the themeable inset ring depth).
    //   'solid'   — filled intent background + on-color foreground text.
    //   'outline' — transparent background + intent ring + intent text.
    'surface' => config('wirekit.components.badge.surface', 'soft'),
    'dot' => false,
    // Discoverable tooltip — surfaces the status explanation through
    // WireKit's own tooltip component (hover / focus / touch / keyboard,
    // aria-describedby) instead of the browser's native title attribute.
    // The text is the badge label; the tooltip is the supplementary
    // explanation (e.g. "Build failed" on a "Failed" badge).
    'tooltip' => null,
    // Optional leading status glyph (icon alias, e.g. 'check' / 'clock' /
    // 'x-circle' / 'shield-check'). Rendered decoratively before the label —
    // the text is the accessible name, so the icon is aria-hidden.
    'leadingIcon' => null,
    // Optional trailing glyph — mirror of leadingIcon, rendered after the label
    // (e.g. an external-link arrow on a link badge). Also decorative.
    'trailingIcon' => null,
    // An address makes the badge the link itself: an `<a>` that carries the fill, the pointer, a
    // dim on hover and the kit's focus ring, so a status that leads somewhere needs no underline
    // and no frame around it. `wire:navigate` and `target` go on the link with the other
    // attributes.
    'href' => null,
    // When true, renders a trailing close button that removes the badge (Alpine
    // x-show) and dispatches a `wirekit:badge-dismissed` event. Keyboard- and
    // screen-reader-operable; label set via dismissLabel. A dismissible badge
    // also emits data-replayable="true" so the docs preview frame offers a
    // "↻ Replay" reset (inert in a developer app — no replay-button is injected
    // there).
    'dismissible' => false,
    // Null, not the English word: the fallback is resolved through the catalog in
    // the block below. A literal default here is a label a translated application
    // cannot reach — the dialog cancel button shipped that way, rendering an
    // English control inside a fully translated German dialog while the catalog
    // that would have fixed it was already installed.
    'dismissLabel' => null,
    // Multi-line mode. A badge is a fixed-height single-line pill by default. Set
    // `wrap` for a long label that must break across lines: the fixed height is
    // swapped for `min-h-*` + vertical padding so the pill grows with the text
    // instead of the second line spilling below the surface.
    'wrap' => false,
    // Keeps the pill on one line and cuts a long label at `--size-wk-badge-max` with an ellipsis.
    // The whole label shows in a tooltip while, and only while, it is cut; with `tooltip` it leads
    // that tooltip's panel instead, so one panel says both.
    'truncate' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $dot = BooleanProp::from($dot, false, 'badge', 'dot');
    $dismissible = BooleanProp::from($dismissible, false, 'badge', 'dismissible');
    $wrap = BooleanProp::from($wrap, false, 'badge', 'wrap');
    $truncate = BooleanProp::from($truncate, false, 'badge', 'truncate');

    // A label the badge cuts stays on one line, so `wrap` beside `truncate` is reported, and the
    // cut wins.
    if ($truncate && $wrap) {
        \Pushery\WireKit\Support\StrictnessGate::reject('badge', 'wrap', 'true', 'no wrap on a badge that truncate cuts', 'false');
        $wrap = false;
    }

    // The URL as written, Blade's escape undone; a blank one is no link (Support\UrlProp).
    $href = \Pushery\WireKit\Support\UrlProp::text($href);

    // A link holds no button, so a badge that links has no close button: given both, the badge
    // stays the link and `dismissible` is reported.
    if ($href !== null && $dismissible) {
        \Pushery\WireKit\Support\StrictnessGate::reject('badge', 'dismissible', 'true', 'a badge without href', 'false');
        $dismissible = false;
    }

    $tag = $href !== null ? 'a' : 'span';

    // A badge that opens a new tab says so, and keeps the page that opened it out of reach, as a
    // card does. The rel is written out rather than merged: a caller's rel would replace it.
    $opensNewTab = $href !== null && str_contains((string) $attributes->get('target', ''), '_blank');
    $relAttr = (string) $attributes->get('rel', '');
    $computedRel = $opensNewTab && ! str_contains($relAttr, 'noopener')
        ? trim($relAttr.' noopener noreferrer')
        : ($relAttr !== '' ? $relAttr : null);

    // The hint stands after the label and its icons, as an echo rather than a block, so Livewire
    // writes no morph markers around it. Only the dismiss button comes after it, and a badge that
    // links has none, so in a link the hint is the last thing and moves nothing when it comes or
    // goes; and the dismiss button stands last in a badge that has one, where it needs no markers
    // either. Its class goes through CompactClasses, as a class attribute in the markup does.
    $newTabHint = $opensNewTab
        ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'">'.e(__('wirekit::(opens in new tab)')).'</span>')
        : '';

    // The `after` slot: markup after the label that stays whole, a count beside a name. It stands
    // outside the words `truncate` cuts and never shrinks, so the ellipsis takes the name and never
    // the number. Built as one string rather than a conditional in the markup, so a badge without
    // it carries none of the comments Livewire puts around every control structure.
    $afterMarkup = isset($after) && $after instanceof \Illuminate\View\ComponentSlot && $after->hasActualContent()
        ? new \Illuminate\Support\HtmlString('<span data-wk-badge-after class="'.e(\Pushery\WireKit\Support\CompactClasses::map('shrink-0')).'">'.trim($after->toHtml()).'</span>')
        : '';

    // The dismiss button's accessible name is the one string this component renders
    // on the developer's behalf, so it comes from the catalog rather than from a
    // literal in @props. A caller-supplied label still wins, read as its text. It names the
    // badge it removes, the way a multi-select pill does, so a row of filter chips is
    // not a row of buttons called "Remove"; a badge without text keeps the bare word.
    if ($dismissLabel === null) {
        $badgeText = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $slot), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $dismissLabel = $badgeText !== ''
            ? __('wirekit::Remove :name', ['name' => $badgeText])
            : __('wirekit::Remove');
    } else {
        $dismissLabel = \Pushery\WireKit\Support\SlotContent::textOf($dismissLabel);
    }

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('badge', $attributes->getAttributes());

    // Accept `outlined` as a runtime alias (house enum-alias contract: any component
    // exposing `outline` must also accept `outlined`). Same visual concept, different
    // vocabulary — button spells the bordered-only treatment `surface="outline"`, card
    // historically spelled it `variant="outlined"`; neither is a dialect of the other.
    $surfaceAliases = ['outlined' => 'outline'];
    // A float beyond the integer range ends a request as an array key on PHP 8.5: read as text.
    $surface = \Pushery\WireKit\Support\NumericProp::key($surface);
    $surface = $surfaceAliases[$surface] ?? $surface;

    // Validate surface up front so an unknown value fails loudly (not silently
    // falling through to soft).
    $surface = in_array($surface, ['soft', 'solid', 'outline'], true)
        ? $surface
        : WireKit::validateProp('badge', 'surface', $surface, ['soft', 'solid', 'outline']);

    // Base classes: layout, typography, transitions. Border width is applied
    // per-surface below: 'soft' uses the themeable --border-wk-badge-width (so a
    // theme like Aurora can flatten the chip to width 0); 'outline' forces the
    // global --border-wk-width so the outline stays visible even under a theme
    // that flattens soft badges; 'solid' uses the badge-width token (the fill
    // carries the shape, so a flattened border is fine).
    // Normalize `wrap` up front — a stringly `wrap="false"` would otherwise be
    // truthy (Blade passes it as the string "false"). See the stringly-false trap.
    $wrap = filter_var($wrap, FILTER_VALIDATE_BOOLEAN);

    $baseClasses = WireKit::resolveClasses('badge', 'base', implode(' ', array_filter([
        'inline-flex items-center gap-x-[var(--gap-wk-xs)]',
        'font-[family-name:var(--font-wk-sans)]',
        'font-[number:var(--font-wk-heading-weight)]',
        // Single-line by default; wrap mode lets long labels break across lines.
        $wrap ? 'whitespace-normal' : 'whitespace-nowrap',
        // A badge that cuts its label ends at its widest line. The token is the one width for every
        // such badge, and a `style` on one badge sets it for that badge alone.
        $truncate ? 'max-w-[var(--size-wk-badge-max)]' : '',
    ])), $scope);

    $borderWidthClass = $surface === 'outline'
        ? 'border-[length:var(--border-wk-width)]'
        : 'border-[length:var(--border-wk-badge-width,var(--border-wk-width))]';

    // Soft (default): tinted backgrounds via color-mix for a subtle look.
    // Border and text colors from same token family for cohesion.
    $softClasses = match ($intent) {
        'primary' => implode(' ', [
            'bg-[color-mix(in_srgb,var(--color-wk-accent)_12%,var(--color-wk-bg))]',
            'text-[color:var(--color-wk-accent-content)]',
            'border-[color-mix(in_srgb,var(--color-wk-accent)_25%,transparent)]',
        ]),
        // 'accent' is the high-contrast filled variant — the developer asks
        // for the badge to stand out against surrounding chrome (CTA hero,
        // pricing-card "Most popular" pill, marketing "New" eyebrow). Uses
        // the canonical accent fill + accent-fg foreground for maximum
        // contrast in both light and dark themes.
        'accent' => implode(' ', [
            'bg-[var(--color-wk-accent)]',
            'text-[color:var(--color-wk-accent-fg)]',
            'border-[var(--color-wk-accent)]',
        ]),
        'success' => implode(' ', [
            'bg-[color-mix(in_srgb,var(--color-wk-success)_12%,var(--color-wk-bg))]',
            // -text variant calibrated for ≥4.5:1 on the soft-tone bg
            'text-[color:var(--color-wk-success-text)]',
            'border-[color-mix(in_srgb,var(--color-wk-success)_25%,transparent)]',
        ]),
        'warning' => implode(' ', [
            'bg-[color-mix(in_srgb,var(--color-wk-warning)_12%,var(--color-wk-bg))]',
            // -text variant calibrated for ≥4.5:1 on the soft-tone bg
            'text-[color:var(--color-wk-warning-text)]',
            'border-[color-mix(in_srgb,var(--color-wk-warning)_25%,transparent)]',
        ]),
        'danger' => implode(' ', [
            'bg-[color-mix(in_srgb,var(--color-wk-danger)_12%,var(--color-wk-bg))]',
            'text-[color:var(--color-wk-danger-text)]',
            'border-[color-mix(in_srgb,var(--color-wk-danger)_25%,transparent)]',
        ]),
        'info' => implode(' ', [
            'bg-[color-mix(in_srgb,var(--color-wk-info-tone)_8%,var(--color-wk-bg))]',
            'text-[color:var(--color-wk-info-text)]',
            'border-[color-mix(in_srgb,var(--color-wk-info-tone)_20%,transparent)]',
        ]),
        // The fill of a neutral control on the soft surface, as on a button: the text color mixed
        // into the surface the badge stands on, so it stays apart from a gray card footer or a row
        // that turns gray on hover, where bg-muted vanished into the surface.
        'neutral' => implode(' ', [
            'bg-[var(--color-wk-bg-soft)]',
            'text-[color:var(--color-wk-text)]',
            'border-[var(--color-wk-border-subtle)]',
        ]),
        default => WireKit::validateProp('badge', 'intent', $intent, ['primary', 'accent', 'success', 'warning', 'danger', 'info', 'neutral']),
    };

    // Solid: filled intent background + on-color foreground. `info` fills with
    // --color-wk-info-tone and writes in --color-wk-info-fg, which alias the accent pair until an
    // application gives info a hue of its own; `neutral` becomes a dark filled chip (text-bg
    // pair). Literal class strings (not interpolated) so the Tailwind text scanner / drift audit
    // see them.
    $solidClasses = match ($intent) {
        'primary', 'accent' => 'bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)] border-[var(--color-wk-accent)]',
        'info' => 'bg-[var(--color-wk-info-tone)] text-[color:var(--color-wk-info-fg)] border-[var(--color-wk-info-tone)]',
        'success' => 'bg-[var(--color-wk-success)] text-[color:var(--color-wk-success-fg)] border-[var(--color-wk-success)]',
        'warning' => 'bg-[var(--color-wk-warning)] text-[color:var(--color-wk-warning-fg)] border-[var(--color-wk-warning)]',
        'danger' => 'bg-[var(--color-wk-danger)] text-[color:var(--color-wk-danger-fg)] border-[var(--color-wk-danger)]',
        'neutral' => 'bg-[var(--color-wk-text)] text-[color:var(--color-wk-bg)] border-[var(--color-wk-text)]',
        default => '',
    };

    // Outline: transparent background + intent ring + intent text. Border color
    // is the intent base; text uses the soft-tone text token (AA on the page bg).
    $outlineClasses = match ($intent) {
        'primary', 'accent' => 'bg-transparent text-[color:var(--color-wk-accent-content)] border-[color:var(--color-wk-accent)]',
        'info' => 'bg-transparent text-[color:var(--color-wk-info-text)] border-[color:var(--color-wk-info-tone)]',
        'success' => 'bg-transparent text-[color:var(--color-wk-success-text)] border-[color:var(--color-wk-success)]',
        'warning' => 'bg-transparent text-[color:var(--color-wk-warning-text)] border-[color:var(--color-wk-warning)]',
        'danger' => 'bg-transparent text-[color:var(--color-wk-danger-text)] border-[color:var(--color-wk-danger)]',
        'neutral' => 'bg-transparent text-[color:var(--color-wk-text)] border-[color:var(--color-wk-border)]',
        default => '',
    };

    // Pick the surface treatment. `soft` is the default + back-compat path.
    $intentClasses = match ($surface) {
        'solid' => $solidClasses,
        'outline' => $outlineClasses,
        default => $softClasses,
    };

    // Size classes: height, padding, font size, radius.
    // Single-line badges are full-radius pills. In wrap mode the fixed height is swapped
    // for min-height + a little more vertical padding so the pill grows with the wrapped
    // text; the radius also drops to the medium token, because a full radius —
    // half the single-line height — reads as an oversized stadium once the badge is two+
    // lines tall. The reduced radius makes a multi-line badge a tidy rounded rectangle.
    $pillRadius = $wrap ? 'rounded-[var(--radius-wk-md)]' : 'rounded-[var(--radius-wk-full)]';
    $sizeClasses = match ($size) {
        'sm' => implode(' ', [
            $wrap ? 'min-h-5 py-[var(--padding-wk-y-xs)] px-2' : 'h-5 px-2',
            'text-[length:var(--text-wk-sm)]',
            $pillRadius,
        ]),
        'md' => implode(' ', [
            $wrap ? 'min-h-6 py-[var(--padding-wk-y-xs)] px-[var(--padding-wk-x-sm)]' : 'h-6 px-[var(--padding-wk-x-sm)]',
            'text-[length:var(--text-wk-sm)]',
            $pillRadius,
        ]),
        'lg' => implode(' ', [
            $wrap ? 'min-h-7 py-[var(--padding-wk-y-sm)] px-[var(--padding-wk-x-md)]' : 'h-7 px-[var(--padding-wk-x-md)]',
            'text-[length:var(--text-wk-md)]',
            $pillRadius,
        ]),
        default => WireKit::validateProp('badge', 'size', $size, ['sm', 'md', 'lg']),
    };

    // Dot indicator color matches intent text color for cohesion. On a solid
    // fill the dot reads on a colored field, so it switches to the on-fill
    // foreground (matches how the always-filled 'accent' intent already works).
    $dotColorClass = $surface === 'solid'
        ? match ($intent) {
            'success' => 'bg-[var(--color-wk-success-fg)]',
            'warning' => 'bg-[var(--color-wk-warning-fg)]',
            'danger' => 'bg-[var(--color-wk-danger-fg)]',
            'neutral' => 'bg-[var(--color-wk-bg)]',
            'info' => 'bg-[var(--color-wk-info-fg)]',
            default => 'bg-[var(--color-wk-accent-fg)]',
        }
        : match ($intent) {
            // For 'accent' (the filled-background variant), the dot reads on a
            // colored field — use accent-fg so it contrasts with the bg.
            'accent' => 'bg-[var(--color-wk-accent-fg)]',
            'primary' => 'bg-[var(--color-wk-accent-text)]',
            'info' => 'bg-[var(--color-wk-info-text)]',
            'success' => 'bg-[var(--color-wk-success-text)]',
            'warning' => 'bg-[var(--color-wk-warning-text)]',
            'danger' => 'bg-[var(--color-wk-danger-text)]',
            'neutral' => 'bg-[var(--color-wk-text-muted)]',
            default => 'bg-[var(--color-wk-text-muted)]',
        };

    // Depth (soft surface only): a subtle inset currentColor ring (adapts per
    // intent) + a faint 1px drop shadow lift the chip off the surface. Driven by
    // the --shadow-wk-badge token so a theme can flatten it (set it to `none`).
    // Solid carries its own fill and outline its own ring, so neither needs the
    // soft-chip depth — applying it would double the edge.
    $depthStyle = $surface === 'soft'
        ? 'box-shadow: var(--shadow-wk-badge, inset 0 0 0 1px color-mix(in srgb, currentColor 30%, transparent), 0 1px 1px color-mix(in srgb, var(--color-wk-text) 4%, transparent));'
        : '';

    // Trailing close button (dismissible). Its glyph is the badge's text color through
    // currentColor, at full strength, so it keeps the contrast of the badge's text against the
    // fill, at least 3:1 in every intent and surface. Under the pointer a circle of that color at
    // 15% stands behind it, which leaves the glyph above 3:1 as well; a focus ring makes it operable.
    // It is a 24px target, the size WCAG 2.5.8 asks for, around its 12px glyph, and its
    // negative margins hand the 12px back: 3px above and below, so a small badge keeps its
    // height, and 2px before and 6px after, so the glyph keeps its place, 8px after the label and
    // the badge's own padding before its end, and the badge keeps its width.
    $dismissBtnClasses = implode(' ', [
        'shrink-0 -my-[3px] -ms-0.5 -me-1.5 inline-flex size-[var(--size-wk-target-min)] items-center justify-center',
        'rounded-[var(--radius-wk-full)]',
        'hover:bg-[color-mix(in_srgb,currentColor_15%,transparent)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
        'cursor-pointer',
        'focus-visible:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-ring)]',
    ]);

    // A badge that links answers the pointer and the keyboard as the link component does on a
    // filled surface: the pointer, an underline under the pointer and the kit's focus ring. A fade
    // would mix the badge's text and its fill with the page, which for most intents takes the text
    // below the contrast it needs against its fill; the underline changes no color. The ring is an
    // outline rather than a ring utility, since a soft badge draws its depth as an inline
    // box-shadow, which would cover a ring drawn as one, and an outline also shows in forced colors.
    $linkClasses = $tag === 'a' ? implode(' ', [
        'cursor-pointer',
        'underline-offset-2 hover:underline',
        'focus-visible:outline-[length:var(--ring-wk-width)] focus-visible:outline-[color:var(--color-wk-ring)] focus-visible:outline-offset-[var(--ring-wk-offset)]',
    ]) : '';
@endphp

{{-- The badge body. When a tooltip is requested it is wrapped in the
     WireKit tooltip component so the explanation surfaces through WireKit's
     own accessible tooltip (hover / focus / touch / keyboard,
     aria-describedby) rather than the browser's native title attribute. The
     wrap is conditional so a badge without a tooltip stays a bare span with
     zero Alpine overhead. The if/else duplicates the span deliberately —
     Blade pairs anonymous component tags at compile time, so the wrapper
     cannot be split across a runtime conditional. The tooltip roots in a
     span, so a badge that carries one still stands in a sentence: a block
     element there would close the paragraph around it.
     `data-wk-sr-host`: a badge often holds visually hidden text of its caller's
     ("Priority " before "P1"), and the stylesheet positions the root while it
     does, so that text stays inside the badge rather than widening a page that
     scrolls the badge sideways. --}}
@if($tooltip)
    <x-wirekit::tooltip :text="$tooltip" :scope="$scope" as="span">
        <{{ $tag }} data-wk-prose-skip data-wk-sr-host
            @if($href !== null) href="{{ $href }}" @endif
            @if($computedRel !== null) rel="{{ $computedRel }}" @endif
            @if($dismissible) x-data="wirekitDismissible({ event: 'wirekit:badge-dismissed' })" x-show="shown" data-replayable="true" @endif
            {{ $attributes->except(['rel'])->merge($depthStyle ? ['style' => $depthStyle] : [])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$baseClasses, $borderWidthClass, $intentClasses, $sizeClasses, $linkClasses])) }}
        >
            @if($dot)
                <span aria-hidden="true" class="inline-block h-1.5 w-1.5 shrink-0 rounded-full {{ $dotColorClass }}"></span>
            @endif
            @if($leadingIcon)
                <x-wirekit::icon :name="$leadingIcon" size="xs" aria-hidden="true" />
            @endif
            @if($truncate)
                {{-- The tooltip around the badge puts these words above its own while they are cut
                     (tooltip.js), so a tooltip of the label's own never opens a second panel. --}}
                <span data-wk-tooltip-cut class="min-w-0 truncate">{{ $slot }}</span>
            @else
                {{ $slot }}
            @endif
            {{ $afterMarkup }}
            @if($trailingIcon)
                <x-wirekit::icon :name="$trailingIcon" size="xs" aria-hidden="true" />
            @endif
            {{ $newTabHint }}
            @wirekitLast($dismissible)
                <button type="button" x-on:click="dismiss()" data-wk-badge-dismiss aria-label="{{ $dismissLabel }}" class="{{ $dismissBtnClasses }}">
                    <x-wirekit::icon name="close" size="xs" aria-hidden="true" />
                </button>
            @endwirekitLast
        </{{ $tag }}>
    </x-wirekit::tooltip>
@else
    <{{ $tag }} data-wk-prose-skip data-wk-sr-host
        @if($href !== null) href="{{ $href }}" @endif
        @if($computedRel !== null) rel="{{ $computedRel }}" @endif
        @if($dismissible) x-data="wirekitDismissible({ event: 'wirekit:badge-dismissed' })" x-show="shown" data-replayable="true" @endif
        {{ $attributes->except(['rel'])->merge($depthStyle ? ['style' => $depthStyle] : [])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$baseClasses, $borderWidthClass, $intentClasses, $sizeClasses, $linkClasses])) }}
    >
        @if($dot)
            <span aria-hidden="true" class="inline-block h-1.5 w-1.5 shrink-0 rounded-full {{ $dotColorClass }}"></span>
        @endif
        @if($leadingIcon)
            <x-wirekit::icon :name="$leadingIcon" size="xs" aria-hidden="true" />
        @endif
        @if($truncate)
            {{-- The label is the trigger of a tooltip of its own, shown while it is cut, in the
                 badge's color, size, weight and face. --}}
            <x-wirekit::text as="span" truncate="tooltip" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" class="min-w-0">{{ $slot }}</x-wirekit::text>
        @else
            {{ $slot }}
        @endif
        {{ $afterMarkup }}
        @if($trailingIcon)
            <x-wirekit::icon :name="$trailingIcon" size="xs" aria-hidden="true" />
        @endif
        {{ $newTabHint }}
        @wirekitLast($dismissible)
            <button type="button" x-on:click="dismiss()" data-wk-badge-dismiss aria-label="{{ $dismissLabel }}" class="{{ $dismissBtnClasses }}">
                <x-wirekit::icon name="close" size="xs" aria-hidden="true" />
            </button>
        @endwirekitLast
    </{{ $tag }}>@endif