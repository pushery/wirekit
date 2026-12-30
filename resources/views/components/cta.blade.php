{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
{{-- wirekit:spine-participant — this component joins the page-edge content spine. See docs/extending/spine-contract.md --}}
@props([
    'variant' => 'default',
    // Optional reveal animation when the CTA scrolls into view.
    // Null = no animation (default — CTA renders without an entrance reveal).
    'animateIn' => null,
    // `size` — vertical-rhythm tier (mirrors hero's prop). One of `sm` /
    // `md` / `lg`. Default `md` (= `--space-wk-section-md` at sm+
    // viewports). Mobile viewport (< sm breakpoint) drops one tier so
    // the cta never overshoots vertical-padding budget on small screens.
    'size' => 'md',
    // Heading level for the title (1-6). Defaults to 2 — a call to action, usually a section of its own — so nothing
    // moves for a caller who never sets it. Set it to match the surrounding document
    // outline: a component cannot know where in the page it sits, and a guessed level
    // is worse than a chosen one. A skipped level is what `heading-order` reports, and
    // that rule lives in axe's best-practice tag rather than the WCAG tags most suites
    // run — so it is invisible to an axe sweep and visible in Lighthouse.
    'level' => 2,
    // The heading and the text under it, as props or as the `title` and `description` slots; a slot
    // wins when both are given, and a text that carries markup has to be the slot.
    'title' => null,
    'description' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('cta', $attributes->getAttributes());

    $animateAttr = WireKit::resolveAnimateIn($animateIn, 'cta');

    // Validate `size` against the three-tier enum. An off-enum value is reported through the
    // strictness gate, and where the gate does not throw it renders the default, `md`.
    $validSize = in_array($size, ['sm', 'md', 'lg'], true)
        ? $size
        : WireKit::validateProp('cta', 'size', $size, ['md', 'sm', 'lg']);

    // Responsive vertical-padding (same shape as hero). Static class
    // strings keep Tailwind source-detection happy.
    $ctaVerticalPadding = match ($validSize) {
        'sm' => 'py-[var(--space-wk-section-sm)] sm:py-[var(--space-wk-section-sm)]',
        'md' => 'py-[var(--space-wk-section-sm)] sm:py-[var(--space-wk-section-md)]',
        'lg' => 'py-[var(--space-wk-section-md)] sm:py-[var(--space-wk-section-lg)]',
    };

    // CTA — call-to-action banner section.
    // `wk-cta` marker — load-bearing against developer prose
    // `max-width: 75ch` clamps (see footer.blade.php for the full
    // rationale).
    $classes = WireKit::resolveClasses('cta', 'base', implode(' ', [
        'wk-cta',
        // `w-full` keeps the CTA full-width inside docs.wirekit.app
        // flex-row preview wrapper (see footer.blade.php for rationale).
        'w-full',
        $ctaVerticalPadding,
        'px-[var(--padding-wk-x-lg)]',
        'text-center',
    ]), $scope);

    // `dark` establishes a real dark token context (the bare `dark` class), not
    // just a dark band — every --color-wk-* token resolves to its `.dark` value
    // for the subtree, so token-surfaced children (code-block, card, input)
    // render dark surfaces instead of light (white-on-white bug class). Regular
    // --color-wk-bg / --color-wk-text are dark / light under `.dark`, so the band
    // is identical in light mode and stays genuinely dark in dark mode (a
    // `bg-inverse` band would flip to near-white in dark mode). See hero.blade.php for
    // the full rationale; kept in lock-step.
    $variantClasses = match (WireKit::validateProp('cta', 'variant', $variant, ['default', 'dark', 'accent'])) {
        'default' => 'bg-[var(--color-wk-bg-muted)] text-[color:var(--color-wk-text)]',
        'dark' => 'dark bg-[var(--color-wk-bg)] text-[color:var(--color-wk-text)]',
        // The accent fill sets the focus ring to its foreground for what sits on it, as a filled
        // banner does: the page ring is the accent's own color in the default preset. A heading, a
        // link, a prose and a text on it take that foreground too, through `--wk-fill-ink`, and a
        // filled primary or info button fills with it and writes its label in the accent, through
        // `--wk-fill-control` and `--wk-fill-control-ink` (see announcement-banner.blade.php).
        'accent' => 'bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)] [--color-wk-ring:var(--color-wk-accent-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-accent-fg)] [--wk-fill-control-ink:var(--color-wk-accent)]',
    };

    // The accent is a filled surface: `data-wk-fill` says so wherever the classes hand the words
    // their foreground (see announcement-banner.blade.php).
    $handsItsForeground = str_contains($variantClasses, '[--wk-fill-ink:currentColor]');

    // Heading level (1-6). An invalid value is reported through the strictness gate, with a
    // did-you-mean, and where the gate does not throw it renders the default level — never
    // h1, which is what validateProp's own first-allowed fallback would produce and which
    // would break the outline worse than the default does.
    $levelValue = in_array(\Pushery\WireKit\Support\NumericProp::int($level, 0), [1, 2, 3, 4, 5, 6], true) ? \Pushery\WireKit\Support\NumericProp::int($level, 0) : 2;
    if ($levelValue !== \Pushery\WireKit\Support\NumericProp::int($level, 0)) {
        WireKit::validateProp('cta', 'level', \Pushery\WireKit\Support\NumericProp::text($level), ['1', '2', '3', '4', '5', '6']);
    }
@endphp

<section data-variant="{{ $variant }}" @if($handsItsForeground) data-wk-fill @endif {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, $variantClasses])) }} @if($animateAttr) {!! $animateAttr !!} data-replayable="true" @endif>
    <div class="max-w-[var(--size-wk-container-md)] mx-auto">
        @if($title instanceof \Illuminate\View\ComponentSlot ? $title->hasActualContent() : filled($title))
            <h{{ $levelValue }} data-wk-prose-skip class="text-[length:var(--text-wk-2xl,1.5rem)] sm:text-[length:var(--font-wk-heading-xl,2.5rem)] font-[number:var(--font-wk-heading-weight)] leading-[var(--font-wk-heading-line-height,1.25)] mb-[var(--space-wk-md,1rem)]">
                {{ $title }}
            </h{{ $levelValue }}>
        @endif

        @if($description instanceof \Illuminate\View\ComponentSlot ? $description->hasActualContent() : filled($description))
            {{-- A div: a description slot may hold paragraphs or a list, which a parser moves out of a p.
                 On the page it steps back from the title at 80%; on a filled surface it keeps the
                 surface's foreground at full strength, since the step would take it below the
                 contrast text needs against the fill. --}}
            <div data-wk-prose-skip @class(['text-[length:var(--text-wk-lg)]', 'opacity-80' => ! $handsItsForeground, 'mb-[var(--space-wk-lg,1.5rem)]'])>
                {{ $description }}
            </div>
        @endif

        @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($actions ?? null))
            <div class="flex flex-wrap gap-[var(--gap-wk-sm)] justify-center">
                {{ $actions }}
            </div>
        @endwirekitLast
    </div>
</section>
