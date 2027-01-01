<?php

declare(strict_types=1);

namespace Pushery\WireKit;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Pushery\WireKit\Icons\IconResolver;
use Pushery\WireKit\Support\AvatarPalette;
use Pushery\WireKit\Support\ConfigReads;
use Pushery\WireKit\Support\PropDefault;
use Pushery\WireKit\Support\StrictnessGate;
use Pushery\WireKit\Theming\ModeTokens;
use Pushery\WireKit\Theming\WcagContrast;

class WireKit
{
    /**
     * Canonical base URL for the public documentation site.
     *
     * The one place the CLI surfaces (wirekit:show / :export-json /
     * :export-api-map / :make / :install / :doctor) take the
     * `https://docs.wirekit.app` literal from when they point developers at a
     * docs page. No trailing slash — callers append `'/components/'.$name` etc.
     *
     * The recipe stubs under `src/Console/stubs/recipes/` carry the literal in
     * their headers all the same: they are copied into the application as
     * written, so a comment there cannot read a constant. A domain change
     * therefore edits this line and those headers.
     */
    public const DOCS_URL = 'https://docs.wirekit.app';

    /**
     * The components whose template resolves no class block of its own, and why.
     *
     * Every other component template passes its classes through `resolveClasses()`, directly or
     * through a partial, so a personalization, a scope and the `wirekit.components.<name>.classes`
     * config reach it. These render no element of their own that carries classes, so nothing
     * would read a personalization registered under their name: `personalize()` says so in
     * debug, and each reason names where the classes are resolved instead.
     *
     * @var array<string, string>
     */
    public const COMPONENTS_WITHOUT_CLASS_BLOCKS = [
        'card-stack' => 'it renders `stack` with its own `scope`, which resolves the classes, around wrappers that generate no box; personalize `stack` or a scope of it instead.',
        'command-palette.page' => 'it is a group of the palette\'s list and carries no class of its own; its header is the palette\'s `page-heading` block and its entries are `command-palette.item`, so personalize those instead.',
        'faq-item' => 'it renders `accordion.item`, which resolves the classes; personalize `accordion.item` instead.',
        'fit-text' => 'its markup is the measurement the stylesheet reads and carries no class of its own; style the text through the element around it, or with a `class` on the component.',
        'fonts' => 'it renders `<link>` and `<style>` tags and no styled element.',
        'glass' => 'it renders the stylesheet, the script and a hidden SVG filter definition, and no styled element.',
        'structured-data' => 'it renders a JSON-LD script and no styled element.',
        'toggle-button' => 'it renders `button` with its own `scope`, which resolves the classes; personalize `button` or a scope of it instead.',
    ];

    /** @var array<string, array<string, mixed>> */
    protected static array $defaults = [];

    /**
     * The package's token tables per mode, read once per process: the stylesheet they come
     * from is the installed package's and does not change while it runs.
     *
     * @var array{light: array<string, string>, dark: array<string, string>}|null
     */
    private static ?array $modeTokens = null;

    /** @var array<string, array<string, array<string, mixed>>> */
    protected static array $scoped = [];

    /** @var array<string, Closure|array<string, mixed>> */
    protected static array $personalizations = [];

    /**
     * Define global defaults for components.
     *
     * Usage in AppServiceProvider::boot():
     *   WireKit::defaults([
     *       'button' => ['intent' => 'primary', 'size' => 'md'],
     *       'input'  => ['size' => 'lg'],
     *   ]);
     *
     * Every key has to be a prop the component reads from the configuration, as
     * `button` reads `intent` (`config('wirekit.components.button.intent', 'primary')`).
     * A key for any other prop, or for a name the component does not have, changes
     * nothing, so the page looks finished and no test fails; it is logged in debug and
     * on the console (see warnUnreadDefaults()). This docblock taught `variant` on both
     * of these for exactly that reason: `button` migrated to `intent` + `surface` and
     * `input` never had a `variant` at all.
     *
     * `variant` is not retired in general — it is a live, declared prop across a large
     * part of the catalog, and it is retired on `button` and `badge` only. A blanket
     * search-and-replace across `variant=` therefore breaks every component that is
     * correct.
     *
     * The set is not listed here, because a list that names some of them reads as an
     * inventory. The parser answers it, and cannot drift:
     *
     *     collect(array_keys(ComponentRegistry::all()))->filter(fn ($name) => in_array(
     *         'variant', array_column(ComponentRegistry::extractProps($name), 'name'), true
     *     ))
     *
     * @param  array<string, mixed>|Closure  $defaults
     */
    public static function defaults(array|Closure $defaults): void
    {
        if ($defaults instanceof Closure) {
            $defaults = $defaults();
        }

        static::$defaults = array_merge(static::$defaults, $defaults);

        /*
         * Feed the same config the components already read.
         *
         * This method stored its values and nothing ever asked for them: no template called
         * `defaultsFor()`, so a documented feature did precisely nothing. The obvious repair
         * was to teach every template to consult it — and that would have been the wrong one,
         * because they already resolve a default this way:
         *
         *     @props(['intent' => config('wirekit.components.button.intent', 'primary')])
         *
         * So the mechanism was never missing. There were two of them for one job, and only
         * one was connected. Writing into that config wires this everywhere at once, with no
         * per-component edits and no second resolution order to keep in step with the first.
         *
         * Runtime beats the published file, which is the right way round: a developer calling
         * this in a service provider is being more specific than their config file, exactly as
         * a later `config()->set()` is.
         *
         * The stored array is kept as well, because `defaultsFor()` is public and something
         * may read it. It is now a record of what was set, not the thing that has the effect.
         */
        foreach ($defaults as $component => $props) {
            if (! is_array($props)) {
                continue;
            }

            foreach ($props as $prop => $value) {
                // A sub-component's prop is read by its template through the dotted path,
                // `config('wirekit.components.dropdown.panel.width')`, and config() walks that
                // one segment at a time: 'dropdown', then 'panel'. So the value is written
                // there, nested under the parent. Under the literal key 'dropdown.panel' it
                // would be the silent no-op this method was rescued from once already.
                if ($prop !== 'classes' && str_contains((string) $component, '.')) {
                    config(["wirekit.components.{$component}.{$prop}" => $value]);

                    continue;
                }

                // A top-level component, and `classes` of any component, keep the literal key.
                // For a top-level name the two forms are the same thing. For `classes` the
                // literal key is the one `resolveClasses()` reads first, and the shipped config
                // declares every sub-component that way ('card.header' => []).
                $components = config('wirekit.components', []);
                $components[$component] = array_merge(
                    is_array($components[$component] ?? null) ? $components[$component] : [],
                    [$prop => $value],
                );

                config(['wirekit.components' => $components]);
            }
        }

        self::warnUnreadDefaults($defaults);
    }

