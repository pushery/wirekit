{{--
    Tailwind v4 source-detection safelist for VariantResolver-emitted classes.

    Problem
    -------
    `Pushery\WireKit\VariantResolver::resolve($intent, $surface)` returns
    Tailwind class strings at PHP runtime — text/bg/border arbitrary classes
    pointing at WireKit's design tokens. Examples include the danger-fg text
    color, the success-hover background, the accent fill, and the soft tint
    color-mix expressions.
    Tailwind v4 only scans the file paths the developer declares via `@source`;
    the canonical integration declares `@source 'vendor/pushery/wirekit/resources/views/**/*.blade.php'`,
    which scans Blade templates only — Tailwind never reads `src/VariantResolver.php`,
    so any class that exists only in the resolver and never appears literally in a
    Blade file is silently absent from the compiled CSS. The button renders that
    class but the rule has no definition, the property falls through to inheritance
    (Tailwind's body color = #0a0a0a), and axe contrast fails on the danger-filled
    button (4.05 instead of white-on-red 4.78).

    Solution
    --------
    This file contains every dynamic class VariantResolver may emit, written
    literally so Tailwind's candidate scanner picks them up via the same
    `@source 'vendor/pushery/wirekit/resources/views/**/*.blade.php'` glob the
    developer already configured. The classes live inside one Blade comment, the
    one this file is, so they do not render to HTML — but Tailwind reads the raw file
    contents and finds the candidates regardless of Blade syntax.

    No developer-side configuration change is required: every WireKit developer's
    Tailwind setup already scans `resources/views/**/*.blade.php` per the
    integration docs, so this file is automatically picked up.

    Maintenance
    -----------
    When `Pushery\WireKit\VariantResolver` adds a new intent, surface, or class
    string, add the resulting literal classes here in the same group. Removed
    classes can be deleted; orphaned classes only waste a few bytes in the
    compiled CSS until the developer rebuilds.

    ────────────────────────────────────────────────────────────────────────
    filled() — six intents
    ────────────────────────────────────────────────────────────────────────

    Every filled intent draws a transparent border: the fill shows through it,
    so there is no second color to keep in step on hover and no second shape
    to meet the fill along the rounded corner. See filled() for the why.

    primary: on a filled surface the fill, the label and the hover ring come from the
    surface (--wk-fill-control, -ink and -ring), and the accent trio everywhere else.
      bg-[var(--wk-fill-control,var(--color-wk-accent))]
      text-[color:var(--wk-fill-control-ink,var(--color-wk-accent-fg))]
      border-transparent
      hover:bg-[var(--wk-fill-control,var(--color-wk-accent-hover))]
      shadow-[var(--shadow-wk-sm)]
      hover:shadow-[var(--wk-fill-control-ring,var(--shadow-wk-sm))]

    neutral: the text color mixed into the surface the button stands on, like the
    fill of soft() at a larger share, so it stands apart from every surface. A part
    with colors of its own mixes in --wk-tint instead, away from its text.
      bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_10%,var(--color-wk-surface))]
      text-[color:var(--color-wk-text)]
      border-transparent
      hover:bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_16%,var(--color-wk-surface))]
      shadow-[var(--shadow-wk-sm)]

    success:
      bg-[var(--color-wk-success)]
      text-[color:var(--color-wk-success-fg)]
      border-transparent
      hover:bg-[var(--color-wk-success-hover)]
      shadow-[var(--shadow-wk-sm)]

    warning:
      bg-[var(--color-wk-warning)]
      text-[color:var(--color-wk-warning-fg)]
      border-transparent
      hover:bg-[var(--color-wk-warning-hover)]
      shadow-[var(--shadow-wk-sm)]

    danger:
      bg-[var(--color-wk-danger)]
      text-[color:var(--color-wk-danger-fg)]
      border-transparent
      hover:bg-[var(--color-wk-danger-hover)]
      shadow-[var(--shadow-wk-sm)]

    info: its own chain, --color-wk-info-tone, -fg and -hover, which alias the
    accent trio until an application gives info a hue of its own, and on a filled
    surface the surface's colors, as primary.
      bg-[var(--wk-fill-control,var(--color-wk-info-tone))]
      text-[color:var(--wk-fill-control-ink,var(--color-wk-info-fg))]
      border-transparent
      hover:bg-[var(--wk-fill-control,var(--color-wk-info-hover))]
      shadow-[var(--shadow-wk-sm)]
      hover:shadow-[var(--wk-fill-control-ring,var(--shadow-wk-sm))]

    ────────────────────────────────────────────────────────────────────────
    outline() — six intents
    ────────────────────────────────────────────────────────────────────────

    Shared:
      bg-[var(--color-wk-bg)]
      hover:bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_6%,var(--color-wk-bg))]
      shadow-[var(--shadow-wk-sm)]

    Per-intent text + border combinations:
      text-[color:var(--color-wk-accent-content)]
      text-[color:var(--color-wk-info-text)]
      text-[color:var(--color-wk-text)]
      text-[color:var(--color-wk-success-text)]
      text-[color:var(--color-wk-warning-text)]
      text-[color:var(--color-wk-danger-text)]
      border-[var(--color-wk-accent)]
      border-[var(--color-wk-info-tone)]
      border-[var(--color-wk-border)]
      border-[var(--color-wk-success)]
      border-[var(--color-wk-warning)]
      border-[var(--color-wk-danger)]

    ────────────────────────────────────────────────────────────────────────
    soft() — five intents + neutral
    ────────────────────────────────────────────────────────────────────────

    Soft uses color-mix(in srgb, var(--color-wk-X) 12%, var(--color-wk-bg))
    rather than per-intent *-bg tokens — those tokens do not exist (only
    --color-wk-warning-bg exists, the fill of mark and highlight).

    Shared:
      border-transparent

    Backgrounds:
      bg-[color-mix(in_srgb,var(--color-wk-accent)_12%,var(--color-wk-bg))]
      bg-[color-mix(in_srgb,var(--color-wk-info-tone)_12%,var(--color-wk-bg))]
      bg-[color-mix(in_srgb,var(--color-wk-success)_12%,var(--color-wk-bg))]
      bg-[color-mix(in_srgb,var(--color-wk-warning)_12%,var(--color-wk-bg))]
      bg-[color-mix(in_srgb,var(--color-wk-danger)_12%,var(--color-wk-bg))]
      bg-[var(--color-wk-bg-soft)]

    Hovers — the same expression at a higher share, so no new token is needed and
    both modes follow the theme through --color-wk-bg:
      hover:bg-[color-mix(in_srgb,var(--color-wk-accent)_18%,var(--color-wk-bg))]
      hover:bg-[color-mix(in_srgb,var(--color-wk-info-tone)_18%,var(--color-wk-bg))]
      hover:bg-[color-mix(in_srgb,var(--color-wk-success)_18%,var(--color-wk-bg))]
      hover:bg-[color-mix(in_srgb,var(--color-wk-warning)_18%,var(--color-wk-bg))]
      hover:bg-[color-mix(in_srgb,var(--color-wk-danger)_18%,var(--color-wk-bg))]

    Neutral has no tint token and mixes toward the text color, as filled() does at a
    larger share. That is right in both modes by construction, where a step from
    muted to subtle gets slightly brighter in light mode, at the threshold of
    perception and pointing the way a reader parses as fading out. Its fill is
    --color-wk-bg-soft, the text color mixed into the surface the button stands on, so it
    stands apart from bg, bg-subtle and bg-muted alike.
      hover:bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_6%,var(--color-wk-bg-soft))]

    (text color classes shared with outline() above)

    ────────────────────────────────────────────────────────────────────────
    ghost() — six intents (transparent background)
    ────────────────────────────────────────────────────────────────────────

      bg-transparent
      border-transparent
      hover:bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_6%,transparent)]
      shadow-[var(--shadow-wk-none)]

    (the success, warning and danger text classes shared with outline() above)

    primary, neutral and info read the foreground of a filled surface first:
      text-[color:var(--wk-fill-ink,var(--color-wk-accent-content))]
      text-[color:var(--wk-fill-ink,var(--color-wk-text))]
      text-[color:var(--wk-fill-ink,var(--color-wk-info-text))]
      hover:bg-[color-mix(in_srgb,var(--wk-fill-ink,var(--wk-tint,var(--color-wk-text)))_6%,transparent)]

    ────────────────────────────────────────────────────────────────────────
    link() — accent, info and danger
    ────────────────────────────────────────────────────────────────────────

      text-[color:var(--wk-fill-ink,var(--color-wk-accent-content))]
      text-[color:var(--wk-fill-ink,var(--color-wk-info-text))]
      text-[color:var(--color-wk-danger-text)]
      border-transparent
      underline-offset-4
      hover:underline
      p-0
      h-auto

    ────────────────────────────────────────────────────────────────────────
    TablistStyles — the tab bar
    ────────────────────────────────────────────────────────────────────────

    Same mechanism as above: `Support\TablistStyles` is the one place a tab
    bar's appearance is decided, and it keeps its class literals in PHP, where
    the `@source` glob never looks.

    Several of these classes appear in no Blade view, and they are not decoration:
    `border-b-[3px]` / `border-e-[3px]` are the active-tab indicator, their
    `border-b-[var(--color-wk-accent-text)]` / `border-e-[var(--color-wk-accent-text)]`
    color it on the selected tab, and the negative margins pull it onto the
    container edge. Without them the bar renders, the tabs work, ARIA is
    correct, and the selected tab is simply not marked. Nothing throws.

    All of what TablistStyles can emit is listed, not only these six. The other
    classes are generated today because some other view happens to
    use `flex` or `gap-1` as well — a coincidence, not a guarantee, and one that
    a future view deletion would end with no build failing.

    -mb-[length:var(--border-wk-width)]
    -me-[length:var(--border-wk-width)]
    [--color-wk-ring:var(--color-wk-accent-fg)]
    aria-disabled:cursor-not-allowed
    aria-disabled:hover:text-[color:var(--color-wk-text-muted)]
    aria-disabled:opacity-[var(--opacity-wk-disabled)]
    bg-[var(--color-wk-accent)]
    bg-[var(--color-wk-bg-elevated)]
    bg-[var(--color-wk-bg-muted)]
    border-[length:var(--border-wk-width)]
    border-[var(--color-wk-border)]
    border-b-[3px]
    border-b-[length:var(--border-wk-width)]
    border-b-[var(--color-wk-accent-text)]
    border-e-[3px]
    border-e-[length:var(--border-wk-width)]
    border-e-[var(--color-wk-accent-text)]
    border-transparent
    cursor-pointer
    disabled:cursor-not-allowed
    disabled:opacity-[var(--opacity-wk-disabled)]
    duration-[var(--transition-wk-duration)]
    flex
    flex-col
    flex-wrap
    focus-visible:outline-hidden
    focus-visible:ring-[length:var(--ring-wk-width)]
    focus-visible:ring-[var(--color-wk-ring)]
    focus-visible:ring-inset
    font-[number:var(--font-wk-body-weight)]
    gap-1
    gap-2
    hover:text-[color:var(--color-wk-text)]
    inline-flex
    items-center
    items-stretch
    justify-start
    last:border-b-0
    last:border-e-0
    lg:flex-wrap
    max-w-full
    md:flex-wrap
    overflow-hidden
    overflow-x-auto
    overflow-y-hidden
    p-1
    p-[var(--padding-wk-x-sm)]
    relative
    rounded-[var(--radius-wk-lg)]
    rounded-[var(--radius-wk-md)]
    shadow-[var(--shadow-wk-sm)]
    shrink-0
    sm:flex-wrap
    text-[color:var(--color-wk-accent-fg)]
    text-[color:var(--color-wk-text)]
    text-[color:var(--color-wk-text-muted)]
    text-[length:var(--text-wk-sm)]
    transition-colors
    whitespace-nowrap
    xl:flex-wrap

    ────────────────────────────────────────────────────────────────────────
    WireKit::spinePadding — the content-edge spine
    ────────────────────────────────────────────────────────────────────────

    `WireKit::spinePadding($tier)` returns the inline padding of a spine tier,
    and the `spine-aware` component takes its padding from it, so these classes
    are written in PHP. Other views spell some of them as well, which is no
    guarantee. Listed here, each is generated for every integration, and the
    source of `spine-aware` carries all four.

    px-[var(--padding-wk-x-lg)]
    px-[var(--padding-wk-x-md)]
    px-[var(--padding-wk-x-sm)]
    px-[var(--padding-wk-x-xl)]

--}}
