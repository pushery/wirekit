<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

/**
 * The characters of the longest number a number field takes between its bounds.
 *
 * A number field is sized in `ch`, the advance of a zero in its own font, which follows the type
 * as it is drawn. A text zoom or the kit's font scale draws the digits larger and leaves a rem as
 * it is, so a field sized in rem alone cuts the end off a number that fitted at the type the kit
 * ships, and `1250` reads as `125`. The longest number comes from the bounds, written with as many
 * decimals as the step or a bound carries: `-1000` for a field from -1000 to 50, `12.50` for one
 * up to 12.5 by 0.25. A side without a bound leaves the longest number open, and the field then
 * counts five characters, or the other bound's where those are more.
 */
final class NumberFieldWidth
{
    /** The characters a field counts when a side has no bound. */
    public const OPEN = 5;

    /** The decimals a step or a bound is read to; a float carries no more that a field could show. */
    private const MOST_DECIMALS = 10;

    /**
     * The characters of the longest number between the bounds, its sign and decimal point included.
     *
     * A bound written with the step's decimals can be one character longer than any number the
     * field shows: up to 100 by 0.25 it is `100.00`, while the longest number there is `99.75`. The
     * field is then one character wider than it needs, never narrower.
     */
    public static function chars(int|float|null $min, int|float|null $max, int|float $step): int
    {
        $decimals = max(self::decimals($step), self::decimals($min), self::decimals($max));
        $longest = $min === null || $max === null ? self::OPEN : 0;

        foreach ([$min, $max] as $bound) {
            if ($bound !== null) {
                $longest = max($longest, strlen(number_format(abs($bound), $decimals, '.', '')) + ($bound < 0 ? 1 : 0));
            }
        }

        return $longest;
    }

    /** The digits after the decimal point of a number as it is written, none for an integer or null. */
    private static function decimals(int|float|null $value): int
    {
        if (! is_float($value)) {
            return 0;
        }

        $written = rtrim(sprintf('%.'.self::MOST_DECIMALS.'F', abs($value)), '0');
        $point = strpos($written, '.');

        return $point === false ? 0 : strlen($written) - $point - 1;
    }
}