    /**
     * Log each key of a `defaults()` call that no component reads.
     *
     * A component takes a default from the configuration only where it asks for that path, so a key
     * for a prop whose default is written into the view, or for a prop the component does not have,
     * changes nothing, and nothing said so. The warning names the key and what the component does
     * read. It is logged in debug and on the console, where the developer is, as for
     * `personalize()`, and never thrown: this runs while the application boots.
     *
     * @param  array<array-key, mixed>  $defaults
     */
    private static function warnUnreadDefaults(array $defaults): void
    {
        if (! (bool) config('app.debug') && ! app()->runningInConsole()) {
            return;
        }

        foreach ($defaults as $component => $props) {
            if (! is_array($props)) {
                continue;
            }

            foreach (self::defaultPaths((string) $component, $props) as $path) {
                if (ConfigReads::reaches($path)) {
                    continue;
                }

                $read = ConfigReads::keysOf((string) $component);

                logger()->warning(sprintf(
                    "[WireKit] WireKit::defaults() sets '%s', which no component reads, so it has no effect. %s",
                    $path,
                    $read === []
                        ? "'{$component}' takes no default from the configuration; set the prop on the call."
                        : "'{$component}' reads ".implode(', ', $read).' from the configuration; set any other prop on the call.',
                ));
            }
        }
    }

    /**
     * The paths a `defaults()` entry sets. A nested map is a section and is walked, as
     * `['accordion' => ['item' => ['open' => true]]]` sets `accordion.item.open`; a list is one value.
     *
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    private static function defaultPaths(string $prefix, array $values): array
    {
        $paths = [];

        foreach ($values as $key => $value) {
            $path = $prefix.'.'.$key;

            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                array_push($paths, ...self::defaultPaths($path, $value));

                continue;
            }

            $paths[] = $path;
        }

        return $paths;
    }

    /** @return array<string, mixed> */
    public static function defaultsFor(string $component): array
    {
        return static::$defaults[$component] ?? [];
    }

    /**
     * Register a scoped personalization.
     *
     * In Blade: <x-wirekit::button scope="rounded">
     *
     * @param  array<string, mixed>  $personalizations
     */
    public static function scope(string $name, array $personalizations): void
    {
        static::$scoped[$name] = $personalizations;
    }

    /**
     * @internal Reads back one component's scoped personalization.
     *
     * Public without an external caller: the only call site is `resolveClasses()`
     * in this class. It is not a promise — a developer registers a scope with
     * `WireKit::scope()` and reads the result through the rendered component.
     *
     * @return array<string, mixed>
     */
    public static function scopedFor(string $component, ?string $scope): array
    {
        if ($scope === null) {
            return [];
        }

        return static::$scoped[$scope][$component] ?? [];
    }

    /**
     * Register deep personalization for a component.
     *
     * Replaces entire CSS class blocks:
     *   WireKit::personalize('button', [
     *       'base' => 'inline-flex items-center font-medium',
     *   ]);
     *
     * A component in {@see self::COMPONENTS_WITHOUT_CLASS_BLOCKS} resolves no block of its own,
     * so nothing reads a personalization registered under its name. That is logged as a warning
     * in debug and on the console, where the developer is, and not in production.
     *
     * @param  array<string, mixed>|Closure  $blocks
     */
    public static function personalize(string $component, array|Closure $blocks): void
    {
        static::$personalizations[$component] = $blocks;

        $reason = self::COMPONENTS_WITHOUT_CLASS_BLOCKS[$component] ?? null;

        if ($reason !== null && ((bool) config('app.debug') || app()->runningInConsole())) {
            logger()->warning("[WireKit] WireKit::personalize('{$component}') has no effect: {$reason}");
        }
    }

