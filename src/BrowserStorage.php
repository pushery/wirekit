<?php

declare(strict_types=1);

namespace Pushery\WireKit;

/**
 * What the components store in the reader's browser.
 *
 * An application that accounts for every cookie and every entry of local storage it sets, as a
 * cookie policy does, reads this list instead of the components' JavaScript. Each entry names one
 * component, the key it writes under and where that key comes from, the store it writes to, and
 * when it writes. A component that is not on the list stores nothing in the browser.
 *
 * Every entry is written when the reader acts on its component, never when a page loads, and none
 * of them holds more than a state of the layout, a choice or a reading position. An entry whose
 * key comes from a prop exists only where that prop is set: a rail without `persist` remembers
 * nothing. An entry with conditions is written only where the tag meets them: a sidebar keeps its
 * width only where it is `resizable`.
 */
final class BrowserStorage
{
    /** @var list<array{component: string, key: string, key_from: string|null, stores: list<'local'|'cookie'>, store_from: string|null, written: string, written_with: array<string, array{value: bool|string, default: bool|string}>|null}>|null */
    private static ?array $entries = null;

    /**
     * Every entry, in the order of the components' names. The entries are data and live in
     * resources/catalog/browser-storage.php; this method is the one way to read them.
     *
     * `key` is the key as written: a fixed key, the value of a prop in braces (`{persist}`), or,
     * for a key that a prop or a setting can replace, its default. `key_from` names that prop or
     * configuration path, `null` for a fixed key. `stores` holds `local` (local storage), `cookie`,
     * or both where `store_from`, a prop or a configuration path, picks one; local storage is the
     * default wherever there is a choice.
     *
     * `written_with` names the props without which the entry is never written, by their names on
     * the tag, or holds `null` where nothing but the key's prop decides. Each prop maps to the
     * `value` the entry needs and the `default` the prop has on a tag that leaves it out, so a tag
     * meets a condition when it gives the prop that value, or gives none and the default is that
     * value: a sidebar keeps its width only with `resizable`, `['resizable' => ['value' => true,
     * 'default' => false]]`. Every condition is one the entry cannot do without; a tag that meets
     * them all writes the entry once the reader acts on the component.
     *
     * @return list<array{component: string, key: string, key_from: string|null, stores: list<'local'|'cookie'>, store_from: string|null, written: string, written_with: array<string, array{value: bool|string, default: bool|string}>|null}>
     */
    public static function entries(): array
    {
        if (self::$entries === null) {
            /** @var list<array{component: string, key: string, key_from: string|null, stores: list<'local'|'cookie'>, store_from: string|null, written: string, written_with: array<string, array{value: bool|string, default: bool|string}>|null}> $entries */
            $entries = require \dirname(__DIR__).'/resources/catalog/browser-storage.php';
            self::$entries = $entries;
        }

        return self::$entries;
    }

    /**
     * The entries of one component, by its name as in `<x-wirekit::app-rail>`. Empty for a component
     * that stores nothing.
     *
     * @return list<array{component: string, key: string, key_from: string|null, stores: list<'local'|'cookie'>, store_from: string|null, written: string, written_with: array<string, array{value: bool|string, default: bool|string}>|null}>
     */
    public static function of(string $component): array
    {
        return array_values(array_filter(
            self::entries(),
            static fn (array $entry): bool => $entry['component'] === $component,
        ));
    }
}
