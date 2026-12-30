<?php

declare(strict_types=1);

namespace Pushery\WireKit\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\View;
use Pushery\WireKit\Support\AlpineRegistrations;
use Pushery\WireKit\Support\BladeParser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Check every Alpine expression in an application's Blade templates against
 * Alpine's CSP grammar.
 *
 * ## Why an application needs this at all
 *
 * Under `script-src` without `'unsafe-eval'`, Alpine's CSP build does not
 * compile expressions — it interprets them with a tokenizer, a parser and an
 * AST evaluator. That grammar is narrower than JavaScript, and an expression
 * outside it is **never evaluated**, and the page looks correct while the
 * control is dead.
 *
 * It is not entirely silent: the CSP bundle emits `Alpine Expression Error` and
 * `CSP Parser Error` through console.error and console.warn, but only when the
 * expression is evaluated. A `wire:click` no test ever clicks stays silent, and
 * the page looks correct meanwhile, so a browser check catches this class
 * exactly when it operates the control rather than merely rendering the page.
 *
 * The static audit is the reliable half for that reason: it does not depend on
 * anyone having exercised the right control on the right page.
 *
 * ## Why the verdict comes from node
 *
 * The only correct oracle is Alpine's own parser. A list of forbidden patterns
 * would be a guess about that grammar, and the grammar is wider than it looks —
 * object literals, chains, ternaries and index access all parse, so reading an
 * expression and judging it by eye over-reports badly. This command finds the
 * expressions (it knows the view paths) and hands the verdict to the parser.
 *
 * The verdict shape is declared once, here, and every annotation refers to it: PHP
 * reads none of them, so separate copies could drift from what the bridge emits
 * without anything failing, and static analysis would then call a live branch
 * unreachable. `warnings` is optional because the branch reporting a syntax error returns before
 * a warning could exist.
 *
 * @phpstan-type CspVerdict array{ok: bool, error: string|null, globals: array<int, string>, warnings?: array<int, string>}
 */
#[AsCommand(name: 'wirekit:csp-audit')]
class CspAuditCommand extends Command
{
    protected $signature = 'wirekit:csp-audit
        {--path=* : Directory to scan. Repeatable. Defaults to the application view paths.}
        {--vendor : Also scan the view directories packages registered with loadViewsFrom.}
        {--registrations=* : JavaScript file or directory to read Alpine.data registrations from. Repeatable, and ADDED to the built and published bundles.}
        {--registrations-only : Read registrations ONLY from --registrations, ignoring the built and published bundles.}
        {--json : Emit machine-readable JSON instead of a report.}
        {--expressions : With --json, also list every expression the run handed to the parser, with its file, line and attribute.}';

    protected $description = 'Check every Alpine expression in your Blade views against Alpine\'s CSP grammar (needs node)';

    /**
     * Does the installed CSP parser accept a reserved word as a member name?
     *
     * `null` until the oracle has run, and `null` is never read as either answer — a run that
     * could not ask must not print advice that depends on the answer.
     *
     * This is a property rather than a constant because the answer depends on the parser, and
     * the parser is the `@alpinejs/csp` installed in the project running the audit, so both
     * answers are live in the field. Up to `@alpinejs/csp` 3.17.2 the tokenizer emits a keyword
     * for `delete`, `new`, `typeof` and the rest of that set wherever they stand, so
     * `$wire.delete(1)` is a dead button there; 3.17.3 accepts it.
     *
     * The advice block below prints whenever there is any offender, so stating the 3.17.2
     * behavior unconditionally would tell a developer on 3.17.3 with an arrow-function problem
     * to rewrite methods that work. Telling somebody to change working code is the same class
     * of damage as missing a violation: it spends the credibility this command runs on.
     */
    private ?bool $reservedWordAsMember = null;

    /**
     * What the installed CSP build refuses whatever an expression says, read from its own error
     * messages by the bridge: directive name => message, and element name => message. Filled by
     * `parse()` from the same process that judged the expressions.
     *
     * @var array<string, string>
     */
    private array $prohibitedDirectives = [];

    /** @var array<string, string> */
    private array $prohibitedTags = [];

    /**
     * The attributes whose value Alpine evaluates as an expression.
     *
     * Deliberately not "every x-* attribute": `x-ref`, `x-transition` and
     * `x-cloak` take a name or nothing, so scanning them would report a
     * perfectly good `x-ref="panel"` as a broken expression.
     *
     * `x-for` is absent for the same reason — its value is `item in items`,
     * which is Alpine's own iteration syntax, not an expression.
     *
     * `x-teleport` was on this list and is the same mistake one attribute over.
     * Alpine hands its value straight to `document.querySelector()` — its
     * `getTarget()` is that call and a warning when it finds nothing — so the
     * value is a CSS selector. A selector that starts with `#` is not an
     * expression that starts with an operator, and reporting it as one is a
     * finding a reader cannot act on: there is nothing to rewrite.
     *
     * `x-wk-findable` is WireKit's own and belongs here for the reason the others do: it
     * takes the place of `x-show` on a disclosure panel and hands its value to
     * `evaluateLater()`, so under the CSP build it meets the same parser. Its `.collapse`
     * modifier is covered by the modifier part of the name pattern. `x-wk-focus-first` hands
     * its value to the same evaluator, to know when the menu it sits on opens,
     * `x-wk-fit-text` to know the text it writes into a fitted text, `x-wk-double-tap`
     * to run on a second tap, as `x-on` runs its value, and `x-wk-model` to read and write the
     * caller's expression, as `x-model` does. The kit's other directives evaluate
     * nothing and stay off: `x-wk-indeterminate`, `x-wk-flash`, `x-wk-ime`, `x-wk-unsaved`,
     * which reads its modifiers and takes its value as a scope name, read as written,
     * `x-wk-range-select`, which takes no value, `x-wk-focus-unit`, which reads its modifiers
     * and takes no value, and `x-wk-ref`, whose value is a ref name.
     */
    private const EXPRESSION_ATTRIBUTES = [
        'x-data', 'x-show', 'x-if', 'x-text', 'x-html', 'x-model', 'x-modelable',
        'x-init', 'x-effect', 'x-bind', 'x-on', 'x-intersect', 'x-id',
        'x-wk-findable', 'x-wk-focus-first', 'x-wk-fit-text', 'x-wk-double-tap', 'x-wk-model',
    ];

    /**
     * The `wire:` names whose value is not handed to Alpine's evaluator.
     *
     * Kept as a deny-list because Livewire's own wildcard is one, and copying
     * the shape is the same discipline that makes the verdict come from Alpine's
     * parser rather than from a pattern catalog: the set of events is open, so
     * only the exceptions can be enumerated. Read from the installed
     * `livewire.esm.js`, `js/directives/wire-wildcard.js`:
     *
     *     on("directive.init", ({ el, directive, ... }) => {
     *       if (["snapshot","effects","model","init","loading","poll","ignore",
     *            "id","data","key","target","dirty","sort"].includes(directive.value)) return;
     *       if (customDirectiveHasBeenRegistered(directive.value)) return;
     *       let attribute = directive.rawName.replace("wire:", "x-on:");
     *
     * Everything not listed there becomes an `x-on:` binding, which means its
     * value goes through the same evaluator as every Alpine expression — and is
     * therefore subject to the same CSP restriction, which is the whole reason
     * this scan exists.
     *
     * The second list is the custom directives Livewire registers, which return
     * early for the same reason. They are named separately because they come
     * from a different mechanism and will drift on a different release.
     *
     * `wire:model="form.items.0.name"` is the case that makes the deny-list
     * mandatory rather than tidy: it is a property path, and scanning it would
     * report every bound field in the application as a broken expression — the
     * same false-positive class that the component-tag carve-out above removes.
     */
    private const WIRE_NON_EXPRESSION = [
        // The wildcard's own early return.
        'snapshot', 'effects', 'model', 'init', 'loading', 'poll', 'ignore',
        'id', 'data', 'key', 'target', 'dirty', 'sort',
        // Registered custom directives, which never reach the wildcard.
        'anchor', 'collapse', 'confirm', 'intersect', 'mask', 'navigate',
        'offline', 'replace', 'resize', 'trap', 'stream', 'current', 'transition',
    ];