    /**
     * Every component that carries a personalization, by name.
     *
     * `personalizationFor()` answers for a component you already suspect. Nothing
     * could answer "which components has this application personalized at all",
     * which is the question a diagnostic has to start from — it cannot guess the
     * names. Reading only; the map itself stays protected.
     *
     * @return list<string>
     */
    public static function personalizedComponents(): array
    {
        return array_keys(static::$personalizations);
    }

    /**
     * @internal Reads back one component's deep personalization.
     *
     * Public because `VerifyInstallationCommand` calls it from another class to
     * report which blocks an application replaced. Not a promise to a developer;
     * the supported way in is `WireKit::personalize()`.
     *
     * @return array<string, mixed>
     */
    public static function personalizationFor(string $component): array
    {
        $personalization = static::$personalizations[$component] ?? [];

        if ($personalization instanceof Closure) {
            $personalization = $personalization();
        }

        return $personalization;
    }

    /**
     * Resolve final classes for a component block.
     *
     * Priority chain: deep > scoped > config > component default.
     * Every component template calls it for each element that carries classes, directly or
     * through a partial; the few that render no such element are listed, with the reason, in
     * {@see self::COMPONENTS_WITHOUT_CLASS_BLOCKS}.
     */
    public static function resolveClasses(
        string $component,
        string $block,
        string $defaultClasses,
        ?string $scope = null,
    ): string {
        // 1. Deep personalization has highest priority
        $deep = static::personalizationFor($component);
        if (isset($deep[$block])) {
            return self::applyBlock($deep[$block], $defaultClasses);
        }

        // 2. Scoped personalization (e.g. scope="pill")
        $scoped = static::scopedFor($component, $scope);
        if (isset($scoped['classes'][$block])) {
            return self::applyBlock($scoped['classes'][$block], $defaultClasses);
        }

        // 3. Config-based class overrides (wirekit.components.{name}.classes.{block}).
        // A sub-component name carries a dot ('sidebar.item', 'card.header', 'table.th'),
        // and the shipped config declares these as literal dotted keys. config()/Arr::get()
        // splits the key on '.', so config("wirekit.components.sidebar.item.classes.{block}")
        // walks components -> 'sidebar' -> 'item' and never reaches the literal 'sidebar.item'
        // key: through config() alone the override would silently no-op for every dotted
        // sub-component, the larger part of the catalog. So the components map is read once and
        // the literal component key indexed directly, with the dotted path walked on the same map
        // as the fallback, so a developer who writes the nested-array form resolves too. Both
        // forms work, and a bare config() here would break the dotted one. The fallback runs on
        // most renders, since most entries of the shipped map name no classes, so it walks the
        // map it has rather than asking the container and the configuration's root again.
        $components = config('wirekit.components', []);
        $key = "wirekit.components.{$component}.classes.{$block}";
        $configClasses = is_array($components)
            ? $components[$component]['classes'][$block] ?? Arr::get($components, Str::after($key, 'wirekit.components.'))
            : null;
        if ($configClasses !== null) {
            return $configClasses;
        }

        // 4. Component default classes (hardcoded in Blade template)
        return $defaultClasses;
    }

    /**
     * Resolve one personalized block value against the vendor default.
     *
     * A block value is normally the finished class string, and that replaces the
     * shipped block outright. Replacement is a reasonable default and a poor only
     * option: changing one color or one measurement means restating the whole
     * block, and from that moment the application owns it — every later
     * improvement to that block silently stops arriving. Nothing reports it,
     * because nothing is wrong; the personalization simply looks like a decision
     * somebody made, for as long as it stands.
     *
     * So a block value may instead be a closure, and it receives the vendor
     * default:
     *
     *     WireKit::personalize('sidebar.item', [
     *         'base' => fn (string $vendor): string => $vendor.' rounded-none',
     *     ]);
     *
     * That is additive without being a second API: the same key, the same call,
     * one different value shape. The application states only its own delta and
     * keeps inheriting the rest.
     *
     * Strings behave exactly as they do without a closure anywhere, and a closure
     * could not have been passed before this shape existed (it is not a `string`),
     * so nothing that worked can change meaning here.
     *
     * Deliberately not extended to the config layer (#3 in the chain): a closure
     * in a config file cannot survive `config:cache`, so offering it there would
     * hand developers a personalization that works until the first cached deploy.
     */
    // `self::`, not `static::`. Late static binding on a private method is unsafe —
    // `static::` resolves to the called class, where a private member of this one is
    // not visible. PHPStan calls it out (staticClassAccess.privateMethod) and it is
    // right: the surrounding calls use `static::` because those methods are public.
    private static function applyBlock(mixed $value, string $vendorClasses): string
    {
        if ($value instanceof Closure) {
            return (string) $value($vendorClasses);
        }

        // Returned as-is, not cast. The file is strict_types, so this method's
        // `string` return rejects a block value of the wrong type: a number or an
        // array raises a TypeError. Casting here would turn those into "5" and
        // "Array" without an error.
        return $value;
    }

