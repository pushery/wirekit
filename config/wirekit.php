<?php

declare(strict_types=1);

use Pushery\WireKit\Support\EnvValue;

/*
|--------------------------------------------------------------------------
| Environment variables
|--------------------------------------------------------------------------
|
| Every `WIREKIT_*` variable below is read through EnvValue::get(), where a
| blank value counts as unset: a line such as `WIREKIT_DEDUPE_IDS=` in your
| `.env` keeps the default beside it, the same as leaving the line out.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Component Prefix
    |--------------------------------------------------------------------------
    |
    | Default: 'wirekit' → <x-wirekit::button>
    | Change to 'ui' for <x-ui::button>.
    |
    */

    'prefix' => 'wirekit',

    /*
    |--------------------------------------------------------------------------
    | Default Currency
    |--------------------------------------------------------------------------
    |
    | ISO 4217 currency code the <x-wirekit::price> / <x-wirekit::pricing-tier>
    | components use when no per-call `currency` is passed. Uppercase (EUR, USD,
    | GBP). The components read this key; it is declared here so a global default
    | is settable and visible.
    |
    */

    'currency' => EnvValue::get('WIREKIT_CURRENCY', 'USD'),

    /*
    |--------------------------------------------------------------------------
    | Runtime Validation Strictness
    |--------------------------------------------------------------------------
    |
    | Decides how WireKit reacts when a component is rendered with a value
    | outside the allowed list — invalid prop value, unknown icon alias,
    | etc. See `Pushery\WireKit\Support\StrictnessGate` for the gate's
    | central decision, and https://docs.wirekit.app/strict-validation for
    | the full matrix.
    |
    | Two settings decide it together. `strict` sets how loudly an invalid
    | prop is reported; `throw_on_invalid` below decides whether a strict
    | report is an exception. A prop only throws when both say so.
    |
    | null  — Default. Strict when APP_DEBUG=true, lenient otherwise.
    |
    | true  — Strict everywhere. An invalid prop throws where
    |         `throw_on_invalid` allows it (by default a console or test
    |         run) and is logged at ERROR level with the fallback rendered
    |         everywhere else, an HTTP request included. For a staging
    |         environment that should fail loudly, set both.
    |
    | false — Lenient everywhere. An invalid prop is logged at WARNING
    |         level and the prop's default is rendered, or the first
    |         allowed value where the default is not one of them. No
    |         exception, whatever `throw_on_invalid` says.
    |
    */

    'validation' => [
        'strict' => EnvValue::get('WIREKIT_STRICT_VALIDATION'),

        // Whether an invalid value (a bad prop value, an unknown icon alias)
        // should throw rather than degrade to a fallback. Null (default) uses the
        // context: console / artisan / test fail fast so a typo breaks the build
        // loudly, while an HTTP request degrades so one bad value cannot 500 a
        // whole view (an unknown icon renders an inert placeholder). Set true to
        // throw, false to degrade — an explicit value wins in both directions.
        // A prop value throws only while `strict` is on as well; an unknown icon
        // alias reads this setting alone.
        'throw_on_invalid' => EnvValue::get('WIREKIT_THROW_ON_INVALID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Doctor
    |--------------------------------------------------------------------------
    |
    | Configuration for the `wirekit:doctor` command. The doctor is a read-only
    | diagnostic that surfaces install / asset / env issues. Toggles below let
    | developers disable individual opt-in helpers in environments where they
    | don't apply (e.g. apps with custom log channels).
    |
    | scan_logs: when true (default), the doctor scans storage/logs/laravel*.log
    | for `WireKit [...]` ERROR / WARNING lines emitted by StrictnessGate's
    | HTTP-dev fallback path. The scan SAFE-DEGRADES at every failure mode
    | (missing log file, non-file log channel, unreadable file) — set to false
    | only when you want to suppress the helper entirely.
    |
    */

    'doctor' => [
        'scan_logs' => EnvValue::get('WIREKIT_DOCTOR_SCAN_LOGS', true),

        // How far back the log scan looks, in hours. Without a bound the check reads the
        // whole history, so a typo fixed weeks ago keeps its line in laravel.log forever
        // and the warning stays yellow for the life of the file — a developer who did
        // exactly what they were told sees no change, and learns to stop reading it.
        //
        // 0 removes the bound and reads the whole log.
        'scan_logs_window_hours' => EnvValue::get('WIREKIT_DOCTOR_SCAN_LOGS_WINDOW_HOURS', 24),

        // The parts of a view's path that mark a settings page, for the `content-in-card` hint of
        // `wirekit:doctor:props`: a view whose path has one of them as a folder, or as a file name
        // before a dot, an underscore or a hyphen, is read as a settings page. The list replaces
        // the default, so an application that keeps its settings under `account` as well writes
        // ['settings', 'account'].
        'settings_paths' => ['settings'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sandbox Audit Log
    |--------------------------------------------------------------------------
    |
    | The sandbox renderer writes one line per request to
    | storage/logs/sandbox/YYYY-MM-DD.log. The client address is kept only as
    | a digest of its network (an IPv4 /24, an IPv6 /48), keyed with the
    | application key. Daily files older than the retention below are deleted
    | when a new day's file is opened; null keeps them all. Only files still
    | named YYYY-MM-DD.log are deleted: a day that log rotation compressed or
    | renamed stays until whatever rotated it removes it.
    |
    */

    'sandbox' => [
        'audit_log_retention_days' => EnvValue::get('WIREKIT_SANDBOX_AUDIT_RETENTION_DAYS', 14),
    ],

    /*
    |--------------------------------------------------------------------------
    | Component Defaults
    |--------------------------------------------------------------------------
    |
    | Default prop values per component. Overridable without publishing views.
    | These are read via config('wirekit.components.{name}.{prop}', fallback).
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Theme
    |--------------------------------------------------------------------------
    |
    | Where the theme-controller stores the reader's choice. The key is shared
    | by the control and by the @wirekitThemeScript head script — they must agree
    | or the page paints one theme and then switches to the other.
    |
    | `storage` picks the backing store:
    |   'local'  — localStorage (default, client-only). The head script must read
    |              it and apply `.dark` before paint; the server never sees it.
    |   'cookie' — document.cookie, which the server can read on the next request.
    |              With this driver your Laravel layout can resolve the theme from
    |              the request cookie and render <html class="dark"> itself, so the
    |              first paint is already correct and the head script is only a
    |              safety net for the 'system' case. Required for any server-
    |              rendered dark mode. Important: the control writes the cookie from
    |              JavaScript (unencrypted), so if your app runs the EncryptCookies
    |              middleware you must add this key to its `$except` list, or Laravel
    |              drops it as tampered on the server read. `cookie_attributes`
    |              tunes the written cookie (a UI preference: Lax + one-year Max-Age
    |              is the sensible default; Secure is added automatically on HTTPS).
    |
    | `script` picks how @wirekitThemeScript delivers the head script:
    |   'inline'   — written into the page (default). A Content-Security-Policy
    |                grants it through the nonce you pass: @wirekitThemeScript($nonce).
    |   'external' — loaded as a file from your own origin, for a policy that
    |                allows no inline script at all. It still runs before the
    |                first paint, because a plain script tag in <head> holds the
    |                page until it has run.
    |
    */
    'theme' => [
        'storage' => EnvValue::get('WIREKIT_THEME_STORAGE', 'local'),
        'storage_key' => EnvValue::get('WIREKIT_THEME_STORAGE_KEY', 'wirekit-theme'),
        'script' => EnvValue::get('WIREKIT_THEME_SCRIPT', 'inline'),
        'cookie_attributes' => [
            'same_site' => EnvValue::get('WIREKIT_THEME_COOKIE_SAME_SITE', 'Lax'),
            'max_age' => (int) EnvValue::get('WIREKIT_THEME_COOKIE_MAX_AGE', 31536000),
            'path' => EnvValue::get('WIREKIT_THEME_COOKIE_PATH', '/'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Accessibility
    |--------------------------------------------------------------------------
    |
    | Global a11y defaults. `announce_error` controls whether form controls
    | wrap their error message in an aria-live="polite" region so screen
    | readers announce it as it appears. Turn it off app-wide when your app
    | runs its own error live-region and would otherwise double-announce; a
    | per-control `:announce-error` still overrides this default.
    |
    */
    'a11y' => [
        'announce_error' => EnvValue::get('WIREKIT_ANNOUNCE_ERROR', true),

        // Give each form control a page-unique DOM id even when several share a
        // `name` (a create + an edit form, a filter bar + a modal, a repeater row).
        // The first occurrence keeps the clean derived id; later collisions get a
        // -2/-3 suffix, so `label[for]` and `aria-describedby` always resolve to
        // the right control. Set false to restore the pre-2.20 verbatim behavior.
        'dedupe_ids' => EnvValue::get('WIREKIT_DEDUPE_IDS', true),

        // Motion is decided by the operating system unless your application
        // states otherwise. Set `data-reduce-motion` on <html> to override it:
        //
        //   reduce          reduce motion whatever the OS says
        //   no-preference   do not reduce, even though the OS asks — for someone
        //                   who set the OS flag for an unrelated reason
        //   attribute absent  follow the OS (the default)
        //
        // The middle state is why an attribute exists at all: a media query can
        // express two states and an application needs three. Both halves of the
        // library read the same attribute — the stylesheet for transitions, the
        // Alpine components for the decisions CSS cannot make (stopping an
        // auto-advance, revealing a streamed buffer at once) — so they cannot
        // disagree on the same page.
        //
        // This is a record, not a switch: changing it changes nothing. Nothing reads
        // this key, not a component, not a class and not the JavaScript. Both halves
        // carry the name literally, the stylesheet in its selectors and
        // `resources/js/utils/motion.js` in its MOTION_ATTRIBUTE constant, and there
        // is no .env variable for it.
        //
        // It is here because the value is worth knowing: writing your own
        // reduced-motion rules means matching this attribute, and reading it here
        // beats searching a minified bundle.
        //
        // It is not configurable because `[data-reduce-motion]` is a structural
        // selector, so no CSS variable can parameterize it. A configurable name would
        // mean compiling the stylesheet yourself instead of using the prebuilt one.
        'motion_attribute' => 'data-reduce-motion',

        // The attribute an increased-contrast preference is expressed with, and like the
        // one above this is a record of what the stylesheet carries rather than a switch:
        // `dist/wirekit.css` names it literally in its selectors, so changing this string
        // changes nothing. It is here to be read.
        //
        // Three states, because two of them cannot be written as a media query:
        //   data-contrast="more"           an explicit request — wins over the OS setting
        //   data-contrast="no-preference"  an explicit refusal — also wins over the OS
        //   (absent)                       follow `prefers-contrast`
        //
        // What it affects is the muted end of the palette: helper text, placeholders and
        // borders — the values a reader with low vision loses first. Set it on <html> from
        // your own preference UI, the same way you set `.dark`.
        'contrast_attribute' => 'data-contrast',

        /*
         * The third preference, and the one that is a custom property rather than an
         * attribute — because it carries a number, not a state. Motion and contrast each
         * have three named positions; type size is a factor, and an application setting
         * `1.25` should not have to pick from a list somebody else guessed at.
         *
         * Set it on the root element and the whole ramp moves together:
         *
         *     <html style="--font-scale-wk: 1.25">
         *
         * Like its two siblings, this key is a record of the name the shipped stylesheet
         * carries, not a switch that renames it: the stylesheet reads `--font-scale-wk`
         * whatever the key says, so the two name the same property.
         */
        'font_scale_property' => '--font-scale-wk',
    ],

    /*
     * Prop defaults and class overrides, one entry per component.
     *
     * A key with a dot names a sub-component ('card.header', 'dropdown.panel'), and under that
     * key only `classes` is read. A sub-component's prop default is read through the dotted
     * path, `config('wirekit.components.dropdown.panel.width')`, one segment at a time, so it
     * belongs nested under its parent:
     *
     *     'dropdown' => ['panel' => ['width' => 'trigger']],
     *
     * A prop written under 'dropdown.panel' is never read. `WireKit::defaults()` takes either
     * form and writes each value where it is read.
     */
    'components' => [
        // Form components
        'button' => ['intent' => 'primary', 'surface' => 'filled', 'size' => 'md'],
        'swap' => ['effect' => 'fade'],
        'theme-controller' => ['variant' => 'button', 'size' => 'md', 'surface' => 'filled'],
        'fab' => ['position' => 'end'],
        'fab.button' => [],
        'button.group' => [],
        // `format-hint`: a date or date-and-time field says so when the browser writes dates in a
        // different order than the page, with a worked example. `true` turns it on for every
        // such field, and a field can still pass its own `format-hint`.
        'input' => ['size' => 'md', 'format-hint' => false],
        'label' => [],
        // `lazy`: a select carries its placeholder and chosen option until it is first used, and the
        // rest of its options wait in a template after it. A field whose value only the browser
        // knows, or that the browser may fill in, builds its list with the page.
        'select' => ['size' => 'md', 'lazy' => false],
        'textarea' => ['size' => 'md', 'rows' => 3],
        // The editor engine is a peer dependency (Tiptap recommended: install
        // @tiptap/core + @tiptap/starter-kit and expose window.wirekitEditor — the
        // legacy window.tiptapEditor name still works as a deprecated alias).
        // `extensions` is an optional list of name hints forwarded to your factory;
        // the factory owns the real extension set (see docs/components/editor.md). It
        // defaults to an empty array so a factory that naively spreads it can't throw on a
        // bare string — set your own hints here only if your factory reads them.
        'editor' => ['extensions' => [], 'format' => 'html', 'toolbar' => 'basic', 'size' => 'md'],
        'editor.toolbar' => [],

        // Display components
        'badge' => ['intent' => 'neutral', 'size' => 'md', 'surface' => 'soft'],
        'step-marker' => ['intent' => 'neutral', 'size' => 'md'],
        // `open`: whether a collapsible card starts open where the call does not say. Open unless set to
        // false here; a fold the reader made on an earlier visit, kept with `persist`, wins over it.
        'card' => ['variant' => 'outlined', 'open' => true],
        'card.header' => [],
        'card.body' => [],
        'card.footer' => [],
        'avatar' => ['size' => 'md', 'shape' => 'circle', 'status-variant' => 'dot'],
        'avatar.group' => [],
        'flag' => ['size' => 'md', 'shape' => 'rect'],
        // `toast-when-hidden`: every alert a render adds out of view shows as a toast as well; see
        // the alert's `toast-when-hidden`.
        'alert' => ['variant' => 'info', 'toast-when-hidden' => false],
        'toggle' => ['size' => 'md'],
        'checkbox' => ['size' => 'md', 'variant' => 'default'],
        'radio' => ['size' => 'md', 'variant' => 'default'],
        'field' => [],
        'field.set' => [],
        'field.legend' => [],
        // `required-note`: every form says at its start what the asterisk of a required field
        // means (`form.required-note`), and a form can still pass its own `required-note`.
        'form' => ['required-note' => false],
        'form.required-note' => [],

        // Data display components
        // A sub-component's own options live nested, not under its flat dotted name.
        // `config()` walks the segments, so a leaf under the literal key `'table.head'` is
        // never reached — it reads as declared and resolves to the caller's default forever.
        // The flat entries below stay as the catalog of sub-components; the values go here.
        'table' => [
            'striped' => false,
            'hoverable' => false,
            'compact' => false,
            'responsive' => true,
            'sticky-header-max' => '24rem',
            'head' => ['variant' => 'filled'],
        ],
        'table.head' => [],
        'table.body' => [],
        'table.foot' => [],
        'table.row' => [],
        'table.th' => [],
        'table.td' => [],
        'pagination' => ['variant' => 'full', 'justify' => 'between'],
        'empty-state' => ['variant' => 'default'],
        'progress' => ['variant' => 'primary', 'size' => 'md', 'circle-size' => 'md'],
        'usage-meter' => ['warn' => 0.8, 'danger' => 1.0],
        // The colors a chart's series take: 'semantic' (the accent, the state colors and three
        // further accents) or 'categorical' (eight pastels from the `--color-wk-chart-*` tokens,
        // each a fill and an edge). A chart's own `palette` prop wins.
        'chart' => ['palette' => 'semantic'],
        // The two string defaults are null on purpose. A literal here wins over the
        // component's `__()` fallback — `config(key, default)` never reaches its second
        // argument once the key exists — so an English word in this file silently made
        // the catalog unreachable for every application that did not override it.
        // `lazy`: the panel that adds and edits a filter waits out of the page until it first opens.
        // Off by default.
        'filter-builder' => ['searchable' => false, 'search-placeholder' => null, 'search-debounce' => 300, 'add-label' => null, 'lazy' => false],
        'status-matrix' => ['cell-type' => 'status', 'legend' => true],
        // `trigger`: how a center without one opens, `bell`, the icon button, `row`, an entry in
        // the look of a sidebar item, for a center that stands among a sidebar's entries, or `rail`,
        // an entry of an app rail.
        // `lazy`: the panel waits out of the page until the pointer or the focus reaches the
        // trigger, or the panel opens. Off by default.
        'notification-center' => ['group-by' => 'none', 'filters' => false, 'trigger' => 'bell', 'lazy' => false],
        'data-table' => ['density' => 'comfortable', 'selectable' => false, 'searchable' => false, 'search-debounce' => 300, 'sticky-column' => false],
        'event-calendar' => ['view' => 'month', 'week-starts-on' => 1],
        // A question before a link takes the reader to another site. `trusted`: hosts that never
        // ask, each as it is or `*.example.com` for every host under a domain and the domain
        // itself; the page's own host never asks. `remember`: where a host the reader chose not to
        // be warned about again is kept, `browser` or `none`.
        'external-link-question' => ['trusted' => [], 'remember' => 'browser'],
        // A captcha whose token reaches a Livewire property. `provider`: `turnstile` (Cloudflare)
        // or `altcha` (a proof of work the application serves itself). The script of each loads
        // from its address the first time a captcha needs it. Cloudflare asks that Turnstile's
        // `api.js` be loaded from its own address, never copied or cached; ALTCHA's can be a copy
        // the application serves. `defer`: load nothing from the provider until the reader uses
        // the form around a captcha; a captcha's own `defer` prop wins. `altcha.integrity`: the hash
        // ALTCHA's script must match, `sha384-…`; null gives the hash of the default file while
        // `script` is the default address, so a copy of your own names its own hash here.
        'captcha' => [
            'provider' => 'turnstile',
            'defer' => false,
            'turnstile' => ['script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'],
            'altcha' => ['script' => 'https://unpkg.com/altcha@3.5.0/dist/main/altcha.min.js', 'integrity' => null],
        ],
        // The first day of the week, 0 (Sunday) to 6 (Saturday); null follows the application's
        // locale. A calendar's own `week-starts-on` prop wins.
        'calendar' => ['week-starts-on' => 1],
        // What a map loads when it sets no `style-url` of its own: `maplibre.style-url` is the style
        // a MapLibre map loads, `leaflet.style-url` the tiles a Leaflet map draws, and
        // `leaflet.attribution` the credit shown beside those tiles. Point them at your own server
        // and every map of the application loads from it. Left null, a MapLibre map loads
        // MapLibre's demo style, its tiles and its fonts from demotiles.maplibre.org, which
        // receives each visitor's IP address, and a Leaflet map draws no tiles. A map that sets
        // its own `style-url` keeps it and shows only its own `attribution`.
        'map' => [
            'provider' => 'maplibre',
            'zoom' => 2,
            'highlight' => 'ring',
            'highlight-color' => 'accent',
            'reduced-data' => 'respect',
            'maplibre' => ['style-url' => null],
            'leaflet' => ['style-url' => null, 'attribution' => null],
        ],
        'stat' => ['animate' => false],

        // Layout primitives. These read a config default but were absent from the
        // stub, so the surface they expose was invisible to anyone reading their
        // own published file. Values here mirror the in-Blade fallback
        // exactly — declaring them changes nothing, it only makes them settable.
        'bento-grid' => ['gap' => 'md'],
        'brand-bar' => ['max' => 'xl'],
        'container' => ['max' => 'xl', 'padding' => 'md'],
        'feature-grid' => ['cols' => '1 sm:2 lg:3'],
        'footer' => ['max' => 'xl'],
        'grid' => ['cols' => 1, 'gap' => 'md'],
        'main' => ['padding' => 'lg', 'max' => '2xl'],
        'row' => ['gap' => 'md'],
        'section' => ['padding' => 'xl'],
        'stack' => ['gap' => 'md'],

        // Display components in the same position.
        'message' => ['actions-reveal' => 'hover'],
        'radial-progress' => ['size' => 'md', 'intent' => 'primary'],

        // Region labels — the accessible name of each group. Null keeps the
        // translated default (via __()); set one here to name the region once
        // app-wide instead of repeating `label` on every instance.
        'faq' => ['label' => null, 'size' => 'lg', 'variant' => 'flush'],
        'pricing-table' => ['label' => null],
        'testimonial-grid' => ['label' => null],
        'attachment-group' => ['label' => null],
        'skeleton' => ['animation' => 'shimmer'],
        'spinner' => ['size' => 'md', 'intent' => null],
        'assistant-message' => ['announce' => 'sentence'],
        'conversation' => ['max-height' => '24rem'],
        'scroll-area' => ['fade' => false],
        'shimmer' => ['active' => true, 'duration' => null],

        // Overlay components
        // `lazy`: the panel waits out of the page until the pointer or the focus reaches the
        // trigger, or the menu opens. Off by default.
        'dropdown' => ['placement' => 'bottom-start', 'offset' => 8, 'lazy' => false, 'panel' => ['width' => 'auto']],
        'dropdown.panel' => [],
        'dropdown.item' => [],
        'dropdown.checkbox-item' => [],
        'dropdown.radio-item' => [],
        // `shared`: a tooltip of words alone draws into one panel the page's tooltips share rather
        // than carrying a panel of its own in its markup, which a form with help on every label
        // repeats for every field. Its words stand once, in the element its trigger is described by.
        // A `text` with `truncate="tooltip"` shows its whole text in that panel as well.
        // `lazy`: a tooltip with a panel of its own keeps the panel out of the page until it first
        // shows, and its trigger is described from the start by its words, hidden beside it. Off by
        // default.
        'tooltip' => ['placement' => 'top', 'offset' => 6, 'delay-show' => 300, 'delay-hide' => 100, 'shared' => false, 'lazy' => false],
        // `lazy` on modal, drawer and alert-dialog: the panel waits out of the page until it first
        // opens. Off by default.
        'modal' => ['size' => 'md', 'dismissible' => true, 'confirm-discard' => true, 'confirm-shortcut' => true, 'lazy' => false],
        'drawer' => ['position' => 'end', 'size' => 'md', 'dismissible' => true, 'confirm-discard' => true, 'lazy' => false],
        // `placeholder` is null rather than a literal so the component keeps resolving
        // its own translated default; the hotkey is app-wide by nature.
        // `lazy`: the palette waits out of the page until it first opens. Off by default.
        'command-palette' => ['hotkey' => 'cmd+k', 'placeholder' => null, 'lazy' => false],

        // Navigation components
        'tabs' => ['variant' => 'underline', 'findable' => false],
        // `truncate-current`: the current page's step keeps to one line and a long title is cut with
        // an ellipsis, `true`, `false` or `tooltip`, for an application whose pages repeat their
        // title in a heading below the trail. Off by default.
        'breadcrumb' => ['separator' => 'chevron', 'truncate-current' => false],
        'link' => ['variant' => 'default', 'underline' => 'always'],
        // `item.open`, `collapsible.open` and `sidebar.collapsible.open`: whether a box starts open where the
        // call does not say. Open unless set to false here. An accordion takes it in `multiple` mode only,
        // since in `single` mode one panel is open at a time and a default cannot say which.
        'accordion' => ['mode' => 'single', 'variant' => 'bordered', 'size' => 'md', 'findable' => true, 'animate' => true, 'item' => ['open' => true]],
        'accordion.item' => [],
        'collapsible' => ['findable' => true, 'open' => true],
        // `item.shared-tooltip`: whether the tooltip a row of a sidebar that can collapse wears draws
        // into the panel the page's tooltips share, without changing any other tooltip. null follows
        // `tooltip.shared`. A row's tooltip is its name alone, so a row always shares when asked.
        // `collapsible.lazy` and `group.lazy`: whether a section or a folding group the server draws
        // closed builds its entries in the browser the first time they are needed, instead of with
        // the page.
        'sidebar' => ['collapsible' => ['open' => true, 'lazy' => false], 'group' => ['lazy' => false], 'item' => ['shared-tooltip' => null]],
        'sidebar.group' => [],
        'sidebar.item' => [],
        'stepper' => ['orientation' => 'horizontal'],
        'wizard' => ['orientation' => 'horizontal'],

        // Advanced form components
        // No 'format' key: date-picker renders a native <input type="date">, whose
        // displayed format is the viewer's locale by specification and is not settable
        // by the page. The key shipped for a while and could never have had an effect.
        // `format-hint`: the same as on 'input', for every date picker.
        // `lazy` on date-picker, time-picker and datetime-picker: in popover mode, the dialog waits out
        // of the page until it first opens. Off by default.
        'date-picker' => ['size' => 'md', 'format-hint' => false, 'lazy' => false],
        'file-upload' => ['size' => 'md', 'multiple' => false, 'upload-separately' => false, 'accept' => null, 'capture' => null],
        // `placement`: where the options panel opens, any placement `dropdown` takes. `panel-width`:
        // `trigger` matches the field, `auto` fits the widest option, or a CSS length such as 20rem.
        // `lazy`: the list waits out of the page until the pointer or the focus reaches the field,
        // or the list opens. Off by default.
        'combobox' => ['size' => 'md', 'placeholder' => null, 'placement' => 'bottom-start', 'panel-width' => 'trigger', 'search-min-length' => 2, 'search-debounce' => 300, 'lazy' => false],
        // `lazy`: the list waits out of the page until the pointer or the focus reaches the field,
        // or the list opens. The list layout has none to hold back. Off by default.
        'multi-select' => ['placeholder' => null, 'placement' => 'bottom-start', 'panel-width' => 'trigger', 'search-min-length' => 2, 'search-debounce' => 300, 'lazy' => false],
        'otp-input' => ['length' => 6, 'masked' => false, 'justify' => 'start', 'size' => 'md'],
        // `placeholder` is null rather than a literal so the component keeps resolving its
        // own translated default; set a string here to override it in every locale at once.
        'tags-input' => ['max-tags' => null, 'placeholder' => null],
        'slider' => ['size' => 'md', 'min' => 0, 'max' => 100, 'step' => 1],
        'range-slider' => ['show_values' => true, 'min' => 0, 'max' => 100, 'step' => 1],
        // `lazy`: the panel waits out of the page until the pointer or the focus reaches the picker,
        // or the panel opens. Off by default.
        'color-picker' => ['size' => 'md', 'format' => 'hex', 'native-on-mobile' => false, 'lazy' => false],
        // `stepper-surface`: the surface of the − and + of `stepper="buttons"`, `outline`, `soft`,
        // `filled` or `ghost`. `truncate`: whether `layout="compact"` cuts the name and the line
        // under it to one line each (`true`) or lets them wrap (`false`). `remove-at-min`: whether −
        // at the smallest quantity takes the line out. `confirm-remove`: whether taking a line out
        // asks first, from the remove control and from that −.
        'cart-item' => ['min' => 1, 'size' => 'lg', 'stepper-surface' => 'outline', 'truncate' => true, 'remove-at-min' => true, 'confirm-remove' => true],
        'number-input' => ['size' => 'md', 'step' => 1],
        'password-input' => ['size' => 'md', 'toggle' => true, 'strength-meter' => false],
        'phone' => ['country' => 'DE', 'size' => 'md'],
        'time-picker' => ['size' => 'md', 'lazy' => false],
        'datetime-picker' => ['lazy' => false],

        // Additional components
        'navbar' => ['variant' => 'default', 'max' => 'xl', 'sticky' => false],
        'rating' => ['size' => 'md', 'max' => 5],
        'callout' => ['variant' => 'info'],
        'data-list' => ['layout' => 'horizontal'],
        // `outline` or `ghost`, for an item that stands alone and for an `item.group`.
        'item' => ['surface' => 'outline'],
        // `auto` takes a family's published stylesheet where it exists and the package route otherwise;
        // `package` always takes the route, which answers a font with `Access-Control-Allow-Origin`. A
        // host that renders content into a document with an opaque origin, a frame with `sandbox` and
        // no `allow-same-origin`, sets `package` for that request, and every `<x-wirekit::fonts>` in
        // the content follows.
        'fonts' => ['source' => 'auto'],
        'segmented-control' => ['size' => 'md'],
        // `lazy`: the panel waits out of the page until the pointer or the focus reaches the
        // trigger, or the popover opens. Off by default.
        'popover' => ['placement' => 'bottom', 'offset' => 8, 'lazy' => false],
        // `lazy`: the menu waits out of the page until it first opens. Off by default.
        'context-menu' => ['lazy' => false],
        // `lazy`: each menu waits out of the page until it first opens. Off by default.
        'menubar' => ['lazy' => false],
        // `lazy`: each panel waits out of the page until it first opens. Off by default.
        'navigation-menu' => ['lazy' => false],
        // `lazy`: the card waits out of the page until it first shows. Off by default.
        'hover-card' => ['lazy' => false],
        // `lazy`: the tour's overlay waits out of the page until the tour first starts. Off by default.
        'tour' => ['lazy' => false],
        // `lazy`: the viewer, its slides and controls, waits out of the page until it first opens.
        // Off by default.
        'lightbox' => ['lazy' => false],

        // Scope switcher — the breadcrumb control that changes which team / server / site
        // the page is about. `client_filter_max` is a warning threshold, not a limit: the
        // filter is client-side, so past a few hundred rows the whole list is being shipped
        // to filter a handful of them, and the component says so in debug rather than
        // getting slower without a word.
        'scope-switcher' => [
            'placement' => 'bottom-start',
            'offset' => 8,
            'width' => '20rem',
            'list_max_height' => '22rem',
            'prefetch_on_hover' => true,
            'client_filter_max' => 300,
        ],
        'scroll-to-top' => ['size' => 'md'],
        'alert-dialog' => ['dismissible' => false, 'close-on-confirm' => false, 'confirm-shortcut' => true, 'lazy' => false],
        'toast-region' => ['position' => 'top-end', 'duration' => 5000, 'max' => 5],

        // Activity-row kind → dot-color token map. Merged over the
        // component's built-in defaults (commit / merge / deploy / comment /
        // system / user); add your own kinds here, e.g.
        // 'release' => 'var(--color-wk-warning)'.
        'activity-row' => ['kinds' => []],
        'price' => ['size' => 'md'],
        'swatch' => ['size' => 'md', 'shape' => 'circle'],
        // `labels`: 'hidden' (when null) keeps each name for assistive technology, 'below' shows it.
        'swatch-group' => ['size' => 'md', 'shape' => 'circle', 'labels' => null],
        'ticker' => ['size' => 'md'],

        // Feature card icon-chip tone + size
        'feature' => ['tone' => 'accent', 'size' => 'md'],

        // Reveal animation wrapper — defaults for `<x-wirekit::reveal>`
        'reveal' => [
            'preset' => 'fade-in',
            'trigger' => 'viewport',
            'duration' => 'normal',
            'once' => true,
            'threshold' => 0.4,
            'delay' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Flags
    |--------------------------------------------------------------------------
    |
    | The artwork for <x-wirekit::flag> ships with WireKit, in its own
    | resources/flags, so nothing needs installing and this stays unset for
    | almost everybody. Set `path` to use a copy kept somewhere else instead,
    | such as a checkout next to the application or a test fixture. A relative
    | path is resolved against the application's base path.
    |
    | Setting it to a directory that holds no flags.json is the one way to make
    | every flag draw its placeholder, so a wrong value here is visible rather
    | than silent: WireKit logs one warning naming this setting.
    |
    */

    'flags' => [
        'path' => EnvValue::get('WIREKIT_FLAGS_PATH'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Icon Configuration
    |--------------------------------------------------------------------------
    |
    | WireKit uses a shared semantic icon vocabulary (e.g. 'close', 'search',
    | 'chevron-down') resolved via presets to actual Blade Icon identifiers.
    | `php artisan wirekit:icons` prints the set your configured presets provide.
    |
    | Available built-in presets:
    |   'heroicons'           — base, blade-ui-kit/blade-heroicons (~316 icons, Mini style)
    |   'heroicons-app'       — stackable extension, empty: all four base presets
    |                           carry its words, so it adds nothing. The name
    |                           resolves so a config that lists it keeps booting.
    |   'heroicons-marketing' — stackable extension with marketing/landing aliases
    |                           (sparkle, cursor-arrow-rays, cube-transparent, pulse, …)
    |   'lucide'              — mallardduck/blade-lucide-icons (~1,500 icons)
    |   'phosphor'            — codeat3/blade-phosphor-icons (~9,000 icons)
    |   'tabler'              — secondnetwork/blade-tabler-icons (~7,200 icons)
    |
    | You can also provide a fully qualified class name implementing
    | \Pushery\WireKit\Contracts\IconPreset for custom icon sets.
    |
    | Install your chosen icon set separately:
    |   composer require blade-ui-kit/blade-icons blade-ui-kit/blade-heroicons
    |
    | Stacking presets (opt-in):
    |   To compose multiple presets, use 'presets' instead of 'preset'. Later
    |   entries override earlier ones; developer 'aliases' override all presets.
    |
    |   'presets' => ['heroicons', 'heroicons-marketing'],
    |
    |   The extension preset above resolves to heroicons glyphs, so it needs
    |   blade-ui-kit/blade-heroicons installed — stacking it onto a lucide,
    |   phosphor or tabler set gives you names that resolve to an icon that set
    |   does not carry, and the failure lands at render time rather than at
    |   boot. On those sets, define the names you want under 'aliases' below,
    |   pointing at glyphs your own package provides.
    |
    */

    'icons' => [
        // Active icon preset (default: heroicons). Use 'presets' (plural) to
        // stack multiple presets — see the comment block above.
        'preset' => 'heroicons',

        // Stack extra presets. The one below is heroicons-based and needs
        // blade-heroicons installed — see the note in the comment block above
        // before stacking it onto lucide, phosphor or tabler.
        //
        // `php artisan wirekit:doctor` now answers this for your installation: it
        // names any configured preset whose package is absent, and it names the
        // config entry rather than the package, because two presets can need the
        // same one. Worth running after changing the line below. A preset whose
        // package is missing decides by `validation.throw_on_invalid`: by default
        // an HTTP request renders the icon placeholder and logs which package to
        // install, while a console or test run throws.
        // 'presets' => ['heroicons', 'heroicons-marketing'],

        // Override individual aliases (optional).
        // Overrides every preset for the specified aliases.
        // Useful when you prefer a specific icon from a different set.
        'aliases' => [
            // 'close' => 'lucide-x',
        ],

        // Draw the glyphs the kit repeats in every instance once per page. The
        // question mark of a field's help, the check and the dash of a checkbox,
        // the arrows of a select and a folding card and the spinner of a busy
        // button are each written once as a symbol by @wirekitScripts, and every
        // instance points there instead of carrying the whole drawing. Every page
        // that renders these components needs @wirekitScripts while this is on:
        // without it the glyphs have no symbol to point at.
        'sprite' => EnvValue::get('WIREKIT_ICON_SPRITE', false),

        // Draw the named icon of a navigation row once per page as well. A sidebar
        // or an app rail names a few icons in many rows, `icon="home"`, and each row
        // carries the whole drawing of its icon. With this on, @wirekitScripts writes
        // each icon the rows above it named once as a symbol, and every such row
        // points there. A row after the directive, or in a Livewire update, draws
        // its icon whole. Every page needs @wirekitScripts while this is on, as for
        // the glyphs above.
        'navigation_sprite' => EnvValue::get('WIREKIT_ICON_NAVIGATION_SPRITE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fonts
    |--------------------------------------------------------------------------
    |
    | Pick a bundled family per category, or null to keep the system stack — the
    | default, which loads zero font files. Every family is bundled locally
    | (GDPR-compliant): nothing is ever fetched from an external host.
    |
    | Run `php artisan wirekit:publish-fonts` after changing one, and
    | `php artisan wirekit:fonts` to print the families your installation has.
    |
    | Available sans families:
    |   'roboto', 'open-sans', 'lato', 'inter', 'montserrat',
    |   'ibm-plex-sans', 'noto-sans', 'nunito-sans', 'dm-sans',
    |   'vt323'
    |
    | Available serif families:
    |   'playfair-display', 'lora', 'merriweather', 'ibm-plex-serif',
    |   'noto-serif'
    |
    | Available mono families:
    |   'ibm-plex-mono', 'roboto-mono', 'source-code-pro',
    |   'jetbrains-mono', 'space-mono', 'google-sans-code'
    |
    | 'display' is the `font-display` every bundled @font-face is served with.
    |
    |   'swap'     (default) — text is readable immediately in a fallback face
    |                          and swaps to the web font when it arrives. Every
    |                          bundled family ships a metric-matched fallback,
    |                          so that swap does not move the layout.
    |   'optional'           — the browser may skip the web font entirely on a
    |                          slow connection. It removes the swap by removing
    |                          the font: some readers never see your brand face.
    |                          That is a real trade and it is yours to make, not
    |                          the library's.
    |   'block' / 'fallback' / 'auto' — the remaining CSS values, unchanged.
    |
    | this one is A switch, and it reaches every path WireKit writes: the
    | package route substitutes it while serving, and `wirekit:publish-fonts`
    | writes it into the published copy. The one path it cannot reach is a raw
    | `vendor:publish --tag=wirekit-fonts`, which is a plain file copy the
    | framework performs — those files keep whatever the package shipped. That
    | gap is reported rather than left silent: the <x-wirekit::fonts> component
    | emits an inert HTML comment naming the file, and `wirekit:verify` fails
    | its font check. An interface that looks like an interface and is not is
    | worse than having none, so this one says when it did not reach.
    |
    */

    'fonts' => [
        'sans' => 'inter',
        'serif' => null,
        'mono' => null,

        'display' => 'swap',

        // Families a page picks at runtime, per shop or per tenant, through the `sans`, `serif`
        // and `mono` props of `<x-wirekit::fonts>`. `wirekit:publish-fonts` publishes them beside
        // the three above and `--prune` keeps them, so such a page loads a static file with its
        // preload rather than the package route. Keys as `php artisan wirekit:fonts` lists them.
        'publish' => [],

        /*
        |----------------------------------------------------------------------
        | Metric-matched fallbacks for your fonts
        |----------------------------------------------------------------------
        |
        | Every bundled family ships with a second `@font-face` that registers a
        | local system font under its own name and overrides its metrics to match.
        | Text painted before the swap then occupies the same box as text painted
        | after it, and there is nothing left to shift.
        |
        | That stops at the bundle. A self-hosted font of your own gets nothing —
        | which is exactly the setup the `null` values above are for. Declare it
        | here and WireKit emits the same kind of face for it:
        |
        |     'fallbacks' => [
        |         'Your Family' => [
        |             'local' => ['Arial', 'Helvetica Neue', 'Liberation Sans'],
        |             'sizeAdjust' => '___%',      // measure these four
        |             'ascentOverride' => '___%',  // they are specific to your
        |             'descentOverride' => '___%', // font file, and no other
        |             'lineGapOverride' => '___%', // family's numbers will do
        |         ],
        |     ],
        |
        | Then reference `'Your Family Fallback'` after your family in the font
        | stack — that name is what this creates.
        |
        | The placeholders are deliberate. Real-looking numbers invite copying, and
        | another family's metrics pasted for your own close only part of the gap
        | they appear to close. Values that look measured and are not are worse
        | than a blank, because a blank cannot be pasted.
        |
        | Measure the four values. Do not estimate them. A guessed `size-adjust`
        | moves the layout in the other direction and looks deliberate while doing
        | it, which is worse than leaving the whole thing alone. The method, and
        | the two things that are easy to get wrong about it, are on the Fonts
        | component page under "Matching a font you host yourself".
        |
        | Empty by default: a font nobody declared is a font nobody measured.
        */
        'fallbacks' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Chart Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the chart library used by <x-wirekit-chart>.
    | Set to null to disable chart support entirely (default).
    |
    | Available adapters:
    |   'chartjs'    — Chart.js (MIT, ~60KB, requires npm install chart.js)
    |   'apexcharts' — ApexCharts (not MIT — see apex_license below)
    |
    | You can also provide a fully qualified class name implementing
    | \Pushery\WireKit\Contracts\ChartAdapter for custom chart libraries.
    |
    | Note: Chart.js must be installed separately by the developer:
    |   npm install chart.js
    |
    | And imported in your app.js:
    |   import { Chart, registerables } from 'chart.js';
    |   Chart.register(...registerables);
    |
    | apex_license records which ApexCharts tier you are on: 'community',
    | 'commercial' or 'oem'. It changes nothing at runtime — it is a declaration,
    | read only by `wirekit:doctor`, which reminds you that ApexCharts is not MIT.
    |
    | The key is listed here because the doctor tells you to set it in this file,
    | and an instruction that points at a key the shipped file does not contain
    | is one a reader cannot follow.
    |
    | Declaring 'community' does not stop the reminder, and that is deliberate:
    | the $2M USD revenue threshold is a continuing condition rather than an
    | install step, so a project passes it without any file here changing.
    |
    */

    'charts' => [
        'library' => null, // null = disabled, 'chartjs' = Chart.js, 'apexcharts' = ApexCharts
        'apex_license' => null, // null | 'community' | 'commercial' | 'oem' — declaration only
    ],

    /*
    |--------------------------------------------------------------------------
    | Sign-in buttons
    |--------------------------------------------------------------------------
    |
    | The logo a `sign-in-button` shows for each service, as a URL or a path
    | the page can load, such as '/images/sign-in/google.svg'. WireKit ships
    | none: Apple, Google, Meta and PayPal each ask for their own artwork from
    | their own brand pages, under their own terms, and Amazon for its own
    | button images. For Amazon the file is the whole button. The passkey icon
    | is the FIDO Alliance's, which it gives to sites that sign in with
    | passkeys under its usage agreement. A button whose service has no logo
    | here shows its words alone.
    |
    | Apple's logo takes the color of the button's words, so it can be given as
    | ['white' => '…', 'black' => '…']. An image can be given in one file per
    | pixel density, ['1x' => '…', '2x' => '…'], which Amazon's button needs to
    | stay sharp at its own size.
    |
    */

    'sign_in' => [
        'logos' => [
            'google' => null,
            'apple' => null,
            'facebook' => null,
            'paypal' => null,
            'amazon' => null,
            'passkey' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | JavaScript Bundle
    |--------------------------------------------------------------------------
    |
    | Choose which JavaScript bundle @wirekitScripts loads.
    |
    | 'full' — All Alpine components including overlays.
    |          Includes Floating UI + focus-trap, bundled.
    |          Current sizes: docs.wirekit.app/dependencies.
    |
    | 'core' — The chart and image-compare Alpine components, the chart-rows
    |          scope that writes the rows of a long chart table, the
    |          sticky-panel-shadows scope that shows a shadow at each edge a
    |          wide one continues past, the scopes of a toggle-button that
    |          flips itself, of the native-color readout beside a color field
    |          and of the date-range fields of a date picker, plus the
    |          directives the zero-JS form and disclosure primitives need.
    |          For projects that only use the form components, charts and the
    |          before/after slider. It installs the overlay root but registers no
    |          overlay component: `x-teleport` throws when its target is missing
    |          and takes the page down, where an unregistered component is merely
    |          inert.
    |          The sizes live at the address above rather than here:
    |          this file is copied into your application when you publish it,
    |          and a figure written into it would stay behind as the bundle
    |          changes.
    |
    | 'auto' — The shared runtime and the components a page starts, nothing
    |          else. Each component is an ES module of its own, and the
    |          response names the ones the page's markup uses, whether a
    |          WireKit component wrote them or the page did. Loaded before
    |          Livewire starts Alpine, as the other bundles are. Where a
    |          response is not rewritten, the page loads 'full' instead.
    |
    | 'csp'  — For a Content-Security-Policy without `script-src 'unsafe-eval'`.
    |
    |          Alpine's default build evaluates every directive by constructing
    |          a function at runtime, which such a policy blocks. Nothing throws
    |          when it does: a one-time-code field still accepts typing and
    |          simply stops advancing to the next box. This bundle is built
    |          against Alpine's CSP distribution, which parses and interprets
    |          expressions instead.
    |
    |          One difference matters: unlike 'full' and 'core', this bundle
    |          contains Alpine and starts it. Do not also load your own — two
    |          Alpines on a page is its own class of bug.
    |
    |          Every directive in the catalog runs under this bundle. An audit
    |          drives Alpine's own parser and evaluator over each one on every
    |          build, and the budget for failures is zero.
    |
    |          What it does not cover: Livewire brings its own directives and
    |          compiles them at runtime the same way. Livewire ships a CSP
    |          distribution for that — without it the page still needs
    |          'unsafe-eval', whichever WireKit bundle you load.
    |
    |          On a Livewire page this bundle's parser never runs, and the order
    |          is fixed by the tags rather than by the source: Livewire's script
    |          carries no `defer` and executes while the document is parsed,
    |          setting window.Alpine; this bundle is deferred and runs after. It
    |          then finds an Alpine already there, registers its components on
    |          that one, and never starts its own — the runtime says so in a
    |          console warning. So the choice downloads a second Alpine that
    |          never starts, and buys no CSP guarantee at all.
    |
    |          The lever on a Livewire page is Livewire's own: `csp_safe` in
    |          `config/livewire.php`, with `bundle` left at 'full'. This bundle
    |          is the answer for a page without Livewire, where it really is the
    |          Alpine that evaluates your expressions.
    |
    | An unrecognized value falls back to 'full' rather than to no script at all.
    |
    */

    'scripts' => [
        'bundle' => 'full', // 'full', 'core', 'auto' or 'csp'

        /*
         * Load the ApexCharts adapter alongside the bundle above.
         *
         * Turn this on if you use <x-wirekit::chart library="apexcharts">. It is off by
         * default so an app that draws no charts ships no chart code — but leaving it off
         * while using the component fails in a way that is easy to lose time to: the page
         * renders, the console says "wirekitApexChart is not defined", and only the chart
         * is missing. You still supply ApexCharts itself; this loads WireKit's glue for it.
         *
         * 'on-demand' loads it only where a chart drawn with ApexCharts starts: no page carries
         * its tag, the chart names it, and WireKit's script loads it then, after a
         * `wire:navigate` and in a lazy island as well.
         */
        'apex' => false, // false, true or 'on-demand'
    ],

    /*
    |--------------------------------------------------------------------------
    | Assets
    |--------------------------------------------------------------------------
    |
    | Middleware for the routes that serve WireKit's own CSS, JS and fonts
    | straight from the package (`/wirekit/wirekit.css` and its siblings).
    |
    | The default is none, and that is deliberate. Those handlers read a file
    | from the package directory — no session, no CSRF token, no auth, no model
    | binding. Putting them in `web` adds `StartSession`, which means a
    | session read and write for every stylesheet hit and, worse, a `Set-Cookie`
    | on a response that declares `public, max-age=31536000, immutable`. A shared
    | cache may keep that response for a year and hand it to the next visitor
    | with the cookie still attached. Most shared caches refuse a response
    | carrying `Set-Cookie` — but that is their default, configurable and
    | different per vendor, not a property of the response.
    |
    | Without the cookie the one-year directive is honest and a CDN can actually
    | serve these files, which is what it was written for.
    |
    | Set this only if your application needs its own middleware on them — a
    | security-header or HTTPS-enforcement layer you apply everywhere is the
    | realistic case. Both a string and a list are accepted. Anything that starts
    | a session brings the cookie back with it.
    |
    | `route_only` serves every file of the kit through these routes, also where
    | a copy is published to public/vendor/wirekit/. The web server answers a
    | published copy itself, so while a release rolls out over several servers,
    | one of the older release hands its own file to a page that names the new
    | one. The route keeps a file for a year only at the version its URL names.
    | With this on, wirekit:verify asks for no published copy, and its --fix
    | publishes none.
    |
    | The Liquid Glass extension stays a published copy: its own command,
    | wirekit:glass install, publishes it, the copy may carry your edits, and
    | the web server answers it from public/vendor/wirekit/glass/. That command
    | stays in the deploy.
    |
    */

    'assets' => [
        'middleware' => [],
        'route_only' => EnvValue::get('WIREKIT_ASSETS_ROUTE_ONLY', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Compact Classes
    |--------------------------------------------------------------------------
    |
    | Every component writes its look as Tailwind utilities, and on a page of
    | many components those class names are most of what the page weighs. A
    | Livewire component sends them again with every update.
    |
    | Turned on, the kit's views write each utility under a short name, and
    | @wirekitStyles links `wirekit-compact.css`, which declares every short
    | class with exactly the rules of its utility, in the same order. The page
    | looks the same and carries less than half of the class bytes.
    |
    | A class you put on a component keeps its name. While this is on, a
    | selector of your own that looks for one of the kit's utilities on its
    | elements finds nothing, and a utility of yours on a component element
    | wins over the kit's where both set the same property, as long as
    | @wirekitStyles stands before your application's stylesheet, where
    | wirekit:install puts it: both sheets write their utilities into the same
    | layer, so the later one wins. wirekit:doctor names every page that
    | loads them the other way round.
    |
    | The setting is read once per request and per queued job, so a middleware
    | may turn it on before the page renders.
    |
    */

    'styles' => [
        'compact' => EnvValue::get('WIREKIT_COMPACT_CLASSES', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Blaze
    |--------------------------------------------------------------------------
    |
    | With livewire/blaze installed, a switch here lets it compile a family of
    | WireKit's views into PHP functions, which skips most of the work Blade does
    | around every component a long table or a busy screen draws. `table` is the
    | cells of a table with their stand-ins, `text` the text component, `button`
    | the button and `icon` the icon; the table and its rows stay Blade
    | components. Each family renders the same markup as under Blade. Without
    | Blaze, or with a switch off, nothing changes. Clear the compiled views
    | (`php artisan view:clear`) after turning one on or off.
    |
    */

    'blaze' => [
        'table' => false,
        'text' => false,
        'button' => false,
        'icon' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Translations
    |--------------------------------------------------------------------------
    |
    | WireKit ships its own strings under the `wirekit::` key prefix, so "Map"
    | as a verb in your app and "Map" as a noun in a component are two strings.
    |
    | `legacy_key_bridge` keeps a translation you wrote before that prefix
    | existed working. If your catalog has `"Close"` and nothing says
    | `"wirekit::Close"`, your wording still applies. Turn it off to get the
    | package's own wording everywhere and opt into the namespaced keys at your
    | own pace: a common English word your application translates for its own
    | purposes then no longer changes what a WireKit component says.
    |
    */

    'translations' => [
        'legacy_key_bridge' => EnvValue::get('WIREKIT_LEGACY_TRANSLATION_KEYS', true),
    ],

];
