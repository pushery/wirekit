<?php

declare(strict_types=1);

namespace Pushery\WireKit\Sandbox;

/**
 * In-memory registry of per-component sandbox schemas.
 *
 * A sandbox schema is an array of shape:
 *   [
 *     '<prop-name>' => [
 *       'type' => 'string|int|bool|array|mixed',
 *       'required' => false,
 *       'default' => '...',
 *       'allowed_values' => [...],  // optional enum
 *       'allowed_schemes' => [...], // see below
 *     ],
 *     ...
 *   ]
 *
 * Every component that the sandbox can render must register its schema
 * here. The `ComponentAllowlist` consults this registry to decide
 * whether a component name is sandbox-renderable.
 *
 * Schemas are seeded lazily, on the first read: `ensureSeeded()` runs
 * `seed()` once and every accessor goes through it. `register()` seeds first
 * too, so a custom schema always lands on top of the built-in of the same name,
 * and registering at boot is not undone by the first read. There is no boot hook
 * and no service-provider call: the provider does not reference this class.
 *
 * Initial coverage (starter set):
 *   - button, badge, callout, alert, card, code, code-block, kbd
 *   - heading, text, link
 *
 * The catalog is not covered end to end, and the renderer does not need it to
 * be: it is functional with whatever schemas are seeded, and more can be added
 * at any time.
 * A registered schema names only props the component declares in its
 * `@props([...])` block, and every `allowed_values` list is the component's
 * own `validateProp()` list, no value more and none less. Every prop of a
 * registered component is offered here or left out on purpose.
 *
 * `allowed_schemes` is required on every prop whose value reaches an `href`,
 * `src` or `action` attribute, in a schema you register as much as in a built-in
 * one. It lists the URL schemes a value may carry (`['http', 'https', 'mailto']`),
 * and it is the only thing between `javascript:` and that attribute: the
 * validator refuses a string whose scheme is not on the list, and a prop without
 * the key is not checked at all.
 *
 * @phpstan-type SandboxPropSpec array{type: string, required?: bool, default?: mixed, allowed_values?: array<int, mixed>, allowed_schemes?: list<string>}
 */
final class SandboxSchemaRegistry
{
    /**
     * @var array<string, array<string, SandboxPropSpec>>
     */
    private static array $schemas = [];

    private static bool $seeded = false;

    /**
     * @param  array<string, SandboxPropSpec>  $schema
     */
    public static function register(string $name, array $schema): void
    {
        // Seed first, or a registration made before the first read would be discarded.
        // The seed is lazy — it runs on the first `has()`/`get()`/`names()` — and it
        // writes through this same method, so a schema a caller registers at boot would
        // otherwise be overwritten by the built-in the moment anything reads the
        // registry, with nothing failing and nothing logged.
        //
        // This cannot recurse: `ensureSeeded()` sets its flag before calling `seed()`,
        // so the nested `register()` calls the seed makes short-circuit here.
        // That ordering was already re-entrancy protection; it just had no second
        // caller until now.
        self::ensureSeeded();

        self::$schemas[$name] = $schema;
    }

    public static function has(string $name): bool
    {
        self::ensureSeeded();

        return isset(self::$schemas[$name]);
    }

    /**
     * @return array<string, SandboxPropSpec>|null
     */
    public static function get(string $name): ?array
    {
        self::ensureSeeded();

        return self::$schemas[$name] ?? null;
    }

    /**
     * @return array<int, string>
     */
    public static function names(): array
    {
        self::ensureSeeded();

        return array_keys(self::$schemas);
    }

    /**
     * Reset the registry — used in tests.
     */
    public static function flush(): void
    {
        self::$schemas = [];
        self::$seeded = false;
    }

    private static function ensureSeeded(): void
    {
        if (self::$seeded) {
            return;
        }

        self::$seeded = true;
        self::seed();
    }