    /**
     * @internal Seeds a morph-stable DOM id for a component template.
     *
     * Public without an external caller: every call site is a Blade view in this package
     * (`tabs`, `collapsible`, `data-table`, `filter-builder`, `notification-center`,
     * `status-matrix`, `sidebar/collapsible`, `sidebar/group`), and a view cannot reach a
     * non-public static. It is plumbing for those templates, not a promise a developer may
     * build on.
     *
     * Read that list as which kind of thing calls this, never as an inventory: a docblock
     * enumerating call sites is a second copy of `grep`, and the copy is the one that goes
     * stale.
     *
     * A DOM id that survives a Livewire round trip.
     *
     * An Alpine widget root whose id is re-randomized on every render is a different
     * element to Livewire's morph, so the morph destroys and rebuilds it — and every
     * piece of Alpine-only state goes with it: a sorted column, a hidden column, an open
     * panel. The user sorts, clicks anything that talks to the server, and the sort is
     * gone. Nothing errors; the widget simply forgets.
     *
     * A caller-supplied `id` solves it. What this fixes is the default, by seeding it from the component's own stable identity — its `name` — which
     * is precisely what a widget embedded in a Livewire component is given anyway.
     *
     * Without a seed there is still something stable: the order the widgets render in.
     * {@see DomId} counts per request and per prefix, so two unnamed widgets get `-1` and `-2`
     * (no collision) and the same widget gets the same number on the next render (stable).
     * The registry resets on `RequestHandled`, so it is Octane-safe rather than accidentally
     * correct under FPM. A random suffix instead would rebuild the widget on every render: an
     * open panel's node disconnected after one `$refresh()`, a closed replacement in its place,
     * and a trigger that never opens again, with no error and no warning.
     *
     * The caveat DomId documents travels with the delegation and is the right trade: across
     * independently-updating Livewire islands the counter can restart, so an unnamed widget in
     * an island that re-renders alone may come back with a different number. A caller who hits
     * that passes a `name`, which is the one-word fix. A random id breaks the pairing on every
     * render; a counted one only in that case.
     */
    public static function stableId(string $prefix, ?string $seed = null): string
    {
        if ($seed === null || trim($seed) === '') {
            return Support\DomId::unique(null, $prefix.'-');
        }

        $slug = Str::slug($seed);

        // A seed of nothing but punctuation slugs to an empty string, which would make
        // every such widget share one id.
        return $slug === ''
            ? $prefix.'-'.substr(hash('sha256', $seed), 0, 8)
            : $prefix.'-'.$slug;
    }