    public function handle(): int
    {
        // The list is a key of the JSON payload. A report that took the flag and printed no list
        // would read as a run that checked no expression.
        if ($this->option('expressions') === true && $this->option('json') !== true) {
            $this->error('--expressions adds a key to the JSON payload. Pass --json with it.');

            return self::FAILURE;
        }

        $paths = $this->resolvePaths();

        if ($paths === []) {
            $this->error('No directory to scan. Pass --path=… or make sure your view paths exist.');

            return self::FAILURE;
        }

        // The surface question, answered before any verdict is formed: which registered view
        // directories this run did not read. A report that cannot distinguish "clean" from
        // "clean over part of the tree" is indistinguishable from a complete one, and that
        // indistinguishability is the damage — not the missing option.
        $unscanned = $this->unscannedNamespaces($paths);

        $found = $this->collectExpressions($paths);

        // A placement question, not an expression one: collected here so it is reported even
        // when every expression in the tree parses cleanly, which is the ordinary case.
        $inScript = $this->collectEncoderInScript($paths);

        // A run that measured nothing must never look like a clean run.
        //
        // This is the failure that makes an audit worse than no audit: it reports
        // PASS, the developer stops looking, and the thing it was supposed to check
        // was never checked. Zero expressions in a directory the developer named is
        // far more likely to mean the wrong directory than a template with no Alpine
        // in it at all.
        if ($found === []) {
            $this->error(sprintf(
                'Found no Alpine expressions in %s.',
                implode(', ', $paths),
            ));
            $this->line('');
            $this->line('That is reported as a failure rather than a pass: an audit that measured');
            $this->line('nothing and said "clean" is worse than no audit, because you would stop looking.');
            $this->line('Check the path, or pass --path=… explicitly.');

            if ($unscanned !== []) {
                $this->line('');
                $this->line(sprintf(
                    '%d registered view namespace(s) sit outside this surface: %s. Run with --vendor to include them.',
                    count($unscanned),
                    implode(', ', array_slice(array_keys($unscanned), 0, 10)),
                ));
            }

            return self::FAILURE;
        }

        // What is actually registered, read before any verdict — because for `x-data` the
        // grammar answers the wrong question, and the right one needs this set.
        $registrationScan = $this->registrations($paths);

        $verdicts = $this->parse(array_column($found, 'expression'));

        if ($verdicts === null) {
            return self::FAILURE;
        }

        $offenders = [];
        $unchecked = [];
        $warnings = [];
        $unresolved = [];
        $encoders = [];
        $unregistered = [];

        foreach ($found as $i => $entry) {
            // Refused by the build whatever the expression says: a directive it throws on before
            // reading the value (`x-html`), or an element it evaluates nothing on (`<iframe>`,
            // `<script>`). The grammar passes these, because `body` is a good expression, so they
            // are judged first and on their own terms.
            $refused = $this->refusedByBuild($entry);

            if ($refused !== null) {
                $offenders[] = $entry + ['error' => $refused];

                continue;
            }

            // A call whose callee is a literal parses and is dead, and that combination is
            // invisible to both halves of this audit: the grammar accepts it, and there is
            // no Blade left in it for the substitution check to object to.
            //
            // It exists because `contextualizeExpression()` mirrors Livewire's own SKIP
            // list, correctly — `true`, `false`, `null` and `undefined` are not prefixed
            // with `$wire.`, so `wire:click="true(1)"` reaches the browser as `true(1)` and
            // throws `true is not a function`.
            //
            // Decidable without a runtime, and deliberately narrow: only a call, and only
            // where Livewire would otherwise have prefixed it. In an `x-` attribute a bare
            // `true` is an ordinary value (`x-show="true"`), and `$wire['true'](1)` — the
            // repair this command already recommends — is a string key rather than a
            // callee, so neither is touched.
            $literalCall = str_starts_with((string) ($entry['attribute'] ?? ''), 'wire:')
                ? self::literalCallee($entry['expression'])
                : null;

            if ($literalCall !== null) {
                $offenders[] = $entry + ['error' => sprintf(
                    'Calls the literal `%s`, which parses and then throws `%s is not a function`. '
                    .'Livewire does not prefix the four literals, so this reaches the browser '
                    ."unchanged. Use index access: \$wire['%s'](…).",
                    $literalCall,
                    $literalCall,
                    $literalCall,
                )];

                continue;
            }

            // For `x-data` the grammar answers only half the question. An inline object is
            // the grammar's to decide: the CSP build evaluates `x-data="{ open: false }"`,
            // and a method or a getter in the object does not parse, so it is reported like
            // any rejected expression. A call is not: `x-data="wirekitAlertDialog({…})"`
            // parses, and leaves the element without A scope when nothing registered that
            // name.
            //
            // A missing registration is the dangerous case because it fails upward: no scope
            // means `x-show` cannot evaluate, so it never sets `display: none`, while Alpine's
            // init removes `x-cloak` regardless. The panel is visible and every control in it
            // is dead — which reads as a layout bug, not as a missing script.
            //
            // And not over a substitution. An `x-data="@js(…)"` reaches this loop as a
            // placeholder, and a placeholder is a bare identifier, so judging it would report
            // the substitution as an unregistered factory. That is the same trap `$unchecked` exists for one branch down: a
            // verdict about Blade dressed as a verdict about the template.
            $judgeable = $entry['unresolved'] === null
                && ! BladeParser::hasServerSideConstruct($entry['expression']);

            if ($judgeable && ($entry['attribute'] ?? null) === 'x-data' && $registrationScan['names'] !== []) {
                $needs = AlpineRegistrations::requiredName($entry['expression']);

                if ($needs !== null && ! in_array($needs, $registrationScan['names'], true)) {
                    $unregistered[] = $entry + ['name' => $needs];

                    continue;
                }
            }

            if (($verdicts[$i]['ok'] ?? false) === true) {
                // Parsing and resolving are not the same as evaluating, and the gap
                // between them is where a control dies without an error. Collected apart and
                // never counted as a failure: the rule behind it over-approximates a
                // runtime question, and a finding that turns out to be nothing costs
                // this command the credibility of the findings that are not.
                foreach ($verdicts[$i]['warnings'] ?? [] as $warning) {
                    $warnings[] = $entry + ['warning' => $warning];
                }

                // An encoder in the attribute is a placement finding rather than a pass on a
                // placeholder: the attribute's encoder is AlpinePayload, whatever the data holds
                // (see unresolvedReason()). A PASS earned by any other placeholder is recorded as
                // such, because silence here would read as measurement.
                if ($entry['unresolved'] === 'encoder') {
                    $encoders[] = $entry;
                } elseif ($entry['unresolved'] !== null) {
                    $unresolved[] = $entry;
                }

                continue;
            }

            $entry += ['error' => $verdicts[$i]['error'] ?? 'unknown'];

            // A rejection is only a finding when the parser was shown what the browser sees.
            // Where Blade is left over, it was not — and the verdict is then about Blade
            // rather than about the expression, which is a fact concerning this command and
            // not the developer's template.
            //
            // Counted apart rather than dropped, because unmeasured and clean are different
            // states and this command's whole worth is that it does not confuse them.
            if (BladeParser::hasServerSideConstruct($entry['expression'])) {
                $unchecked[] = $entry;

                continue;
            }

            $offenders[] = $entry;
        }

        // An attribute with a Blade block is parsed once per rendering, and what several
        // renderings share is still one fact about one attribute. Each list keeps it once, from
        // the first rendering that shows it; a different error, warning or factory name in
        // another rendering stays an entry of its own. The scanned total counts attributes for
        // the same reason: it is the number a reader can check against the template.
        $offenders = self::oncePerAttribute($offenders, 'error');
        $unchecked = self::oncePerAttribute($unchecked);
        $warnings = self::oncePerAttribute($warnings, 'warning');
        $unresolved = self::oncePerAttribute($unresolved);
        $encoders = self::oncePerAttribute($encoders);
        $unregistered = self::oncePerAttribute($unregistered, 'name');
        $scanned = count(array_filter($found, static fn (array $entry): bool => $entry['rendering'] === 0));

        if ($this->option('json')) {
            $payload = [
                'scanned' => $scanned,
                // What the parser that produced these verdicts actually does, not what a
                // version somebody tested against did. `null` means the run could not ask.
                // A build step that branches on the offender list without this reads a verdict
                // as a property of the code when it is a property of the installed parser.
                'grammar' => ['reserved_word_as_member' => $this->reservedWordAsMember],
                // What the installed build refuses outright, as read from it — so a build step
                // can see that the check ran against the bundle it ships, not against a list.
                'prohibited_by_build' => [
                    'directives' => array_keys($this->prohibitedDirectives),
                    'tags' => array_keys($this->prohibitedTags),
                ],
                // Additive, and the reason they are here rather than only on the report: a
                // build step reading this payload has the same blind spot a reader does.
                'surface' => array_values($paths),
                'unscanned_namespaces' => $unscanned,
                'failed' => count($offenders),
                'offenders' => self::withoutBookkeeping($offenders),
                'unchecked' => count($unchecked),
                'unparsable' => self::withoutBookkeeping($unchecked),
                'warned' => count($warnings),
                'warnings' => self::withoutBookkeeping($warnings),
                'unresolved' => count($unresolved),
                'unresolved_expressions' => self::withoutBookkeeping($unresolved),
                'encoder_in_script' => count($inScript),
                'encoder_in_script_hits' => $inScript,
                // The same placement question the other way round: Laravel's encoder in a
                // directive attribute, where the attribute's own belongs.
                'encoder_in_attribute' => count($encoders),
                'encoder_in_attribute_hits' => self::withoutBookkeeping($encoders),
                // Both halves, because a reader of this payload has the same blind spot a
                // reader of the report does: zero unregistered names over zero registrations
                // scanned is not a clean result, it is an unasked question.
                'registrations_seen' => count($registrationScan['names']),
                'registration_files' => count($registrationScan['files']),
                // One unambiguous field, because the two counts above are easy to read past: a
                // developer has to know to look at them, and `unregistered: 0` sits right next to
                // them saying the reassuring thing. This says whether the question was asked at
                // all.
                //
                // A field rather than an exit code, deliberately. Failing would redden every
                // application that has no Alpine registrations because it has no Alpine, which is
                // not a finding. Being able to tell the two apart is what was missing, and a
                // boolean is the whole of it.
                'x_data_checked' => $registrationScan['names'] !== [],
                'unregistered' => count($unregistered),
                'unregistered_components' => self::withoutBookkeeping($unregistered),
            ];

            // Every expression the verdicts were formed over, the clean ones included, so a build
            // step can put the same expressions to a second parser: the Alpine its CSP build
            // ships, which need not be the `@alpinejs/csp` this run asked.
            if ($this->option('expressions') === true) {
                $payload['expressions'] = self::handedToTheParser($found);
            }

            $this->line((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG));

            return $offenders === [] && $inScript === [] && $unregistered === [] && $encoders === [] ? self::SUCCESS : self::FAILURE;
        }

        return $this->report($scanned, $offenders, $unchecked, $warnings, $unresolved, $inScript, $paths, $unscanned, $unregistered, $registrationScan, $encoders);
    }

