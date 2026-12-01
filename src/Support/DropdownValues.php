<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use stdClass;

/**
 * The values the entries of a shared dropdown read, as a dropdown declares them and as a trigger
 * hands them over.
 *
 * The entries read them as names in their expressions, `wire:click="discount(line)"`, so a name is
 * a JavaScript identifier. It starts with neither `$`, which Alpine and Livewire keep for their
 * own, nor `_`, which the kit keeps for its own, and it is not a member of the dropdown component:
 * the scope of the values stands in front of the dropdown's, so an entry calling `close()` would
 * reach a value of that name. Nor is it a word of the language. A value is what JSON can carry
 * into the page: a string, a number, a boolean, null, or a list or map of them.
 *
 * `resources/js/utils/shared-dropdowns.js` refuses the same names in the browser, and a test holds
 * the two lists and the component's members together.
 *
 * @internal Called from the component views; not a developer-facing API.
 */
final class DropdownValues
{
    /** A name an entry reads. */
    private const NAME = '/^[A-Za-z][A-Za-z0-9_]*$/';

    /**
     * The members of the dropdown component, which the scope of the values would hide from the
     * entries, and the words a JavaScript expression reads as part of the language.
     *
     * @var list<string>
     */
    public const REFUSED_NAMES = [
        'isOpen', 'open', 'panelId', 'init', 'destroy', 'preparePanel', 'toggle', 'show', 'close',
        'handleKeydown', 'openFrom', 'closeOutside', 'closeOnEntry',
        'arguments', 'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'debugger',
        'default', 'delete', 'do', 'else', 'enum', 'eval', 'export', 'extends', 'false', 'finally',
        'for', 'function', 'if', 'implements', 'import', 'in', 'Infinity', 'instanceof', 'interface',
        'let', 'NaN', 'new', 'null', 'package', 'private', 'protected', 'public', 'return', 'static',
        'super', 'switch', 'this', 'throw', 'true', 'try', 'typeof', 'undefined', 'var', 'void',
        'while', 'with', 'yield',
    ];

    /**
     * The names and values a component may hand over, each refused one reported and left out.
     *
     * `mixed`, because the value is whatever the call site binds to `with`: a map is the one
     * shape taken, and everything else is reported here rather than ending the page.
     *
     * @return array<string, mixed>
     */
    public static function accepted(mixed $values, string $context): array
    {
        if ($values === null || $values === [] || $values === '') {
            return [];
        }

        if (! is_array($values) || array_is_list($values)) {
            StrictnessGate::reject($context, 'with', self::described($values), 'a map of names to the values the entries read, as [\'line\' => $line->id]', '');

            return [];
        }

        $accepted = [];

        foreach ($values as $name => $value) {
            $name = (string) $name;

            if (preg_match(self::NAME, $name) !== 1 || in_array($name, self::REFUSED_NAMES, true)) {
                StrictnessGate::reject($context, 'with', $name, 'a name an entry can read: letters, digits and underscores, starting with a letter, and none of the dropdown\'s own names or the words of JavaScript', '');

                continue;
            }

            if (! self::carried($value)) {
                StrictnessGate::reject($context, 'with.'.$name, self::described($value), 'a string, a number, a boolean, null, or a list or map of them', '');

                continue;
            }

            $accepted[$name] = $value;
        }

        return $accepted;
    }

    /**
     * The values as an Alpine directive takes them, for `AlpinePayload::from()`: an object, also
     * when there are none, since an empty array would be written as a list.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>|stdClass
     */
    public static function data(array $values): array|stdClass
    {
        return $values === [] ? new stdClass : $values;
    }

    /**
     * A refused value as a log line names it: a string as itself, anything else by its type, so
     * no model or object is written out whole.
     */
    private static function described(mixed $value): string
    {
        return is_string($value) ? $value : get_debug_type($value);
    }

    /**
     * Whether JSON carries the value into the page as itself.
     */
    private static function carried(mixed $value): bool
    {
        if ($value === null || is_string($value) || is_bool($value) || is_int($value)) {
            return true;
        }

        if (is_float($value)) {
            return is_finite($value);
        }

        // An array's keys are integers or strings and JSON writes either, so only its items decide.
        if (is_array($value)) {
            foreach ($value as $item) {
                if (! self::carried($item)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
