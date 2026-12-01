<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use BackedEnum;
use Stringable;

/**
 * What a part of a card reads of the card it stands in.
 *
 * Read from the part's own card, never from the part's own tag, which holds the part's own `as`
 * (Support\AwareProp, `ownTag: false`).
 *
 * @internal Called from the component views; not a developer-facing API.
 */
final class CardContext
{
    /**
     * Whether the card is one control: a link, with an address as the card reads it, so an empty
     * one is no link; a `<button>`, with `as="button"`; or an element with the role of a button.
     * Such a card cannot hold a control of its own, since a screen reader reads what a control
     * holds as its name.
     */
    public static function isControl(): bool
    {
        $href = AwareProp::read('href', ['card'], ownTag: false);
        $href = is_int($href) || is_float($href) ? (string) $href : $href;
        $as = AwareProp::read('as', ['card'], ownTag: false);

        return ((is_string($href) || $href instanceof Stringable || $href instanceof BackedEnum) && UrlProp::text($href) !== null)
            || (is_string($as) && $as === 'button')
            || AwareProp::read('role', ['card'], ownTag: false) === 'button';
    }
}