    /**
     * The Alpine registrations this run can see, and where it looked.
     *
     * An empty scan is not a finding, and the whole `x-data` check is gated on that.
     * A pattern that reads a bundle full of registrations as empty produces the same
     * output as an application that registered nothing — and the second reading turns
     * every `x-data` in the tree into an offender. So zero registrations disables the
     * check and says so, rather than reporting a catalog of defects that do not exist.
     *
     * The reporting side names the surface for the same reason the view surface is named:
     * "nothing unregistered" and "nothing looked at" have to be different sentences.
     *
     * At least one tool outside this package recovers this method's default registration
     * set by matching the signature out of this file, with a regex. Renaming it, or changing
     * its visibility or parameter list, therefore breaks readers that no reference here can
     * point at. Nothing in this repository can test for that and nothing should
     * try; the coupling belongs to the reader. The note exists so the blast radius is
     * visible to whoever reshapes the method, rather than being discovered elsewhere as a
     * failure that is not about that code at all.
     *
     * @param  array<int, string>  $paths  The view directories this run is scanning. A package
     *                                     whose views are in there contributes its own
     *                                     registration source; see below.
     * @return array{names: list<string>, files: list<string>}
     */
    private function registrations(array $paths = []): array
    {
        /** @var array<int, string> $given */
        $given = (array) $this->option('registrations');

        // Absolute for the same reason `--path` is, one step over: the files read from here
        // are recorded by the spelling they came in with, and the report later asks whether
        // a package's own source is among them by comparing prefixes against an absolute
        // root. A relative `--registrations` never matched, so the hint told a developer to
        // point at the very file the run had already read.
        $given = array_map(self::normalizePath(...), $given);

        $candidates = [
            // Where a Laravel application's own bundle lands, in the two shapes Vite and a
            // hand-rolled build produce.
            base_path('public/build'),
            base_path('public/js'),
            // Published package assets — this package's own included, which is what puts
            // the kit's factories in reach without the developer naming them.
            base_path('public/vendor'),
            // The sources, for a tree that has not been built yet. A registration reads the
            // same there; only the receiver's name differs, and this scan does not use it.
            base_path('resources/js'),
            // And the package's own shipped bundles, so an application that loads them from
            // the route fallback rather than a published copy is still scanned.
            dirname(__DIR__, 2).'/dist',
        ];

        // Every package whose views this run is scanning contributes its own registration
        // source. A package that serves its bundle from its own route, or ships
        // it unbuilt, is in none of the defaults above, so every factory it registers reads
        // here as "named by a view, registered by nothing": the same words as a genuinely
        // dead panel, and the opposite meaning.
        //
        // Looking on its own does not mean guessing a package layout: `registrationSourceIn()`
        // probes three concrete directory names with `is_dir()` and returns null when none is
        // there. The command already trusts that probe enough to print its result as a
        // paste-ready command, and a path good enough to hand a developer is good enough to read.
        //
        // Scoped to the packages already in the scan surface, deliberately. Reading every
        // package under vendor/ would answer a question nobody asked, and a stale bundle in
        // an unrelated package could then register a name away.
        foreach ($paths as $path) {
            if (preg_match('#^(.*/vendor/[^/]+/[^/]+)/#', rtrim($path, '/').'/', $match) !== 1) {
                continue;
            }

            if (($source = $this->registrationSourceIn($match[1])) !== null) {
                $candidates[] = $source;
            }
        }

        // `--registrations` adds to that set; `--path` replaces its own. The asymmetry is
        // deliberate, and the two flags are not the same kind of thing.
        //
        // `--path` names what to check, so narrowing it is the whole point of passing it.
        // `--registrations` names where to find evidence that something is registered, and
        // narrowing that does not narrow the check: it makes it wrong. A set that is missing
        // a source does not report less, it reports more -- every factory registered only in
        // the dropped source becomes an offender that does not exist.
        //
        // The report's own hint prints `--registrations=<package source>`, so replacing
        // semantics would make that one flag throw away the application's own bundles on the
        // way in.
        //
        // Isolation stays reachable through `--registrations-only`: it is the only way to ask
        // "what does this bundle register, and nothing else".
        $candidates = $this->option('registrations-only') === true
            ? $given
            : array_merge($candidates, $given);

        $files = [];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $files[] = $candidate;

                continue;
            }