    /**
     * @internal Validates the `as` prop for a component template.
     *
     * Public without an external caller: every call site is a Blade view in this package,
     * and a view cannot reach a non-public static. A developer sets `as` on the component;
     * they do not call this.
     *
     * Validate a developer-supplied HTML tag name before it is rendered as one.
     *
     * A component that accepts `as` interpolates it straight into its opening tag — either
     * as `<{{ $as }} …>` or as `<{{ $tag }} …>`, where a default was resolved first. Blade
     * escapes that echo, and `e()` escapes neither A space nor an `=`, so
     * `as="div onmouseover=alert(1)"` renders `<div onmouseover=alert(1) class="…">`: a
     * working event handler, in every component that interpolates the tag that way.
     *
     * The covered set is derived, never restated here as a number: every component that
     * declares an `as` prop and interpolates a variable into its opening tag either calls
     * this, or validates against a closed enum of its own.
     *
     * `as` is developer-supplied rather than end-user input, which is why this is a hole
     * rather than a live exploit — but a value derived from data (a CMS block type, a
     * per-tenant layout setting) reaches it the same way, and nothing said it must not.
     *
     * The shape is checked rather than an allowlist of tags, deliberately. An enum would
     * have to guess which elements a developer legitimately wants — `article`, `aside`,
     * `figure`, a custom element — and break the ones it did not think of. A tag name has
     * exactly one shape, and nothing that satisfies it can carry an attribute.
     *
     * @throws InvalidArgumentException when the value cannot be a tag name
     */
    public static function tagName(string $component, string $as): string
    {
        // A letter, then letters, digits or hyphens. That admits every HTML element and
        // every valid custom element, and admits no whitespace, quote, slash or equals.
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9-]*$/', $as) === 1) {
            return $as;
        }

        throw new InvalidArgumentException(sprintf(
            'WireKit [%s]: `as` must be an HTML tag name, got "%s". Anything with a space or '.
            'an `=` in it is rendered into the opening tag as an attribute.',
            $component,
            $as
        ));
    }

    /**
     * Validate a prop value against a list of allowed values.
     *
     * Delegates through `StrictnessGate` so the strict-vs-lenient
     * decision is identical across every WireKit validation site
     * (component props here, icon resolution in `IconResolver`).
     *
     * Default behavior (neither `wirekit.validation.strict` nor
     * `wirekit.validation.throw_on_invalid` set):
     *   - APP_DEBUG=true, console / test run → throws InvalidArgumentException
     *     with Did-you-mean.
     *   - APP_DEBUG=true, HTTP request       → logs an error + returns the
     *     fallback.
     *   - APP_DEBUG=false                    → logs a warning + returns the
     *     fallback.
     *
     * The fallback is the prop's declared default where the list holds it, so a
     * typo renders as the prop left out would (Support\PropDefault), and the
     * first allowed value otherwise.
     *
     * Explicit overrides: `wirekit.validation.strict` (env
     * `WIREKIT_STRICT_VALIDATION`) forces strict / lenient regardless of
     * APP_DEBUG, and `wirekit.validation.throw_on_invalid` (env
     * `WIREKIT_THROW_ON_INVALID`) decides whether a strict miss throws. A
     * lenient miss never throws. The full matrix is StrictnessGate's docblock.
     *
     * @param  list<string>  $allowed
     */
    public static function validateProp(
        string $component,
        string $prop,
        string $value,
        array $allowed,
    ): string {
        // A value on the list takes the fast path; only one off it asks what the prop declares.
        if (in_array($value, array_map(strval(...), $allowed), true)) {
            return $value;
        }

        return StrictnessGate::enforce($component, $prop, $value, $allowed, PropDefault::within($component, $prop, $allowed));
    }

    /**
     * Warn at log level when a component receives an unknown prop key
     * (typo for a declared prop, or a use-after-rename). Silent
     * passthrough of `<x-wirekit::button variant="ghost">` (the prop is
     * `surface`, not `variant`) is the bug class — the button silently
     * renders with the default surface and the developer gets no signal
     * that their intended treatment didn't apply.
     *
     * Usage in a Blade component's @php block:
     *
     *     WireKit::warnUnknownProps('button', $attributes->getAttributes(), [
     *         'intent', 'surface', 'size', 'type', 'href', 'disabled',
     *         'loading', 'forceLoading', 'scope',
     *     ]);
     *
     * @param  array<string, mixed>  $actual  The attribute bag (`$attributes->getAttributes()`).
     * @param  list<string>|null  $declared  The declared `@props` keys; when null, derived from the component's own @props.
     */
    public static function warnUnknownProps(string $component, array $actual, ?array $declared = null): void
    {
        StrictnessGate::warnUnknownProps($component, $actual, $declared);
    }

    /**
     * The CSP nonce this request runs under, or null when it runs under none.
     *
     * WireKit emits exactly one inline `<style>` — the three font custom
     * properties, which cannot be baked into the shipped stylesheet because they
     * are derived from the application's own font configuration rather than from
     * the build. Under a policy without `'unsafe-inline'` that block needs a nonce
     * or it is discarded.
     *
     * And it is discarded abruptly, which is why this resolves itself rather than
     * waiting to be handed a value. From CSP Level 2 on, a nonce anywhere in a
     * directive makes the browser ignore `'unsafe-inline'` in that same directive —
     * so the moment an application adds a nonce to `style-src` for any reason at
     * all, this block loses the permission it had. The browser reports the refusal
     * as a policy violation and nothing on the page looks broken: it renders, and
     * the typography falls back to the system font. That failure passes every HTML
     * comparison and every
     * header assertion, so requiring the developer to remember one more parameter
     * would be requiring them to remember the thing they cannot see going wrong.
     *
     * Two sources, in order. The container binding is what the rest of the fleet
     * publishes; `Vite::cspNonce()` is what Livewire itself reads, so honoring it
     * means a Laravel application that already has a nonce needs no configuration
     * here at all.
     *
     * An explicit `nonce` prop still wins over both — an application that mints a
     * value per response and does not publish it anywhere can pass it directly.
     */
    public static function cspNonce(): ?string
    {
        if (app()->bound('csp-nonce')) {
            $bound = app('csp-nonce');

            if (is_string($bound) && $bound !== '') {
                return $bound;
            }
        }

        $vite = Vite::cspNonce();

        return is_string($vite) && $vite !== '' ? $vite : null;
    }

    /**
     * The hash sources (`sha256-…`) of the inline scripts WireKit writes into a page.
     *
     * For a policy that admits inline scripts by hash instead of by nonce: list these in
     * `script-src`. They cover the first-paint seeds of a remembered sidebar column, of a width
     * the reader dragged a sidebar to, of a remembered folding section or card and of a banner
     * that remembers its dismissal, and the `@wirekitThemeScript` code while it is written into
     * the page. Each script body is a constant, so the list is the same on every page, and a
     * nonce-based policy needs none of it.
     *
     * @return list<string>
     */
    public static function inlineScriptHashes(): array
    {
        return Support\InlineScriptHashes::all();
    }

    /**
     * Resolve an icon alias to the actual Blade Icon identifier.
     *
     * Usage: WireKit::icon('close') -> 'heroicon-m-x-mark'
     */
    public static function icon(string $alias): string
    {
        return app(IconResolver::class)->resolve($alias);
    }

    /**
     * Is this name a declared icon alias?
     *
     * Usage: WireKit::isIconAlias('webhook') -> true
     *
     * `icon()` cannot answer this. It always returns something — an unknown name falls
     * through to the icon set's own naming — so it tells you what will render, never
     * whether WireKit knew the name. This one says no.
     */
    public static function isIconAlias(string $name): bool
    {
        return app(IconResolver::class)->isAlias($name);
    }

    /**
     * The whole declared icon vocabulary, alias => blade-icons identifier.
     *
     * Usage: WireKit::iconVocabulary() -> ['close' => 'heroicon-m-x-mark', …]
     *
     * What a tool needs to offer completion, or to check a design system's names
     * against the ones that actually exist here.
     *
     * @return array<string, string>
     */
    public static function iconVocabulary(): array
    {
        return app(IconResolver::class)->vocabulary();
    }

    /** Get the configured component prefix (default: 'wirekit'). */
    public static function prefix(): string
    {
        return config('wirekit.prefix', 'wirekit');
    }

    /**
     * WireKit's own token values for a mode, `light` or `dark`, as `--name => value`.
     *
     * Read from the package's stylesheet the way `wirekit:doctor:a11y --theme-contrast` reads it,
     * through {@see ModeTokens}: dark is the light table with the dark blocks on top, and every
     * `var()` is substituted, so a value is a color {@see WcagContrast} can measure. For an
     * application that checks colors of its own against the kit's: the page background of the
     * dark mode is `WireKit::tokens('dark')['--color-wk-bg']`. These are the package's values; an
     * application's own overrides live in its stylesheet.
     *
     * @return array<string, string>
     */
    public static function tokens(string $mode = 'light'): array
    {
        if ($mode !== 'light' && $mode !== 'dark') {
            throw new InvalidArgumentException("WireKit::tokens() takes 'light' or 'dark', not '{$mode}'.");
        }

        self::$modeTokens ??= ModeTokens::effective((string) file_get_contents(dirname(__DIR__).'/dist/wirekit.css'));

        return self::$modeTokens[$mode];
    }

    /**
     * Deterministic avatar color pair for a key (initials / name).
     *
     * Exposes {@see AvatarPalette::for()} so a
     * developer can color a custom inline avatar/chip with the same palette
     * `<x-wirekit::avatar from-initials>` uses, without rendering the
     * component. Returns `['bg' => 'oklch(...)', 'fg' => '#fff']`.
     *
     * @return array{bg: string, fg: string}
     */
    public static function avatarPaletteFor(string $key): array
    {
        return AvatarPalette::for($key);
    }

    /**
     * Return the Tailwind utility string for inline padding at the
     * named tier — the canonical spine-padding emission for components
     * that want to join the page-edge content spine without hand-typing
     * `px-[var(--padding-wk-x-lg)]` (or risking a tier typo).
     *
     * Usage in developer-authored Blade components:
     *
     *     <div class="{{ \Pushery\WireKit\WireKit::spinePadding('lg') }}">
     *         {{-- spine-aligned content --}}
     *     </div>
     *
     * Tiers map 1:1 to the `--padding-wk-x-{tier}` token family. The
     * `lg` tier (default) is the canonical page-edge spine; other
     * tiers (sm / md / xl) are documented in
     * [Theming → Design Token Reference](https://docs.wirekit.app/theming).
     *
     * See [Content-Edge Spine](https://docs.wirekit.app/extending/spine-contract) for the
     * full participation contract.
     */
    public static function spinePadding(string $tier = 'lg'): string
    {
        $allowed = ['sm', 'md', 'lg', 'xl'];
        $validated = in_array($tier, $allowed, true)
            ? $tier
            : self::validateProp('spinePadding', 'tier', $tier, $allowed);

        return match ($validated) {
            'sm' => 'px-[var(--padding-wk-x-sm)]',
            'md' => 'px-[var(--padding-wk-x-md)]',
            'lg' => 'px-[var(--padding-wk-x-lg)]',
            'xl' => 'px-[var(--padding-wk-x-xl)]',
            // Unreachable through the gate above, which returns a member of $allowed or the
            // lenient fallback. Present because PHPStan cannot see that, and written as the
            // same fallback rather than a throw: the gate deliberately does not let one
            // mistyped prop take down a whole Blade view, and a throw here would undo that
            // decision from a place nobody would think to look.
            default => 'px-[var(--padding-wk-x-md)]',
        };
    }

    /**
     * Reset all personalizations and what one render counts — used in tests only.
     *
     * In an application's tests it is called after each test, in `tearDown()` or in Pest's
     * `afterEach`, rather than in `setUp()`: the application boots in `setUp()`, a provider's
     * `boot()` that calls `defaults()`, `scope()` or `personalize()` has run by then, and a flush
     * there would render every test without that configuration. To reset only what one render
     * counts and keep the configuration, a test calls `resetPerRender()`.
     */
    public static function flush(): void
    {
        static::$defaults = [];
        static::$scoped = [];
        static::$personalizations = [];
        static::resetPerRender();
        Support\InlineScriptHashes::reset();
        Support\LocalizedNumber::formatUsing(null);
    }

    /**
     * Reset what one render counts, and keep the configuration.
     *
     * The generated ids of controls (`textarea-1`), the prop values already reported, the steps
     * of a tour, the questions of an FAQ, the icons of the navigation sprite, the option lists lazy
     * selects share and the compact switch last for one render. The service provider resets them after each request and before each
     * queued job. A test that renders without the HTTP kernel, through `Blade::render()`, a
     * console command or a request that throws while exception handling is off, leaves them to
     * the next test, which then counts on from `textarea-3`; it calls this in `setUp()`, or in
     * Pest's `beforeEach`. What
     * `defaults()`, `scope()` and `personalize()` set in a provider's `boot()` stays.
     */
    public static function resetPerRender(): void
    {
        Support\DomId::reset();
        StrictnessGate::forgetLogged();
        Support\CompactClasses::forget();
        Support\TourStepCounter::reset();
        Support\FaqCollector::reset();
        Support\NavigationIcons::reset();
        Support\SelectOptionLists::reset();
    }

    /**
     * Tell WireKit that these ids are on the page already, so that it hands none of them out again
     * in this request.
     *
     * The generated ids count from 1 in every request (`wk-tooltip-1`, `textarea-1`). A page that
     * writes HTML rendered in an earlier request, such as a fragment it keeps in a cache, and
     * renders a layout around it, finds the fragment's ids counted again in the layout. Register
     * them before anything else renders: a counted id then continues after the highest number of
     * its prefix, and an id derived from a name moves on to its next suffix. They are forgotten
     * with the other counts after the request, and by resetPerRender().
     */
    public static function reserveIds(string ...$ids): void
    {
        Support\DomId::reserve(...$ids);
    }

    /**
     * Tell WireKit that every id in this rendered HTML is on the page already, as reserveIds()
     * does for each. The HTML is the fragment as it will be written, read for its `id` attributes.
     */
    public static function reserveIdsIn(string|Htmlable $html): void
    {
        Support\DomId::reserveIn($html);
    }

    /**
     * Tell WireKit which navigation icons the rows of HTML from an earlier request point at, by
     * the alias each row gave its icon, so that the page writes their symbols.
     *
     * With `wirekit.icons.navigation_sprite` on, a row of a sidebar or an app rail points at a
     * symbol that `@wirekitScripts` writes for every icon the rows of this render named. A section
     * kept in a cache and written again names none, and its rows would show no icon: call this
     * with the aliases of its icons before the scripts render. An alias no icon can be drawn for
     * names nothing. The names are forgotten with the symbols after the request.
     */
    public static function nameNavigationIcons(string ...$aliases): void
    {
        Support\NavigationIcons::name(...$aliases);
    }

    /**
     * Give WireKit the application's own way of writing a number, for an application whose numbers
     * follow an account's settings rather than the language of the request:
     *
     *   WireKit::formatNumbersUsing(fn (float $number, ?int $decimals, ?int $maxDecimals): string
     *       => $preset->format($number, $decimals, $maxDecimals));
     *
     * Every number WireKit formats on the server goes through it, and a chart takes its grouping and
     * decimal marks from it. `null` restores the locale's way, as `Support\LocalizedNumber::formatUsing()` describes.
     *
     * @param  (callable(float, ?int, ?int): string)|null  $formatter
     */
    public static function formatNumbersUsing(?callable $formatter): void
    {
        Support\LocalizedNumber::formatUsing($formatter);
    }

    /**
     * Text as the searches of the kit compare it, for a search the application runs itself: accents
     * folded away and lower-cased, so `munchen` finds `München`.
     *
     * It folds the way the browser folds a query, so the rows a `table.search` with `server` asks
     * the application to filter match what the same field finds in the browser. A text that holds
     * 31 or more combining marks in a row is only lower-cased, on both sides:
     *
     *   $needle = WireKit::foldForSearch(trim($this->search));
     *   $rows = $rows->filter(fn ($row) => str_contains(WireKit::foldForSearch($row->name), $needle));
     */
    public static function foldForSearch(string|\Stringable|null $text): string
    {
        return Support\SearchFold::text($text);
    }

    /**
     * Code as a code block with `wrap` writes it: each run of hyphens inside a token stands with the
     * character after it in an element the stylesheet does not wrap, so `->` or `--force` never ends
     * one line and starts the next, and each line that starts with an indent stands in an element
     * that carries the indent, so the rest of the line, once it wraps, stands under its own text.
     * A namespaced name may break after a backslash.
     *
     * For code a page writes into a rendered code block itself, which the block's slot never saw: a
     * Markdown pipeline that renders the block once and places each example into it. It takes markup,
     * so code that is text is escaped first. Tags and comments stay as they are and only the text
     * between them is joined, so the markup of a highlighter that runs on the server keeps its
     * elements, and the text a copy reads stays the same. An element of that markup open across the
     * start or the end of an indented line is closed before the line and opened again inside it.
     *
     *   $html = str_replace($slot, WireKit::codeJoins(e($code)), $block);
     */
    public static function codeJoins(string|Htmlable $html): string
    {
        return Support\CodeWrapJoins::html($html instanceof Htmlable ? $html->toHtml() : $html);
    }

    /**
     * The code of a rendered body as `<x-wirekit::prose>` writes its own: in each inline `<code>`
     * an operator stands together (`->`, `-=`, `--force`), and in each `<pre>` every run of hyphens
     * stands with the character after it, and each line that starts with an indent stands in an
     * element that carries the indent, as in a code block with `wrap`, where a namespaced name may
     * break after a backslash. A hyphen inside a name (`x-data`, `Retry-After`) stays a place where
     * a line of running text may break.
     *
     * For a page that renders its Markdown into markup of its own rather than into a prose body. It
     * takes the rendered markup and joins only the text inside `<code>` and `<pre>`: tags and
     * comments stay as they are, and the text a copy reads stays the same. A `<pre>` with a
     * `tabindex`, a `<pre>` or `<code>` with `data-wk-prose-skip`, a `<pre>` that holds such a
     * `<code>`, and code that already holds a join or a line come back as they came.
     *
     *   $body = WireKit::proseCodeJoins(Str::markdown($markdown));
     */
    public static function proseCodeJoins(string|Htmlable $html): string
    {
        return Support\CodeWrapJoins::inProse($html instanceof Htmlable ? $html->toHtml() : $html);
    }

    /**
     * A class list under the names the kit writes into the page: with `wirekit.styles.compact` on,
     * each utility that has a short name under that name, otherwise the list as it came.
     *
     * For a test of the application that compares the classes of a kit element with a list of
     * utilities, and for code that writes the kit's classes into a page itself. A class the table
     * does not know keeps its name, and the whitespace stays as it was. Pass `$field` for an
     * input, a select or a textarea: a class the stylesheet reads by name on a form field keeps
     * that name there.
     */
    public static function compactClasses(string $classes, bool $field = false): string
    {
        return Support\CompactClasses::map($classes, $field);
    }

    /**
     * A class list with the kit's short names written out: with `wirekit.styles.compact` on, each
     * short class as the utility it stands for, otherwise the list as it came.
     *
     * The other direction of compactClasses(), for a test of the application that reads the classes
     * of a rendered page and compares them with utilities: written out, the classes hold the utility
     * the test looks for, and a test that expects a utility to be absent cannot pass only because the
     * page writes its short name. A class that is no short name keeps its name, and the whitespace
     * stays as it was, so `spelledOutClasses(compactClasses($classes))` gives `$classes` back. A class
     * that stands for several utilities at once, as the root of a button carries under compact
     * classes, comes back as those utilities.
     */
    public static function spelledOutClasses(string $classes): string
    {
        return Support\CompactClasses::spelledOut($classes);
    }

    /**
     * Every utility the kit writes under a short name while `wirekit.styles.compact` is on, each once.
     *
     * For a check that reads an application's test files instead of a page: a selector or an
     * expected absence on one of these utilities finds nothing on a page that writes its short name,
     * unless the test writes the page out with spelledOutClasses() first. The list is the same
     * whether the switch is on or off, so a test written while it is off still holds once it is on.
     * A class that stands for several utilities, as the root of a button carries, is not listed;
     * spelledOutClasses() writes it out as the utilities it stands for. The list names what a page
     * may write under a short name, not what one element carries: beside a class of the caller's of
     * the same kind, or on a form field, a utility of the list can keep its own name.
     *
     * @return list<string>
     */
    public static function compactUtilities(): array
    {
        return Support\CompactClasses::shortNamedUtilities();
    }

    /**
     * Resolves the `animateIn` prop on marketing components into an x-data
     * attribute string for the wirekitAnimate Alpine helper, or null when
     * the prop is unset: the default, with no animation and no attribute in the markup.
     *
     * Accepts both base names (`fade` → `fade-in`) and full preset names
     * (`fade-in`, `slide-up-in`, etc). Also accepts the `fade-up` /
     * `fade-down` / `fade-left` / `fade-right` shorthand naming convention
     * as aliases for the corresponding `slide-*-in` presets — the same map
     * `<x-wirekit::reveal>` accepts. Unknown values are reported through
     * validateProp and the strictness gate, and fall back to the first allowed
     * value wherever the gate does not throw.
     *
     * @internal Public because nine Blade templates call it while rendering —
     * alert, callout, card, cta, empty-state, feature, footer, hero and stat.
     * A developer sets `animate-in` on the component and never calls this.
     */
    public static function resolveAnimateIn(?string $value, string $component): ?string
    {
        if ($value === null) {
            return null;
        }

        $bases = ['fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right',
            'scale', 'zoom', 'flip', 'rotate', 'bounce', 'spring'];

        // `fade-*` shorthand naming-convention aliases. Resolved before auto-suffix
        // so `fade-up` resolves to `slide-up-in`, not the non-existent
        // `fade-up-in`. The same map as resources/views/components/reveal.blade.php.
        $aliases = [
            'fade-up' => 'slide-up-in',
            'fade-down' => 'slide-down-in',
            'fade-left' => 'slide-left-in',
            'fade-right' => 'slide-right-in',
        ];
        $value = $aliases[$value] ?? $value;

        // Auto-suffix base names so developers can write `animateIn="fade"`.
        if (in_array($value, $bases, true)) {
            $value = $value.'-in';
        }

        $allowed = array_merge(
            array_map(fn ($p) => $p.'-in', $bases),
            array_map(fn ($p) => $p.'-out', $bases)
        );

        $validated = in_array($value, $allowed, true)
            ? $value
            : self::validateProp($component, 'animateIn', $value, $allowed);

        return sprintf('x-data="wirekitAnimate(\'%s\')"', $validated);
    }
}
