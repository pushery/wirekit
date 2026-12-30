<?php

declare(strict_types=1);

namespace Pushery\WireKit;

/**
 * Resolves intent × surface combinations into CSS class strings.
 *
 * Intents: primary, neutral, success, warning, danger, info
 * Surfaces: filled, outline, soft, ghost, link
 *
 * Old-style `variant` values (e.g. "primary", "danger") are mapped
 * to intent+surface pairs for backward compatibility.
 */
class VariantResolver
{
    public const INTENTS = ['primary', 'neutral', 'success', 'warning', 'danger', 'info'];

    public const SURFACES = ['filled', 'outline', 'soft', 'ghost', 'link'];

    /**
     * Resolve intent and surface into CSS classes for button-like components.
     */
    public static function resolve(string $intent, string $surface): string
    {
        return match ($surface) {
            'filled' => self::filled($intent),
            'outline' => self::outline($intent),
            'soft' => self::soft($intent),
            'ghost' => self::ghost($intent),
            'link' => self::link($intent),
            default => '',
        };
    }

    /**
     * Map a legacy variant string to an intent+surface pair.
     *
     * @return array{intent: string, surface: string}
     */
    public static function fromVariant(string $variant): array
    {
        return match ($variant) {
            'primary' => ['intent' => 'primary', 'surface' => 'filled'],
            'secondary' => ['intent' => 'neutral', 'surface' => 'filled'],
            'outline' => ['intent' => 'neutral', 'surface' => 'outline'],
            'ghost' => ['intent' => 'neutral', 'surface' => 'ghost'],
            'danger' => ['intent' => 'danger', 'surface' => 'filled'],
            'link' => ['intent' => 'primary', 'surface' => 'link'],
            'success' => ['intent' => 'success', 'surface' => 'filled'],
            'warning' => ['intent' => 'warning', 'surface' => 'filled'],
            'info' => ['intent' => 'info', 'surface' => 'filled'],
            'neutral' => ['intent' => 'neutral', 'surface' => 'filled'],
            default => ['intent' => 'primary', 'surface' => 'filled'],
        };
    }

    private static function filled(string $intent): string
    {
        // The border is transparent on every intent, and the fill shows through it: a filled
        // button keeps the one-pixel box the outline surface has, without drawing a second shape.
        // A border in the fill's own color would be two things to keep in step where one does
        // the job:
        //
        // - A border recolored by hand alongside the fill: an intent that changes the fill on
        //   hover and leaves the border behind wears a ring of its resting color.
        // - A separately anti-aliased shape on top of the fill. Where two shapes meet along a
        //   rounded corner, the page can show between them as a light seam at the corners of a
        //   filled button. With no border color there is no second shape to meet.
        //
        // Not `background-clip: padding-box`, the other way to keep a border and a fill apart: it
        // produces that seam, in both engines.
        //
        // On a filled surface (a hero, CTA or section on the accent, a section on the inverse
        // background, a filled announcement banner, an inverted tooltip) the primary fill can be
        // the surface's own color, the accent on the accent, or stand too close to it: the default
        // preset's near-black accent on the inverse background, its near-white one on a green or
        // amber banner in dark mode. The button would stand there without an edge.
        // The surface names its foreground in `--wk-fill-control` and its own color in
        // `--wk-fill-control-ink`. A primary or info button fills with that foreground and writes
        // its label in the surface's color there: the theme pairs the two for text, so the button
        // stands apart from the surface by the same ratio. Under the pointer it keeps that fill and
        // draws a ring in the label's color inside its edge, `--wk-fill-control-ring` (see the
        // stylesheet): the weakest pair of the theme, the danger color on white, stands at 4.76:1,
        // and a tint of the label's color in the white fill takes the label below 4.5:1 from 4% on.
        // Anywhere else the variables are unset, and a card takes them back for what it holds, so
        // the button keeps its own colors and its hover fill.
        return match ($intent) {
            'primary' => implode(' ', [
                'bg-[var(--wk-fill-control,var(--color-wk-accent))]',
                'text-[color:var(--wk-fill-control-ink,var(--color-wk-accent-fg))]',
                'border-transparent',
                'hover:bg-[var(--wk-fill-control,var(--color-wk-accent-hover))]',
                'shadow-[var(--shadow-wk-sm)]',
                'hover:shadow-[var(--wk-fill-control-ring,var(--shadow-wk-sm))]',
            ]),
            'neutral' => implode(' ', [
                // The text color mixed into the surface the button stands on, as the fill of the
                // `soft` surface is, at a larger share. One gray for every surface matches one of
                // them: a chosen row is `bg-muted`, and a button filled with it showed only its
                // label there. Mixed into the surface, the fill stands apart from the page, a card,
                // its footer and a chosen row in every palette and both modes. At 10% it is a step
                // stronger than `soft` at 6%, so it reads as a fill, and it stays light on a light
                // page, about 1.24:1 against white.
                //
                // The color mixed in is `--wk-tint`, the text color wherever that is unset. A part
                // with colors of its own (`data-wk-tokens`) sets it to white or black away from its
                // text, so the label keeps at least the contrast of the part's own pair on a colored
                // background, where a tint toward the text would take it below that pair (see the
                // stylesheet).
                'bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_10%,var(--color-wk-surface))]',
                'text-[color:var(--color-wk-text)]',
                'border-transparent',
                // Further the same way, which moves away from the surface in both modes by
                // construction. The palette's subtle gray would move a light fill brighter, which
                // reads as fading out.
                'hover:bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_16%,var(--color-wk-surface))]',
                'shadow-[var(--shadow-wk-sm)]',
            ]),
            'success' => implode(' ', [
                'bg-[var(--color-wk-success)]',
                'text-[color:var(--color-wk-success-fg)]',
                'border-transparent',
                'hover:bg-[var(--color-wk-success-hover)]',
                'shadow-[var(--shadow-wk-sm)]',
            ]),
            'warning' => implode(' ', [
                'bg-[var(--color-wk-warning)]',
                'text-[color:var(--color-wk-warning-fg)]',
                'border-transparent',
                'hover:bg-[var(--color-wk-warning-hover)]',
                'shadow-[var(--shadow-wk-sm)]',
            ]),
            'danger' => implode(' ', [
                'bg-[var(--color-wk-danger)]',
                'text-[color:var(--color-wk-danger-fg)]',
                'border-transparent',
                'hover:bg-[var(--color-wk-danger-hover)]',
                'shadow-[var(--shadow-wk-sm)]',
            ]),
            // 'info' fills with its own chain: --color-wk-info-tone, -fg and -hover alias the
            // accent trio, so an info button looks like a primary one until an application gives
            // info a hue of its own. On a filled surface it turns around as primary does.
            'info' => implode(' ', [
                'bg-[var(--wk-fill-control,var(--color-wk-info-tone))]',
                'text-[color:var(--wk-fill-control-ink,var(--color-wk-info-fg))]',
                'border-transparent',
                'hover:bg-[var(--wk-fill-control,var(--color-wk-info-hover))]',
                'shadow-[var(--shadow-wk-sm)]',
                'hover:shadow-[var(--wk-fill-control-ring,var(--shadow-wk-sm))]',
            ]),
            default => '',
        };
    }