            if (! is_dir($candidate)) {
                continue;
            }

            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($candidate));

            foreach ($it as $entry) {
                if ($entry instanceof \SplFileInfo && $entry->isFile() && $entry->getExtension() === 'js') {
                    $files[] = $entry->getPathname();
                }
            }
        }

        /*
         * And the Blade files of the scanned surface, because a registration does not
         * have to live in a `.js` file to be real.
         *
         * Livewire's documented way to register an Alpine component is an `@script` block
         * in the component's own Blade view, and `Alpine.data('name', …)` inside one is a
         * registration like any other. Reading only `.js` therefore reported a correct
         * registration as missing — and the report's own wording makes that expensive: it
         * says the element "renders visible and dead", which sends a developer to repair
         * something that already works.
         *
         * The surface is the one the audit already walks for `x-data`, so this adds no
         * reach beyond what is being judged: a name is looked for exactly where it is used.
         * `AlpineRegistrations::inSource()` is content-agnostic — it matches the call, not
         * the file type — so nothing else has to change.
         */
        $bladeFiles = [];

        foreach ($paths as $viewPath) {
            if (! is_dir($viewPath)) {
                continue;
            }

            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewPath));

            foreach ($it as $entry) {
                if ($entry instanceof \SplFileInfo && $entry->isFile() && str_ends_with($entry->getFilename(), '.blade.php')) {
                    $bladeFiles[] = $entry->getPathname();
                }
            }
        }

        $files = array_values(array_unique($files));
        $bladeFiles = array_values(array_unique($bladeFiles));

        $names = AlpineRegistrations::inFiles($files);

        /*
         * Only the `@script` regions of a Blade file, never the whole file.
         *
         * `@script` is the only placement that actually registers: Livewire re-runs it when
         * the component initializes, which is before its directives are evaluated. A bare
         * `<script>` in a Livewire view is not re-executed on a DOM patch, and an
         * `Alpine.data()` call after `alpine:init` arrives too late to register anything.
         *
         * Counting both alike would trade a false alarm for silence, and silence is the
         * more expensive direction: it hides exactly the class this arm exists to report —
         * an element that renders visible and dead.
         */
        foreach ($bladeFiles as $bladeFile) {
            $source = (string) file_get_contents($bladeFile);

            if (preg_match_all('/@script\b(.*?)@endscript\b/s', $source, $blocks) !== false) {
                foreach ($blocks[1] as $block) {
                    $names = array_merge($names, AlpineRegistrations::inSource($block));
                }
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return ['names' => $names, 'files' => array_merge($files, $bladeFiles)];
    }

    /**
     * @return array<int, string>
     */
    private function resolvePaths(): array
    {
        /** @var array<int, string> $given */
        $given = (array) $this->option('path');

        // An explicit `--path` names the surface outright, so `--vendor` does not widen it:
        // the two would otherwise combine into a set the developer did not ask for. Nothing
        // is hidden by that — the namespaces outside the surface are still reported, which is
        // what makes the narrower reading safe rather than merely simpler.
        if ($given !== []) {
            // Absolute, and that is a correctness requirement rather than tidiness. Two
            // readers downstream ask which package a path belongs to by looking for a
            // `vendor` segment with a separator in front of it, and the spelling a
            // developer actually types has nothing in front of it at all:
            // `--path=vendor/acme/widgets/resources/views` begins AT `vendor`. Relative, both
            // readers would find no package, so its own registration source would never be
            // added and every factory it registers correctly would read as registered by
            // nothing, in the same words as the report for a genuinely dead panel.
            //
            // Resolved against the working directory rather than `base_path()`, because
            // that is what `is_dir()` on the line below just did: a relative path that
            // survives the filter is by definition one the working directory resolves. A
            // path that does not is dropped here and reported as no surface at all.
            return array_map(
                self::normalizePath(...),
                array_values(array_filter($given, 'is_dir')),
            );
        }

        /** @var array<int, string> $viewPaths */
        $viewPaths = (array) config('view.paths', []);

        $paths = array_values(array_filter($viewPaths, 'is_dir'));

        if ($this->option('vendor') !== true) {
            return $paths;
        }

        foreach ($this->namespacedPaths() as $dirs) {
            foreach ($dirs as $dir) {
                if (! self::isCovered($dir, $paths)) {
                    $paths[] = $dir;
                }
            }
        }

        return $paths;
    }

    /**
     * The view directories a package registered under a namespace.
     *
     * `config('view.paths')` holds the APPLICATION's directories, and nothing else ever
     * enters it: `loadViewsFrom` calls `View::addNamespace()`, which writes a hint on the
     * finder instead. So the default surface of this audit — the application's own views —
     * excludes every packaged template by construction, and a package that ships a CSP-unsafe
     * directive is invisible to it.
     *
     * That is the failure shape this whole command exists against, so it reads the views of
     * every package namespace as well.
     *
     * `getHints()` is on `FileViewFinder`, not on `ViewFinderInterface` — an application may
     * bind a finder of its own — so the call is guarded rather than assumed. An unreadable
     * surface is reported as unknown, never as empty: those two must not print alike, which
     * is the same rule the zero-expression branch in `handle()` is built on.
     *
     * @return array<string, array<int, string>>
     */
    private function namespacedPaths(): array
    {
        $finder = View::getFinder();

        if (! method_exists($finder, 'getHints')) {
            return [];
        }

        $hints = [];

        /** @var array<string, array<int, string>|string> $raw */
        $raw = $finder->getHints();

        foreach ($raw as $namespace => $dirs) {
            $existing = array_values(array_filter((array) $dirs, 'is_dir'));

            if ($existing !== []) {
                $hints[$namespace] = $existing;
            }
        }

        return $hints;
    }

    /**
     * The registered namespaces whose directories the scan surface does not reach.
     *
     * Reported rather than scanned by default, and that split is deliberate: a defect in a
     * package's views is not something the adopting application can fix, so failing its
     * gate on one would make this command unusable there. Naming the gap costs nothing and
     * is the whole difference between "clean" and "clean over part of the tree" — two
     * states a report that does not name the gap cannot tell apart.
     *
     * @param  array<int, string>  $paths
     * @return array<string, array<int, string>>
     */
    private function unscannedNamespaces(array $paths): array
    {
        $unscanned = [];

        foreach ($this->namespacedPaths() as $namespace => $dirs) {
            $outside = array_values(array_filter(
                $dirs,
                static fn (string $dir): bool => ! self::isCovered($dir, $paths),
            ));

            if ($outside !== []) {
                $unscanned[$namespace] = $outside;
            }
        }

        return $unscanned;
    }

    /**
     * Whether a directory already sits inside the scan surface.
     *
     * A published package namespace resolves to `resources/views/vendor/<namespace>`, which
     * is under an application view path and therefore already scanned — reporting it as a
     * gap would send a developer to re-scan what they just scanned. The containment test is
     * on the path with a trailing separator, so `…/views/vendor-x` is not read as a child of
     * `…/views/vendor`.
     *
     * @param  array<int, string>  $paths
     */
    private static function isCovered(string $dir, array $paths): bool
    {
        $dir = self::normalizePath($dir);

        foreach ($paths as $path) {
            $path = self::normalizePath($path);

            if ($dir === $path || str_starts_with($dir.DIRECTORY_SEPARATOR, $path.DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    private static function normalizePath(string $path): string
    {
        $real = realpath($path);

        return rtrim($real !== false ? $real : $path, DIRECTORY_SEPARATOR);
    }

    /**
     * Where a package encoder sits inside a `<script>` block.
     *
     * `AlpinePayload::from()` is for a directive attribute, and its docblock says so. In a
     * script context HTML escaping does not apply, so a payload containing the closing-tag
     * sequence ends the block and turns everything after it into markup. The docblock is a
     * true statement that only reaches whoever reads it; this reaches the build.
     *
     * This is the arm rather than the flag, and the difference is reach. Escaping every
     * slash in the output defuses one vector of a context the encoder was never meant for —
     * it makes the placement less harmful without making it right, and it costs every
     * developer a source full of escaped slashes for a mistake most of them never make. A
     * static check says "this is in the wrong place", at build time, whichever vector
     * happens to matter.
     *
     * This library holds its own views to the same rule, and has since the encoder shipped —
     * a build here fails if a payload appears inside a script block anywhere in the package.
     * What is new is that a developer can now run the check over theirs.
     *
     * @param  array<int, string>  $paths
     * @return array<int, array{file: string, line: int, encoder: string}>
     */
    private function collectEncoderInScript(array $paths): array
    {
        $found = [];

        foreach ($paths as $path) {
            /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $contents = (string) file_get_contents($file->getPathname());

                foreach (self::encoderInScriptHits($contents) as $hit) {
                    $found[] = ['file' => $file->getPathname()] + $hit;
                }
            }
        }

        return $found;
    }

    /**
     * The detector, kept separate so a test can drive it without a filesystem.
     *
     * @return array<int, array{line: int, encoder: string}>
     */
    public static function encoderInScriptHits(string $source): array
    {
        $hits = [];

        // Only the body of a block is a script context. The attributes of its opening tag are
        // escaped like any other attribute, and a value a script reads back from `dataset`
        // belongs there, written with `AlpinePayload::json()`. The tag ends at the first `>`
        // outside a quoted value and outside an echo, so a `>` in either does not end it early.
        // Non-greedy to the first closing tag: a page with two script blocks must be two
        // spans, not one span swallowing the markup between them.
        $block = '/<script\b(?>\{\{.*?\}\}|\{!!.*?!!\}|"[^"]*"|\'[^\']*\'|\{(?!\{|!!)|[^>"\'{])*>(.*?)<\/script>/is';

        if (! preg_match_all($block, $source, $matches, PREG_OFFSET_CAPTURE)) {
            return $hits;
        }

        foreach ($matches[1] as [$body, $offset]) {
            foreach (['AlpinePayload'] as $encoder) {
                $at = strpos($body, $encoder);

                if ($at === false) {
                    continue;
                }

                $hits[] = [
                    'line' => substr_count($source, "\n", 0, $offset + $at) + 1,
                    'encoder' => $encoder,
                ];
            }
        }

        return $hits;
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<int, array{file: string, line: int, attribute: string, expression: string, unresolved: string|null, tag: string, offset: int, rendering: int}>
     */
    private function collectExpressions(array $paths): array
    {
        $found = [];

        foreach ($paths as $path) {
            /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $contents = (string) file_get_contents($file->getPathname());

                foreach ($this->expressionsIn($contents) as $hit) {
                    $found[] = [
                        'file' => $file->getPathname(),
                        'line' => $hit['line'],
                        'attribute' => $hit['attribute'],
                        'expression' => $hit['expression'],
                        'unresolved' => $hit['unresolved'],
                        'tag' => $hit['tag'],
                        'offset' => $hit['offset'],
                        'rendering' => $hit['rendering'],
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * Every Alpine expression in this file, with the tag it sits on.
     *
     * Where a tag begins and ends is Blade's question, not Alpine's, so it is answered
     * once — in `BladeParser::tagsFromSource()` — and this command reads the boundaries
     * it returns. A second walk here, at a shallower depth, would differ, and not
     * academically: a `{{-- don't --}}` between attributes would run the cursor off the end
     * of the file and throw a raw `ValueError` out of this method, before the command could
     * report anything at all. Where the apostrophes happen to balance there would be no crash
     * and no signal either — the swallowed span would be attributed to the tag it started on,
     * and if that tag is a component, the bare-colon exemption below would then discard every
     * Alpine binding inside it.
     *
     * What stays here is the part that is about Alpine: which attributes carry an
     * expression, and which stand-in a Blade hole leaves behind in one. Removing the holes
     * is Blade's question and lives next to the walk; choosing what replaces them is a
     * statement about Alpine's grammar and belongs to this command.
     *
     * @return array<int, array{line: int, attribute: string, expression: string, unresolved: string|null, tag: string, offset: int, rendering: int}>
     */
    private function expressionsIn(string $contents): array
    {
        $hits = [];

        foreach (BladeParser::tagsFromSource($contents) as $tag) {
            // A tag another element interrupted never closed, so what follows it is not
            // its attribute region. Auditing it anyway produces findings that cannot be
            // found at the line they name — and a report nobody can act on is how a
            // developer learns to stop reading this one.
            if ($tag['terminator'] === '<') {
                continue;
            }

            // A Blade comment between the attributes renders to nothing, so an attribute its
            // prose spells is none of the tag's. Blanked byte for byte rather than cut, so an
            // offset into the region is still an offset into the file.
            $region = (string) preg_replace_callback(
                '/\{\{--.*?--\}\}/s',
                static fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', $m[0]),
                substr($contents, $tag['attrStart'], $tag['attrEnd'] - $tag['attrStart']),
            );

            foreach ($this->attributesIn($region, $tag['isComponent']) as $attribute) {
                $hits[] = [
                    'line' => substr_count(substr($contents, 0, $tag['attrStart'] + $attribute['offset']), "\n") + 1,
                    'attribute' => $attribute['name'],
                    'expression' => $attribute['expression'],
                    'unresolved' => $attribute['unresolved'],
                    // The element the expression sits on: the build refuses every expression on
                    // some elements, whatever it says.
                    'tag' => strtolower($tag['name']),
                    // Where the attribute starts in the file. The readings of one attribute share
                    // it, and two attributes of one name on one line do not.
                    'offset' => $tag['attrStart'] + $attribute['offset'],
                    'rendering' => $attribute['rendering'],
                ];
            }
        }

        return $hits;
    }

    /**
     * A Livewire action expression as Livewire hands it to Alpine's evaluator.
     *
     * Mirrors `contextualizeExpression()` in the installed `livewire.esm.js`, which
     * every `wire:<event>` value passes through before evaluation. It prefixes each
     * bare identifier with the component proxy, so the author's `alert` is evaluated
     * as `$wire.alert` — a method on their component, not a window global.
     *
     * Auditing the raw source instead is wrong in the expensive direction: it calls a
     * working handler dead, as it would for a component method named after a browser
     * global such as `alert` or `history`.
     *
     * The skip list is upstream's, verbatim. Upstream also skips the Alpine scope keys
     * of the element, which cannot be known from source; the consequence of prefixing
     * one of those anyway is `$wire.x` where `x` was meant, and both are member
     * expressions that parse and resolve — so the unknowable half can only ever cost a
     * finding we would not have made, never add a false one.
     */
    private static function asLivewireEvaluatesIt(string $expression): string
    {
        // Upstream: SKIP = ["JSON","true","false","null","undefined","this","$wire","$event"].
        $skip = ['JSON', 'true', 'false', 'null', 'undefined', 'this', '$wire', '$event'];

        // String literals are masked first so an identifier spelled inside one is left
        // alone — upstream does the same, and for the same reason.
        $literals = [];
        $masked = (string) preg_replace_callback(
            '/([\'"`])(?:(?!\1)[^\\\\]|\\\\.)*\1/',
            function (array $m) use (&$literals): string {
                $literals[] = $m[0];

                return '___'.(count($literals) - 1).'___';
            },
            $expression
        );

        $result = (string) preg_replace_callback(
            '/(^|[^.\w$])(\$?[a-zA-Z_]\w*)/',
            function (array $m) use ($skip, $masked): string {
                [$whole, $wholeOffset] = $m[0];
                $lead = $m[1][0];
                $identifier = $m[2][0];

                if (in_array($identifier, $skip, true) || preg_match('/^___\d+___$/', $identifier) === 1) {
                    return $whole;
                }

                // An identifier followed by `:` is an object-literal key, not a name to
                // resolve. Read off the original subject, which is what upstream does —
                // the replacement is not built up as it goes.
                if (($masked[$wholeOffset + strlen($whole)] ?? '') === ':') {
                    return $whole;
                }

                return $lead.'$wire.'.$identifier;
            },
            $masked,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );

        return (string) preg_replace_callback(
            '/___(\d+)___/',
            fn (array $m): string => $literals[(int) $m[1]] ?? $m[0],
            $result
        );
    }

    /**
     * The Alpine-evaluated attributes inside one tag's attribute region.
     *
     * One entry per reading of a value: an attribute holding a conditional Blade block is read
     * once for each rendering, and `rendering` numbers those readings from 0.
     *
     * @return array<int, array{name: string, expression: string, unresolved: string|null, offset: int, rendering: int}>
     */
    private function attributesIn(string $region, bool $isComponent): array
    {
        // The shorthands are included because an application written in them would
        // otherwise scan as if it had no Alpine at all — a clean report over an
        // unexamined template. `@click` is `x-on:click`, `:class` is `x-bind:class`.
        //
        // The lookbehind keeps `wire:model` out: without it the `:model` half matches
        // the bare-colon alternative and every Livewire binding is scanned as Alpine.
        $names = implode('|', array_map('preg_quote', self::EXPRESSION_ATTRIBUTES));

        // A directive name carries more structure than its base: any number of further
        // `:segment` parts, and on a bare base `.modifier` parts. Both are repeatable.
        //
        // An event name may itself contain a colon (`x-on:visual-feedback:open.window` is how
        // a package namespaces its events), and an attribute the pattern does not match is
        // never collected, parsed or counted: the run reports a smaller `Scanned N` and a
        // clean verdict, which is the one shape this command must never take. The same holds
        // for `@vf:open.window` (the `x-on` shorthand), `wire:vf:open` (which Livewire
        // rewrites to exactly that), `:xlink:href` (the `x-bind` shorthand) and
        // `x-model.live` / `x-intersect.once` (a dot modifier on a bare base). One rule
        // covers all of them.
        //
        // What stays out stays out by not being on the name list — `x-ref`, `x-cloak`,
        // `x-teleport` and `x-transition:enter` take a name, a selector or a class list, and
        // none of them is a prefix of a name here. The lookbehind still keeps `wire:model`
        // from matching as a bare `:model`, which is what it was added for.
        $segments = '(?::[\w.-]+)*';
        $pattern = '/(?<![\w:@.-])(?<attr>(?:'.$names.')(?:[.:][\w.-]+)*|wire:[\w.-]+'.$segments.'|@[\w.-]+'.$segments.'|:[\w.-]+'.$segments.')\s*=\s*(?<q>["\'])(?<expr>.*?)(?<!\\\\)\g{q}/s';

        if (! preg_match_all($pattern, $region, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return [];
        }

        $found = [];

        foreach ($matches as $match) {
            $name = $match['attr'][0];

            // On a component tag a bare `:` is Blade's prop binding and its value is
            // PHP — `:options="[\'xaxis\' => [\'type\' => \'datetime\']]"`. Alpine's parser
            // reads that `=>` as a stray operator, so scanning component tags turns
            // every array prop in the application into a finding. An Alpine binding on
            // a component tag is written `x-bind:`, which still matches.
            //
            // Found by running this against a real application rather than fixtures —
            // the only place it could be found, because the construct is correct Blade,
            // correct PHP and correct WireKit. Only the scanner was wrong.
            if ($isComponent && str_starts_with($name, ':')) {
                continue;
            }

            // A `wire:` name is scanned only when Livewire would hand its value to
            // Alpine — see WIRE_NON_EXPRESSION for how that set is derived. The
            // base name is what decides: `wire:model.live.debounce.500ms` is still
            // `model`, and comparing the whole raw name would scan it.
            if (str_starts_with($name, 'wire:')) {
                $base = strtok(substr($name, strlen('wire:')), '.');

                if ($base === false || in_array($base, self::WIRE_NON_EXPRESSION, true)) {
                    continue;
                }

                // `wire:sort:item`, `wire:sort:handle`, `wire:sort:group` and the other
                // `wire:sort:` names belong to Livewire's sort support, which reads every
                // `wire:sort…` attribute itself: it binds an item's value to `x-sort:item`
                // through a function that returns the value, so the key is a literal and is
                // never parsed, and it reads the others as names. The base name is cut at the
                // first `.` only, so it is `sort:item` rather than `sort`, and the list above
                // cannot match it. Livewire's wildcard also binds these names as `x-on:`
                // listeners, for events nothing dispatches, and the CSP build parses a
                // listener's expression only when the listener runs.
                if (str_starts_with($base, 'sort:')) {
                    continue;
                }
            }

            // Blade in a value is a server-side hole in a client-side expression: a comment,
            // an echo, an `@js(…)` payload. All of it is gone by the time Alpine reads the
            // attribute, so what reaches the parser has to be what is left. Which construct
            // is which, and in what order they have to go, is Blade's question — it is
            // answered once in BladeParser and read here.
            //
            // The substitute is an identifier and not a literal, which is the one part of
            // this that is Alpine's question rather than Blade's. A hole does not only sit at
            // a value position: `@click="{{ $model }} = ! {{ $model }}"` puts one at an
            // assignment target, and an object literal can put one at a key. Alpine's parser
            // rejects `0` at both ("Invalid assignment target", "Expected property key") and
            // `"BLADE"` at the first, and accepts an identifier at each. Permissive is the right direction here — a false
            // violation costs a developer a hunt through a template that is fine, and after
            // one of those they stop reading the report that was their only warning.
            //
            // A conditional block is the one hole a placeholder cannot fill:
            // `{ a: 1, @if($x) b: 2, @endif }` is a fragment, and no token turns it into an
            // expression. What the browser receives is one of its renderings, so each
            // rendering is parsed, and nothing inside a block goes unread. A value whose
            // blocks this reading does not understand is handed on whole, and a rejection of
            // it lands with the unchecked expressions rather than with the clean ones.
            $raw = $match['expr'][0];
            $renderings = BladeParser::conditionalBranches($raw) ?? [$raw];
            $seen = [];

            foreach ($renderings as $rendering) {
                $expression = trim(BladeParser::substituteServerSideConstructs($rendering, 'BLADE'));

                if ($expression === '' || isset($seen[$expression])) {
                    continue;
                }

                $seen[$expression] = true;

                // What the substitution cost is recorded, because the placeholder is the point
                // at which this audit stops measuring and starts assuming.
                //
                // `BLADE` parses anywhere an identifier parses, which is what makes the check
                // usable at all — but it also means the expression passes on the strength of a
                // token that stands in for text nobody here has seen. The rendered form can be
                // anything, and one of the things it commonly is happens to be the exact
                // failure this command exists to find.
                //
                // Judging only the substituted form would report a literal `JSON.parse(…)` as
                // unresolvable and pass an `@js(…)` that renders to it, in the same file on
                // the same line: it would catch the form nobody writes by hand and pass the
                // form everyone writes, and a reader planting a literal probe would watch it
                // fire and conclude the opposite of the truth. That is the worst direction for
                // an audit to be wrong in: it does not merely miss, it actively certifies.
                $unresolved = self::unresolvedReason($rendering);

                // A Livewire action is judged as Livewire presents it. `wire:click="alert"`
                // never reaches Alpine as the bare identifier `alert` — it is rewritten to a
                // member of the component proxy first — so reading the raw source declares a
                // working handler dead whenever a method name happens to collide with a
                // browser global.
                if (str_starts_with($name, 'wire:')) {
                    $expression = self::asLivewireEvaluatesIt($expression);
                }

                $found[] = [
                    'name' => $name,
                    'expression' => $expression,
                    'unresolved' => $unresolved,
                    'offset' => (int) $match[0][1],
                    'rendering' => count($seen) - 1,
                ];
            }
        }

        return $found;
    }

    /**
     * The literal a rewritten Livewire expression calls, or null when it calls none.
     *
     * The four names are Livewire's own SKIP list minus the ones that cannot be a callee:
     * `this`, `$wire` and `$event` are objects and `JSON` is a real global, so calling any
     * of them is a different question. What is left is exactly the set that parses as a
     * call and evaluates to a non-function.
     *
     * The lookbehind is what keeps the recommended repair out of the findings: in
     * `$wire['true'](1)` the name sits behind a quote, and in `a.true(…)` behind a dot —
     * both are member access rather than a bare identifier, and both are fine.
     */
    private static function literalCallee(string $expression): ?string
    {
        if (preg_match('/(?<![\w$.\\\'"\[])(true|false|null|undefined)\s*\(/u', $expression, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * Why this expression's verdict rests on a substitution — or null when it does not.
     *
     * A Blade comment is deliberately not a reason. It is removed outright rather than
     * replaced, because a comment renders to nothing: taking it out reproduces exactly what
     * the browser sees. Every other construct leaves a placeholder, and a placeholder is a
     * promise this command cannot keep.
     *
     * `encoder` is separated from `echo` because it is a finding of its own, about the template
     * rather than the data. Laravel's `Js::from()`, which `@js()` calls, is the encoder for a
     * `<script>` block. It wraps a non-empty array or object in `JSON.parse('…')`, and `JSON`
     * is precisely what Alpine's CSP evaluator cannot resolve; it writes the quotes,
     * apostrophes, ampersands and angle brackets of a string as `\u` escapes, which a CSP
     * tokenizer before Alpine 3.17.2 reads back as letters; and it writes a number, a boolean,
     * null, `[]` and `{}` as bare literals. The encoder for a directive attribute is
     * AlpinePayload, which writes every one of those shapes as a literal every tokenizer
     * reads. So the finding needs no sight of the data: the encoder is the wrong one for the
     * place, and replacing it loses nothing even where the data happened to come out right.
     *
     * The advice must still never send its author from an encoder to hand-written
     * interpolation, trading a safe encoding for one the next apostrophe breaks: it names the
     * other encoder.
     */
    private static function unresolvedReason(string $raw): ?string
    {
        $withoutComments = (string) preg_replace('/\{\{--.*?--\}\}/su', '', $raw);

        if (preg_match('/@js\s*\(|\bJs::from\s*\(/u', $withoutComments) === 1) {
            return 'encoder';
        }

        if (preg_match('/\{\{|\{!!|@[a-zA-Z][a-zA-Z0-9_]*\s*\(/u', $withoutComments) === 1) {
            return 'echo';
        }

        return null;
    }

    /**
     * The reason the installed CSP build refuses this expression whatever it says, or null.
     *
     * @param  array{attribute?: string, tag?: string}  $entry
     */
    private function refusedByBuild(array $entry): ?string
    {
        // The directive's base: `x-html`, not the modifiers or the argument after it.
        $directive = strtolower((string) preg_replace('/[:.].*$/s', '', (string) ($entry['attribute'] ?? '')));

        if (isset($this->prohibitedDirectives[$directive])) {
            return sprintf(
                '%s (the installed build throws on the directive before it reads the value). Render '
                .'the markup on the server instead, or use x-text where the value is text.',
                $this->prohibitedDirectives[$directive],
            );
        }

        $tag = strtolower((string) ($entry['tag'] ?? ''));

        if (isset($this->prohibitedTags[$tag])) {
            return sprintf(
                '%s (no expression on this element is evaluated, whatever it says). Bind the value '
                .'on a wrapper, or set the attribute on the server.',
                $this->prohibitedTags[$tag],
            );
        }

        return null;
    }

    /**
     * Hand the expressions to Alpine's own parser.
     *
     * The shape is the bridge's, and it is written out rather than loosened: `warnings`
     * is optional because the branch that reports a syntax error never reaches the point
     * where a warning could exist. That optionality is the whole reason this docblock is
     * worth keeping accurate — while it omitted the key entirely, static analysis could
     * prove the loop reading it unreachable, and it was right: the type said the warning
     * path did not exist. The command ran it anyway, because PHP does not read docblocks.
     * A type that disagrees with the code is not documentation, it is a second
     * implementation that nothing runs.
     *
     * @param  array<int, string>  $expressions
     * @return array<int, CspVerdict>|null null when the audit could not run
     */
    private function parse(array $expressions): ?array
    {
        $script = realpath(__DIR__.'/../../resources/csp/parse-expressions.mjs');

        if ($script === false) {
            $this->error('The CSP parser bridge is missing from the package.');

            return null;
        }

        // Asked before the process starts, because afterwards the answer is a guess.
        //
        // A missing `node` does not throw: the shell runs, reports 127, and `run()`
        // returns normally. The catch below therefore never fires for the one case it
        // was written for, and what a reader saw instead was "The CSP parser bridge
        // produced no verdict" — a sentence that does not contain the word `node` and
        // sends them looking for a broken script inside this package.
        //
        // That lands at the worst moment: the first time somebody wires this into a
        // CI image, which is when they know least about it. The step fails as ordinary
        // red, and the exit code is 1 rather than 127, so nothing points at the
        // environment either.
        //
        // A finder answers it outright instead of pattern-matching a shell's wording,
        // which differs between shells and locales.
        if ((new ExecutableFinder)->find('node') === null) {
            $this->error('Could not run node: it is not on PATH.');
            $this->line('This audit needs node, because the verdict has to come from Alpine\'s own parser.');

            return null;
        }

        $process = new Process(['node', $script]);
        $process->setInput((string) json_encode(['expressions' => array_values($expressions)]));
        $process->setTimeout(120);

        try {
            $process->run();
        } catch (\Throwable $e) {
            $this->error('Could not run node: '.$e->getMessage());
            $this->line('This audit needs node, because the verdict has to come from Alpine\'s own parser.');

            return null;
        }

        /** @var array{ok?: bool, error?: string, grammar?: array{reservedWordAsMember?: bool}, prohibited?: array{directives?: array<int, array{name?: string, message?: string}>, tags?: array<int, array{name?: string, message?: string}>}, results?: array<int, CspVerdict>}|null $payload */
        $payload = json_decode($process->getOutput(), true);

        if (! is_array($payload) || ($payload['ok'] ?? false) !== true) {
            $this->error($payload['error'] ?? 'The CSP parser bridge produced no verdict.');

            if (! is_array($payload) && trim($process->getErrorOutput()) !== '') {
                $this->line(trim($process->getErrorOutput()));
            }

            return null;
        }

        // Recorded from the same process that produced the verdicts, so the advice cannot
        // describe a different parser than the one that judged the expressions.
        $capability = $payload['grammar']['reservedWordAsMember'] ?? null;
        $this->reservedWordAsMember = is_bool($capability) ? $capability : null;

        // The refusals come from the same process, and an empty set is not a clean one: the
        // bridge fails on it, and so does this, in case the two ever disagree.
        foreach (['directives' => 'prohibitedDirectives', 'tags' => 'prohibitedTags'] as $key => $property) {
            $set = [];

            foreach ($payload['prohibited'][$key] ?? [] as $entry) {
                if (is_string($entry['name'] ?? null) && is_string($entry['message'] ?? null)) {
                    $set[strtolower($entry['name'])] = $entry['message'];
                }
            }

            if ($set === []) {
                $this->error('The CSP parser bridge did not say what the build refuses outright ('.$key.'), so this run cannot check it.');

                return null;
            }

            $this->{$property} = $set;
        }

        /** @var array<int, CspVerdict> $results */
        $results = $payload['results'] ?? [];

        if (count($results) !== count($expressions)) {
            $this->error(sprintf(
                'The parser returned %d verdicts for %d expressions — the audit cannot say which is which.',
                count($results),
                count($expressions),
            ));

            return null;
        }

        return $results;
    }

    /**
     * One list with each fact about an attribute kept once.
     *
     * An attribute holding a conditional Blade block is parsed once per rendering, and a fact
     * several renderings share is one fact. The first rendering that shows it is kept; an entry
     * that differs in one of the named fields is a fact of its own. An attribute is told apart
     * by its file and where it starts in it, so two attributes of one name on one line stay two.
     *
     * @template T of array{file: string, offset: int}
     *
     * @param  array<int, T>  $entries
     * @return list<T>
     */
    private static function oncePerAttribute(array $entries, string ...$fields): array
    {
        $kept = [];

        foreach ($entries as $entry) {
            $key = $entry['file']."\0".$entry['offset'];

            foreach ($fields as $field) {
                $key .= "\0".json_encode($entry[$field] ?? null);
            }

            $kept[$key] ??= $entry;
        }

        return array_values($kept);
    }

    /**
     * Every expression the run gave the parser, each once with the place it stands. An attribute
     * Blade writes more than one way is parsed in each rendering, and each wording is listed;
     * a wording two renderings share is listed once.
     *
     * @param  array<int, array{file: string, line: int, attribute: string, expression: string, unresolved: string|null, tag: string, offset: int, rendering: int}>  $found
     * @return list<array{file: string, line: int, attribute: string, expression: string}>
     */
    private static function handedToTheParser(array $found): array
    {
        $listed = [];

        foreach ($found as $entry) {
            $listed[$entry['file']."\0".$entry['offset']."\0".$entry['expression']] ??= [
                'file' => $entry['file'],
                'line' => $entry['line'],
                'attribute' => $entry['attribute'],
                'expression' => $entry['expression'],
            ];
        }

        return array_values($listed);
    }

    /**
     * A list as the JSON payload carries it: where an attribute starts in its file and which
     * rendering of it was read are this command's bookkeeping, not part of a finding.
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    private static function withoutBookkeeping(array $entries): array
    {
        return array_values(array_map(
            static fn (array $entry): array => array_diff_key($entry, ['offset' => true, 'rendering' => true]),
            $entries
        ));
    }

    /**
     * @param  int  $scanned  The attributes read, each counted once however many renderings it was parsed in.
     * @param  array<int, array{file: string, line: int, attribute: string, expression: string, error: string}>  $offenders
     * @param  array<int, array{file: string, line: int, attribute: string, expression: string, error: string}>  $unchecked
     * @param  array<int, array{file: string, line: int, attribute: string, expression: string, warning: string}>  $warnings
     * @param  array<int, array{file: string, line: int, attribute: string, expression: string, unresolved: string|null}>  $unresolved
     * @param  array<int, array{file: string, line: int, encoder: string}>  $inScript
     * @param  array<int, string>  $paths
     * @param  array<string, array<int, string>>  $unscanned
     * @param  array<int, array{file: string, line: int, attribute: string, expression: string, name: string}>  $unregistered
     * @param  array{names: list<string>, files: list<string>}  $registrationScan
     * @param  array<int, array{file: string, line: int, attribute: string, expression: string, unresolved: string|null}>  $encoders
     */
    private function report(int $scanned, array $offenders, array $unchecked, array $warnings = [], array $unresolved = [], array $inScript = [], array $paths = [], array $unscanned = [], array $unregistered = [], array $registrationScan = ['names' => [], 'files' => []], array $encoders = []): int
    {
        // Named rather than implied. "Scanned" reads as "checked, and it works", and
        // the difference between what this measures and what a reader hears is a gap
        // a developer falls into: a listener that passes here can still be dead at
        // runtime, and so can the fix for it.
        $this->line(sprintf('Scanned %d Alpine expression(s) for GRAMMAR and resolvability.', $scanned));

        // Where, on the same footing as what. The count is true of the directories that were
        // read, and a reader cannot tell from it which those were.
        if ($paths !== []) {
            $this->line(sprintf('Surface: %s', implode(', ', $paths)));
        }

        // And the one thing it cannot decide from the source, named in the same breath.
        //
        // "Resolvability" here means: does the identifier exist in a scope this audit can
        // see in the template. It cannot mean: does that scope survive the rendered markup.
        // A caller who passes their own `x-data` to a component that sets its own has the
        // second one silently thrown away — HTML keeps the first of two identical attributes
        // — so every identifier in it becomes unresolvable at runtime while remaining
        // perfectly resolvable at the source this audit reads.
        //
        // That is not a defect in the check; it is a boundary of it, and it is printed
        // because a PASS without it reads as the scope question settled: the developer
        // looks at the markup layer last, after the runtime error has named their own
        // expression and sent them the other way. An oracle that does not state its
        // boundary is read as covering it.
        $this->line('This does NOT decide whether a scope survives the rendered markup — a passed-through');
        $this->line('`x-data` on a component that sets its own is discarded, and every identifier in it is');
        $this->line('then dead at runtime while resolving fine here. WireKit warns about that collision');
        $this->line('separately, in the application log, when app.debug is on.');

        // The registration surface, and it sits after the qualifier above rather than
        // between it and its claim, so the qualifier stays beside what it qualifies.
        //
        // It belongs on the same footing as the view surface for the same reason: the
        // `x-data` check is only as good as this set, and an empty one disables it silently.
        if ($registrationScan['names'] === []) {
            $this->line(sprintf(
                'No Alpine.data registration was found in %d JavaScript file(s), so `x-data` is NOT '
                .'checked against them.',
                count($registrationScan['files']),
            ));
            $this->line('Reported rather than assumed: zero registrations and zero found files look the same');
            $this->line('from here, and treating either as "nothing is registered" would make every `x-data`');
            $this->line('in the tree an offender. Point --registrations=… at your built bundle.');
        } else {
            $this->line(sprintf(
                'Registrations: %d name(s) across %d JavaScript file(s) — `x-data` is held against these.',
                count($registrationScan['names']),
                count($registrationScan['files']),
            ));
        }

        // What the build refuses whatever an expression says, and where that set came from: the
        // installed bundle's own messages, so the line changes when the build does.
        // Escaped: the console formatter reads `<iframe>` as one of its own style tags.
        $this->line(OutputFormatter::escape(sprintf(
            'Refused by the installed CSP build whatever the expression says: %s, and any expression on %s.',
            implode(', ', array_map(static fn (string $d): string => '`'.$d.'`', array_keys($this->prohibitedDirectives))),
            implode(' or ', array_map(static fn (string $t): string => '<'.$t.'>', array_keys($this->prohibitedTags))),
        )));

        // Listed before the verdict, so the verdict is the last thing on screen and cannot be
        // read without this qualifying it.
        if ($unchecked !== []) {
            $this->line('');
            $this->warn(sprintf('%d expression(s) could not be checked.', count($unchecked)));
            $this->line('');
            $this->line('Blade left something in them this audit cannot substitute — a directive that');
            $this->line('opens a block has no stand-in, because what remains is a fragment rather than an');
            $this->line('expression. Parsing it anyway would produce a verdict about Blade, so these are');
            $this->line('listed rather than counted:');
            $this->line('');

            foreach (array_slice($unchecked, 0, 10) as $entry) {
                $this->line(sprintf('  %s:%d', $entry['file'], $entry['line']));
                $this->line(sprintf('    %s="%s"', $entry['attribute'], $entry['expression']));
                $this->line('');
            }

            if (count($unchecked) > 10) {
                $this->line(sprintf('  …and %d more.', count($unchecked) - 10));
                $this->line('');
            }
        }

        // The passes that rest on a placeholder.
        //
        // These expressions passed, and the pass is real as far as it goes — the grammar
        // accepted what was left after Blade came out. What it does not cover is the text
        // that was taken out, and the reader has no way to know that from a PASS alone.
        // Counted and not listed. An interpolated prop in an `x-data` object is the ordinary way
        // to write Alpine in Blade, so a template rests on many substitutions, and printing ten
        // arbitrary `BLADE = BLADE` lines out of them teaches nothing. The count carries the
        // honest half: a PASS here does not cover the rendered form. An encoder among them is
        // not here but in its own block below, because that one is a finding.
        if ($unresolved !== []) {
            $this->line('');
            $this->warn(sprintf('%d expression(s) passed on a substitution rather than a measurement.', count($unresolved)));
            $this->line('');
            $this->line('Blade renders these before Alpine reads them, so this audit stood an identifier');
            $this->line('in for the part it cannot see. The grammar accepted what was left; nothing here');
            $this->line('says the rendered form is accepted, and this is NOT counted as a failure.');
        }

        // Before the verdict, for the same reason `unchecked` is: a PASS read without
        // this next to it says more than the audit checked.
        if ($warnings !== []) {
            $this->line('');
            $this->warn(sprintf('%d expression(s) parse but may not EVALUATE.', count($warnings)));
            $this->line('');
            $this->line('The CSP evaluator refuses a VALUE, not a name: it throws on any property access');
            $this->line('that lands in the set built from `globalThis`. So a chain can resolve completely,');
            $this->line('run, and be rejected at the moment it touches something that happens to be a');
            $this->line('global — `$el.ownerDocument.location` reaches `window.location` by another route.');
            $this->line('');
            $this->line('Warnings, not violations: this rule over-approximates a question about runtime');
            $this->line('values, so check each one rather than trusting it.');
            $this->line('');

            foreach (array_slice($warnings, 0, 20) as $entry) {
                $this->line(sprintf('  %s:%d', $entry['file'], $entry['line']));
                $this->line(sprintf('    %s="%s"', $entry['attribute'], $entry['expression']));
                $this->line(sprintf('    %s', $entry['warning']));
                $this->line('');
            }

            if (count($warnings) > 20) {
                $this->line(sprintf('  …and %d more.', count($warnings) - 20));
                $this->line('');
            }

            $this->line('The supported shape is a registered component:');
            $this->line('');
            $this->line("  Alpine.data('reload', () => ({ reload() { window.location.reload() } }))");
            $this->line('  <div x-data="reload" x-on:locale-changed.window="reload">');
            $this->line('');
        }

        // A placement finding, the mirror of the one below: Laravel's encoder where the
        // attribute's belongs. It needs no guess about the data, because the attribute's encoder
        // writes every shape correctly and Laravel's only some (see unresolvedReason()).
        if ($encoders !== []) {
            $this->line('');
            $this->error(sprintf(
                '%d Alpine expression(s) hand a value over with Js::from() or @js(), the encoder for a <script> block:',
                count($encoders),
            ));
            $this->line('');

            foreach (array_slice($encoders, 0, 10) as $entry) {
                $this->line(sprintf('  %s:%d', $entry['file'], $entry['line']));
                $this->line(sprintf('    %s="%s"', $entry['attribute'], $entry['expression']));
                $this->line('');
            }

            if (count($encoders) > 10) {
                $this->line(sprintf('  …and %d more.', count($encoders) - 10));
                $this->line('');
            }

            $this->line('In an attribute it is the wrong encoder. A non-empty ARRAY or OBJECT comes out as');
            $this->line("JSON.parse('…'), and JSON is the one name Alpine's CSP evaluator cannot resolve,");
            $this->line('so the expression parses, runs, and dies silently. A STRING comes out with its');
            $this->line('quotes, apostrophes, ampersands and angle brackets as \u escapes, which a CSP');
            $this->line('tokenizer before Alpine 3.17.2 reads back as letters. A number, a boolean or null');
            $this->line('comes out right from both encoders, so moving every call loses nothing:');
            $this->line('');
            $this->line('  x-data="panel({{ \Pushery\WireKit\Support\AlpinePayload::from($config) }})"');
            $this->line('');
            $this->line('AlpinePayload writes every shape as a literal the CSP evaluator reads, and Blade\'s');
            $this->line('{{ }} escapes it for the attribute. Do not write the literal by hand instead: the');
            $this->line('next apostrophe in the data ends it.');
            $this->line('');
        }

        // A placement finding, printed before the verdict for the same reason the unchecked
        // ones are: the verdict must be the last thing on screen and must not be readable
        // without this qualifying it.
        if ($inScript !== []) {
            $this->line('');
            $this->error(sprintf(
                '%d Alpine payload(s) sit inside a <script> block, where HTML escaping does not reach:',
                count($inScript),
            ));
            $this->line('');

            foreach (array_slice($inScript, 0, 10) as $entry) {
                $this->line(sprintf('  %s:%d  %s', $entry['file'], $entry['line'], $entry['encoder']));
            }

            if (count($inScript) > 10) {
                $this->line(sprintf('  …and %d more.', count($inScript) - 10));
            }

            $this->line('');
            $this->line('A payload containing the closing-tag sequence ends the block there, and every');
            $this->line('character after it is parsed as markup rather than as data. Nothing escapes it in');
            $this->line('this context — that is what a script context means.');
            $this->line('');
            $this->line('AlpinePayload is the encoder for a directive ATTRIBUTE. Inside a script block the');
            $this->line('right one is Laravel\'s Js::from, which escapes the angle brackets as well. In an');
            $this->line('attribute Js::from is wrong for the opposite reason, so this is a placement');
            $this->line('question rather than a preference.');
            $this->line('');
        }

        // Last of the qualifiers, so it sits directly above the verdict it qualifies.
        //
        // This is a statement about the surface rather than about any expression, which is
        // why it is neither a violation nor a warning about the code: nothing was found
        // here, because nothing here was read. It stays out of the exit code deliberately —
        // a package's views are not the application's to repair, and reddening its gate on
        // one would get this command removed from the build rather than fixed.
        if ($unscanned !== []) {
            $this->line('');
            $this->warn(sprintf('%d registered view namespace(s) were NOT part of this run.', count($unscanned)));
            $this->line('');
            $this->line('A package registers its views with loadViewsFrom, which writes a namespace hint on');
            $this->line('the view finder and never enters view.paths — so packaged templates are outside');
            $this->line('the default surface of this audit. Their expressions run in the same page under');
            $this->line('the same policy, and one outside the grammar is just as dead there.');
            $this->line('');

            foreach (array_slice($unscanned, 0, 10, true) as $namespace => $dirs) {
                $this->line(sprintf('  %s::', $namespace));

                foreach ($dirs as $dir) {
                    $this->line(sprintf('    %s', $dir));
                }
            }

            if (count($unscanned) > 10) {
                $this->line(sprintf('  …and %d more.', count($unscanned) - 10));
            }

            $this->line('');
            $this->line('Run with --vendor to include them, or --path=… to scan one on its own. This is');
            $this->line('not counted as a failure: a defect in a package\'s views is not yours to fix, and');
            $this->line('an audit that fails your build over one gets deleted rather than read.');
        }

        // Reported before the verdict, because a scope that was never registered is not a
        // grammar problem and would otherwise sit under a PASS.
        //
        // What it looks like on the page: the element gets no scope, `x-show` cannot
        // evaluate and therefore never sets `display: none`, while Alpine's init removes
        // `x-cloak` regardless. The panel is visible with every control in it dead — so the
        // symptom points at the stylesheet and the cause is a missing script.
        if ($unregistered !== []) {
            // Two different sentences, and only one of them justifies a ticket.
            //
            // "`x` is not registered" is a claim about the world: no scope, so the panel
            // renders visible and dead. "`x` was not among the registrations I read" is a
            // claim about this run. Printed alike, the second reads as the first, and a
            // report about one run becomes a claim about a package that its maintainers
            // then have to refute.
            //
            // The hint block below already tells these apart per package. It sits under a
            // headline that has already said "nothing registers", though, and the line a
            // reader quotes into a ticket is the offender line — so the distinction has to
            // be where the reader is looking.
            $unverified = array_values(array_filter(
                $unregistered,
                fn (array $hit): bool => ! $this->registrationsCoverPackageOf((string) $hit['file'], $registrationScan),
            ));

            $confirmed = count($unregistered) - count($unverified);

            $this->line('');
            $this->error($unverified === []
                ? sprintf('%d `x-data` expression(s) name a factory nothing registers:', count($unregistered))
                : sprintf(
                    '%d `x-data` expression(s) name a factory this run could not account for '
                    .'(%d unregistered, %d not covered by any registration source read here):',
                    count($unregistered),
                    $confirmed,
                    count($unverified),
                ));
            $this->line('');

            $unverifiedKeys = [];

            foreach ($unverified as $hit) {
                $unverifiedKeys[$hit['file'].':'.$hit['line'].':'.$hit['name']] = true;
            }

            foreach (array_slice($unregistered, 0, 20) as $hit) {
                $this->line(sprintf('  %s:%d', $hit['file'], $hit['line']));
                $this->line(isset($unverifiedKeys[$hit['file'].':'.$hit['line'].':'.$hit['name']])
                    ? sprintf(
                        '    x-data="%s" — `%s` is not in the registrations this run read. Its package\'s own source was not among them.',
                        $hit['expression'],
                        $hit['name'],
                    )
                    : sprintf('    x-data="%s" — `%s` is not registered.', $hit['expression'], $hit['name']));
            }

            if (count($unregistered) > 20) {
                $this->line(sprintf('  …and %d more.', count($unregistered) - 20));
            }

            $this->line('');
            $this->line('Each of these renders VISIBLE and dead: no scope means `x-show` never evaluates,');
            $this->line('so it never hides anything, and Alpine still removes `x-cloak`. Register the factory');
            $this->line('with Alpine.data(), or load the bundle that does.');

            foreach ($this->registrationSourceHint($unregistered, $registrationScan) as $line) {
                $this->line($line);
            }
        }

        if ($offenders === [] && ($inScript !== [] || $unregistered !== [] || $encoders !== [])) {
            return self::FAILURE;
        }

        if ($offenders === []) {
            // The unqualified sentence is reserved for the run that earned it: printed
            // whenever nothing failed, it would claim "resolves in scope" for a run where the
            // deciding text had been substituted away before the parser ever saw it.
            $verdict = match (true) {
                $unchecked === [] && $unresolved === [] => 'PASS — every expression parses under Alpine\'s CSP grammar and resolves in scope.',
                $unchecked === [] => 'PASS — with '.count($unresolved).' expression(s) resting on a substitution (listed above).',
                default => 'PASS — every expression this audit could check parses under Alpine\'s CSP grammar.',
            };

            // The verdict carries the surface, for the same reason it carries the substitution
            // count: a developer who reads PASS stops looking, so everything that qualifies it
            // has to be in the sentence they stop on. An unqualified PASS over an incomplete
            // surface reads exactly like one over a complete surface — and that is how an
            // application ran green for three weeks while its pages threw on every request.
            if ($unscanned !== []) {
                $verdict = rtrim($verdict, '.').sprintf(
                    ' — over the scanned surface only, with %d registered namespace(s) outside it (listed above).',
                    count($unscanned),
                );
            }

            // The `x-data` half of this command is gated on a non-empty registration set, so a
            // PASS earned with an empty one is a pass over a check that never ran.
            // The qualifier belongs in the verdict for the same reason the unscanned one does:
            // a developer who reads PASS stops reading, and everything that limits it has to be
            // in the sentence they stop on. It is already explained three paragraphs up; that is
            // where the repair is, and this is where the reader is.
            if ($registrationScan['names'] === []) {
                $verdict = rtrim($verdict, '.').' — grammar only. `x-data` was NOT checked: no '
                    .'Alpine.data registration was found to hold it against.';
            }

            $this->info($verdict);

            return self::SUCCESS;
        }

        $this->line('');
        $this->error(sprintf('%d expression(s) will never be evaluated under a CSP without \'unsafe-eval\':', count($offenders)));
        $this->line('');

        foreach (array_slice($offenders, 0, 40) as $offender) {
            $this->line(sprintf('  %s:%d', $offender['file'], $offender['line']));
            $this->line(sprintf('    %s="%s"', $offender['attribute'], $offender['expression']));
            $this->line(sprintf('    %s', $offender['error']));
            $this->line('');
        }

        if (count($offenders) > 40) {
            $this->line(sprintf('  …and %d more.', count($offenders) - 40));
            $this->line('');
        }

        // The fix is the same one nearly every time, so it is worth stating once
        // rather than leaving each developer to rediscover it.
        $this->line('The fix is almost always the same: move the logic into your Alpine component');
        $this->line('factory and call a method from the directive. A factory is plain JavaScript in a');
        $this->line('bundled file, where none of these restrictions apply — and an expression reduced');
        $this->line('to a method call parses under BOTH builds, so one template serves both.');
        $this->line('');
        $this->line('The grammar accepts: assignments, ternaries, object and array literals, calls,');
        $this->line('member and index access, ++/--, unary, and the usual binary/logical operators.');
        $this->line('It rejects: arrow functions, template literals, optional chaining, nullish');
        $this->line('coalescing, spread, `new`, function expressions, and several statements in one');
        $this->line('attribute.');

        // Printed only when the parser that just judged your files actually rejects it.
        // `@alpinejs/csp` accepts a reserved word as a member name from 3.17.3 on, and this
        // block fires on any offender, so stated unconditionally it would tell developers on a
        // current build to rewrite methods that work. `null` means the run could not ask, and
        // then it says nothing: silence is recoverable, a confident wrong instruction is not.
        if ($this->reservedWordAsMember === false) {
            $this->line('A method named after an operator or a literal needs index access here:');
            $this->line('`$wire.delete(…)` does not parse, `$wire[\'delete\'](…)` does. That is the whole');
            // Naming the set rather than the category, because the category is much wider than
            // the set: every other reserved word is read as an ordinary identifier here, so a
            // developer told "a JavaScript keyword" renames methods that were never affected.
            $this->line('set: delete false in instanceof new null true typeof undefined void.');
            $this->line('Upgrading `@alpinejs/csp` to 3.17.3 or newer removes that restriction.');
        }

        return self::FAILURE;
    }

    /**
     * Did this run read a registration source for the package this file belongs to?
     *
     * `false` means the run cannot answer "is it registered" for that file — not that the
     * answer is no. The two are the same words in a report and opposite in meaning, which is
     * the whole reason this exists.
     *
     * A file outside any package is `true`: the application's own bundles and sources are in
     * the default candidate set, so a name missing from them really is missing. The uncertain
     * case is a package, whose registrations live in its own tree and reach this run only if
     * `registrationSourceIn()` found them and the scan then read them.
     *
     * @param  array{files: array<int, string>, names: array<int, string>}  $registrationScan
     */
    private function registrationsCoverPackageOf(string $file, array $registrationScan): bool
    {
        if (preg_match('#^(.*/vendor/[^/]+/[^/]+)/#', $file, $match) !== 1) {
            return true;
        }

        $source = $this->registrationSourceIn($match[1]);

        if ($source === null) {
            return false;
        }

        $prefix = rtrim($source, '/').'/';

        foreach ($registrationScan['files'] as $read) {
            if ($read === $source || str_starts_with($read, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The question that comes before the repair, when an offending view is a package's.
     *
     * A package that serves its bundle from its own route — a deliberate choice, because an
     * inline `<script>` under a nonce-less `script-src 'self'` is refused, and the browser
     * reports that only as a policy violation the page itself never shows — appears in neither
     * of the sources this run defaults to. Every factory it
     * registers then reads as "named by a view, registered by nothing", which is word for
     * word the report for a genuinely dead panel.
     *
     * That matters because the repair printed above is expensive in the wrong direction:
     * a reader who follows it files a false ticket against a correct package and turns a
     * working screen off. The ticket costs somebody else's time; the shutdown is noticed
     * only when a person misses the panel.
     *
     * So this says, per package, whether the run read the package's own source. When it did
     * and the name is still unregistered, the finding stands; when there is no source to
     * point at, it says so; otherwise it hands over the command that points the run at it,
     * at the place somebody needs it.
     *
     * @param  array<int, array{file: string, line: int, attribute: string, expression: string, name: string}>  $unregistered
     * @param  array{names: list<string>, files: list<string>}  $registrationScan
     * @return list<string>
     */
    private function registrationSourceHint(array $unregistered, array $registrationScan): array
    {
        $packages = [];

        foreach ($unregistered as $hit) {
            if (preg_match('#^(.*/vendor/[^/]+/[^/]+)/#', $hit['file'], $match) === 1) {
                $packages[$match[1]] = true;
            }
        }

        if ($packages === []) {
            return [];
        }

        $lines = [
            '',
            sprintf(
                'At least one of these lives in a package, and that changes the first question. This run '
                .'read %d JavaScript file(s) for registrations;',
                count($registrationScan['files']),
            ),
            'a package that serves its bundle from its own route, or ships it unbuilt, is in none of them.',
            'A factory it registers correctly then reads here exactly like one nothing registers — same',
            'words, opposite meaning. Point --registrations at the package\'s own source before filing',
            'anything upstream or turning a surface off:',
            '',
        ];

        foreach (\array_slice(array_keys($packages), 0, 5) as $root) {
            $views = is_dir($root.'/resources/views') ? $root.'/resources/views' : $root;
            $source = $this->registrationSourceIn($root);

            // The scan now reads a scanned package's own source by itself, so for
            // most packages the printed command is advice the run already took. Telling a
            // reader to point at a file this run has read is worse than saying nothing: they
            // run it, get the identical report, and conclude the tool is broken. When it was
            // already read, the finding is confirmed rather than pending -- which is the more
            // useful sentence, and the one the closing line below promises.
            $alreadyRead = $source !== null && array_filter(
                $registrationScan['files'],
                static fn (string $f): bool => $f === $source || str_starts_with($f, rtrim($source, '/').'/'),
            ) !== [];

            if ($source === null) {
                $lines[] = sprintf('  %s — no resources/js/ or dist/ to point at; find what its provider publishes.', self::shorten($root));
            } elseif ($alreadyRead) {
                $lines[] = sprintf(
                    '  %s — its own %s was read by this run and does not register the name; the finding stands.',
                    self::shorten($root),
                    basename($source),
                );
            } else {
                $lines[] = sprintf(
                    '  php artisan wirekit:csp-audit --path=%s --registrations=%s',
                    self::shorten($views),
                    self::shorten($source),
                );
            }
        }

        if (\count($packages) > 5) {
            $lines[] = sprintf('  …and %d more package(s).', \count($packages) - 5);
        }

        $lines[] = '';
        $lines[] = 'If it still reports them with the package\'s own source in scope, the finding is real.';

        return $lines;
    }

    /**
     * Where a package plausibly keeps the registrations this run did not read.
     *
     * Ordered by how likely it is to be the source rather than a copy: an unbuilt
     * `resources/js` is what an in-house package ships, `dist` is what a package builds
     * for itself, and `public` is what it publishes. The first that exists wins — this is
     * a pointer for a person to check, not a resolution the verdict rests on.
     */
    private function registrationSourceIn(string $packageRoot): ?string
    {
        foreach (['/resources/js', '/dist', '/public'] as $candidate) {
            if (is_dir($packageRoot.$candidate)) {
                return $packageRoot.$candidate;
            }
        }

        return null;
    }

    /**
     * Trim the application root off a path so the printed command is one a person can paste.
     *
     * An absolute path from a container prints a directory the reader does not have.
     */
    private static function shorten(string $path): string
    {
        $root = base_path().'/';

        return str_starts_with($path, $root) ? substr($path, \strlen($root)) : $path;
    }
}
