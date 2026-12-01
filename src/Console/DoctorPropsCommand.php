<?php

declare(strict_types=1);

namespace Pushery\WireKit\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Pushery\WireKit\ComponentRegistry;
use Pushery\WireKit\Support\AttributeTarget;
use Pushery\WireKit\Support\BladeParser;
use Pushery\WireKit\Support\ConventionHints;
use Pushery\WireKit\Support\LegacyAxisProps;
use Pushery\WireKit\Support\PropsParser;
use Pushery\WireKit\Support\StrictnessGate;
use Pushery\WireKit\Support\SuggestSimilar;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionParameter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * Find misspelled props before a page renders.
 *
 * An unknown prop on a WireKit component is not an error at runtime. Blade passes it
 * through to the attribute bag, so `<x-wirekit::button intnet="danger">` renders a
 * perfectly good button in the wrong intent, and the only trace is a log line the
 * developer has to already suspect exists in order to look for it.
 *
 * The strictness gate has known how to detect this since it shipped. What was missing is a
 * way to ask: the knowledge only fired while a page was being rendered, so finding a typo
 * required visiting the page that carried it — which is exactly the visit somebody skips
 * when a page looks right.
 *
 * Static, so it covers a template nobody has opened yet, and modeled on
 * `wirekit:doctor:a11y` down to the `--fail-on` contract, because two doctors that behave
 * differently are two things to learn.
 *
 * It reports a second shape, and that one is a compiler rule rather than a typo: a slot
 * closing tag followed directly by a word is not a closing tag any more. Blade rewrites it
 * to `@endslot` with nothing after it, the word joins the directive name, and the slot never
 * closes — its content is captured into the default slot, the component receives an empty
 * string where it expected the slot, and the directive is printed on the page as text. The
 * failure has no error and no log line of its own; it was found through a test runner
 * reporting an unclosed output buffer, which an application has no equivalent of.
 *
 * It lives here rather than in a doctor of its own because it answers the question this
 * command already asks — what will this template do when it renders — over the same files in
 * the same walk.
 */
#[AsCommand(name: 'wirekit:doctor:props')]
class DoctorPropsCommand extends Command
{
    /**
     * The components that render a native list, and per component the elements a template might
     * write into it in place of the item, with the item to use instead.
     *
     * @var array<string, array{elements: list<string>, item: string}>
     */
    private const LIST_ITEM_ELEMENTS = [
        'data-list' => ['elements' => ['dt', 'dd'], 'item' => 'data-list.item'],
        'timeline' => ['elements' => ['li'], 'item' => 'timeline.item'],
    ];

    protected $signature = 'wirekit:doctor:props
        {path? : Path to scan (defaults to resources/views in the host app)}
        {--fail-on= : Treat findings as a non-zero exit. One of `error` (default) or `none`.}
        {--require-in-scope : Fail when no scanned template uses a WireKit component. For an application that uses WireKit everywhere, an empty scope means the linter went blind.}
        {--fail-on-legacy-axis : Also exit 1 on an older prop spelling. Off by default, because both spellings are supported API for the whole of v2.}
        {--fail-on-convention : Also exit 1 on a house-convention hint: an outlined button, a field of a settings page outside a card, a date or a time that may break. Off by default, because each is valid markup.}';

    protected $description = 'Static-analysis template linter — finds unknown or misspelled props on WireKit components, HTML attributes the rendered element does not use, slots passed as attributes, slot closing tags Blade does not compile as one, elements written into a data-list or timeline where its item belongs, and older prop spellings on the shared semantic axes';

