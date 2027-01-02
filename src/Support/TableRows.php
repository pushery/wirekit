<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

/**
 * Whether the markup of a table holds a row outside `thead`, `tbody` and `tfoot`.
 *
 * The HTML parser puts a `tbody` of its own around such a row, which the server never sent, so a
 * morph of the next render compares two different trees and loses rows.
 *
 * @internal Read by the table component in debug mode, on markup whose nested tables are taken out.
 */
final class TableRows
{
    /** An opening or closing tag, read past a `>` inside a quoted attribute. */
    private const TAG = '~<(/?)([a-z][a-z0-9-]*+)(?=[\s/>])(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~i';

    /** What holds no row of the table: a comment, a script and a style sheet. */
    private const NOT_MARKUP = '~<!--(?:[^-]++|-(?!->))*+-->|<(script|style)\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>(?:[^<]++|<(?!/\1\b))*+</\1\s*+>~i';

    public static function standOutsideASection(string $markup): bool
    {
        preg_match_all(self::TAG, preg_replace(self::NOT_MARKUP, '', $markup) ?? $markup, $tags, PREG_SET_ORDER);

        $inSection = false;
        // The rows of a template, an Alpine loop for one, are not in the table until a script puts
        // them there, and it puts them where the template stands.
        $templates = 0;

        foreach ($tags as [, $closing, $name]) {
            $name = strtolower($name);

            if ($name === 'template') {
                $templates = max(0, $templates + ($closing === '' ? 1 : -1));
            } elseif ($templates === 0 && in_array($name, ['thead', 'tbody', 'tfoot'], true)) {
                $inSection = $closing === '';
            } elseif ($templates === 0 && $name === 'tr' && $closing === '' && ! $inSection) {
                return true;
            }
        }

        return false;
    }
}
