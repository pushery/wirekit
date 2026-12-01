{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    'size' => 'md',
    'variant' => 'default',
    // `density` — controls the heading + paragraph block-spacing scale.
    //   `comfortable` (default) — long-form-article rhythm: the larger
    //       `--padding-wk-y-xl` top-margin on h2 headings,
    //       `--padding-wk-y-md` bottom-margin on paragraphs.
    //       Optimized for blog posts, docs, news articles where
    //       section breaks should breathe.
    //   `compact` — marketing/landing-page rhythm: tighter
    //       `--padding-wk-y-md` top-margin on h2, smaller
    //       heading sizes, `--padding-wk-y-sm` paragraph
    //       bottom-margin. Reaches for the tight rhythm a marketing
    //       page wants without forcing the developer to write
    //       `.ml h2 { margin: ... }` overrides.
    'density' => 'comfortable',
    // `measure` — readable line-length clamp (max-width). Long-form prose reads
    // best at ~65 characters per line; without a cap it runs the full container
    // width, which hurts readability on wide screens.
    //   `default` (default) — ~65ch via --measure-wk.
    //   `wide` — ~78ch via --measure-wk-wide.
    //   `none` — no clamp (full container width).
    'measure' => 'default',
    // `preset` — a readability tuning applied on top of size/density/measure.
    // Kept as its own axis (a data-preset attribute + CSS) rather than a bundle
    // of prop defaults, so it composes with the existing props instead of
    // fighting them for precedence — the same shape as `measure`.
    //   `null` (default) — no tuning.
    //   `chat` — tight leading for a message bubble; the bubble already caps
    //       the line length, so the measure clamp would only fight it.
    //   `reading` — long-form: roomier leading for sustained reading.
    //   `large` — accessibility: bigger body text and roomier leading, for
    //       users who scale text up. Not just a font-size bump: leading has to
    //       grow with it or large text reads worse, not better.
    'preset' => null,
    // `container` — opt in to adapting the rhythm to the column rather than the viewport.
    // Prose in a sidebar, a card or a table cell is narrow on a desktop screen, where every
    // viewport breakpoint says "wide" and the heading scale stays built for a full page.
    // With this set, the wrapper becomes a size container and the scale tightens below
    // 30rem of its own width — the `compact` rhythm, without the caller having to know
    // which column the prose landed in.
    //
    // Opt-IN, because `container-type: inline-size` is not free: the element's inline size
    // stops depending on its contents, so a prose inside a shrink-to-fit parent (an
    // `inline-block`, a `max-content` grid track, a floated box) collapses instead of
    // sizing itself. Every prose that is laid out by its parent is unaffected, which is
    // most of them — but not all, and the caller is the one who knows.
    'container' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // `container="false"` on an unbound tag is the string "false", which is truthy.
    $container = BooleanProp::from($container, false, 'prose', 'container');

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('prose', $attributes->getAttributes());

    // Prose — typography wrapper that styles raw HTML (h1–h6, p, ul, ol,
    // blockquote, code, table, a) with WireKit design tokens. Similar
    // to @tailwindcss/typography but token-driven.
    //
    // Every element rule ends in the same exclusion, written out on each rule because Tailwind
    // compiles only the class names it can read literally in this file:
    //
    //     :not(:where(
    //         .not-wk-prose,
    //         .not-wk-prose *:not(.not-wk-prose .wk-prose *),
    //         .not-wk-prose .wk-prose .not-wk-prose *:not(.not-wk-prose .wk-prose .not-wk-prose .wk-prose *),
    //         [data-wk-prose-skip]
    //     ))
    //
    // Prose styles the markup it is given, not the WireKit components nested in it. Every element
    // a component renders carries `data-wk-prose-skip`, which exempts that element and nothing
    // below it, so whatever sits in a component's slot is still styled and a table cell can hold
    // prose of its own. `not-wk-prose` is the developer's opt-out for a block: the element and
    // everything inside it, up to a prose nested in that block, which styles its own content
    // again. The two middle lines are that boundary, for a prose inside the block and for one
    // more level of the same (a documentation page whose example is a prose with a block of its
    // own); a deeper level is not covered. Without the exclusion, a button link inside prose would
    // come out underlined, a code block would wrap and take a second padding, and table cells would
    // lose their own padding. `:where()` adds no specificity, so the exclusion changes the weight of
    // no rule.
    $presetValue = ($preset === null || $preset === '')
        ? null
        : (in_array($preset, ['chat', 'reading', 'large'], true)
            ? $preset
            : WireKit::validateProp('prose', 'preset', $preset, ['chat', 'reading', 'large']));

    // Density sets the heading scale and the block rhythm as variables on this root, through
    // `data-density` and dist/wirekit.css, and the rules below read them. A variable is
    // inherited, so a prose nested inside another takes its values from the nearer root: its own
    // density holds for its own content whichever prose's rule reached it.
    $densityAttr = match ($density) {
        'comfortable' => null,
        'compact' => 'compact',
        default => WireKit::validateProp('prose', 'density', $density, ['comfortable', 'compact']),
    };

    $densityClasses = [
        '[&_h1:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:text-[length:var(--wk-prose-h1-size)] [&_h1:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mt-0 [&_h1:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--wk-prose-h1-mb)]',
        '[&_h2:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:text-[length:var(--wk-prose-h2-size)] [&_h2:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mt-[var(--wk-prose-h2-mt)] [&_h2:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--wk-prose-h2-mb)]',
        '[&_h3:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:text-[length:var(--wk-prose-h3-size)] [&_h3:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mt-[var(--wk-prose-h3-mt)] [&_h3:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--wk-prose-h3-mb)]',
        '[&_h4:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:text-[length:var(--wk-prose-h4-size)] [&_h4:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mt-[var(--wk-prose-h4-mt)] [&_h4:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--wk-prose-h4-mb)]',
        '[&_p:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--wk-prose-p-mb)]',
    ];

    $classes = WireKit::resolveClasses('prose', 'base', implode(' ', array_merge([
        // `wk-prose` marker — load-bearing against developer prose
        // wrappers (typical pattern: `.docs-prose > :not([class*="wk-"])
        // { max-width: 75ch }`) that clamp every direct child of a
        // typography body to ~75ch line-length. Without the marker
        // the prose wrapper itself gets clamped and any
        // `<x-wirekit::reading-toc>` / `<x-wirekit::brand-bar>`
        // sibling that is exempted by the same `wk-*` carve-out spans
        // visibly wider than the article body — a visible mismatch at the
        // end of the line that reads as "content broken" inside iframe-srcdoc
        // previews and any developer who renders a WireKit prose wrapper
        // inside a Tailwind-typography body.
        'wk-prose',
        'font-[family-name:var(--font-wk-sans)]',
        'text-[color:var(--wk-fill-ink,var(--color-wk-text))]',
        'leading-[var(--leading-wk-relaxed)]',
        // Long-token overflow guard. `overflow-wrap` is an inherited property,
        // so setting it on the prose root cascades to every descendant
        // (headings, paragraphs, inline code, list items, table cells) —
        // letting an unbreakable run like a heading containing
        // `ComponentRegistry::category(string $category)` wrap mid-token
        // instead of running off the right edge on a narrow viewport. It only
        // breaks when a word would otherwise overflow, so normal prose is
        // unaffected, and `<pre>` (white-space: pre + its own overflow-x-auto)
        // is unaffected too. Ugly mid-token wrapping beats off-screen overflow.
        // Written as an arbitrary-value class (not the bare-word utility form)
        // so the drift inventory traces it like every other arbitrary class
        // here — and so Tailwind's content scanner doesn't pick the bare-word
        // token out of this very comment and emit an untraceable utility.
        '[overflow-wrap:break-word]',
        // Shared heading typography (font-weight + line-height), density
        // controls size + margin.
        '[&_h1:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:font-[number:var(--font-wk-heading-weight)] [&_h1:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:leading-[var(--leading-wk-tight)]',
        '[&_h2:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:font-[number:var(--font-wk-heading-weight)] [&_h2:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:leading-[var(--leading-wk-tight)]',
        '[&_h3:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:font-[number:var(--font-wk-heading-weight)] [&_h3:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:leading-[var(--leading-wk-tight)]',
        '[&_h4:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:font-[number:var(--font-wk-heading-weight)]',
        // Inline
        '[&_a:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:text-[color:var(--wk-fill-ink,var(--color-wk-accent-text))] [&_a:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:underline [&_a:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:underline-offset-2',
        // A link in the content shows the kit's focus ring rather than the browser's, which follows
        // neither the ring tokens nor a preset.
        '[&_a:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:rounded-[var(--radius-wk-sm)] [&_a:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:focus-visible:outline-hidden [&_a:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:focus-visible:ring-[length:var(--ring-wk-width)] [&_a:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:focus-visible:ring-[var(--color-wk-ring)]',
        '[&_strong:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:font-[number:var(--font-wk-heading-weight)]',
        // Lists
        '[&_ul:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:list-disc [&_ul:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:ps-[var(--padding-wk-x-lg)] [&_ul:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--padding-wk-y-md)]',
        '[&_ol:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:list-decimal [&_ol:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:ps-[var(--padding-wk-x-lg)] [&_ol:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--padding-wk-y-md)]',
        '[&_li:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--padding-wk-y-xs)]',
        // Blockquote
        '[&_blockquote:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:border-s-4 [&_blockquote:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:border-[var(--color-wk-border)] [&_blockquote:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:ps-[var(--padding-wk-x-md)] [&_blockquote:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:italic [&_blockquote:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:text-[color:var(--wk-fill-ink,var(--color-wk-text-muted))] [&_blockquote:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--padding-wk-y-md)]',
        // Code
        // Inline code is the prime offender — tokens like `Foo::bar(string $x)`
        // have long no-space runs, so it gets the stronger `anywhere` (which
        // also lets the code element's min-content shrink, so it can't force
        // its parent wider than the viewport).
        // On a filled surface, a filled banner or a section on the accent, the text of a prose
        // takes the surface's foreground (`--wk-fill-ink`), and `--wk-fill-surface` takes the
        // muted patch away from code: the foreground on a light patch would be the pair that does
        // not read.
        '[&_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:font-[family-name:var(--font-wk-mono)] [&_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:text-[length:var(--text-wk-sm)] [&_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:bg-[var(--wk-fill-surface,var(--color-wk-bg-muted))] [&_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:px-[var(--padding-wk-x-xs)] [&_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:py-0.5 [&_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:rounded-[var(--radius-wk-sm)] [&_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:[overflow-wrap:anywhere]',
        // No descendant `overflow-x` rule on <pre>, and its class is not spelled out here,
        // because Tailwind reads comments too and would emit it. Such a rule would turn every
        // <pre> the caller passes in into a horizontal scroll region, and a <pre><code> block
        // holds nothing focusable, so the hidden text would be reachable by pointer only
        // (WCAG 2.1.1, Level A). prose ships no JavaScript, so it cannot put a `tabindex` on
        // markup it does not author; not creating the region is the only answer it has.
        //
        // Wrapping instead of scrolling shows the whole line rather than hiding half of it,
        // which is the better reading experience anyway. `anywhere` is the safety net for a
        // single unbroken token longer than the column.
        '[&_pre:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:bg-[var(--wk-fill-surface,var(--color-wk-bg-muted))] [&_pre:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:rounded-[var(--radius-wk-md)] [&_pre:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:p-[var(--padding-wk-x-md)] [&_pre:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--padding-wk-y-md)]',
        '[&_pre:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:whitespace-pre-wrap [&_pre:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:[overflow-wrap:anywhere]',
        // A caller who wants horizontal scrolling can have it, by authoring the keyboard
        // model themselves: `<pre tabindex="0" role="region" aria-label="…">`. Scrolling is
        // then granted to exactly the markup that is reachable, which is the whole point —
        // the accessible path is the only path that scrolls.
        '[&_pre[tabindex]:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:whitespace-pre [&_pre[tabindex]:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:overflow-x-auto',
        '[&_pre_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:bg-transparent [&_pre_code:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:p-0',
        // Table
        '[&_table:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:w-full [&_table:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:mb-[var(--padding-wk-y-md)] [&_table:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:border-collapse',
        '[&_th:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>th))]:text-start [&_th:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>th))]:font-[number:var(--font-wk-heading-weight)] [&_th:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>th))]:py-[var(--padding-wk-y-sm)] [&_th:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>th))]:px-[var(--padding-wk-x-sm)] [&_th:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>th))]:border-b-2 [&_th:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>th))]:border-[var(--color-wk-border)]',
        '[&_td:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>td))]:py-[var(--padding-wk-y-sm)] [&_td:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>td))]:px-[var(--padding-wk-x-sm)] [&_td:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>td))]:border-b [&_td:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>td))]:border-[var(--color-wk-border-subtle)]',
        // Below 80rem a cell may break a long word anywhere, which lowers its minimum width: a
        // table rendered without attributes, by a Markdown pipeline that strips them, then fits
        // its column on a phone or a tablet instead of pushing the page sideways. `break-word` on
        // the root does not lower the minimum of a table cell. prose does not make a table scroll
        // on its own: a table set to `display: block` loses its table semantics in some engines and
        // cannot take the tab stop and name a scrolling region needs. The lowered minimum also
        // lets the table layout share the width by how long each column's text is, so a column of
        // short words in a table with one column of sentences would break its words although it
        // had room for them. From 80rem on a cell keeps its words whole, and a table whose longest
        // words are wider together than its column runs past that column.
        '[&_td:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>td,[tabindex]>table>*>tr>td))]:max-xl:[overflow-wrap:anywhere] [&_th:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>th,[tabindex]>table>*>tr>th))]:max-xl:[overflow-wrap:anywhere]',
        // On a phone a table of two or more columns sets the width of its columns itself. Every cell
        // there may break a word anywhere, so the automatic layout gave the width by how long each
        // column's text is: a column of names beside a column of sentences kept three to five letters
        // of each word, and a column of terms beside one column of sentences one to three. Three or
        // more columns share the width evenly, which leaves each of four columns room for a word of
        // six or seven letters on a phone of 375px. Of two columns the first takes two fifths, since
        // the first column of such a table most often names what the second explains, and the second
        // keeps the room its sentences need. The page still does not scroll sideways, since a cell
        // still breaks a longer word, and where the browser can hyphenate the page's language, a word
        // breaks at a syllable first.
        '[&_table:has(>*>tr>:nth-child(2)):not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],[tabindex]>table))]:max-md:table-fixed',
        // The fixed layout reads the widths of its first row, so the first cell of that row sets
        // the first column; a later row, which the layout does not read, takes the same width.
        '[&_table:has(>*>tr>:nth-child(2)):not(:has(>*>tr>:nth-child(3))):not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],[tabindex]>table))>*>tr:first-child>:first-child]:max-md:w-2/5',
        '[&_td:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>td,[tabindex]>table>*>tr>td))]:max-md:hyphens-auto [&_th:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip],table[data-wk-prose-skip]>*>tr>th,[tabindex]>table>*>tr>th))]:max-md:hyphens-auto',
        // A caller who wants a wide table to scroll rather than fit the column authors the region
        // around it, as for a code block: `<div tabindex="0" role="region" aria-label="…">`. A
        // table whose parent is reachable that way keeps the automatic layout and its whole words,
        // the rules above leave it out, and the parent scrolls. Scrolling is again granted to exactly
        // the markup a keyboard reaches.
        '[&_[tabindex]:has(>table):not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:overflow-x-auto',
        // Horizontal rule
        '[&_hr:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:border-[var(--color-wk-border)] [&_hr:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:my-[var(--padding-wk-y-xl)]',
        // Images
        '[&_img:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:rounded-[var(--radius-wk-md)] [&_img:not(:where(.not-wk-prose,.not-wk-prose_*:not(.not-wk-prose_.wk-prose_*),.not-wk-prose_.wk-prose_.not-wk-prose_*:not(.not-wk-prose_.wk-prose_.not-wk-prose_.wk-prose_*),[data-wk-prose-skip]))]:my-[var(--padding-wk-y-md)]',
    ], $densityClasses)), $scope);

    $sizeClasses = match (WireKit::validateProp('prose', 'size', $size, ['sm', 'md', 'lg'])) {
        'sm' => 'text-[length:var(--text-wk-sm)]',
        'md' => 'text-[length:var(--text-wk-md)]',
        'lg' => 'text-[length:var(--text-wk-lg)]',
    };

    $variantClasses = match (WireKit::validateProp('prose', 'variant', $variant, ['default', 'muted'])) {
        'default' => '',
        'muted' => 'text-[color:var(--wk-fill-ink,var(--color-wk-text-muted))]',
    };

    // Readable line-length clamp. The max-width lives in dist/wirekit.css on
    // `.wk-prose` (default ~65ch) + `.wk-prose[data-measure]`, so it stays
    // themeable via --measure-wk; here we only validate + expose the override as
    // a data attribute. `default` needs no attribute (the base `.wk-prose` rule).
    $measureAttr = match (WireKit::validateProp('prose', 'measure', $measure, ['default', 'wide', 'none'])) {
        'default' => null,
        'wide' => 'wide',
        'none' => 'none',
    };

    // A code block of the body wraps (the `pre` rules above), so the hyphens inside its tokens are
    // held to the character after them, as in a code block with `wrap`, and inline code holds its
    // operators: `->` never ends one line and starts the next (Support\CodeWrapJoins). A body
    // without code is echoed as it came.
    //
    // A table of three or more columns stacks its rows below 40rem, every cell under the name of
    // its column, as a table with `stack-below` does (Support\ProseTables). A table of two columns,
    // one without a head and one marked `data-wk-table-stack="off"` keep their form, and a body
    // without a table is echoed as it came.
    $body = new \Illuminate\Support\HtmlString(\Pushery\WireKit\Support\ProseTables::stack(\Pushery\WireKit\Support\CodeWrapJoins::inProse((string) $slot)));
@endphp

<div @if($measureAttr) data-measure="{{ $measureAttr }}" @endif @if($densityAttr) data-density="{{ $densityAttr }}" @endif @if($presetValue) data-preset="{{ $presetValue }}" @endif @if($container) data-container @endif {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, $sizeClasses, $variantClasses])) }}>
    {{ $body }}
</div>