    private static function outline(string $intent): string
    {
        // info reads its own chain — see filled() above.
        $borderColor = match ($intent) {
            'primary' => '--color-wk-accent',
            'info' => '--color-wk-info-tone',
            'neutral' => '--color-wk-border',
            'success' => '--color-wk-success',
            'warning' => '--color-wk-warning',
            'danger' => '--color-wk-danger',
            default => '--color-wk-border',
        };

        $textColor = match ($intent) {
            'primary' => '--color-wk-accent-content',
            'info' => '--color-wk-info-text',
            'neutral' => '--color-wk-text',
            'success' => '--color-wk-success-text',
            'warning' => '--color-wk-warning-text',
            'danger' => '--color-wk-danger-text',
            default => '--color-wk-text',
        };

        return implode(' ', [
            'bg-[var(--color-wk-bg)]',
            "text-[color:var({$textColor})]",
            "border-[var({$borderColor})]",
            // Same construction as `soft()` and `ghost()`. An outline button sits on the
            // page background, so `bg-subtle` would be a 1.5-point step on a white theme — present in
            // the stylesheet and absent to the eye. The color mixed in is `--wk-tint`, as in
            // `filled()`.
            'hover:bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_6%,var(--color-wk-bg))]',
            'shadow-[var(--shadow-wk-sm)]',
        ]);
    }

