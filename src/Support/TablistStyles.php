<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use Pushery\WireKit\WireKit;

/**
 * The one place a tab bar's appearance is decided.
 *
 * There are two tab bars in this library and there is no version of that where two class
 * ladders are acceptable. `tabs` owns its selection in Alpine and shows a panel;
 * `tabs.list` + `tabs.tab` are the same bar with the selection on the server and no
 * panels at all — different behavior, identical surface. A reader has to be unable to
 * tell them apart, and a second copy of six variant branches guarantees that they
 * eventually can.
 *
 * The failure would be quiet: nothing breaks, and the two bars simply drift a
 * border-radius apart over a few releases until someone sees them side by side.
 *
 * `resolveClasses` is deliberately not called here. It applies the developer's per-
 * component `scope` override, which is a question about a call site rather than about a
 * variant — the caller holds the scope and stays the one to apply it.
 */
final class TablistStyles
{
    /**
     * Classes for the `role="tablist"` container.
     *
     * The horizontal bars cap at the container width and scroll, which is what keeps a
     * narrow viewport from squishing labels. That is safe against WCAG 2.1.1 without a
     * `tabindex` on the scroll region, because the container carries `role="tablist"`
     * and owns a keyboard model — the composite-widget shape of the scroll-region rule.
     */
    public static function list(string $variant, bool $vertical): string
    {
        return match (true) {
            // Vertical — stack the tabs; the active indicator becomes the inline-end
            // border for underline, and a full-width pill or segment otherwise.
            $vertical && $variant === 'pills' => 'flex flex-col gap-1 p-1 rounded-[var(--radius-wk-lg)] bg-[var(--color-wk-bg-muted)]',
            $vertical && $variant === 'bordered' => 'flex flex-col border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] rounded-[var(--radius-wk-md)] overflow-hidden',
            $vertical => 'flex flex-col items-stretch border-e-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
            // Horizontal (default).
            $variant === 'pills' => 'relative inline-flex items-center gap-1 p-1 rounded-[var(--radius-wk-lg)] bg-[var(--color-wk-bg-muted)] max-w-full overflow-x-auto overflow-y-hidden',
            $variant === 'bordered' => 'relative inline-flex items-center border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] rounded-[var(--radius-wk-md)] overflow-hidden max-w-full overflow-x-auto',
            default => 'relative inline-flex items-center gap-2 border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)] max-w-full overflow-x-auto overflow-y-hidden',
        };
    }

    /**
     * Classes that let a horizontal bar wrap its tabs onto further lines instead of scrolling.
     *
     * `true` wraps at every width; a breakpoint wraps from that width up, so a phone keeps the
     * bar that scrolls. Each tab keeps its label on one line and wraps as a whole, and the bar
     * still scrolls a single tab wider than itself. A vertical bar stacks its tabs already and
     * takes nothing. Every class is a literal, so Tailwind finds it.
     *
     * Outside the bar's class seam on purpose: a scope that replaces the `tablist` block keeps
     * the wrap the call site asked for.
     */
    public static function wrap(bool|string $wrap, bool $vertical): string
    {
        if ($vertical) {
            return '';
        }

        return match ($wrap) {
            true => 'flex-wrap',
            'sm' => 'sm:flex-wrap',
            'md' => 'md:flex-wrap',
            'lg' => 'lg:flex-wrap',
            'xl' => 'xl:flex-wrap',
            default => '',
        };
    }

    /**
     * Read the `wrap` prop of `tabs` and `tabs.list`: off, at every width, or from a breakpoint.
     *
     * A bare `wrap` arrives as `true` and an unbound `wrap="false"` as a string, so a switch
     * written as text reads as the switch, in every spelling BooleanProp reads (`off` and `no` as
     * off); anything else names a breakpoint. A list or an object is neither: it is reported, and
     * the bar wraps, as without the prop.
     *
     * A float that is no number says neither, and neither does a bound `null`: the bar wraps, as
     * without the prop. Written as a text a float that is no number would be the width "NAN", which
     * PHP 8.5 warns on. Any other float reads as a whole number where it is one, and as its text
     * otherwise.
     *
     * @param  array<array-key, mixed>|object|bool|int|float|string|null  $wrap  whatever the tag carried
     * @param  string  $component  the component whose prop it is, for the error message
     */
    public static function wrapValue(array|object|bool|int|float|string|null $wrap, string $component): bool|string
    {
        if (is_array($wrap) || is_object($wrap)) {
            StrictnessGate::reject($component, 'wrap', is_array($wrap) ? 'array' : class_basename($wrap), 'a switch or a width such as "md", not a list or an object', '');

            return true;
        }

        if (is_float($wrap)) {
            if (is_nan($wrap)) {
                return true;
            }

            $wrap = floor($wrap) === $wrap && abs($wrap) < 2 ** 53 ? (int) $wrap : (string) $wrap;
        }

        if ($wrap === false || $wrap === 0) {
            return false;
        }

        if ($wrap === null || $wrap === true || $wrap === 1 || (is_string($wrap) && trim($wrap) === '')) {
            return true;
        }

        $switch = is_string($wrap) ? BooleanProp::orNull($wrap) : null;

        if ($switch !== null) {
            return $switch;
        }

        return WireKit::validateProp($component, 'wrap', (string) $wrap, ['sm', 'md', 'lg', 'xl']);
    }

