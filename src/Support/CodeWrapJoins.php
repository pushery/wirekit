<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

/**
 * The hyphens inside the tokens of code that wraps, each held to the character after it.
 *
 * A line may break after a hyphen-minus that no digit follows (Unicode line breaking, class HY),
 * and a browser filling a line takes the latest place it may. In code that splits an operator
 * such as `->` or `-->`, or an option such as `--no-dev`, across two lines, and a reader sees two
 * characters where the source has one token. So a run of hyphens and the character after it stand
 * in an element the stylesheet does not wrap (`[data-wk-join]`): the line breaks at a space,
 * or anywhere in a token longer than the line. A hyphen before a space or a digit is left alone,
 * since it ends a token there, or the line breaking rules give no break after it anyway.
 *
 * Reads the text between the tags of the markup it is given, which is the code a caller writes in
 * the slot or the markup a highlighter returns. A tag ends at the first `>` outside a quoted
 * attribute value, and a comment, a morph marker included, is passed over whole. Only elements are
 * added, so the text a copy reads (`textContent`) stays the same.
 *
 * Code that wraps as a block also stands each line that starts with an indent in an element of its
 * own (`lines()`), so the rest of the line, once it wraps, stands under its own text and not at the
 * edge of the block. And it may break after a backslash before a capital letter (`breaks()`), the
 * seam between two parts of a namespaced name, so `Pushery\WireKit\WireKitServiceProvider` breaks
 * between its parts and not inside a word.
 *
 * A highlighter that runs in the browser writes a block anew from its text and takes these elements
 * with it; `resources/js/utils/code-joins.js` writes them again by the same rules.
 *
 * @internal Read by the code block's view in its `wrap` mode, by inline code, by prose for the code
 *           of its body, by `WireKit::codeJoins()`, the public way to the rule of `html()`, and by
 *           `WireKit::proseCodeJoins()`, the public way to the rules of a prose body.
 */
final class CodeWrapJoins
{
    /** A run of hyphens and the one character after it, an entity counting as one character. */
    private const JOIN = '/-+(?:&(?:[a-z][a-z0-9]*|#[0-9]+|#x[0-9a-f]+);|[^\s\d<&-])/iu';

    /**
     * An operator alone: hyphens before a character that is no letter, digit or space (`->`,
     * `-=`, `$i--;`), or a run of two or more that starts a token (`--force`). A hyphen inside a
     * name (`Retry-After`, `x-data`, `block--modifier`) joins nothing: in running text it is a
     * place where the name may break.
     */
    private const OPERATOR = '/(?<![\p{L}\p{N}_])-{2,}(?:&(?:[a-z][a-z0-9]*|#[0-9]+|#x[0-9a-f]+);|[^\s\d<&-])|-+(?:&(?:[a-z][a-z0-9]*|#[0-9]+|#x[0-9a-f]+);|[^\s<&\-\p{L}\p{N}])/iu';

    /** A comment, or a tag up to the first `>` outside a quoted attribute value. */
    private const MARKUP = '~(<!--.*?-->|<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)~s';

    /**
     * In a prose body: a comment and an element whose content is not markup, both matched to be
     * passed over, since a `<pre>` written inside them is text there, then a `<pre>` with its
     * content, then a `<code>` with its content.
     */
    private const PROSE = '~<!--.*?-->|<(script|style|textarea)\b[^>]*>.*?</\1\s*>'
        .'|(<pre\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*?)(</pre\s*>)'
        .'|(<code\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*?)(</code\s*>)~is';

    /** The element a join is written as, as `join()` opens it. */
    private const JOIN_OPEN = '<span data-wk-join>';

    /**
     * A backslash before a capital letter: the seam between two parts of a namespaced name. A
     * backslash before a lowercase letter or a digit is an escape such as `\n` or a path, and before
     * another backslash it is half of an escaped one, so neither is a seam.
     */
    private const BREAK = '/\\\\(?=\p{Lu})/u';