    private static function soft(string $intent): string
    {
        // Soft = tinted background, intent-colored text, no border. The
        // *-bg tokens (--color-wk-accent-bg / --color-wk-success-bg / etc.)
        // do not exist in dist/wirekit.css — only --color-wk-warning-bg
        // exists. Use color-mix(in_srgb, var(--color-wk-X) 12%, var(--color-wk-bg))
        // for every intent, mirroring the badge component's soft-tint formula.
        // info tints with its own tone.
        $tintToken = match ($intent) {
            'primary' => '--color-wk-accent',
            'info' => '--color-wk-info-tone',
            'success' => '--color-wk-success',
            'warning' => '--color-wk-warning',
            'danger' => '--color-wk-danger',
            'neutral' => null, // neutral has its own fill, --color-wk-bg-soft
            default => null,
        };

        $textColor = match ($intent) {
            'primary' => '--color-wk-accent-content',
            'info' => '--color-wk-info-text',
            'neutral' => '--color-wk-text',
            'success' => '--color-wk-success-text',
            'warning' => '--color-wk-warning-text',
            'danger' => '--color-wk-danger-text',
            default => '--color-wk-text',
        };

        // `neutral` fills with --color-wk-bg-soft, the text color mixed into the surface the button
        // stands on: a soft button stands on bg, on bg-subtle (a card footer) and on bg-muted (a
        // selected row), and no single gray stands apart from all three.
        $bgClass = $tintToken === null
            ? 'bg-[var(--color-wk-bg-soft)]'
            : "bg-[color-mix(in_srgb,var({$tintToken})_12%,var(--color-wk-bg))]";

        // The hover, as on the other four surfaces. `soft` is the surface for secondary
        // actions, so it carries a large share of the buttons in an application, row actions
        // among them. An element that does not answer the pointer reads as not clickable,
        // which is the signal a pointer user has.
        //
        // Same formula, more tint. 12% to 18% stays inside the expression the surface already
        // uses, needs no new token, and follows the theme in both modes because
        // `--color-wk-bg` is the half that switches.
        //
        // `neutral` is not `bg-subtle`. Muted hovering to subtle makes the hover slightly
        // brighter in a light theme, at the threshold of perception and pointing the way a
        // reader parses as fading out.
        // Mixing the surface toward the text color instead is correct in both modes by
        // construction — the text is dark on a light theme and light on a dark one, so the
        // hover always moves away from the background rather than in a fixed direction. The
        // color mixed in is `--wk-tint`, as in `filled()`, which a part with colors of its own
        // turns away from its text.
        $hoverClass = $tintToken === null
            ? 'hover:bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_6%,var(--color-wk-bg-soft))]'
            : "hover:bg-[color-mix(in_srgb,var({$tintToken})_18%,var(--color-wk-bg))]";

        return implode(' ', [
            $bgClass,
            "text-[color:var({$textColor})]",
            'border-transparent',
            $hoverClass,
        ]);
    }

    private static function ghost(string $intent): string
    {
        // info reads its own text token — see filled(). Each class is written whole rather than
        // built from the token, so a search for a class finds the line that returns it.
        $textClass = match ($intent) {
            'primary' => 'text-[color:var(--wk-fill-ink,var(--color-wk-accent-content))]',
            'info' => 'text-[color:var(--wk-fill-ink,var(--color-wk-info-text))]',
            'success' => 'text-[color:var(--color-wk-success-text)]',
            'warning' => 'text-[color:var(--color-wk-warning-text)]',
            'danger' => 'text-[color:var(--color-wk-danger-text)]',
            default => 'text-[color:var(--wk-fill-ink,var(--color-wk-text))]',
        };

        // Not `hover:bg-[var(--color-wk-bg-subtle)]`, for the reason `soft()` gives above:
        // on a light page that step sits at the threshold of perception, and a ghost button
        // beside other menu items would look as if it had no hover at all.
        //
        // Mixing toward the text color is the construction `soft()` already settled on,
        // and it is a better fit here than there: ghost has no surface of its own, so
        // it sits on whatever is behind it. A fixed shade can only be right for one
        // background; an overlay derived from the text color moves away from every one
        // of them, in both modes, without knowing what it is on.
        //
        // Mixed into `transparent` rather than into a background token for the same
        // reason — a ghost button on a card, a bar or a page must not paint the page's
        // background over the surface it is actually on.
        //
        // With no surface of its own, a ghost button writes on the surface behind it. On a
        // filled surface the page's text and accent colors stand on the fill, where in the
        // default preset they are the fill's own color, so a primary, neutral or info button
        // reads `--wk-fill-ink` first, as a text does: the surface's foreground there, and its
        // own token everywhere else. Its hover mixes that same color. A status intent keeps
        // its color, the developer's statement about the action, as a text's does.
        //
        // Off a filled surface the hover mixes in `--wk-tint`, as `filled()` does, which a part
        // with colors of its own turns away from its text.
        $readsTheFill = ! in_array($intent, ['success', 'warning', 'danger'], true);

        return implode(' ', [
            'bg-transparent',
            $textClass,
            'border-transparent',
            $readsTheFill
                ? 'hover:bg-[color-mix(in_srgb,var(--wk-fill-ink,var(--wk-tint,var(--color-wk-text)))_6%,transparent)]'
                : 'hover:bg-[color-mix(in_srgb,var(--wk-tint,var(--color-wk-text))_6%,transparent)]',
            'shadow-[var(--shadow-wk-none)]',
        ]);
    }

    private static function link(string $intent): string
    {
        // Use --color-wk-danger-text (calibrated for ≥4.5:1 against bg) for
        // danger links, not --color-wk-danger (the bright red used as a
        // surface fill — fails contrast on text). Same alignment as
        // outline() / soft() / ghost() above.
        //
        // A link button writes on the surface behind it, as a ghost one does: on a filled
        // surface it takes the surface's foreground through `--wk-fill-ink`, and danger keeps
        // its color. Each class is written whole, as in ghost().
        $textClass = match ($intent) {
            'info' => 'text-[color:var(--wk-fill-ink,var(--color-wk-info-text))]',
            'danger' => 'text-[color:var(--color-wk-danger-text)]',
            default => 'text-[color:var(--wk-fill-ink,var(--color-wk-accent-content))]',
        };

        return implode(' ', [
            $textClass,
            'border-transparent',
            'underline-offset-4',
            'hover:underline',
            'p-0 h-auto',
        ]);
    }
}
