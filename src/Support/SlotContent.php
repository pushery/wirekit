<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use Dom\HTMLDocument;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Stringable;

/**
 * A slot read somewhere its HTML comments are not comments.
 *
 * Livewire wraps every `@if` and `@foreach` in `<!--[if BLOCK]><![endif]-->` and
 * `<!--[if ENDBLOCK]><![endif]-->` while a component renders, so a caller who fills a
 * slot conditionally hands the component those comments along with the text. Rendered
 * into the page as markup they belong there: they are real comments, and Livewire's
 * morph aligns the conditional block by them. Read anywhere else they are text. An
 * attribute value escapes them into the accessible name, the RCDATA of a `<textarea>`
 * shows them as the field's value, and structured data records them as part of the
 * answer.
 *
 * So this is for those places only, and never for a slot echoed as markup. The pattern
 * is the one `ComponentSlot::hasActualContent()` uses, so "is there content?" and "what
 * is the content?" agree on what a comment is.
 *
 * given() answers the first of those questions for a view that decides whether to draw a
 * slot at all: a slot of nothing but those comments renders as the same call without it.
 */
final class SlotContent
{
    /**
     * Whether the caller gave the slot anything to show.
     *
     * A view asks `given($footer ?? null)`, since a slot nobody passed is no variable at all.
     * Markup counts without its comments, so the markers a caller's `@if` leaves behind when
     * it is false are no slot. A plain string is text, and anything in it but white space shows.
     */
    public static function given(Htmlable|Stringable|string|null $slot): bool
    {
        if ($slot instanceof Htmlable) {
            return self::text($slot) !== '';
        }

        return $slot !== null && trim((string) $slot) !== '';
    }

    /**
     * The slot's markup with every HTML comment removed, trimmed.
     *
     * An `HtmlString`, because the markup keeps the provenance of the slot itself:
     * whatever the caller interpolated was escaped by Blade on the way in, exactly as
     * it is when the slot is echoed with `{{ $slot }}`.
     */
    public static function withoutComments(Htmlable|string|null $slot): HtmlString
    {
        return new HtmlString(self::text($slot));
    }

    /**
     * The same, as a plain string for an attribute or a value.
     *
     * Still markup: a name the caller interpolated arrives as `Tom&#039;s &amp; Jerry`, which is
     * right where the string is written as HTML, as in a `<textarea>`, and wrong anywhere that
     * escapes it again. Text for a name, an attribute or a comparison is plain().
     */
    public static function text(Htmlable|string|null $slot): string
    {
        $html = $slot instanceof Htmlable ? $slot->toHtml() : (string) $slot;

        return trim((string) preg_replace('/<!--[\s\S]*?-->/', '', $html));
    }

    /**
     * The slot's text as a reader gets it: tags and comments gone, the entities in it resolved,
     * white space collapsed as the browser collapses it.
     *
     * For a name, an attribute value or a comparison, which take text and escape it once
     * themselves. Read as text() reads it, a name the caller interpolated reaches the reader as
     * `Tom&#039;s &amp; Jerry`.
     */
    public static function plain(Htmlable|string|null $slot): string
    {
        $text = html_entity_decode(strip_tags(self::text($slot)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // A no-break space stays, as it does in the text: it holds a figure such as `1 234 €` together.
        return trim((string) preg_replace('/[ \t\n\f\r]+/', ' ', $text), " \t\n\f\r");
    }

    /**
     * The slot's words as a screen reader reads them from content: its text without the elements
     * hidden from one (`aria-hidden="true"`), the character references in it resolved.
     */
    public static function spoken(Htmlable|string|null $slot): string
    {
        $html = $slot instanceof Htmlable ? $slot->toHtml() : (string) $slot;

        return trim(html_entity_decode(strip_tags((string) preg_replace('/<(\w+)\b[^>]*\saria-hidden="true"[^>]*>.*?<\/\1>/s', '', $html)), ENT_QUOTES | ENT_HTML5));
    }

    /**
     * Whether the slot names the element it fills: it holds words a screen reader reads, or an
     * element with a name of its own (`aria-label`, `aria-labelledby`, an image's `alt`).
     *
     * A slot that shows only what is hidden from a screen reader, a swatch without a label or an
     * icon, names nothing, however much it shows: a control around it needs its name elsewhere.
     */
    public static function names(Htmlable|string|null $slot): bool
    {
        $html = $slot instanceof Htmlable ? $slot->toHtml() : (string) $slot;

        return self::spoken($html) !== '' || preg_match('/\s(aria-label|aria-labelledby|alt)="[^"]+"/', $html) === 1;
    }

    /**
     * The words the slot draws: its text without what is there for a screen reader alone, an
     * element with the `sr-only` class (or its short name under compact classes), with the
     * `hidden` attribute or in a `<template>`, and without the text of an SVG, which draws a glyph.
     *
     * A slot that draws no words is a glyph, an image or a swatch, however a screen reader names
     * it. The markup is parsed rather than matched, so a hidden element that holds elements of
     * its own leaves nothing of its text behind.
     */
    public static function shown(Htmlable|string|null $slot): string
    {
        $html = self::text($slot);

        if (! str_contains($html, '<')) {
            return self::plain($html);
        }

        if (! class_exists(HTMLDocument::class)) {
            return self::plain((string) preg_replace('~<(svg|template)\b.*?</\1\s*>~is', '', $html));
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
        $hidden = array_unique(['sr-only', CompactClasses::map('sr-only')]);
        $selector = implode(', ', [...array_map(static fn (string $class): string => '.'.$class, $hidden), '[hidden]', 'template', 'svg']);

        foreach ([...$document->querySelectorAll($selector)] as $node) {
            $node->remove();
        }

        return trim((string) preg_replace('/[ \t\n\f\r]+/', ' ', (string) $document->body?->textContent), " \t\n\f\r");
    }

    /**
     * Whether the last element of the slot sets a side of a value group with its own classes,
     * under a variant or not, as UtilityClasses::callerSets() reads a caller's `class`.
     *
     * For a wrapper that renders a part of its own right after the slot: `field` asks whether
     * the last element keeps a bottom margin of its own, which its empty error paragraph then
     * leaves alone (`data-wk-field-error`, dist/wirekit.css). Text after that element and its
     * comments do not count, as a sibling selector skips them too. Where the HTML parser of
     * PHP 8.4 is missing, the answer is false.
     *
     * @param  string  $group  a key of the value groups: `padding`, `margin`, `gap` or `size`
     * @param  list<string>  $sides  the sides asked for, as the groups name them (`b`, `be`, …)
     */
    public static function lastElementSets(Htmlable|string|null $slot, string $group, array $sides): bool
    {
        $html = self::text($slot);

        if (! str_contains($html, '<') || ! class_exists(HTMLDocument::class)) {
            return false;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
        $last = $document->body?->lastElementChild;

        return $last !== null && UtilityClasses::sets((string) $last->getAttribute('class'), $group, $sides);
    }

    /**
     * The text of a prop that takes text or markup, such as a `label`.
     *
     * An Htmlable is markup, read as plain() reads a slot. A string is text already: its tags, if it
     * has any, are what the reader sees, since the view escapes the string where it shows it. A
     * boolean is no text.
     */
    public static function textOf(Htmlable|Stringable|string|int|float|bool|null $value): string
    {
        if ($value instanceof Htmlable) {
            return self::plain($value);
        }

        return is_bool($value) ? '' : trim((string) $value);
    }
}