    /** The element a break is written as: it adds nothing to the text a copy reads. */
    private const BREAK_AFTER = '<wbr data-wk-break>';

    /** Elements without a closing tag, which never stay open past a line. */
    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

    /** A tab advances to the next multiple of this many columns, the browser's default `tab-size`. */
    private const TAB_SIZE = 8;

    /** Every run of hyphens inside a token, and every line that starts with an indent, for code that wraps as a block. */
    public static function html(string $html): string
    {
        return self::lines(self::breaks(self::join($html, self::JOIN)));
    }

    /** The operators alone, for code that stands in running text, where a name may break at a hyphen. */
    public static function operators(string $html): string
    {
        return self::join($html, self::OPERATOR);
    }

    /**
     * The joins of a prose body: those of `html()` in each `<pre>`, which prose wraps as a block,
     * its lines included, and those of `operators()` in each inline `<code>`.
     *
     * A `<pre>` with a `tabindex` scrolls instead, since its author gave it a keyboard model, and an
     * element with `data-wk-prose-skip` belongs to a component, which sets joins of its own. Both
     * stay as they came, and so do a `<pre>` that holds a `<code>` with that mark and an element that
     * already holds a join or a line. A body without a `<pre>` or a `<code>` comes back unchanged.
     */
    public static function inProse(string $html): string
    {
        // Only a body that holds a code block or inline code is read any further.
        if (preg_match('~<(?:pre|code)\b~i', $html) !== 1) {
            return $html;
        }

        return preg_replace_callback(
            self::PROSE,
            static function (array $match): string {
                $block = ($match[2] ?? '') !== '';
                $open = $block ? $match[2] : ($match[5] ?? '');
                $content = $block ? ($match[3] ?? '') : ($match[6] ?? '');

                if ($open === '' || preg_match('/\s(?:tabindex|data-wk-prose-skip)\b/i', $open) === 1 || str_contains($content, 'data-wk-join') || str_contains($content, 'data-wk-line')) {
                    return $match[0];
                }

                // A block is matched whole, so a component's `<code>` inside a `<pre>` without the
                // mark is found here rather than by the branch for inline code.
                if ($block && preg_match('/<code\b[^>]*\sdata-wk-prose-skip\b/i', $content) === 1) {
                    return $match[0];
                }

                $close = $block ? ($match[4] ?? '') : ($match[7] ?? '');

                return $open.($block ? self::block($content) : self::operators($content)).$close;
            },
            $html,
        ) ?? $html;
    }

    /**
     * The content of a `<pre>` in a prose body. Its lines stand inside the `<code>` it holds, which a
     * highlighter looks for as the one element of the block, and not around it.
     */
    private static function block(string $content): string
    {
        if (preg_match('~\A(\s*<code\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*)(</code\s*>\s*)\z~is', $content, $match) === 1) {
            return $match[1].self::html($match[2]).$match[3];
        }

        return self::html($content);
    }

    /**
     * A break after each backslash that stands before a capital letter, in the text between the
     * tags. A backslash the text ends with, or one before a tag, is not read as a seam.
     */
    private static function breaks(string $html): string
    {
        if (! str_contains($html, '\\')) {
            return $html;
        }

        $parts = preg_split(self::MARKUP, $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $html;
        }

        foreach ($parts as $index => $part) {
            // The parts at odd places are the tags and comments themselves.
            if ($index % 2 === 1 || ! str_contains($part, '\\')) {
                continue;
            }

            $parts[$index] = preg_replace(self::BREAK, '$0'.self::BREAK_AFTER, $part) ?? $part;
        }

        return implode('', $parts);
    }

