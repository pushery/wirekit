<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use BackedEnum;
use Stringable;

/**
 * Whether an element holds phrasing content only, by the content models of the HTML standard.
 *
 * A `<button>` or a `<label>` takes text and the elements a sentence is made of, never a `div`.
 * The parser keeps a `div` inside a button where it was written, so nothing looks wrong, but the
 * document is invalid and a checker reports it. A component that renders inside such an element
 * writes its own boxes as spans, laid out as blocks where it needs blocks.
 *
 * @internal Called from the component views; not a developer-facing API.
 */
final class PhrasingContent
{
    /**
     * The elements whose content model is phrasing content, with `legend` and `summary`, which
     * take a heading beside it. An `<a>` is transparent and takes what its parent takes, so a
     * link that stands where a block may stand holds blocks, and it is not listed.
     */
    private const ELEMENTS = [
        'abbr', 'b', 'bdi', 'bdo', 'button', 'cite', 'code', 'data', 'dfn', 'em',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'i', 'kbd', 'label', 'legend', 'mark', 'meter',
        'output', 'p', 'pre', 'progress', 'q', 'rp', 'rt', 's', 'samp', 'small', 'span', 'strong',
        'sub', 'summary', 'sup', 'time', 'u', 'var',
    ];

    /** Whether the element, by its tag name, holds phrasing content only. */
    public static function only(string $tag): bool
    {
        return in_array(strtolower(trim($tag)), self::ELEMENTS, true);
    }

    /**
     * The element a part of a card writes for a box when the call site names none: a span in a
     * card whose element holds phrasing content only, `as="button"` among them, and a div in any
     * other card or outside one.
     *
     * Read from the part's own card, never from the part's own tag, which holds the part's own
     * `as`: with an address the card is an `<a>` whatever its `as` says, and the address counts as
     * the card reads it, so an empty one is no link.
     */
    public static function inCard(): string
    {
        $href = AwareProp::read('href', ['card'], ownTag: false);
        $href = is_int($href) || is_float($href) ? (string) $href : $href;
        $links = (is_string($href) || $href instanceof Stringable || $href instanceof BackedEnum)
            && UrlProp::text($href) !== null;

        $as = AwareProp::read('as', ['card'], ownTag: false);

        return ! $links && is_string($as) && self::only($as) ? 'span' : 'div';
    }
}
