<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use Illuminate\Support\HtmlString;

/**
 * The `wire:key` a component's view writes on an element of its own.
 *
 * Livewire compiles every view and reads each `wire:key="…"` written in it: it remembers the value
 * as the key of the running loop iteration, and appends it, in place of the iteration's index, to
 * the key of each later child component that has none of its own. A fixed key on a panel therefore
 * gave every row of a list the same child. Written as the output of this class, the source of the
 * view holds no attribute for Livewire to read, and the markup in the browser is the same,
 * character for character.
 *
 * The key a caller writes on a component's tag stays in the attribute bag: that one Livewire is
 * meant to remember.
 *
 * @internal Called by the component views.
 */
final class MorphKey
{
    /** The finished attribute, with the key escaped. */
    public static function attribute(string $key): HtmlString
    {
        return new HtmlString('wire:key="'.e($key).'"');
    }
}