    private static function join(string $html, string $pattern): string
    {
        if (! str_contains($html, '-')) {
            return $html;
        }

        $parts = preg_split(self::MARKUP, $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $html;
        }

        foreach ($parts as $index => $part) {
            // The parts at odd places are the tags and comments themselves.
            if ($index % 2 === 1 || ! str_contains($part, '-')) {
                continue;
            }

            // Text that is not valid UTF-8 cannot be read by code point, and stays as it came.
            $parts[$index] = preg_replace($pattern, '<span data-wk-join>$0</span>', $part) ?? $part;
        }

        return implode('', $parts);
    }

    /**
     * Each line that starts with an indent and holds more than its indent, as a `[data-wk-line]`
     * that carries the indent in columns as `--wk-code-indent`. The indent and the first character
     * after it, or the join that starts there, stand in a `[data-wk-lead]`, the indent alone in a
     * `[data-wk-indent]`. The stylesheet draws the indent as the padding of the line, so a narrow
     * block never wraps the spaces of an indent onto a row of their own, and the rest of a wrapped
     * line stands under its own text.
     *
     * Each line is an element at the top of the code: an element open across the start or the end
     * of such a line, a comment of a highlighter over several lines, is closed before it and opened
     * again inside it. Only elements are added, so the text a copy reads stays the same. A line
     * without an indent, and a line with a closing tag that closes nothing, stay as they came.
     */
    private static function lines(string $html): string
    {
        // Only code with a line that starts with a space or a tab, after any tags, is read further.
        if (preg_match('~(?:\A|\n)(?:<!--.*?-->|<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)*[ \t]~s', $html) !== 1) {
            return $html;
        }

        $parts = preg_split(self::MARKUP, $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $html;
        }

        // The tokens of each line, a tag as [true, tag] and text as [false, text], without the
        // newlines between the lines.
        $lines = [[]];

        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $lines[array_key_last($lines)][] = [true, $part];

                continue;
            }

