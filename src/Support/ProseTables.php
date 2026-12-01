<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use Dom\Element;
use Dom\HTMLDocument;

/**
 * The tables of a prose body that stack their rows on a phone.
 *
 * A table of three or more columns shares a phone's width so thinly that its words break inside
 * every cell. Such a table takes the markup of a table with stacked rows: `data-wk-table-stack="sm"`,
 * which the stylesheet reads below 40rem, every cell of its body and its foot the name of its column
 * in `data-label` with `data-wk-label-above`, so the name stands over the value, the roles of a
 * table written out, since a table whose display changes stops being one to some browsers, and
 * `data-wk-prose-stack` for the rule of a stacked table of prose. Below 40rem every row is a block
 * and every cell a line under its column's name; from 40rem up it is a table. A table of two
 * columns keeps its form.
 *
 * Only a table with a head names its columns, so a table without one is left as it came, and so is
 * a table that says how it stacks itself (`data-wk-table-stack`, where `off` keeps it a table) or
 * that prose leaves alone (`data-wk-prose-skip`). A cell with a label of its own keeps it. Only the
 * tables are read and written again; everything around them passes through as it came.
 *
 * @internal Read by the prose view for its body.
 */
final class ProseTables
{
    /** The fewest columns at which a table of prose stacks its rows on a phone. */
    public const STACK_FROM = 3;

    /** A table that holds no other table, so a table inside a cell is read on its own. */
    private const TABLE = '~<table\b(?:(?!<table\b).)*?</table\s*>~is';

    public static function stack(string $html): string
    {
        if (preg_match('~<table\b~i', $html) !== 1 || ! class_exists(HTMLDocument::class)) {
            return $html;
        }

        return preg_replace_callback(self::TABLE, static fn (array $match): string => self::table($match[0]), $html) ?? $html;
    }

    private static function table(string $markup): string
    {
        // The opening tag decides before anything is parsed.
        $open = preg_match('~^<table\b[^>]*>~i', $markup, $tag) === 1 ? $tag[0] : '';

        if (preg_match('~\sdata-wk-(?:table-stack|prose-skip)\b~i', $open) === 1) {
            return $markup;
        }

        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><html><head></head><body>'.$markup.'</body></html>',
            LIBXML_NOERROR,
            'UTF-8'
        );
        $table = $document->body?->firstElementChild;

        if (! $table instanceof Element || $table->localName !== 'table') {
            return $markup;
        }

        $labels = self::columnLabels($table);

        if (count($labels) < self::STACK_FROM) {
            return $markup;
        }

        $table->setAttribute('data-wk-table-stack', 'sm');
        $table->setAttribute('data-wk-prose-stack', '');
        $table->setAttribute('role', 'table');

        foreach (self::children($table, ['thead', 'tbody', 'tfoot']) as $group) {
            $group->setAttribute('role', 'rowgroup');

            foreach (self::children($group, ['tr']) as $row) {
                $row->setAttribute('role', 'row');
                $column = 0;

                foreach (self::children($row, ['th', 'td']) as $cell) {
                    $span = max(1, (int) ($cell->getAttribute('colspan') ?? 1));

                    if ($group->localName === 'thead') {
                        $cell->setAttribute('role', 'columnheader');
                    } else {
                        $cell->setAttribute('role', $cell->localName === 'th' ? 'rowheader' : 'cell');
                        $label = $labels[$column] ?? '';

                        if (! $cell->hasAttribute('data-label') && $label !== '') {
                            $cell->setAttribute('data-label', $label);
                        }

                        if ($cell->hasAttribute('data-label')) {
                            $cell->setAttribute('data-wk-label-above', '');
                        }
                    }

                    $column += $span;
                }
            }
        }

        return $document->saveHtml($table);
    }

    /**
     * The name of each column, by index, from the last row of the head, a cell that spans several
     * columns naming each of them. Empty without a head.
     *
     * @return list<string>
     */
    private static function columnLabels(Element $table): array
    {
        $heads = self::children($table, ['thead']);
        $rows = $heads === [] ? [] : self::children($heads[0], ['tr']);

        if ($rows === []) {
            return [];
        }

        $labels = [];

        foreach (self::children($rows[count($rows) - 1], ['th', 'td']) as $cell) {
            $label = trim((string) preg_replace('/\s+/u', ' ', (string) $cell->textContent));

            for ($span = max(1, (int) ($cell->getAttribute('colspan') ?? 1)); $span > 0; $span--) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    /**
     * The child elements of a parent with one of the given names, in order.
     *
     * @param  list<string>  $names
     * @return list<Element>
     */
    private static function children(Element $parent, array $names): array
    {
        $found = [];

        foreach ($parent->childNodes as $child) {
            if ($child instanceof Element && in_array($child->localName, $names, true)) {
                $found[] = $child;
            }
        }

        return $found;
    }
}