    private static function seed(): void
    {
        // The six canonical intents, which is what callout and alert actually
        // accept — they run their `variant` through validateProp against exactly
        // this list and throw on anything else.
        //
        // `secondary` and `accent` are not in either component's vocabulary, and a
        // schema that offered them would put a value in the prop editor that makes
        // the preview throw. A schema that advertises a value the component refuses
        // is worse than a missing schema: the developer reads it as the API.
        $intentValues = ['primary', 'neutral', 'info', 'success', 'warning', 'danger'];

        self::register('button', [
            'intent' => ['type' => 'string', 'default' => 'primary', 'allowed_values' => ['primary', 'neutral', 'success', 'warning', 'danger', 'info']],
            'surface' => ['type' => 'string', 'default' => 'filled', 'allowed_values' => ['filled', 'outline', 'soft', 'ghost', 'link']],
            'size' => ['type' => 'string', 'default' => 'md', 'allowed_values' => ['xs', 'sm', 'md-compact', 'md', 'lg', 'xl']],
            'type' => ['type' => 'string', 'default' => 'button', 'allowed_values' => ['button', 'submit', 'reset']],
            'disabled' => ['type' => 'bool', 'default' => false],
            'wrapLabel' => ['type' => 'bool', 'default' => false],
            'touchTextFloor' => ['type' => 'bool', 'default' => false],
            'touchFloor' => ['type' => 'bool', 'default' => false],
            // Offered rather than refused, even though the sandbox renders at one width and
            // the swap it drives happens at another. What the reader sees change is the class
            // list and the box, which is what the prop is about; a refusal would have had to
            // claim the prop does nothing here, and it does.
            'iconOnlyBelow' => ['type' => 'string', 'default' => null, 'allowed_values' => ['xs', 'sm', 'md', 'lg', 'xl', '2xl']],
            // `body` is the SandboxRenderer convention for slot content —
            // `<x-wirekit::button>{body}</x-wirekit::button>`. The renderer writes
            // any other key as an attribute, so a `label` here would leave the
            // live preview an empty button.
            'body' => ['type' => 'string', 'default' => 'Click me'],
        ]);

        self::register('badge', [
            'intent' => ['type' => 'string', 'default' => 'neutral', 'allowed_values' => ['primary', 'accent', 'success', 'warning', 'danger', 'info', 'neutral']],
            'size' => ['type' => 'string', 'default' => 'md', 'allowed_values' => ['sm', 'md', 'lg']],
            'dot' => ['type' => 'bool', 'default' => false],
            'surface' => ['type' => 'string', 'default' => 'soft', 'allowed_values' => ['soft', 'solid', 'outline']],
            'dismissible' => ['type' => 'bool', 'default' => false],
            'wrap' => ['type' => 'bool', 'default' => false],
            'truncate' => ['type' => 'bool', 'default' => false],
            // See note on button.body — same slot-content convention.
            'body' => ['type' => 'string', 'default' => 'Badge'],
        ]);

        // Callout `title` is a named slot (`@isset($title)` in
        // callout.blade.php), not a `@props` entry — the SandboxRenderer
        // emits string props as HTML attributes, so a `title` schema entry
        // would silently render as `<aside title="Note">` instead of
        // populating the slot. Named-slot support is a future renderer
        // feature; until then the title is intentionally not addressable.
        // Note: Alert.title is a real `@props` (different shape) — its
        // schema below correctly carries the title prop.
        // The prop editor offers the canonical spelling of the axis, the same one button and
        // badge already offer. `variant` still works on the component and is deliberately not
        // a second control: two controls for one axis let a developer set both, and the schema
        // is read as the API — it should show the name the kit asks people to write.
        self::register('callout', [
            'intent' => ['type' => 'string', 'default' => 'info', 'allowed_values' => $intentValues],
            'icon' => ['type' => 'bool', 'default' => true],
            'bordered' => ['type' => 'bool', 'default' => true],
            'stripe' => ['type' => 'bool', 'default' => false],
            // No default: without a title the callout draws no heading, which is what it does.
            'title' => ['type' => 'string'],
            // No default: an unset level keeps the title a `div`, out of the outline, as the callout does.
            'level' => ['type' => 'int', 'allowed_values' => [1, 2, 3, 4, 5, 6]],
            'body' => ['type' => 'string', 'default' => 'Callout body'],
        ]);

        self::register('alert', [
            'intent' => ['type' => 'string', 'default' => 'info', 'allowed_values' => $intentValues],
            'title' => ['type' => 'string', 'default' => 'Heads up'],
            // No default: an unset level keeps the title a `div`, as the alert does.
            'level' => ['type' => 'int', 'allowed_values' => [1, 2, 3, 4, 5, 6]],
            'body' => ['type' => 'string', 'default' => 'Alert body'],
            'dismissible' => ['type' => 'bool', 'default' => false],
            'icon' => ['type' => 'bool', 'default' => true],
        ]);

        // The Card primitive takes one surface prop (outline / elevated / flat),
        // not separate padded / bordered / elevated booleans: the component reads
        // no such booleans, so the schema offers none. Card body content also requires the
        // `<x-wirekit::card.body>` sub-component for proper padding; the
        // SandboxRenderer's BODY_WRAPPERS map handles that wrap automatically
        // for this schema entry.
        // `surface`, spelled the way button spells it, with `outline` rather than `outlined` —
        // the one pair in the catalog that renames the value as well as the prop. The component
        // accepts all four spellings; the editor offers the canonical one.
        self::register('card', [
            'surface' => ['type' => 'string', 'default' => 'outline', 'allowed_values' => ['outline', 'elevated', 'flat']],
            // The color role of the border alone; `neutral` is the border every card has without it.
            'intent' => ['type' => 'string', 'default' => 'neutral', 'allowed_values' => ['neutral', 'info', 'success', 'warning', 'danger']],
            // A card that folds draws its head from the heading, so the heading is offered with it.
            'collapsible' => ['type' => 'bool', 'default' => false],
            'heading' => ['type' => 'string', 'default' => 'Payment methods'],
            'description' => ['type' => 'string'],
            'level' => ['type' => 'int', 'default' => 3, 'allowed_values' => [2, 3, 4, 5, 6]],
            'open' => ['type' => 'bool', 'default' => false],
            'findable' => ['type' => 'bool', 'default' => true],
            'body' => ['type' => 'string', 'default' => 'Card body'],
        ]);

        self::register('code', [
            // No default: an unset break keeps `break-word`, as the component does.
            'break' => ['type' => 'string', 'allowed_values' => ['normal', 'anywhere', 'all', 'address']],
            'body' => ['type' => 'string', 'default' => '$value'],
        ]);

        self::register('code-block', [
            // `language` is a hint for developer-side syntax highlighters
            // (Prism / Shiki / highlight.js). The component itself does not
            // ship a highlighter — it just emits `data-language` for developers
            // to pick up. The allowed_values list mirrors the highlighter
            // grammars most developers actually wire (matches the highlight.js
            // common bundle). Keeps the docs Sandbox surface beginner-discoverable
            // by rendering a `<select>` instead of a free-text input.
            'language' => [
                'type' => 'string',
                'default' => 'php',
                'allowed_values' => [
                    'bash', 'shell', 'plaintext',
                    'php', 'blade',
                    'html', 'xml',
                    'css', 'scss',
                    'javascript', 'typescript', 'json',
                    'python', 'ruby', 'go', 'rust',
                    'sql', 'yaml', 'markdown', 'dockerfile',
                ],
            ],
            'copy' => ['type' => 'bool', 'default' => false],
            // Wraps long lines instead of scrolling them, and leaves out the tab stop then.
            'wrap' => ['type' => 'bool', 'default' => false],
            'body' => ['type' => 'string', 'default' => "<?php\necho 'hello';"],
        ]);

        self::register('kbd', [
            'size' => ['type' => 'string', 'default' => 'md', 'allowed_values' => ['sm', 'md', 'lg']],
            'body' => ['type' => 'string', 'default' => 'Cmd'],
        ]);

        self::register('heading', [
            'level' => ['type' => 'int', 'default' => 2, 'allowed_values' => [1, 2, 3, 4, 5, 6]],
            // No default: an unset size follows the level, which is what the component does with it.
            'size' => ['type' => 'string', 'allowed_values' => ['sm', 'md', 'base', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl']],
            'accent' => ['type' => 'bool', 'default' => false],
            'tracking' => ['type' => 'string', 'default' => 'normal', 'allowed_values' => ['normal', 'tight', 'tighter']],
            // No default: an unset break keeps the browser's own rules, as it does on text.
            'break' => ['type' => 'string', 'allowed_values' => ['normal', 'anywhere', 'all', 'address']],
            // No default: an unset fit keeps the heading at its size. Offered as on and off; a
            // floor of its own is a length, which the endpoint does not take as free input.
            'fit' => ['type' => 'bool'],
            // No default: without help the heading draws no question mark.
            'help' => ['type' => 'string'],
            'body' => ['type' => 'string', 'default' => 'Heading'],
        ]);

        // Text's color axis is a string, offered under the spelling `variant`, which the
        // component reads as an alias of `intent`. A `muted` boolean is no prop of text: the
        // renderer would write it onto the element as an attribute, where it changes nothing.
        self::register('text', [
            // `inherit` on an axis writes no class for it: the text takes that axis from the control
            // it sits in.
            'size' => ['type' => 'string', 'default' => 'base', 'allowed_values' => ['xs', 'sm', 'base', 'lg', 'xl', 'inherit']],
            'variant' => ['type' => 'string', 'default' => 'default', 'allowed_values' => ['default', 'muted', 'subtle', 'accent', 'info', 'success', 'warning', 'danger', 'inherit']],
            'weight' => ['type' => 'string', 'default' => 'normal', 'allowed_values' => ['normal', 'medium', 'semibold', 'bold', 'inherit']],
            // No default for the three the component leaves unset unless asked (`align`, `lineClamp`,
            // `break`), so an unset value keeps that.
            'align' => ['type' => 'string', 'allowed_values' => ['start', 'center', 'end', 'left', 'right']],
            // A word rather than a switch: `tooltip` cuts the line as `true` does and shows the whole
            // text in a tooltip while it is cut. No default, so an unset value keeps the line whole.
            'truncate' => ['type' => 'string', 'allowed_values' => ['true', 'false', 'tooltip']],
            'lineClamp' => ['type' => 'int', 'allowed_values' => [1, 2, 3, 4, 5, 6]],
            'break' => ['type' => 'string', 'allowed_values' => ['normal', 'anywhere', 'all', 'address']],
            // No default: an unset leading keeps the theme's own line height.
            'leading' => ['type' => 'string', 'allowed_values' => ['tight', 'normal', 'relaxed', 'inherit']],
            'wrap' => ['type' => 'bool', 'default' => true],
            // No default: an unset fit keeps the text at its size. Offered as on and off, as on heading.
            'fit' => ['type' => 'bool'],
            'family' => ['type' => 'string', 'default' => 'sans', 'allowed_values' => ['sans', 'mono', 'inherit']],
            'tabular' => ['type' => 'bool', 'default' => false],
            // No default: an unset measure lets the text run as wide as its container.
            'measure' => ['type' => 'string', 'allowed_values' => ['default', 'wide', 'none']],
            'body' => ['type' => 'string', 'default' => 'Text body'],
        ]);

        // `href` is a URL prop, and one of those needs a whitelist: an enum, or a
        // validator that whitelists the scheme. An enum would make the link demo
        // useless, so the scheme list is the one that applies.
        // Without it `javascript:alert(document.domain)` reached the rendered href
        // verbatim through an endpoint that is documented as the boundary for untrusted
        // payloads and audit-logs the caller's IP.
        self::register('link', [
            'href' => [
                'type' => 'string',
                'default' => '#',
                'allowed_schemes' => ['http', 'https', 'mailto', 'tel'],
            ],
            'variant' => ['type' => 'string', 'default' => 'default', 'allowed_values' => ['default', 'subtle', 'muted', 'text']],
            // No default: an unset size inherits the surrounding text, which is what the component does.
            'size' => ['type' => 'string', 'allowed_values' => ['xs', 'sm', 'base', 'lg', 'xl']],
            'external' => ['type' => 'bool', 'default' => false],
            'announceNewTab' => ['type' => 'bool', 'default' => true],
            // Changes the render once `href` is cleared, which is the case it is for.
            'plainWithoutHref' => ['type' => 'bool', 'default' => false],
            'underline' => ['type' => 'string', 'default' => 'always', 'allowed_values' => ['always', 'hover', 'none', 'quiet']],
            'body' => ['type' => 'string', 'default' => 'Link'],
        ]);
    }
}