            foreach (explode("\n", $part) as $piece => $text) {
                if ($piece > 0) {
                    $lines[] = [];
                }

                if ($text !== '') {
                    $lines[array_key_last($lines)][] = [false, $text];
                }
            }
        }

        $out = '';
        // The elements open at this point, the outermost first, each as its name and its tag.
        $open = [];

        foreach ($lines as $number => $tokens) {
            if ($number > 0) {
                $out .= "\n";
            }

            $lead = self::leadOf($tokens, $open);

            if ($lead === null) {
                foreach ($tokens as [$isTag, $value]) {
                    $out .= $value;

                    if ($isTag) {
                        self::track($open, $value);
                    }
                }

                continue;
            }

            $out .= self::closing($open).'<span data-wk-line style="--wk-code-indent:'.$lead['columns'].'"><span data-wk-lead><span data-wk-indent>'.self::opening($open);

            // Where the indent and the lead end, in this order: a token and an offset in its text.
            $ends = [$lead['indent'], $lead['lead']];

            foreach ($tokens as $index => [$isTag, $value]) {
                $cut = 0;

                // A tag's end is before the tag; an end in text is at its offset there.
                while ($ends !== [] && $ends[0][0] === $index) {
                    $offset = $isTag ? 0 : $ends[0][1];
                    array_shift($ends);
                    $out .= substr($value, $cut, $offset - $cut).self::closing($open).'</span>'.self::opening($open);
                    $cut = $offset;
                }

                $out .= substr($value, $cut);

                if ($isTag) {
                    self::track($open, $value);
                }
            }

            // An end after the last token, the lead's when the line ends with the join it holds,
            // and then the end of the line.
            $out .= str_repeat(self::closing($open).'</span>'.self::opening($open), count($ends) + 1);
        }

        return $out;
    }

    /**
     * Where the indent of a line ends, where its lead ends and how many columns the indent takes,
     * each end as a token and a byte offset into its text (a tag's end as the next token at 0). Null
     * for a line without an indent, a line with nothing but its indent, and a line with a closing
     * tag that closes nothing, since an element of a line could not stand around it.
     *
     * @param  list<array{0: bool, 1: string}>  $tokens
     * @param  list<array{0: string, 1: string}>  $open
     * @return array{columns: int, indent: array{0: int, 1: int}, lead: array{0: int, 1: int}}|null
     */
    private static function leadOf(array $tokens, array $open): ?array
    {
        $count = count($tokens);
        $columns = 0;
        $indent = null;
        $lead = null;

        for ($index = 0; $index < $count; $index++) {
            [$isTag, $value] = $tokens[$index];

            if ($isTag) {
                if ($value !== self::JOIN_OPEN) {
                    continue;
                }

                // The first character starts a join: the lead runs to the end of the join, whose
                // closing tag is the next tag, since a join holds text only.
                $close = $index + 1;

                while ($close < $count && ! $tokens[$close][0]) {
                    $close++;
                }

                if ($columns === 0 || $close >= $count) {
                    return null;
                }

                $lead = [$close + 1, 0];

                break;
            }

            $length = strlen($value);

            for ($offset = 0; $offset < $length; $offset++) {
                $char = $value[$offset];

                if ($char === ' ' || $char === "\t") {
                    $columns = $char === ' ' ? $columns + 1 : (intdiv($columns, self::TAB_SIZE) + 1) * self::TAB_SIZE;
                    $indent = [$index, $offset + 1];

                    continue;
                }

                if ($columns === 0) {
                    return null;
                }

                // The first character after the indent: an entity, or one code point.
                $first = preg_match('/\G(?:&(?:[a-z][a-z0-9]*|#[0-9]+|#x[0-9a-f]+);|.)/isu', $value, $match, 0, $offset) === 1 ? strlen($match[0]) : 1;
                $lead = [$index, $offset + $first];

                break 2;
            }
        }

        if ($lead === null || $indent === null) {
            return null;
        }

        // The line holds more than its indent: a character after the indent that is no space, no
        // tab and no carriage return.
        $rest = '';

        foreach ($tokens as $index => [$isTag, $value]) {
            if (! $isTag && $index >= $indent[0]) {
                $rest .= $index === $indent[0] ? substr($value, $indent[1]) : $value;
            }
        }

        if (preg_match('/[^ \t\r]/', $rest) !== 1) {
            return null;
        }

        foreach ($tokens as [$isTag, $value]) {
            if ($isTag && ! self::track($open, $value)) {
                return null;
            }
        }

        return ['columns' => $columns, 'indent' => $indent, 'lead' => $lead];
    }

    /**
     * Follows a tag on the stack of open elements: an opening tag goes on it unless its element is
     * void, a closing tag takes its element off with everything opened inside it. A comment and a
     * declaration change nothing. Answers false for a closing tag that closes nothing.
     *
     * @param  list<array{0: string, 1: string}>  $open
     */
    private static function track(array &$open, string $tag): bool
    {
        if (preg_match('~\A<(/?)([a-z][a-z0-9-]*)~i', $tag, $match) !== 1) {
            return true;
        }

        $name = strtolower($match[2]);

        if ($match[1] === '') {
            if (! in_array($name, self::VOID, true)) {
                $open[] = [$name, $tag];
            }

            return true;
        }

        for ($at = count($open) - 1; $at >= 0; $at--) {
            if ($open[$at][0] === $name) {
                array_splice($open, $at);

                return true;
            }
        }

        return false;
    }

    /**
     * The closing tags of the open elements, the innermost first.
     *
     * @param  list<array{0: string, 1: string}>  $open
     */
    private static function closing(array $open): string
    {
        $tags = '';

        foreach (array_reverse($open) as [$name]) {
            $tags .= '</'.$name.'>';
        }

        return $tags;
    }

    /**
     * The opening tags of the open elements, the outermost first.
     *
     * @param  list<array{0: string, 1: string}>  $open
     */
    private static function opening(array $open): string
    {
        return implode('', array_column($open, 1));
    }
}