    /**
     * Classes every tab carries regardless of state.
     *
     * The focus ring is drawn inside the tab. A horizontal bar scrolls, so it clips on both
     * axes, and its tabs fill its height and start at its edge: a ring drawn outside a tab would
     * lose its top and bottom on every tab, and its start side on the first, which would leave
     * the first tab of a bar a single vertical line to show the focus with. Room in the bar would part the
     * underline from the rule it sits on, so the ring goes inside instead, in every variant.
     *
     * `shrink-0 whitespace-nowrap` keep each tab at its natural label width inside the
     * scrollable bar — without them a narrow viewport squishes the tabs and wraps or
     * clips the labels instead of letting the bar scroll.
     */
    public static function tab(string $variant, bool $vertical): string
    {
        $base = 'inline-flex items-center gap-2 shrink-0 whitespace-nowrap font-[number:var(--font-wk-body-weight)] text-[length:var(--text-wk-sm)] transition-colors duration-[var(--transition-wk-duration)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)] disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed aria-disabled:opacity-[var(--opacity-wk-disabled)] aria-disabled:cursor-not-allowed cursor-pointer';

        $variantClasses = match (true) {
            // Vertical — left-align the content; the underline indicator moves to the
            // inline-end edge.
            $vertical && $variant === 'pills' => 'justify-start p-[var(--padding-wk-x-sm)] rounded-[var(--radius-wk-md)]',
            $vertical && $variant === 'bordered' => 'justify-start p-[var(--padding-wk-x-sm)] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)] last:border-b-0',
            $vertical => 'justify-start p-[var(--padding-wk-x-sm)] -me-[length:var(--border-wk-width)] border-e-[3px] border-transparent',
            // Horizontal (default).
            $variant === 'pills' => 'p-[var(--padding-wk-x-sm)] rounded-[var(--radius-wk-md)]',
            $variant === 'bordered' => 'p-[var(--padding-wk-x-sm)] border-e-[length:var(--border-wk-width)] border-[var(--color-wk-border)] last:border-e-0',
            default => 'p-[var(--padding-wk-x-sm)] -mb-[length:var(--border-wk-width)] border-b-[3px] border-transparent',
        };

        return $base.' '.$variantClasses;
    }

    /**
     * Classes for the selected tab.
     *
     * The bordered variant fills its selected tab with the accent, and a tab draws its focus ring
     * inside itself, on that fill. The ring takes the color of the text on the accent there,
     * which the theme keeps legible against it, so the selected tab, the one `Tab` reaches, shows
     * its focus in every preset and in dark mode.
     */
    public static function tabActive(string $variant): string
    {
        return match ($variant) {
            'pills' => 'bg-[var(--color-wk-bg-elevated)] text-[color:var(--color-wk-text)] shadow-[var(--shadow-wk-sm)]',
            'bordered' => 'bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)] [--color-wk-ring:var(--color-wk-accent-fg)]',
            // The underline variant colors its 3px edge, the bottom one or, vertical, the
            // inline-end one. Every tab carries `border-transparent` from tab(), and a second
            // all-sides `border-color` here lost to it on stylesheet order, so the selected tab
            // showed no underline at all. The side colors are longhands, which Tailwind sorts
            // after the `border-color` shorthand, so they win wherever the classes are built.
            default => 'border-b-[var(--color-wk-accent-text)] border-e-[var(--color-wk-accent-text)] text-[color:var(--color-wk-text)]',
        };
    }

    /**
     * Classes for every tab that is not selected.
     *
     * A disabled tab carries `aria-disabled` rather than `disabled`, so it stays in the arrow keys,
     * and `disabled:` never matches it: its dimming and its pointer read `aria-disabled`, and it
     * does not brighten under the pointer.
     */
    public static function tabInactive(): string
    {
        return 'text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] aria-disabled:hover:text-[color:var(--color-wk-text-muted)]';
    }
}