    public function handle(): int
    {
        $path = $this->argument('path') ?: base_path('resources/views');

        if (! is_dir($path)) {
            $this->error("Path not found or not a directory: {$path}");

            return self::FAILURE;
        }

        $failOn = (string) ($this->option('fail-on') ?: 'error');

        if (! in_array($failOn, ['error', 'none'], true)) {
            $this->error("Invalid --fail-on value: {$failOn}. Allowed: error / none.");

            // Failure, never invalid. Every wirekit:* command exits 1 on every error path.
            return self::FAILURE;
        }

        $this->info("Scanning {$path} for unknown props, slots passed as attributes, swallowed slot closes, list items written as bare elements and older prop spellings...");
        $this->line('');

        $findings = [];
        $slotFindings = [];
        $slotAttributeFindings = [];
        $inertAttributeFindings = [];
        $legacyFindings = [];
        $listChildFindings = [];
        $conventionFindings = [];
        // The parts of a path that mark a settings page, for the `content-in-card` hint.
        $settingsPaths = $this->settingsPaths();
        $scanned = 0;

        // Per component, the named slots that are not also props: read from the component's
        // own template once per run rather than once per usage.
        $slotOnlyNames = [];

        // The walk is hoisted so its emptiness can be answered separately from the
        // finding set. Reading zero files and reporting "no unknown props" is a
        // pass about nothing — the same failure `wirekit:csp-audit` refuses one
        // command over, and the reason it refuses applies here word for word: a
        // linter that read nothing and said "clean" is worse than no linter,
        // because you stop looking.
        $bladeFiles = $this->collectBladeFiles($path);

        if ($bladeFiles === []) {
            $this->error(sprintf('Found no Blade templates in %s.', $path));
            $this->line('');
            $this->line('That is a failure rather than a pass: a linter that read nothing');
            $this->line('and reported "clean" is worse than no linter. Check the path.');

            return self::FAILURE;
        }

        // An application's own components that hand their attributes to one WireKit component,
        // read from the `components` directory of the scanned path. A call site of one is checked
        // against the props of the component it hands them to.
        $wrappers = $this->forwardingWrappers($path.'/components');

        // The views the scanned templates include only inside a card, for the `content-in-card`
        // hint: a partial a settings page includes in a card holds its fields in that card.
        $includedInCards = $this->viewsIncludedInCards($bladeFiles, $path);

        foreach ($bladeFiles as $file) {
            $contents = (string) file_get_contents($file);

            $usesWrapper = false;

            foreach (array_keys($wrappers) as $wrapperName) {
                if (str_contains($contents, '<x-'.$wrapperName)) {
                    $usesWrapper = true;

                    break;
                }
            }

            if (! str_contains($contents, '<x-wirekit::') && ! $usesWrapper) {
                continue;
            }

            $scanned++;

            foreach ($this->gluedSlotCloses($contents) as $glued) {
                $slotFindings[] = [
                    'file' => str_replace(base_path().'/', '', $file),
                    'line' => $glued['line'],
                    'snippet' => $glued['snippet'],
                    'swallows' => $glued['swallows'],
                ];
            }

            foreach ($this->rawListChildren($contents) as $child) {
                $listChildFindings[] = ['file' => str_replace(base_path().'/', '', $file)] + $child;
            }

            foreach (ConventionHints::find(str_replace(base_path().'/', '', $file), $contents, $settingsPaths, isset($includedInCards[$this->viewName($file, $path)])) as $hint) {
                $conventionFindings[] = ['file' => str_replace(base_path().'/', '', $file)] + $hint;
            }

            foreach (BladeParser::extractWireKitComponentUsagesFromSource($contents) as $usage) {
                // A flat list of names, and getting this shape wrong is silent in both
                // directions. `extractProps` returns prop records (name, default, type_hint
                // …), while `unknownPropNames` compares with `in_array($key, $declared)` —
                // against the values. Hand it the records and every attribute is unknown;
                // hand it a name-keyed map and every attribute is unknown again, because the
                // names are then keys. Neither mistake throws; both just report a correct
                // template as full of typos.
                // Read before the unknown-prop pass, and deliberately not inside it: an older
                // spelling is a declared prop, so it never reaches `unknownPropNames` and
                // cannot be found by widening that check.
                foreach (LegacyAxisProps::findIn($usage['name'], $usage['attributes']) as $legacy => $canonical) {
                    $legacyFindings[] = [
                        'file' => str_replace(base_path().'/', '', $file),
                        'component' => $usage['name'],
                        'legacy' => $legacy,
                        'canonical' => $canonical,
                    ];
                }

                // `acceptedPropNames()`, not `extractProps()`: the question here is whether
                // Blade would do anything with this attribute, and it does for an `@aware` key
                // written straight onto the tag as much as for a declared prop. Asking the
                // narrower question reported `variant` on `accordion.item` — a call in this
                // package's own `faq-item` — as a typo, while the runtime warning over the same
                // render stayed correctly quiet.
                $declared = ComponentRegistry::acceptedPropNames($usage['name']);

                // A named slot written as an attribute never reaches the slot. The value lands
                // in the attribute bag, a name that is also an HTML attribute renders as one
                // (`title` becomes a tooltip), and the slot stays empty, so the heading or the
                // action it was meant to be is simply missing. Only a slot that is not also a
                // prop is meant here: a name that is both is right either way. A template with no
                // resolvable `@props` is skipped, as the unknown-prop check below skips it: an
                // internal partial handed its data as attributes reads every `$name` it prints
                // as a slot, and there is nothing to tell a slot from a variable against.
                $slotOnlyNames[$usage['name']] ??= $declared === [] ? [] : array_values(array_diff(
                    array_column(ComponentRegistry::slotsOf($usage['name']), 'name'),
                    ['slot'],
                    $declared,
                ));

                $asAttribute = array_values(array_filter(
                    $usage['attributes'],
                    fn (string $attribute): bool => in_array(
                        lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $attribute)))),
                        $slotOnlyNames[$usage['name']],
                        true,
                    ),
                ));

                foreach ($asAttribute as $attribute) {
                    $slotAttributeFindings[] = [
                        'file' => str_replace(base_path().'/', '', $file),
                        'component' => $usage['name'],
                        'attribute' => $attribute,
                        'slot' => lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $attribute)))),
                    ];
                }

                // An empty declared list means the component has no `@props` to
                // resolve (`glass`), and against an empty list every attribute
                // reads as unknown. The gate returns early on exactly this, so the wave of
                // phantom findings cannot happen here — but say so, because a reader
                // wondering why a file is quiet deserves the reason in the code.
                // Reported once, as a slot, rather than a second time as an unknown prop.
                foreach (StrictnessGate::unknownPropNames(array_fill_keys(array_diff($usage['attributes'], $asAttribute), true), $declared) as $unknown) {
                    $suggestions = SuggestSimilar::byLevenshtein($unknown, $declared);

                    $findings[] = [
                        'file' => str_replace(base_path().'/', '', $file),
                        'component' => $usage['name'],
                        'prop' => $unknown,
                        'suggestions' => $suggestions,
                    ];
                }

                // Valid HTML, but not on the element this component renders its attributes onto:
                // `value` on a component whose bag lands on a `<span>` is an attribute nothing
                // reads, and the value never reaches the page.
                foreach (AttributeTarget::meaninglessOn($usage['name'], array_values(array_diff($usage['attributes'], $asAttribute)), $declared) as $attribute) {
                    $inertAttributeFindings[] = [
                        'file' => str_replace(base_path().'/', '', $file),
                        'component' => $usage['name'],
                        'attribute' => $attribute,
                        'elements' => AttributeTarget::elementsFor($usage['name']) ?? [],
                    ];
                }
            }

            // Call sites of the application's forwarding components. Only the unknown-prop question
            // is asked there: the wrapper sets what it sets, and the caller's attributes reach the
            // WireKit component as they would on its own tag.
            if ($usesWrapper) {
                foreach (BladeParser::tagsFromSource($contents) as $tag) {
                    $wrapperName = substr($tag['name'], 2);

                    if (! str_starts_with($tag['name'], 'x-') || ! isset($wrappers[$wrapperName]) || $tag['terminator'] === '<') {
                        continue;
                    }

                    $wrapper = $wrappers[$wrapperName];
                    $declared = ComponentRegistry::acceptedPropNames($wrapper['target']);

                    // A target whose props cannot be resolved would make every attribute unknown.
                    if ($declared === []) {
                        continue;
                    }

                    $declared = array_values(array_unique([...$declared, ...$wrapper['own']]));
                    $attributes = array_values(array_unique(array_map(
                        static fn (string $a): string => ltrim($a, ':'),
                        $tag['attributes'],
                    )));

                    foreach (StrictnessGate::unknownPropNames(array_fill_keys($attributes, true), $declared) as $unknown) {
                        $findings[] = [
                            'file' => str_replace(base_path().'/', '', $file),
                            'component' => $wrapper['target'],
                            'prop' => $unknown,
                            'suggestions' => SuggestSimilar::byLevenshtein($unknown, $declared),
                            'via' => $wrapperName,
                        ];
                    }
                }
            }
        }

        if ($findings === [] && $slotFindings === [] && $slotAttributeFindings === [] && $inertAttributeFindings === [] && $listChildFindings === [] && $legacyFindings === [] && $conventionFindings === []) {
            // Two different clean results, and collapsing them is how the first one
            // hides. Templates exist but none of them use a WireKit component: the
            // run is honest, there was simply nothing in scope — so it succeeds and
            // says the count out loud rather than implying it checked something.
            if ($scanned === 0) {
                // Two readings of one state, and which is right depends on the
                // caller rather than on us. For a library, "nothing in scope" is
                // not a fault: an application may simply not use the components,
                // and a linter that failed there would be switched off. For an
                // application that uses them everywhere, the same state means the
                // linter went blind — a second view path, a renamed directory, a
                // `path` argument pointing somewhere empty.
                //
                // So the default stays permissive and the caller gets a flag. The
                // alternative a developer is left with otherwise is matching this
                // sentence in a shell script, which is a text interface nobody
                // agreed to: rewording it silently deletes their check. That is
                // the same dependency the empty-directory and no-templates cases
                // were given exits for; this is the third layer.
                //
                // Deliberately not a scraped count. "Scanned N template(s)"
                // answers the neighboring question — how many files ran, not how
                // many were in scope — and a tree full of templates and no
                // WireKit component reads as a large number and looks healthy.
                if ($this->option('require-in-scope')) {
                    $this->error(sprintf(
                        'Scanned %d Blade template(s); none of them use a WireKit component.',
                        count($bladeFiles),
                    ));
                    $this->line('');
                    $this->line('--require-in-scope was given, so this is a failure rather than a pass:');
                    $this->line('the linter had nothing to measure. Check the path and the view tree.');

                    return self::FAILURE;
                }

                $this->info(sprintf(
                    'Scanned %d Blade template(s); none of them use a WireKit component, so there was nothing to check.',
                    count($bladeFiles),
                ));

                return self::SUCCESS;
            }

            $this->info(sprintf(
                'No unknown props found, and no slot closing tag swallowed by the text after it, across %d template(s) using WireKit components.',
                $scanned
            ));

            return self::SUCCESS;
        }

        foreach ($findings as $finding) {
            $this->line(sprintf(
                '  <fg=yellow>%s</> — %s has no prop <fg=red>%s</>%s',
                $finding['file'],
                isset($finding['via'])
                    ? "<x-{$finding['via']}>, which hands its attributes to <x-wirekit::{$finding['component']}>,"
                    : "<x-wirekit::{$finding['component']}>",
                $finding['prop'],
                $finding['suggestions'] === []
                    ? ''
                    : ' — did you mean '.implode(' or ', array_map(fn ($s) => "`{$s}`", $finding['suggestions'])).'?'
            ));
        }

        if ($findings !== []) {
            $this->line('');
            $this->warn(sprintf('%d unknown prop(s) across %d template(s).', count($findings), $scanned));
            $this->line('An unknown prop is not an error at render time — it lands in the attribute bag and');
            $this->line('the component renders with its default instead. That is why these are worth finding');
            $this->line('here rather than by noticing a page looks subtly wrong.');
        }

        foreach ($slotAttributeFindings as $finding) {
            $this->line(sprintf(
                '  <fg=yellow>%s</> — <x-wirekit::%s> takes <fg=red>%s</> as a slot, not an attribute: pass it as %s',
                $finding['file'],
                $finding['component'],
                $finding['attribute'],
                OutputFormatter::escape('<x-slot:'.$finding['slot'].'>')
            ));
        }

        if ($slotAttributeFindings !== []) {
            $this->line('');
            $this->warn(sprintf('%d slot(s) passed as an attribute.', count($slotAttributeFindings)));
            $this->line('A slot written as an attribute never reaches the slot: the value lands in the attribute');
            $this->line('bag, where a name that is also an HTML attribute renders as one (a `title` becomes a');
            $this->line('tooltip), and the slot stays empty. A test that looks for the text still passes, because');
            $this->line('the text is on the page, inside the attribute.');
        }

        foreach ($inertAttributeFindings as $finding) {
            $this->line(sprintf(
                '  <fg=yellow>%s</> — <x-wirekit::%s> renders <fg=red>%s</> onto %s, where it means nothing',
                $finding['file'],
                $finding['component'],
                $finding['attribute'],
                // A template that picks between two elements is named with both.
                OutputFormatter::escape(implode(' or ', array_map(static fn (string $element): string => '<'.$element.'>', $finding['elements'])))
            ));
        }

        if ($inertAttributeFindings !== []) {
            $this->line('');
            $this->warn(sprintf('%d attribute(s) the rendered element does not use.', count($inertAttributeFindings)));
            $this->line('Each is valid HTML on some element, but not on the one this component renders its');
            $this->line('attributes onto, so the value never reaches the page. A test that looks for the text');
            $this->line('still passes, because the text is on the page, inside the attribute. Pass it through');
            $this->line('the component\'s own prop or slot instead.');
        }

        foreach ($listChildFindings as $finding) {
            $this->line(sprintf(
                '  <fg=yellow>%s:%d</> — <fg=red>%s</> is written straight into <x-wirekit::%s>: write %s instead',
                $finding['file'],
                $finding['line'],
                OutputFormatter::escape('<'.$finding['element'].'>'),
                $finding['component'],
                OutputFormatter::escape('<x-wirekit::'.$finding['item'].'>')
            ));
        }

        if ($listChildFindings !== []) {
            $this->line('');
            $this->warn(sprintf('%d element(s) written into a list where its item belongs.', count($listChildFindings)));
            $this->line('The element is a valid child of the list, so the page renders without an error, but it');
            $this->line('gets none of what the item draws: the layout of the list, the color and weight of a');
            $this->line('label, the marker of a timeline entry. The item renders the same elements with all of it.');
        }

        foreach ($slotFindings as $finding) {
            // The snippet is markup, and the console formatter reads `<…>` as its own styling
            // tags — printed raw, the very thing being reported would be eaten on its way to
            // the reader.
            $this->line(sprintf(
                '  <fg=yellow>%s:%d</> — a slot closing tag is followed directly by %s: <fg=red>%s</>',
                $finding['file'],
                $finding['line'],
                $finding['swallows'] ? 'a parenthesis' : 'text',
                OutputFormatter::escape($finding['snippet'])
            ));
        }

        if ($slotFindings !== []) {
            $swallowing = count(array_filter($slotFindings, static fn (array $finding): bool => $finding['swallows']));

            $this->line('');
            $this->warn(sprintf('%d slot closing tag(s) Blade does not compile as written.', count($slotFindings)));
            $this->line('Blade rewrites a slot closing tag to `@endslot` with a space before it and nothing');
            $this->line('after, so whatever follows becomes part of the directive.');

            if ($swallowing < count($slotFindings)) {
                $this->line('Followed by a word or `::`, the directive is one Blade does not know: the slot never');
                $this->line('closes, its content lands in the default slot, the component is handed an empty');
                $this->line('string for it, and the directive is printed on the page as text.');
            }

            if ($swallowing > 0) {
                $this->line('Followed by a parenthesis, the parenthesis becomes the directive\'s argument list: the');
                $this->line('slot closes, and the parenthesized text never reaches the page.');
            }

            $this->line('Put a line break after the closing tag — or a space, unless the next character is a');
            $this->line('parenthesis.');
        }

        foreach ($legacyFindings as $finding) {
            $this->line(sprintf(
                '  <fg=yellow>%s</> — <x-wirekit::%s %s=…> is the older spelling of <fg=green>%s</>',
                $finding['file'],
                $finding['component'],
                $finding['legacy'],
                $finding['canonical']
            ));
        }

        if ($legacyFindings !== []) {
            $this->line('');

            // Said out loud when this is the only class present, because the all-clean line
            // lives in a branch this run did not take. Without it a reader sees a list of
            // advisories and cannot tell whether the linter got as far as the two checks
            // that actually break a page.
            if ($findings === [] && $slotFindings === [] && $slotAttributeFindings === [] && $inertAttributeFindings === [] && $listChildFindings === []) {
                $this->info(sprintf(
                    'No unknown props, and no slot closing tag swallowed by the text after it, across %d template(s).',
                    $scanned
                ));
                $this->line('');
            }

            $this->line(sprintf('%d prop(s) written in the older spelling of a shared axis.', count($legacyFindings)));
            $this->line('Nothing is broken: both spellings resolve to the same value and both are supported');
            $this->line('for the whole of v2. The kit settled on `intent` for the color role and `surface` for');
            $this->line('the surface treatment, so one vocabulary reads the same across every component —');
            $this->line('this is where you find out which one that is, rather than by comparing two pages.');

            if (! $this->option('fail-on-legacy-axis')) {
                $this->line('Pass --fail-on-legacy-axis to make these a failure once your own tree is converted.');
            }
        }

        foreach ($conventionFindings as $finding) {
            $this->line(sprintf('  %s:%d  [%s] %s', $finding['file'], $finding['line'], $finding['rule'], $finding['message']));
        }

        if ($conventionFindings !== []) {
            $this->line('');
            $this->line(sprintf('%d place(s) that leave a house convention.', count($conventionFindings)));
            $this->line('Each is valid markup and renders, so none of them fails the lint unless asked to. The');
            $this->line('conventions are what keeps one application reading as one: buttons are filled and take');
            $this->line('their rank from `intent`, the fields of a settings page stand in cards, and a date or a');
            $this->line('time a reader sees stays on one line.');

            if (! $this->option('fail-on-convention')) {
                $this->line('Pass --fail-on-convention to make these a failure.');
            }
        }

        // Two independent verdicts under one master switch. Folding them together is what
        // would make the advisory class dishonest: an older spelling is valid API, so it must
        // not turn a passing lint into a failing one unless the caller asked for exactly that.
        // `--fail-on=none` still wins over both — it is the documented "report, never gate".
        $failed = $failOn !== 'none' && (
            $findings !== []
            || $slotFindings !== []
            || $slotAttributeFindings !== []
            || $inertAttributeFindings !== []
            || $listChildFindings !== []
            || ($legacyFindings !== [] && $this->option('fail-on-legacy-axis'))
            || ($conventionFindings !== [] && $this->option('fail-on-convention'))
        );

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Slot closing tags Blade will not compile as one.
     *
     * `ComponentTagCompiler::compileSlots()` rewrites every slot closing tag to `@endslot`
     * with a space before it and nothing after, and the directive compiler then reads what
     * follows as part of the directive. A word or `::` makes it a single unknown directive,
     * which stays in the page as text, and `endSlot()` does not run: the named slot is still
     * the empty string the opening call seeded, its content is captured into the default
     * slot, and an output buffer stays open. A parenthesis — even after spaces or tabs —
     * becomes the argument list of `@endslot` itself, so the slot closes and only the
     * parenthesized text never reaches the page; `swallows` marks that form.
     *
     * Nothing about that throws or logs. It was found through a test runner reporting
     * "did not close its own output buffers", which an application has no equivalent of.
     *
     * The tag half of the pattern is Laravel's own, so this matches exactly what the
     * compiler rewrites and nothing it leaves alone.
     *
     * @return list<array{line: int, snippet: string, swallows: bool}>
     */
    private function gluedSlotCloses(string $contents): array
    {
        $hits = [];

        foreach (explode("\n", $contents) as $index => $line) {
            if (preg_match('/<\/\s*x[\-:]slot[^>]*>(?=\w|::|[ \t]*\()/', $line) === 1) {
                $hits[] = [
                    'line' => $index + 1,
                    'snippet' => mb_substr(trim($line), 0, 120),
                    // The parenthesis form only when no word or `::` form sits on the same line,
                    // because that one leaves the slot open whatever else the line holds.
                    'swallows' => preg_match('/<\/\s*x[\-:]slot[^>]*>(?=\w|::)/', $line) !== 1,
                ];
            }
        }

        return $hits;
    }

    /**
     * Elements written straight into a component that renders a native list, where its item belongs.
     *
     * `data-list` renders a `<dl>` and `timeline` an `<ol>`, so a `<dt>`, `<dd>` or `<li>` placed in
     * the slot is a valid child of the list in the browser and renders without a word. It gets none
     * of what the item draws: the list's layout, the label's color and weight, the timeline's marker
     * and connector. Only the direct children are read; an element inside an item's own slot is that
     * item's content.
     *
     * The walk counts depth over the opening tags `BladeParser::tagsFromSource()` returns and the
     * closing tags around them, with comments blanked first so that markup in a comment is not
     * counted. Blade's directives are not elements, so a child inside a `@foreach` is still a
     * direct child.
     *
     * @return list<array{line: int, component: string, element: string, item: string}>
     */
    private function rawListChildren(string $contents): array
    {
        if (! str_contains($contents, '<x-wirekit::data-list') && ! str_contains($contents, '<x-wirekit::timeline')) {
            return [];
        }

        $contents = BladeParser::blankComments($contents);

        /**
         * Opening tags and closing tags in the order of the source, each with what the walk needs.
         *
         * @var list<array{offset: int, close: false, name: string, selfClosing: bool}|array{offset: int, close: true, name: string}> $events
         */
        $events = [];

        foreach (BladeParser::tagsFromSource($contents) as $tag) {
            if ($tag['terminator'] !== '>') {
                continue;
            }

            $events[] = [
                'offset' => $tag['start'],
                'close' => false,
                'name' => strtolower($tag['name']),
                'selfClosing' => str_ends_with(rtrim(substr($contents, $tag['attrStart'], $tag['attrEnd'] - $tag['attrStart'])), '/'),
            ];
        }

        preg_match_all('/<\/\s*([a-zA-Z][\w:.-]*)\s*>/', $contents, $closings, PREG_OFFSET_CAPTURE);

        foreach ($closings[1] as $index => [$name]) {
            $events[] = ['offset' => (int) $closings[0][$index][1], 'close' => true, 'name' => strtolower($name)];
        }

        usort($events, static fn (array $a, array $b): int => $a['offset'] <=> $b['offset']);

        $void = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
        $hits = [];

        foreach ($events as $position => $event) {
            $component = $event['close'] || $event['selfClosing'] || ! str_starts_with($event['name'], 'x-wirekit::')
                ? null
                : substr($event['name'], strlen('x-wirekit::'));

            if ($component === null || ! isset(self::LIST_ITEM_ELEMENTS[$component])) {
                continue;
            }

            $depth = 0;

            foreach (array_slice($events, $position + 1) as $inner) {
                if ($inner['close']) {
                    if ($depth === 0) {
                        // The list's own closing tag, or a stray one: either way the slot ends here.
                        break;
                    }

                    $depth--;

                    continue;
                }

                if ($depth === 0 && in_array($inner['name'], self::LIST_ITEM_ELEMENTS[$component]['elements'], true)) {
                    $hits[] = [
                        'line' => substr_count($contents, "\n", 0, $inner['offset']) + 1,
                        'component' => $component,
                        'element' => $inner['name'],
                        'item' => self::LIST_ITEM_ELEMENTS[$component]['item'],
                    ];
                }

                if (! $inner['selfClosing'] && ! in_array($inner['name'], $void, true)) {
                    $depth++;
                }
            }
        }

        return $hits;
    }

    /**
     * The application's components that hand their attributes to exactly one WireKit component.
     *
     * An application often gives a component a role of its own, `<x-button.main>` for a
     * `<x-wirekit::button surface="filled" intent="primary" {{ $attributes }}>`, and every
     * attribute a caller writes on the role reaches the WireKit component. A misspelled prop there
     * lands in the attribute bag exactly as it does on the WireKit tag, so it is checked against
     * the same props, and against the props the wrapper declares for itself.
     *
     * Only a template that passes `$attributes` to exactly one WireKit tag counts: with two, which
     * of them a caller's attribute is meant for cannot be known. A wrapper of a wrapper is not
     * followed.
     *
     * @return array<string, array{target: string, own: list<string>}> tag name => WireKit component and the wrapper's own props
     */
    private function forwardingWrappers(string $componentsDir): array
    {
        if (! is_dir($componentsDir)) {
            return [];
        }

        $wrappers = [];
        $root = rtrim($componentsDir, '/');

        foreach ($this->collectBladeFiles($root) as $file) {
            $contents = (string) file_get_contents($file);

            if (! str_contains($contents, '<x-wirekit::') || ! str_contains($contents, '$attributes')) {
                continue;
            }

            $targets = [];

            foreach (BladeParser::tagsFromSource($contents) as $tag) {
                if (! str_starts_with($tag['name'], 'x-wirekit::') || $tag['terminator'] === '<') {
                    continue;
                }

                if (str_contains(substr($contents, $tag['attrStart'], $tag['attrEnd'] - $tag['attrStart']), '$attributes')) {
                    $targets[] = substr($tag['name'], strlen('x-wirekit::'));
                }
            }

            if (count($targets) !== 1 || preg_match('/^[a-z0-9\-.]+$/', $targets[0]) !== 1) {
                continue;
            }

            // `button/main.blade.php` is `<x-button.main>`, and `button/index.blade.php` is `<x-button>`.
            $name = str_replace('/', '.', substr($file, strlen($root) + 1, -strlen('.blade.php')));
            $name = (string) preg_replace('/(^|\.)index$/', '', $name);

            if ($name === '') {
                continue;
            }

            // A class component declares its props in its constructor, and Laravel takes them out
            // of the attribute bag before the template renders: they never reach the target.
            $wrappers[$name] = [
                'target' => $targets[0],
                'own' => array_values(array_unique([
                    ...array_column(PropsParser::parseSource($contents), 'name'),
                    ...$this->classComponentProps($name),
                ])),
            ];
        }

        return $wrappers;
    }

    /**
     * The constructor parameters of the class Blade takes for an application component, by the
     * name of its tag: a class registered under that name, or the one Laravel guesses from it
     * (`button.main` is `App\View\Components\Button\Main`). An anonymous component has none.
     *
     * @return list<string>
     */
    private function classComponentProps(string $name): array
    {
        $class = Blade::getClassComponentAliases()[$name] ?? null;

        if (! is_string($class)) {
            try {
                $namespace = app()->getNamespace();
            } catch (Throwable) {
                $namespace = 'App\\';
            }

            $class = $namespace.'View\\Components\\'.implode('\\', array_map(
                static fn (string $part): string => Str::studly($part),
                explode('.', $name),
            ));
        }

        if (! class_exists($class)) {
            return [];
        }

        $constructor = (new ReflectionClass($class))->getConstructor();

        return $constructor === null ? [] : array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            $constructor->getParameters(),
        );
    }

    /**
     * The views the scanned templates include only inside a card surface, keyed by name. A view
     * counts when every place that includes it has a card open around the include, or is itself
     * such a view. A view no scanned template includes, and one included once outside a card,
     * does not.
     *
     * @param  list<string>  $files
     * @return array<string, true>
     */
    private function viewsIncludedInCards(array $files, string $root): array
    {
        /** @var array<string, list<array{from: string, inCard: bool}>> $sites */
        $sites = [];

        foreach ($files as $file) {
            $contents = (string) file_get_contents($file);

            if (! str_contains($contents, '@include')) {
                continue;
            }

            foreach (ConventionHints::includes($contents) as $include) {
                $sites[str_replace('/', '.', $include['view'])][] = ['from' => $this->viewName($file, $root), 'inCard' => $include['inCard']];
            }
        }

        $resolved = [];
        $views = [];

        foreach (array_keys($sites) as $view) {
            if ($this->includedInCard($view, $sites, $resolved)) {
                $views[$view] = true;
            }
        }

        return $views;
    }

    /**
     * Whether every place that includes a view holds it in a card, directly or through a view it
     * is included in. A view included in itself, through any chain, counts as outside a card.
     *
     * @param  array<string, list<array{from: string, inCard: bool}>>  $sites
     * @param  array<string, bool>  $resolved
     * @param  array<string, true>  $seen
     */
    private function includedInCard(string $view, array $sites, array &$resolved, array $seen = []): bool
    {
        if (isset($resolved[$view])) {
            return $resolved[$view];
        }

        if (! isset($sites[$view]) || isset($seen[$view])) {
            return false;
        }

        $seen[$view] = true;

        foreach ($sites[$view] as $site) {
            if (! $site['inCard'] && ! $this->includedInCard($site['from'], $sites, $resolved, $seen)) {
                return $resolved[$view] = false;
            }
        }

        return $resolved[$view] = true;
    }

    /**
     * The dotted name a template is included by: its path under the application's views, or under
     * the scanned directory when it lies elsewhere.
     */
    private function viewName(string $file, string $root): string
    {
        $views = rtrim(base_path('resources/views'), '/').'/';
        $base = str_starts_with($file, $views) ? $views : rtrim($root, '/').'/';

        return str_replace('/', '.', substr($file, strlen($base), -strlen('.blade.php')));
    }

    /**
     * @return list<string>
     */
    private function collectBladeFiles(string $root): array
    {
        $files = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $entry) {
            if ($entry->isFile() && str_ends_with($entry->getFilename(), '.blade.php')) {
                $files[] = $entry->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The parts of a view's path that mark a settings page: `wirekit.doctor.settings_paths`, a list
     * or a single word, `settings` when it names none.
     *
     * @return list<string>
     */
    private function settingsPaths(): array
    {
        $configured = config('wirekit.doctor.settings_paths', ['settings']);
        $configured = is_string($configured) ? [$configured] : $configured;
        $parts = [];

        foreach (is_array($configured) ? $configured : [] as $part) {
            if (is_string($part) && trim($part) !== '') {
                $parts[] = $part;
            }
        }

        return $parts === [] ? ['settings'] : $parts;
    }
}
