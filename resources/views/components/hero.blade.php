{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
{{-- wirekit:spine-participant — this component joins the page-edge content spine. See docs/extending/spine-contract.md --}}
@props([
    'variant' => 'default',
    'gradient' => false,
    'layout' => 'balanced',
    // Only valid when layout="balanced". Tunes the copy:aside ratio from
    // the default 50/50 to one of: 1/3 | 2/5 | 3/5 | 2/3. Under any
    // non-balanced layout this prop is reported through the strictness gate
    // and has no effect on the columns.
    'asideWidth' => null,
    // Optional reveal animation. Null = no animation (default).
    'animateIn' => null,
    // `size` — vertical-rhythm tier. One of `sm` / `md` / `lg`. Default
    // `lg` (= `--space-wk-section-lg` at `sm+` viewports). Mobile viewport
    // (< sm breakpoint) automatically drops one tier — `lg` becomes
    // `md` (= 5rem each side) so the bottom-empty-area-with-gradient
    // class of bug (variant="dark" hero with gradient overlay produces
    // a visually empty dark band below the content on narrow viewports
    // when the section padding is too generous) doesn't recur.
    // Pass `size="sm"` for the tightest spacing across every viewport.
    'size' => 'lg',
    // `tightOnMobile` — when true, drop an additional tier on mobile
    // viewports for `size="lg"` heroes. Useful for dark-variant heroes
    // with gradient overlays where even 5 rem of mobile bottom padding
    // reads as a visible dead-zone below the content on 390 px-wide
    // viewports (iPhone 12-class). Opt-in (default `false`) — does not
    // change the rendering of any existing hero. For `size="sm"` and
    // `size="md"`, the prop is a no-op (mobile already runs at the
    // tightest tier).
    'tightOnMobile' => false,
    // Heading level for the title (1-6). Defaults to 1 — the page's main heading — the level a hero usually carries — so nothing
    // moves for a caller who never sets it. Set it to match the surrounding document
    // outline: a component cannot know where in the page it sits, and a guessed level
    // is worse than a chosen one. A skipped level is what `heading-order` reports, and
    // that rule lives in axe's best-practice tag rather than the WCAG tags most suites
    // run — so it is invisible to an axe sweep and visible in Lighthouse.
    'level' => 1,
    // Shrinks the title down to a floor so it takes the fewest lines the floor needs: true for the
    // `--text-wk-fit-floor` token, a length such as `0.75em` for a floor of its own, null or false for
    // none.
    'fit' => null,
    // The small text above the title and the title, as props or as the `eyebrow` and `title` slots; a
    // slot wins when both are given, and a text that carries markup has to be the slot.
    'eyebrow' => null,
    'title' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('hero', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $gradient = BooleanProp::from($gradient, false, 'hero', 'gradient');
    $tightOnMobile = BooleanProp::from($tightOnMobile, false, 'hero', 'tightOnMobile');

    // The title's fitted box. It stands inside the heading, so the heading's size at each breakpoint is
    // the largest the title takes.
    $fitFloor = \Pushery\WireKit\Support\FitText::prop($fit, 'hero');
    $fitBag = $fitFloor === false ? null : new \Illuminate\View\ComponentAttributeBag(array_filter([
        'style' => $fitFloor !== '' ? '--wk-fit-floor: '.$fitFloor.';' : null,
    ]));

    $animateAttr = WireKit::resolveAnimateIn($animateIn, 'hero');

    // Validate `size` against the three-tier enum. An off-enum value is reported through the
    // strictness gate, and where the gate does not throw it renders the default, `lg`.
    $validSize = in_array($size, ['sm', 'md', 'lg'], true)
        ? $size
        : WireKit::validateProp('hero', 'size', $size, ['lg', 'md', 'sm']);

    // Responsive vertical-padding utility — combines per-component opt-in
    // responsive utility with the `size` prop for explicit override.
    // Mobile (below sm breakpoint) uses one tier smaller than the named
    // size; `sm+` uses the named size directly. This collapses the
    // historical "14rem vertical padding on every viewport" footgun into
    // a viewport-aware contract.
    //
    // The class strings below are static (no string interpolation) so
    // Tailwind's source-detection picks them up cleanly. Dynamically-
    // constructed arbitrary values (Blade-interpolated into the class
    // attribute) would be invisible to Tailwind and the drift-audit
    // would flag them. Note: do not write the literal pattern here as
    // an example, even in a comment — Tailwind's source scanner reads
    // raw .blade.php files and would emit invalid CSS for any
    // bracket-wrapped value containing a PHP-style variable token.
    // Class strings stay static (no string interpolation) so Tailwind v4's
    // source-detection picks them up. The 6-way match exhausts every
    // (size × tightOnMobile) combination — emitting the literal strings
    // here is the only shape that keeps every variant visible to the
    // content scanner. tightOnMobile is a no-op for `sm` / `md` because
    // those sizes already run at the tightest mobile tier; the boolean
    // only shrinks the `lg` mobile axis from section-md (5 rem) to
    // section-sm (3 rem).
    $tightMobile = (bool) $tightOnMobile;
    $heroVerticalPadding = match (true) {
        $validSize === 'sm' => 'py-[var(--space-wk-section-sm)] sm:py-[var(--space-wk-section-sm)]',
        $validSize === 'md' => 'py-[var(--space-wk-section-sm)] sm:py-[var(--space-wk-section-md)]',
        $validSize === 'lg' && $tightMobile => 'py-[var(--space-wk-section-sm)] sm:py-[var(--space-wk-section-lg)]',
        $validSize === 'lg' => 'py-[var(--space-wk-section-md)] sm:py-[var(--space-wk-section-lg)]',
    };

    // Hero — landing page hero section with title, lede, actions, and optional aside.
    // `wk-hero` marker — load-bearing against developer prose
    // `max-width: 75ch` clamps (see footer.blade.php for the full
    // rationale on this defensive pattern).
    $classes = WireKit::resolveClasses('hero', 'base', implode(' ', [
        'wk-hero',
        // `w-full` keeps the hero full-width inside docs.wirekit.app
        // flex-row preview wrapper (see footer.blade.php for rationale).
        'w-full',
        'relative overflow-hidden',
        $heroVerticalPadding,
        'px-[var(--padding-wk-x-lg)]',
    ]), $scope);

    // `dark` establishes a real dark token context (the bare `dark` class), not
    // just a dark band: every --color-wk-* token resolves to its `.dark` value
    // for the whole subtree, so a token-surfaced child (<x-wirekit::code-block>,
    // card, input, table) renders a dark surface instead of a light one, so a
    // code-block in a dark hero never renders white on white. Painting from
    // the regular --color-wk-bg / --color-wk-text (which are dark / light under
    // `.dark`) keeps the band identical in light mode and keeps the hero
    // genuinely dark in dark mode — a `bg-inverse` band would flip to
    // near-white in dark mode. `accent` stays a colored surface (no `.dark`,
    // it isn't dark); its token-surfaced children read the page mode, which is
    // fine because the accent surface is colored, not near-white.
    $variantClasses = match (WireKit::validateProp('hero', 'variant', $variant, ['default', 'dark', 'accent', 'muted'])) {
        'default' => 'bg-[var(--color-wk-bg)] text-[color:var(--color-wk-text)]',
        'dark' => 'dark bg-[var(--color-wk-bg)] text-[color:var(--color-wk-text)]',
        // The accent fill sets the focus ring to its foreground for what sits on it, as a filled
        // banner does: the page ring is the accent's own color in the default preset. A heading, a
        // link, a prose and a text on it take that foreground too, through `--wk-fill-ink`, and a
        // filled primary or info button fills with it and writes its label in the accent, through
        // `--wk-fill-control` and `--wk-fill-control-ink` (see announcement-banner.blade.php).
        'accent' => 'bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)] [--color-wk-ring:var(--color-wk-accent-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-accent-fg)] [--wk-fill-control-ink:var(--color-wk-accent)]',
        'muted' => 'bg-[var(--color-wk-bg-muted)] text-[color:var(--color-wk-text)]',
    };

    // The accent is a filled surface: `data-wk-fill` says so wherever the classes hand the words
    // their foreground (see announcement-banner.blade.php).
    $handsItsForeground = str_contains($variantClasses, '[--wk-fill-ink:currentColor]');

    // Layout map: drives outer flex direction, copy/aside column flex factors, and text alignment.
    //   balanced — 50/50 split at lg+.
    //   lead     — 60/40 split (copy slightly favored).
    //   centered — single column, max-w-md container, text-center.
    //   stacked  — both rows full-width, copy on top, aside below; like centered for copy alignment
    //              but the aside is preserved (centered layout also keeps the aside, just renders it below).
    $layoutMap = [
        'balanced' => ['flex-1', 'flex-1', 'flex-col lg:flex-row', 'text-center lg:text-start'],
        'lead' => ['flex-[3]', 'flex-[2]', 'flex-col lg:flex-row', 'text-center lg:text-start'],
        'centered' => ['max-w-[var(--size-wk-container-md,48rem)] mx-auto', 'w-full mt-[var(--space-wk-xl,2.5rem)]', 'flex-col', 'text-center'],
        'stacked' => ['w-full', 'w-full mt-[var(--space-wk-xl,2.5rem)]', 'flex-col', 'text-center lg:text-start'],
    ];
    // A float beyond the integer range ends a request as an array key on PHP 8.5: read as text.
    $layout = \Pushery\WireKit\Support\NumericProp::key($layout);
    $validLayout = isset($layoutMap[$layout])
        ? $layout
        : WireKit::validateProp('hero', 'layout', $layout, array_keys($layoutMap));
    [$copyColClasses, $asideColClasses, $outerFlexClasses, $textAlignClasses] = $layoutMap[$validLayout];

    // asideWidth refines the copy:aside ratio. Only valid under "balanced" —
    // the other layouts already prescribe their own column shapes (centered's
    // single column, lead's fixed 60/40, stacked's full-width rows). For non-
    // balanced layouts with asideWidth set, validateProp emits a debug-mode
    // hint and the prop is silently ignored at render time.
    if ($asideWidth !== null) {
        // A float beyond the integer range ends a request as an array key on PHP 8.5: read as text.
        $asideWidth = \Pushery\WireKit\Support\NumericProp::key($asideWidth);
        $asideWidthMap = [
            '1/3' => ['flex-[2]', 'flex-[1]'],
            '2/5' => ['flex-[3]', 'flex-[2]'],
            '1/2' => ['flex-1', 'flex-1'],
            '3/5' => ['flex-[2]', 'flex-[3]'],
            '2/3' => ['flex-[1]', 'flex-[2]'],
        ];
        if ($validLayout !== 'balanced') {
            // Non-balanced layout: report it through the gate and leave the columns alone.
            // Pass an empty allowed-values list so the message is "asideWidth is
            // only valid when layout=balanced; got {asideWidth} under {layout}".
            WireKit::validateProp(
                'hero',
                'asideWidth',
                $asideWidth.' (only valid when layout=balanced; current layout: '.$validLayout.')',
                ['1/3', '2/5', '1/2', '3/5', '2/3']
            );
        } elseif (! isset($asideWidthMap[$asideWidth])) {
            WireKit::validateProp('hero', 'asideWidth', $asideWidth, array_keys($asideWidthMap));
        } else {
            [$copyColClasses, $asideColClasses] = $asideWidthMap[$asideWidth];
        }
    }

    // Alignment-dependent classes for lede + actions. Centered keeps mobile + desktop centered;
    // every other layout keeps the original "centered on mobile, aligned to the start at lg+" behavior.
    $isCentered = $validLayout === 'centered';
    $ledeAlignClasses = $isCentered ? 'mx-auto' : 'lg:mx-0 mx-auto';
    $actionsAlignClasses = $isCentered ? 'justify-center' : 'justify-center lg:justify-start';
    // items-center on the outer flex pulls aside up and centers it next to the copy in row layouts;
    // for column layouts (centered/stacked) the natural flow is fine — items-center centers them in the cross-axis.
    $outerItemsClasses = $outerFlexClasses === 'flex-col' ? 'items-stretch' : 'items-center';

    // Gradient overlay direction is variant-aware so the effect stays visible
    // regardless of the underlying background luminance:
    //   - default (light surface): 20 % black at the bottom-right corner reads
    //     as a subtle vignette darkening.
    //   - muted (subtle-tinted surface): same as default — a touch of black
    //     adds depth without competing.
    //   - dark (a near-black surface): black-on-near-black is invisible. Switch
    //     to a 30 % white overlay so the corner lightens instead, producing a
    //     comparable depth cue against dark backgrounds.
    //   - accent: the corner shades toward the accent's hover color, which the
    //     theme pairs with the accent's foreground at 4.5:1, so every point of
    //     the run keeps the text's contrast; a white overlay on a colored accent
    //     would not.
    //
    // The two figures are the `/20` and `/30` in the classes directly below.
    $gradientOverlayClass = match ($variant) {
        'dark' => 'bg-gradient-to-br from-transparent to-white/30',
        'accent' => 'bg-gradient-to-br from-transparent to-[var(--color-wk-accent-hover)]',
        default => 'bg-gradient-to-br from-transparent to-black/20',
    };
    $gradientClasses = $gradient ? $gradientOverlayClass : '';

    // The lede steps back from the title at 80% where the step keeps 4.5:1 against everything
    // behind it: on the page, the muted band and the dark band at rest. On a filled surface the
    // step would take it below that against the fill, and over the dark band's gradient against
    // the lightened corner, so there it keeps the section's text at full strength.
    $ledeStepsBack = ! $handsItsForeground && ! ($gradient && $variant === 'dark');

    // Heading level (1-6). An invalid value is reported through the strictness gate, with a
    // did-you-mean, and where the gate does not throw it renders the default level, which
    // for a hero is h1: it carries the page's main heading.
    $levelValue = in_array(\Pushery\WireKit\Support\NumericProp::int($level, 0), [1, 2, 3, 4, 5, 6], true) ? \Pushery\WireKit\Support\NumericProp::int($level, 0) : 1;
    if ($levelValue !== \Pushery\WireKit\Support\NumericProp::int($level, 0)) {
        WireKit::validateProp('hero', 'level', \Pushery\WireKit\Support\NumericProp::text($level), ['1', '2', '3', '4', '5', '6']);
    }
@endphp

<section data-variant="{{ $variant }}" @if($handsItsForeground) data-wk-fill @endif {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, $variantClasses])) }} @if($animateAttr) {!! $animateAttr !!} data-replayable="true" @endif>
    @if($gradient)
        {{-- Gradient overlay is anchored to the outer <section> so it
             fills the section edge-to-edge (visually clean across the
             side padding as well as the content area). The
             empty-dark-area-below-content bug class on mobile under
             variant="dark" + gradient is mitigated separately by the
             responsive py- mapping above — mobile drops one tier so
             size="lg" gets the section-md padding tier (5rem) instead
             of lg (7rem), keeping the gradient-extension below content
             visually short enough that it reads as depth, not empty
             space. `pointer-events-none` so the overlay never
             intercepts clicks on the action buttons it visually
             covers. --}}
        <div class="absolute inset-0 pointer-events-none {{ $gradientClasses }}" aria-hidden="true"></div>
    @endif
    <div class="relative max-w-[var(--size-wk-container-xl,80rem)] mx-auto">
        <div class="flex {{ $outerFlexClasses }} {{ $outerItemsClasses }} gap-[var(--space-wk-xl,2.5rem)]">
            {{-- min-w-0 escapes flex-shrink's default min-content floor;
                 w-full lg:w-auto makes the column take parent's full
                 inline-size on flex-col, then revert to content-sized on
                 lg:flex-row. Without these, a wide unbreakable child (a
                 long URL in the lede, a wide ascii-art header) drives the
                 column's min-content past the section's edge on <lg
                 viewports, overflowing the page. Same shape applied to
                 the aside column below for symmetry. --}}
            <div class="{{ $copyColClasses }} {{ $textAlignClasses }} min-w-0 w-full lg:w-auto">
                @if($eyebrow instanceof \Illuminate\View\ComponentSlot ? $eyebrow->hasActualContent() : filled($eyebrow))
                    <div class="mb-[var(--space-wk-md,1rem)]">{{ $eyebrow }}</div>
                @endif

                @if($title instanceof \Illuminate\View\ComponentSlot ? $title->hasActualContent() : filled($title))
                    {{-- `wk-heading`, so the title evens out its lines where it wraps the way a heading does,
                         and its last line holds more than one word. --}}
                    <h{{ $levelValue }} data-wk-prose-skip class="wk-heading text-[length:var(--text-wk-3xl,1.875rem)] sm:text-[length:var(--font-wk-heading-2xl,3.5rem)] font-[number:var(--font-wk-heading-weight)] leading-[var(--font-wk-heading-line-height,1.25)] tracking-tight mb-[var(--space-wk-md,1rem)]">
                        {{ $fitBag !== null ? \Pushery\WireKit\Support\FitText::box($title, $fitBag) : $title }}
                    </h{{ $levelValue }}>
                @endif

                @if(\Pushery\WireKit\Support\SlotContent::given($lede ?? null))
                    {{-- The step back is `$ledeStepsBack`, decided above with the gradient. The lede is
                         running text, so its inline code holds its operators together as in a prose
                         body: `--color-wk-bg` or `$user->name` never breaks after a hyphen of its
                         operator, while a hyphen inside a name still may. It also leaves no single
                         word on its last line where the browser supports pretty line breaking
                         (`wk-lines-pretty`); below the support it wraps as any text. --}}
                    <p data-wk-prose-skip @class(['wk-lines-pretty', 'text-[length:var(--text-wk-lg)]', 'opacity-80' => $ledeStepsBack, 'max-w-[40rem] mb-[var(--space-wk-lg,1.5rem)]', $ledeAlignClasses])>
                        {{ new \Illuminate\Support\HtmlString(\Pushery\WireKit\Support\CodeWrapJoins::inProse((string) $lede)) }}
                    </p>
                @endif

                @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($actions ?? null))
                    <div class="flex flex-wrap gap-[var(--gap-wk-sm)] {{ $actionsAlignClasses }}">
                        {{ $actions }}
                    </div>
                @endwirekitLast
            </div>

            @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($aside ?? null))
                {{-- min-w-0 w-full lg:w-auto — see rationale on the copy
                     column above. The aside is the higher-risk side
                     because developers commonly drop a
                     <x-wirekit::code-block> into the aside; <pre>'s
                     white-space: pre keeps the longest line non-breakable,
                     which without min-w-0 escapes the column's intrinsic
                     min-content sizing and overflows the page on narrow
                     viewports. The code-block's own overflow-x-auto then
                     handles intra-line horizontal scrolling within the
                     column's now-constrained inline-size. --}}
                <div class="{{ $asideColClasses }} min-w-0 w-full lg:w-auto">{{ $aside }}</div>
            @endwirekitLast
        </div>
    </div>
</section>
