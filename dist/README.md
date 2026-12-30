# WireKit `dist/` bundles

WireKit ships the compiled artifacts below — every file in this
directory has a row. Pick the one that matches your runtime / loader
story.

Both numbers in the size column are written by the build, from the files
beside them. The **raw** figure is a byte count and is exact. The **gzip**
figure is approximate to about a kilobyte: gzip output depends on the zlib
build doing the compressing, so two machines measure the same file slightly
differently, and a number rewritten on every such difference would be a
number nobody could reproduce. Budget from it, do not diff against it.

| File | Format | Contents | Size (gzip ≈) | When to load |
|---|---|---|---|---|
| `wirekit.min.css` | CSS | The same stylesheet, minified. **This is what `@wirekitStyles` links** — a page that uses the directive ships this file and not the one below | 34 KB gzip (286 KB raw) | Always, and you get it automatically: `@wirekitStyles` emits the `<link>` for you |
| `wirekit-compact.css` | CSS | The Tailwind utilities the components write, each under a short name with exactly its utility's rules, for [compact classes](https://docs.wirekit.app/customization#compact-classes) | 21 KB gzip (156 KB raw) | Only with `wirekit.styles.compact` on, and then you get it automatically: `@wirekitStyles` links it after `wirekit.min.css` |
| `wirekit.css` | CSS | Design tokens (`--color-wk-*`, `--radius-wk-*`, …), shared utility classes, global keyframes — the readable reference for what a token means | 181 KB gzip (767 KB raw) | When you are reading or overriding tokens by hand, or bundling the stylesheet yourself. Budget from the minified row above, not this one — the difference is a factor of six |
| `wirekit.js` | IIFE | Every WireKit Alpine component (chart, dropdown, tooltip, modal, drawer, toast, …) registered as plugins. **Does NOT bundle Alpine itself.** | 220 KB gzip (768 KB raw) | When your app already runs Alpine and you register WireKit plugins yourself (the usual Laravel + Livewire setup) |
| `wirekit.core.js` | IIFE | Chart and image-compare components, the chart-rows scope that writes the rows of a long chart table and the sticky-panel-shadows scope that shows a shadow at each edge a wide one continues past, the wait for the ApexCharts adapter where it loads on demand, the scopes of a toggle-button that flips itself, of the native-color readout beside a color field and of the date-range fields of a date picker, plus the `x-wk-indeterminate`, `x-wk-grouped-digits`, `x-wk-findable`, `x-wk-focus-first` and `x-wk-focus-unit` directives the zero-JS form and disclosure primitives need, the `x-wk-ref` directive that files the ref a caller writes on a component under the caller's own component, the `x-wk-fit-text` directive that keeps a fitted text's copies in step with words a script writes, the memory for a field Livewire emptied after a successful action, the scroll inset that keeps a focused element clear of a bar pinned to an edge, the mark that keeps the focus ring on a radio the arrow keys reach in WebKit, `wirekit:focus-invalid`, which takes the focus to the first field a response rejected, `wirekit:focus`, which takes it to the element a response names, the server's state on a toggle, a checkbox or a radio that calls an action of its own once its request has ended, `data-wk-submit-once`, which holds a form without Livewire to one submission, the reason under a field the browser holds invalid, the list of a lazy select, the hint on a moment of a time window, the status region for an alert a Livewire render adds, and the light colors a dark page prints in — no overlay deps, no Floating-UI / focus-trap. Installs the empty overlay ROOT even so, because a missing teleport target throws and takes the page down where an unregistered component is merely inert | 25 KB gzip (78 KB raw) | When you only need `<x-wirekit-chart>` / `<x-wirekit::image-compare>` and want the smallest possible bundle |
| `wirekit-apex.js` | IIFE | ApexCharts adapter glue — does **NOT** contain ApexCharts itself (developer's separate npm install) | 21 KB gzip (64 KB raw) | When using `<x-wirekit-chart>` with `'charts.library' => 'apexcharts'` config |
| `wirekit-tiptap.js` | IIFE | Tiptap editor adapter glue (`wirekitEditor` factory) — does **NOT** contain Tiptap itself (developer's separate npm install) | 6 KB gzip (20 KB raw) | When using `<x-wirekit::editor>` alongside `wirekit.core.js` (the full bundle already includes the editor) |
| `wirekit-optimistic.js` | IIFE | Optimistic UI factory (`wirekitOptimistic`) — shows an action's result before the server has confirmed it, then confirms or rolls back | 4 KB gzip (9 KB raw) | When you want optimistic updates. **Deliberately not in any other bundle**: loading this file is how you opt into its announcement behavior, so apps that don't use it pay nothing. Load it alongside whichever bundle you already picked |
| `wirekit-theme.js` | IIFE | The head script `@wirekitThemeScript` renders — applies the reader's stored theme before the first paint | 1 KB gzip (1 KB raw) | Never by hand: `@wirekitThemeScript` writes it into the page, or loads this file when `wirekit.theme.script` is `external`, for a Content Security Policy that allows no inline script |
| `wirekit-alpine.js` | IIFE | Alpine.js core + every WireKit Alpine plugin + auto-`Alpine.start()`. **Self-contained drop-in.** | 239 KB gzip (821 KB raw) | When you want one bundle that gives you Alpine + every WireKit primitive in a single tag (docs site iframe srcdoc, isolated preview surfaces, sample landing pages) |
| `wirekit-alpine.csp.js` | IIFE | The same self-contained drop-in built against Alpine's CSP variant. It never CONSTRUCTS code, which is what `unsafe-eval` pays for — it still evaluates your directives, through a parser of its own that accepts a restricted grammar. Property reads, chains, index access, calls with arguments, object literals, ternaries and the usual operators are all inside it; a function expression, an arrow, `new`, `??` and optional chaining are not, and an expression it cannot parse is never evaluated and reports nothing | 243 KB gzip (838 KB raw) | When your Content-Security-Policy forbids `unsafe-eval`. Selected by config — `'scripts' => ['bundle' => 'csp']`, see the table below |
| `wirekit.esm.js` | ESM | Every WireKit Alpine component as an ES module. **Does NOT bundle Alpine itself.** Default export is an Alpine plugin — `Alpine.plugin(WireKit)` — and each factory is also a named export | 223 KB gzip (775 KB raw) | When you bundle WireKit yourself (Vite, Rollup, esbuild) and want tree-shaking or your own registration order. This one is an `import`, not a `<script src>` |
| `auto/` | ESM | The shared runtime, `wirekit.auto.js`, one module per Alpine component in `factories/`, the parts they share in `chunks/`, and `manifest.json` | Depends on the page: the runtime and the modules of the components it starts, about a third of `wirekit.js` on the documentation's own pages | Selected by config — `'scripts' => ['bundle' => 'auto']` — and loaded by `@wirekitScripts`, see the section below |

## Pick exactly one of `wirekit.js` OR `wirekit-alpine.js`

Loading both is survivable — `wirekit-alpine.js` sees the Alpine that is
already running, registers its components on THAT instance instead of
starting a second one, and logs a console warning naming the choice — but
developers should pick **one**, so that which Alpine build evaluates your
expressions is a decision rather than a load-order accident:

- **You already run Alpine** (Livewire 4 ships its own Alpine; existing
  Laravel apps register Alpine in `resources/js/app.js`) →
  load `wirekit.js`. WireKit's plugins register against your Alpine
  instance.

- **You want a self-contained drop** (preview iframe srcdocs, demo
  pages, third-party embeds) → load `wirekit-alpine.js`. It bundles
  Alpine + every plugin + auto-starts.

The `wirekit-alpine.js` bundle is built for one-tag drop-in scenarios
where the developer doesn't control the Alpine pipeline. Typical use
cases: preview iframes, embedded demo pages, third-party widgets, and
any context where you need every WireKit Alpine-driven primitive
(reading-progress, stat-animate, reveal, modal, drawer, ...) to
initialize without the developer first bootstrapping Alpine themselves.

## Loading via `@wirekitScripts` Blade directive

```blade
@wirekitStyles
@wirekitScripts {{-- Loads wirekit.js (full bundle) --}}
```

**The directive takes no bundle argument.** Which file it emits comes from
config, so you choose the bundle once per application rather than per
layout — publish the config with
`php artisan vendor:publish --tag=wirekit-config` and set:

```php
// config/wirekit.php
'scripts' => [
    'bundle' => 'core', // 'full' (default) | 'core' | 'auto' | 'csp'
],
```

| Value | File it emits |
|---|---|
| `full` | `wirekit.js` — the default; any unrecognized value falls back here |
| `core` | `wirekit.core.js` |
| `auto` | `auto/wirekit.auto.js` and the modules of the components the page starts, from `auto/factories/` (see below) |
| `csp` | `wirekit-alpine.csp.js` |

The directive's one optional argument is a Content-Security-Policy nonce
— `@wirekitScripts($nonce)` — which it puts on the `<script>` tag it
emits. Anything else in those parentheses is compiled into the tag's PHP
as an expression and breaks the page: `@wirekitScripts(bundle: 'core')`
is a PHP parse error on every request that renders the layout.

`wirekit-alpine.js` is the one bundle no config value selects, because it
brings its own Alpine and starting a second one alongside Livewire's is
never what a Laravel app wants. Load it with a hand-written tag, as under
"Loading without Blade" below.

The directive has automatic staleness detection: if the developer ran
`vendor:publish` and forgot to re-publish after a `composer update`,
the directive falls back to serving from the package's own dist/
directory, so you never accidentally serve a stale bundle.

### `auto`: only the components a page starts

`auto/` holds the shared runtime, `wirekit.auto.js`, one ES module per Alpine component in
`factories/`, the parts they share in `chunks/`, and `manifest.json`, which names the chunks
each module imports and carries a fingerprint of every file of the build. A published copy whose
manifest differs from the package's is not served: the modules then come from the package's own
route, like a stale copy of the other bundles. Under `'scripts' => ['bundle' => 'auto']`,
`@wirekitScripts` writes the tag of `wirekit.js` into a marked region, and once the response is
complete WireKit replaces that region with a module script that imports the runtime and the
modules of the components the page's markup starts, with a preload of each file they ask for. A
component that a later Livewire response adds loads its module before Alpine starts it. A
response nothing rewrites, outside the `web` middleware group for instance, keeps `wirekit.js`
and works as before.

## Loading without Blade

For non-Laravel developers or static-HTML preview surfaces, load the
file directly:

```html
<link rel="stylesheet" href="/path/to/dist/wirekit.min.css">
<script defer src="/path/to/dist/wirekit-alpine.js"></script>
```

Link the minified sheet, not `wirekit.css` — they carry the same rules
and the readable one is six times the weight, which is render-blocking
weight on every first page-view.

Every bundle you can put in a `<script src>` is an IIFE with no
module-loader requirement. `wirekit.esm.js` is the one exception — it is
an ES module and reaches the page through your own bundler, never
through a plain tag.

## Only the components your pages render

`wirekit.esm.js` exports every Alpine factory by name next to
`register(Alpine, { … })`, which installs the shared runtime and only
the factories you hand it; your bundler drops the rest. Which factories
a component needs, the ones of the components and partials it renders
included, is listed under `factories` for every component by
`php artisan wirekit:export-api-map`. The same path works with Alpine's
CSP build, `@alpinejs/csp` or Livewire's `livewire.csp.esm.js`. Both are
shown in
[Importing only the components you use](https://docs.wirekit.app/dependencies#importing-only-the-components-you-use).

## License notes

- `wirekit.js`, `wirekit.core.js`, `wirekit.esm.js`, `wirekit-alpine.js`,
  `wirekit-alpine.csp.js`, `wirekit-optimistic.js`, `wirekit-theme.js` and the per-page bundle
  in `auto/` (its runtime and every module in `factories/` and `chunks/`) — MIT (WireKit's code)
  bundled with **MIT** dependencies (`@floating-ui/dom`, `focus-trap`, `tabbable`,
  `@alpinejs/collapse`, plus Alpine.js in the two alpine bundles).
- `wirekit-apex.js` — MIT adapter glue only. ApexCharts itself is
  **NOT MIT** (Community License under $2M USD revenue, Commercial
  License above). Adapter does NOT contain ApexCharts code; developer
  installs it separately. See <https://docs.wirekit.app/components/chart>
  for the full license terms.
- `wirekit-tiptap.js` — MIT adapter glue only. Tiptap's core
  (`@tiptap/core`, `@tiptap/starter-kit`) is **MIT**; the optional
  Pro extensions (`@tiptap-pro/*`) are commercial. Adapter does NOT
  contain Tiptap code; developer installs it separately. See
  <https://docs.wirekit.app/components/editor> for the setup walk-through.
