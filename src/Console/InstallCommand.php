<?php

declare(strict_types=1);

namespace Pushery\WireKit\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Pushery\WireKit\Fonts\FontPreset;
use Pushery\WireKit\Fonts\FontRegistry;
use Pushery\WireKit\Support\AppCss;
use Pushery\WireKit\Support\AssetTags;
use Pushery\WireKit\Support\ComponentManifest;
use Pushery\WireKit\Support\FileWrite;
use Pushery\WireKit\Support\InstallLog;
use Pushery\WireKit\Support\KitIcons;
use Pushery\WireKit\Support\KitModuleImport;
use Pushery\WireKit\Support\LayoutShells;
use Pushery\WireKit\Support\SuggestSimilar;
use Pushery\WireKit\Support\TailwindVersion;
use Pushery\WireKit\Theming\ThemePresetRegistry;
use Pushery\WireKit\WireKit;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'wirekit:install')]
class InstallCommand extends Command
{
    protected $signature = 'wirekit:install
        {--preset=default : Theme preset — see ThemePresetRegistry::keys() for the canonical list (default, minimal, soft, material, brutalist, retro-terminal, cupertino, aurora; downstream packages may register additional presets via ThemePresetRegistry::register()).}
        {--font= : Inject sans font-family override (must be a sans-category key from FontRegistry)}
        {--font-serif= : Inject serif font-family override (must be a serif-category key from FontRegistry)}
        {--font-mono= : Inject mono font-family override (must be a mono-category key from FontRegistry)}
        {--apex-license= : Set ApexCharts license tier when opting into the apexcharts adapter — accepts community, commercial, or oem. Sets charts.library => apexcharts AND charts.apex_license => <tier> in config/wirekit.php. ApexCharts is non-MIT; see https://apexcharts.com/license/ for terms.}
        {--interactive : Force interactive prompts even when TTY detection misfires (Herd / Docker / WSL setups)}
        {--no-gitignore : Skip auto-adding /public/vendor/wirekit to .gitignore (commit published assets to repo for environments without vendor:publish in deploy)}
        {--no-strict : Opt out of strict-by-default mode — pre-flight warnings print but do not abort. Use only for legacy CI scripts that depend on the v2.0.0 "warnings as success" behavior.}
        {--force : Bypass pre-flight warnings (token clobber, hand-edited marker blocks). Errors still abort. Mutually exclusive with --no-strict.}
        {--ignore-failed-flags : Per-flag failures report but do NOT abort. Other flags still apply. Exit code is 1 if any flag failed (Laravel FAILURE), never the raw count. Mutually exclusive with default-strict mode (use --no-strict to combine).}
        {--diff : Dry-run mode — report what WOULD change in app.css / tailwind.config.js / layout / config without writing any files. Exit code reflects the would-be-state; nothing on disk is touched.}
        {--rollback : Reverse the most-recent install actions recorded in .wirekit-install.log. Restores file contents to their pre-install state for every tracked entry. Mutually exclusive with every other flag except --no-interaction.}';

    protected $description = 'Install WireKit into your Laravel application';

    public function handle(): int
    {
        // Rollback mode is a separate code path — it doesn't install anything,
        // it reverses recorded prior installs. Combining --rollback with any
        // install-side flag is incoherent (rollback bypasses every other code
        // path), so we reject the combination at boot instead of silently
        // honoring --rollback and ignoring the rest.
        if ($this->option('rollback')) {
            // Boolean flags — only flagged if explicitly enabled.
            // `--no-interaction` is the documented exception (Symfony
            // global flag, semantically compatible with --rollback —
            // rollback doesn't prompt anyway). All other boolean install
            // flags are install-side and incoherent with the rollback
            // path; reject the combination at boot.
            $conflicting = array_values(array_filter(
                ['force', 'no-strict', 'ignore-failed-flags', 'diff', 'interactive'],
                fn ($flag) => (bool) $this->option($flag),
            ));
            // String options — only flagged if non-empty.
            foreach (['font', 'font-serif', 'font-mono', 'apex-license'] as $flag) {
                if (! empty($this->option($flag))) {
                    $conflicting[] = $flag;
                }
            }
            // --preset has a default of 'default'; only conflict on explicit override.
            $preset = $this->option('preset');
            if ($preset !== null && $preset !== 'default') {
                $conflicting[] = 'preset';
            }

            if ($conflicting !== []) {
                $this->error('--rollback is mutually exclusive with every other install flag. Got: --'.implode(', --', $conflicting));
                $this->line('  Run --rollback by itself to reverse the most recent install session.');

                return self::FAILURE;
            }

            return $this->handleRollback();
        }

        // Mutually-exclusive flag validation — flag combinations that don't
        // semantically compose are rejected at boot, not silently honored.
        if ($this->option('force') && $this->option('no-strict')) {
            $this->error('--force and --no-strict are mutually exclusive. Pick one — see `wirekit:install --help`.');

            return self::FAILURE;
        }
        if ($this->option('ignore-failed-flags') && ! $this->option('no-strict')) {
            $this->error('--ignore-failed-flags requires --no-strict (default strict mode aborts on the first failed flag). Combine with `--no-strict --ignore-failed-flags`.');

            return self::FAILURE;
        }

        $isDryRun = (bool) $this->option('diff');
        if ($isDryRun) {
            $this->info('WireKit install — DRY RUN (--diff mode, no files will be modified)');
        } else {
            $this->info('Installing WireKit...');
        }
        $this->line('');

        $this->maybeRunInteractivePrompts();

        // Pre-flight validation — collects every error in one pass so the
        // user sees the full picture, not just the first failure. Errors
        // always abort. Warnings abort by default and proceed under
        // `--no-strict` or `--force`. Decision matrix documented in
        // docs/cli-reference.md.
        [$errors, $warnings] = $this->preflightValidate();

        if ($errors !== []) {
            $this->renderPreflightFindings('Pre-flight ERRORS', $errors, 'red');
            $this->line('');
            $this->error('Install aborted — pre-flight validation found '.count($errors).' error(s).');

            return self::FAILURE;
        }

        if ($warnings !== []) {
            $this->renderPreflightFindings('Pre-flight WARNINGS', $warnings, 'yellow');
            $this->line('');

            $strict = ! $this->option('no-strict');
            $force = (bool) $this->option('force');

            if ($strict && ! $force) {
                $this->error('Install aborted — pre-flight warnings under default-strict mode.');
                $this->line('  Re-run with <fg=cyan>--force</> to bypass, or <fg=cyan>--no-strict</> to treat warnings as advisory.');

                return self::FAILURE;
            }
            if ($force) {
                $this->line('  <fg=yellow>i</> --force set — proceeding despite warnings.');
            } else {
                $this->line('  <fg=blue>i</> --no-strict set — warnings are advisory; proceeding.');
            }
        }

        if ($isDryRun) {
            $this->renderDiffPreview();

            return self::SUCCESS;
        }

        // Begin tracked install. Each side-effecting helper below records
        // its target file path + pre-modification snapshot via
        // trackInstallAction(), and closeInstallLog(failed: false) flushes
        // the accumulated entries to .wirekit-install.log so --rollback
        // can replay the snapshots.
        $this->openInstallLog();

        $this->publishConfig();
        $this->publishAssets();
        $this->addTailwindSource();
        $this->addBladeDirectives();
        if (! $this->option('no-gitignore')) {
            $this->addGitignoreEntry();
        }
        $fontFlagsResult = $this->processFontFlags();
        if ($fontFlagsResult !== self::SUCCESS && ! $this->option('ignore-failed-flags')) {
            $this->error('Install aborted — one or more font flags failed validation.');
            $this->closeInstallLog(failed: true);

            return $fontFlagsResult;
        }
        $this->writeWireKitSchemaJson();

        $preset = $this->option('preset');
        if ($preset !== 'default') {
            // Snapshot app.css before delegating to wirekit:theme so rollback
            // can reverse the preset injection. Dedupe in trackInstallAction
            // means if app.css is already tracked (from addTailwindSource /
            // font-injection earlier), this is a no-op — the first snapshot
            // wins and represents the true pre-install state.
            $appCssForTheme = resource_path('css/app.css');
            if (file_exists($appCssForTheme)) {
                $this->trackInstallAction('apply-theme-preset', $appCssForTheme, (string) file_get_contents($appCssForTheme));
            }
            $themeResult = $this->call('wirekit:theme', ['preset' => $preset]);
            if ($themeResult !== self::SUCCESS && $this->stopAfterFailedFlag('Install aborted — theme preset application failed.')) {
                return self::FAILURE;
            }
        }

        $apexLicenseResult = $this->processApexLicenseFlag();
        if ($apexLicenseResult !== self::SUCCESS && $this->stopAfterFailedFlag('Install aborted — --apex-license could not be applied.')) {
            return self::FAILURE;
        }

        $this->line('');
        // Without --ignore-failed-flags a failed verify ends the run as a failure. With it the
        // install is finished and recorded like any other, and the exit code stays with the
        // flags: that is the option's contract, and what lets an install run where verify cannot
        // pass yet (no app.css, assets not built). What it does not do is call that a
        // success.
        $verifyFailed = $this->call('wirekit:verify') !== self::SUCCESS;
        if ($verifyFailed && ! $this->option('ignore-failed-flags')) {
            $this->error('Install incomplete — `wirekit:verify` reported a problem. See output above for details.');
            $this->closeInstallLog(failed: true);

            return self::FAILURE;
        }

        $this->closeInstallLog(failed: false);

        $this->line('');
        if ($this->failedFlagCount > 0) {
            $this->components->warn(sprintf(
                'WireKit installed with %d failed flag(s)%s. See output above for details.',
                $this->failedFlagCount,
                $verifyFailed ? ', and `wirekit:verify` reported a problem' : ''
            ));

            return self::FAILURE;
        }

        if ($verifyFailed) {
            $this->components->warn('WireKit installed, but `wirekit:verify` reported a problem. See output above for details; --ignore-failed-flags keeps the exit code at 0 for it.');

            return self::SUCCESS;
        }

        $this->info('WireKit installed successfully!');

        return self::SUCCESS;
    }

    /** Counter for --ignore-failed-flags reporting. */
    private int $failedFlagCount = 0;

    /**
     * One answer for a flag that failed mid-install, so no flag branch can fall through
     * uncounted.
     *
     * Returns true when the install stops here. Under --ignore-failed-flags the failure is
     * counted and the remaining steps still run; the count decides the exit code at the end,
     * which is 1 whenever it is above zero. Without the option the install log is closed as
     * failed and the caller returns failure.
     *
     * The font flags count their own failures, one per flag, in processFontFlags().
     */
    private function stopAfterFailedFlag(string $abortMessage): bool
    {
        if ($this->option('ignore-failed-flags')) {
            $this->failedFlagCount++;

            return false;
        }

        $this->error($abortMessage);
        $this->closeInstallLog(failed: true);

        return true;
    }

    /**
     * Pending install-log entries, flushed on closeInstallLog(success).
     *
     * @var array<int, array<string, mixed>>
     */
    private array $pendingInstallLog = [];

    /**
     * Pre-flight validation — collects every actionable error / warning
     * in one pass. Errors always abort; warnings honor strict / force.
     *
     * @return array{0: list<string>, 1: list<string>} [errors, warnings]
     */
    private function preflightValidate(): array
    {
        $errors = [];
        $warnings = [];

        // 0) Tailwind CSS v4+ is a hard requirement — WireKit's CSS uses the v4
        //    engine (@theme, @source, color-mix(), @property) and cannot run on
        //    v3. Composer can't gate it (Tailwind is an npm dependency, and
        //    WireKit is not an npm package) and `wirekit:doctor` runs only
        //    post-install, so this pre-flight ERROR is the earliest checkpoint —
        //    it hard-aborts before any files are written. Conservative:
        //    TailwindVersion::isPreV4() trips only on positive pre-v4 evidence,
        //    so a valid v4 install is never blocked.
        if (TailwindVersion::isPreV4(base_path())) {
            $detected = TailwindVersion::detectMajor(base_path());
            $errors[] = sprintf(
                "Tailwind CSS v4+ is required — detected %s. WireKit's CSS is built on the Tailwind v4 ".
                "engine (@theme, @source, color-mix(), @property) and cannot run on Tailwind v3.\n".
                "Upgrade first:\n".
                "  npm install tailwindcss@latest @tailwindcss/vite@latest\n".
                'then migrate your CSS to the v4 syntax (https://tailwindcss.com/docs/upgrade-guide) '.
                'and re-run `php artisan wirekit:install`.',
                $detected !== null ? "Tailwind v{$detected}" : 'a pre-v4 Tailwind'
            );
        }

        // 1) Font-key validation (errors). Each --font* must resolve to a
        //    real preset in the correct category.
        foreach (['sans' => 'font', 'serif' => 'font-serif', 'mono' => 'font-mono'] as $category => $optionName) {
            $key = $this->option($optionName);
            if (empty($key)) {
                continue;
            }
            $preset = FontRegistry::get((string) $key);
            if ($preset === null) {
                $available = array_keys(FontRegistry::category($category));
                $errors[] = sprintf(
                    "Unknown font key '%s' for --%s. Available %s fonts: %s",
                    $key,
                    $optionName,
                    $category,
                    implode(', ', $available)
                );

                continue;
            }
            if ($preset->category !== $category) {
                $available = array_keys(FontRegistry::category($category));
                $errors[] = sprintf(
                    "Font '%s' is category '%s', not '%s'. Available %s fonts: %s",
                    $key,
                    $preset->category,
                    $category,
                    $category,
                    implode(', ', $available)
                );
            }
        }

        // 2) Preset validation (error). Reads from ThemePresetRegistry —
        // single source of truth shared with ThemeCommand + ExportApiMap.
        $preset = (string) $this->option('preset');
        $validPresets = ThemePresetRegistry::keys();
        if (! in_array($preset, $validPresets, true)) {
            $message = sprintf(
                "Unknown preset '%s' for --preset. Available: %s",
                $preset,
                implode(', ', $validPresets)
            );
            $hint = SuggestSimilar::format(
                SuggestSimilar::byLevenshtein($preset, $validPresets)
            );
            if ($hint !== null) {
                $message .= ' '.$hint;
            }
            $errors[] = $message;
        }

        // 3) Apex-license validation (error).
        $tier = $this->option('apex-license');
        if (! empty($tier)) {
            $allowed = ['community', 'commercial', 'oem'];
            if (! in_array($tier, $allowed, true)) {
                $errors[] = sprintf(
                    "Invalid --apex-license value '%s'. Allowed: %s",
                    $tier,
                    implode(', ', $allowed)
                );
            }
        }

        // 4) Token-clobber scan (warnings) — only when a --font* flag is set.
        foreach (['sans' => 'font', 'serif' => 'font-serif', 'mono' => 'font-mono'] as $category => $optionName) {
            $key = $this->option($optionName);
            if (empty($key)) {
                continue;
            }
            $clobber = $this->scanForExternalTokenOverrides($category);
            if ($clobber !== null) {
                $warnings[] = sprintf(
                    "--font-wk-%s already overridden in %s (current value: %s, line %d).\n  This injection (--%s=%s) would supersede it.",
                    $category,
                    $clobber['file'],
                    $clobber['value'],
                    $clobber['line'],
                    $optionName,
                    $key
                );
            }
        }

        // 5) @import-aware advisory (warning) — only when --font* is set
        //    and the app.css uses @import to a NON-tailwindcss source.
        //    Token-clobber scan only looks at app.css; transitive imports
        //    are out of scope (tracked as a future enhancement). The
        //    advisory is scoped narrowly so the canonical
        //    `@import 'tailwindcss';` doesn't false-trigger.
        $appCss = resource_path('css/app.css');
        if (file_exists($appCss)) {
            $hasFontFlag = ! empty($this->option('font'))
                || ! empty($this->option('font-serif'))
                || ! empty($this->option('font-mono'));
            $contents = (string) file_get_contents($appCss);
            if ($hasFontFlag && preg_match_all('/^\s*@import\s+["\']([^"\']+)["\']/m', $contents, $imports)) {
                $nonStandard = array_filter($imports[1], fn (string $target) => $target !== 'tailwindcss' && ! str_starts_with($target, 'tailwindcss/'));
                if ($nonStandard !== []) {
                    $warnings[] = sprintf(
                        "resources/css/app.css uses @import to non-standard source(s): %s\n  The token-clobber scan cannot follow transitive imports. Verify that no imported CSS declares --font-wk-{sans,serif,mono} before --force-ing or proceeding under --no-strict.",
                        implode(', ', $nonStandard)
                    );
                }
            }
        }

        return [$errors, $warnings];
    }

    /**
     * Render preflight findings (errors or warnings) with a uniform shape.
     *
     * @param  list<string>  $findings
     */
    private function renderPreflightFindings(string $title, array $findings, string $color): void
    {
        $this->line("  <fg={$color};options=bold>{$title}:</>");
        foreach ($findings as $finding) {
            $lines = explode("\n", $finding);
            $first = array_shift($lines);
            $this->line("    <fg={$color}>•</> {$first}");
            foreach ($lines as $line) {
                $this->line("      {$line}");
            }
        }
    }

    /**
     * Scan resources/css/app.css for `--font-wk-{category}:` declarations
     * outside the wirekit:font-{category}:start/end marker pair. Returns
     * the first match with line + value + file path, or null when clean.
     *
     * @return array{file: string, line: int, value: string}|null
     */
    private function scanForExternalTokenOverrides(string $category): ?array
    {
        $appCss = resource_path('css/app.css');
        if (! file_exists($appCss)) {
            return null;
        }
        $contents = (string) file_get_contents($appCss);
        if ($contents === '') {
            return null;
        }

        // Strip the wirekit marker block from consideration — the scan
        // looks at USER-OWNED CSS only. Same scrubbing on /* … */ block
        // comments so a commented-out declaration doesn't false-trigger.
        $startMarker = "/* wirekit:font-{$category}:start */";
        $endMarker = "/* wirekit:font-{$category}:end */";
        $markerPattern = '/'.preg_quote($startMarker, '/').'.*?'.preg_quote($endMarker, '/').'/su';
        $scrubbed = preg_replace($markerPattern, str_repeat("\n", 5), $contents) ?? $contents;
        $scrubbed = preg_replace('~/\*(?!\s*wirekit:).*?\*/~s', '', $scrubbed) ?? $scrubbed;

        // Locate any `--font-wk-{category}: value` declaration.
        if (! preg_match('/--font-wk-'.preg_quote($category, '/').'\s*:\s*([^;]+);/u', $scrubbed, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $offset = $match[0][1];
        $line = substr_count(substr($scrubbed, 0, $offset), "\n") + 1;
        $value = trim($match[1][0]);

        return [
            'file' => 'resources/css/app.css',
            'line' => $line,
            'value' => $value,
        ];
    }

    /** Open the install log session (clears pending buffer). */
    private function openInstallLog(): void
    {
        $this->pendingInstallLog = [];
        $this->failedFlagCount = 0;
    }

    /**
     * Append a tracked file-mutation to the pending install log. Flushed
     * on closeInstallLog(failed: false). Each entry captures the file
     * path + the before content snapshot so rollback can restore.
     *
     * Dedupe rule: only the first track call per file in this session
     * is recorded — the before-snapshot it captured is the canonical
     * pre-install state. Subsequent modifications of the same file
     * (e.g. app.css edited by addTailwindSource, then injectFontOverrides,
     * then wirekit:theme) are no-ops here, so rollback always restores
     * to the true pre-install state in a single pass.
     */
    private function trackInstallAction(string $action, string $filePath, ?string $beforeContent): void
    {
        $relativeFile = str_replace(base_path().'/', '', $filePath);
        foreach ($this->pendingInstallLog as $existing) {
            if ($existing['file'] === $relativeFile) {
                return;
            }
        }
        // Binary-safe snapshot: text files (app.css, layout, .gitignore,
        // schema.json, tailwind.config.js) keep readable content in the
        // log so developers can eyeball it; binary files (published JS / CSS
        // bundles in public/vendor/wirekit/) get base64-encoded so
        // json_encode doesn't choke on non-UTF-8 bytes.
        $isBinary = $beforeContent !== null && ! mb_check_encoding($beforeContent, 'UTF-8');
        $this->pendingInstallLog[] = [
            'timestamp' => date('c'),
            'action' => $action,
            'file' => $relativeFile,
            'is_binary' => $isBinary,
            'before_snapshot' => match (true) {
                $beforeContent === null => null,
                $isBinary => base64_encode($beforeContent),
                default => $beforeContent,
            },
        ];
    }

    /**
     * Finalize the install log: flush the pending entries to
     * base_path('.wirekit-install.log') as a JSON-Lines file (one entry per
     * line, append-only within the retained window — see
     * InstallLog::SESSIONS_KEPT).
     *
     * An aborted run is recorded too, marked `failed`. By the time a flag or
     * the verify step fails, the config, the assets and the edits to app.css
     * and the layout are already on disk, and each entry holds what its file
     * looked like before. Discarding them left those changes with no record,
     * and `--rollback` then reversed the session before the failed one,
     * restoring files to an older state while the failed run stayed. A run
     * that stops before its first change (pre-flight) has nothing pending and
     * writes nothing.
     */
    private function closeInstallLog(bool $failed): void
    {
        if ($this->pendingInstallLog === []) {
            return;
        }

        $logPath = base_path('.wirekit-install.log');
        $sessionId = uniqid('install-', true);
        $sessionHeader = ['session_id' => $sessionId, 'started_at' => date('c'), 'failed' => $failed, 'actions' => $this->pendingInstallLog];

        $lines = [];
        $lines[] = json_encode($sessionHeader, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        try {
            // Through InstallLog rather than File::append, because the write and the window
            // belong together: an append that does not trim is the unbounded form this had.
            InstallLog::append($logPath, implode("\n", $lines));
            $this->line($failed
                ? '  <fg=gray>i</> The changes this run made before it stopped are recorded in .wirekit-install.log (use `wirekit:install --rollback` to reverse them).</>'
                : '  <fg=gray>i</> Install actions recorded in .wirekit-install.log (use `wirekit:install --rollback` to reverse).</>');
        } catch (\Throwable $e) {
            // Log-write is non-fatal — installs still succeed.
        }
        $this->pendingInstallLog = [];
    }

    /**
     * Is this absolute path inside the project root?
     *
     * The comparison is on resolved paths, so `..` segments, a symlinked parent and a
     * `/private/var` vs `/var` divergence on macOS all collapse to the same answer. A string
     * prefix check on the unresolved path answers a different question — whether the path was
     * written to look local — which is exactly what an attacker controls.
     *
     * The trailing separator matters: without it `/project-evil` passes a prefix test against
     * `/project`.
     */
    private function pathStaysInsideTheProject(string $absolutePath): bool
    {
        $root = realpath(base_path());

        if ($root === false) {
            return false;
        }

        // The file itself may not exist on the restore branch, so the parent is resolved and
        // the basename appended back.
        $parent = realpath(dirname($absolutePath));

        if ($parent === false) {
            return false;
        }

        $resolved = $parent.DIRECTORY_SEPARATOR.basename($absolutePath);

        return $resolved === $root || str_starts_with($resolved, $root.DIRECTORY_SEPARATOR);
    }

    /**
     * Reverse the most-recent install session by replaying its
     * before_snapshot for every tracked file. Errors during rollback are
     * non-fatal per-file — we report what we couldn't restore and
     * continue.
     */
    private function handleRollback(): int
    {
        $logPath = base_path('.wirekit-install.log');
        if (! file_exists($logPath)) {
            $this->error('No .wirekit-install.log found at the developer project root.');
            $this->line('  Rollback requires a prior `wirekit:install` to have recorded actions.');

            return self::FAILURE;
        }

        // Streaming, not slurped: loading the whole log into an array to use one line would
        // hold it twice in memory, and a log with its five retained sessions can be large
        // enough that the command that undoes a bad install runs out of memory.
        $lastLine = InstallLog::lastSessionLine($logPath);

        if ($lastLine === null) {
            $this->error('.wirekit-install.log is empty — nothing to roll back.');

            return self::FAILURE;
        }

        $lastSession = json_decode($lastLine, true);

        // A completed rollback appends a marker, so a second --rollback refuses instead of
        // re-applying the same session and reporting success. Re-applying would write the
        // identical before-snapshots again, and a developer stepping back two installs would
        // believe they had reached a baseline they never left. The marker is what makes the
        // log a record of what happened rather than only of what was installed.
        if (is_array($lastSession) && isset($lastSession['rolled_back'])) {
            $this->error('The most recent install session has already been rolled back.');
            $this->line(sprintf('  Session %s was undone at %s.', $lastSession['rolled_back'], $lastSession['at'] ?? 'an earlier time'));
            $this->line('  Only the newest session is reversible — the older ones are kept so you can');
            $this->line('  read what previous installs touched, not to step back through them.');

            return self::FAILURE;
        }

        if (! is_array($lastSession) || ! isset($lastSession['actions'])) {
            $this->error('Malformed .wirekit-install.log session — cannot parse last session.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Rolling back session %s%s (%d action(s))…',
            $lastSession['session_id'] ?? '?',
            ($lastSession['failed'] ?? false) === true ? ', an install that was aborted' : '',
            count($lastSession['actions'])
        ));
        $this->line('');

        $restored = 0;
        $failed = 0;
        foreach ($lastSession['actions'] as $action) {
            /*
             * The path is confined to the project before anything is written or deleted.
             *
             * `$action['file']` comes out of `.wirekit-install.log`, a JSON file in the
             * project root — so it is data this command reads, not data it produced in this
             * process. `base_path('../../.ssh/authorized_keys')` resolves outside the project
             * happily, and the two branches below are `File::delete()` and `File::put()`. A
             * log that arrives with a repository, or that anything else with write access to
             * the project root has touched, therefore turns `--rollback` into an arbitrary
             * overwrite the moment a developer runs the command to undo something.
             *
             * `realpath()` on the parent rather than the file itself: the file may legitimately
             * not exist yet on the restore branch, and a non-existent path has no realpath.
             */
            /*
             * The shape is checked before the key is read, and this line sits outside the
             * `try` below, so an entry without a `file` key would not fail this one entry: it
             * would throw out of the loop and end the whole rollback. Laravel's error handler
             * turns an undefined-index warning into an `ErrorException`, and the `catch` that
             * would contain it starts further down.
             *
             * That is the worst moment for an abort: earlier entries have already been
             * restored, so the project is left half-undone with no record of where it stopped.
             * Refusing the one malformed entry and continuing is what every other failure in
             * this loop already does.
             */
            if (! is_string($action['file'] ?? null) || ! array_key_exists('before_snapshot', $action)) {
                $this->line('  <fg=red>✗</> Refused a log entry that is missing its file or snapshot');
                $failed++;

                continue;
            }

            $absolutePath = base_path($action['file']);

            if (! $this->pathStaysInsideTheProject($absolutePath)) {
                $this->line('  <fg=red>✗</> Refused '.$action['file'].': the log points outside the project');
                $failed++;

                continue;
            }

            try {
                if ($action['before_snapshot'] === null) {
                    // File didn't exist before — remove if it exists now.
                    if (file_exists($absolutePath)) {
                        File::delete($absolutePath);
                    }
                } else {
                    $content = ($action['is_binary'] ?? false)
                        ? base64_decode($action['before_snapshot'], true)
                        : $action['before_snapshot'];
                    if ($content === false) {
                        throw new \RuntimeException('base64 decode failed');
                    }
                    File::put($absolutePath, $content);
                }
                $this->line('  <fg=green>✓</> Restored '.$action['file']);
                $restored++;
            } catch (\Throwable $e) {
                $this->line('  <fg=red>✗</> Failed to restore '.$action['file'].': '.$e->getMessage());
                $failed++;
            }
        }

        $this->line('');
        if ($failed === 0) {
            // Consume the session, so a second --rollback says so instead of replaying it.
            // Only on a clean rollback: a partial one left the tree half-restored, and
            // re-running it is then the reasonable next move rather than a mistake.
            InstallLog::append($logPath, (string) json_encode([
                'rolled_back' => $lastSession['session_id'] ?? '?',
                'at' => date('c'),
                'restored' => $restored,
            ]));

            $this->info(sprintf('Rollback complete — %d file(s) restored.', $restored));

            return self::SUCCESS;
        }
        $this->components->warn(sprintf('Rollback partial — %d restored, %d failed.', $restored, $failed));

        return self::FAILURE;
    }

    /**
     * Render the dry-run diff preview: what would change in each
     * touched file under the current flag combination. Read-only — no
     * filesystem writes happen.
     */
    private function renderDiffPreview(): void
    {
        $this->line('  Files that WOULD change:');
        $this->line('');

        // config/wirekit.php — published if missing.
        $configPath = config_path('wirekit.php');
        if (! file_exists($configPath)) {
            $this->line('    <fg=green>+</> '.str_replace(base_path().'/', '', $configPath).' (would publish)');
        } else {
            $this->line('    <fg=gray>·</> '.str_replace(base_path().'/', '', $configPath).' (already exists — would skip)');
        }

        // resources/css/app.css — @source + (optionally) font-block.
        $appCss = resource_path('css/app.css');
        if (! file_exists($appCss)) {
            $this->line('    <fg=yellow>!</> '.str_replace(base_path().'/', '', $appCss).' (does NOT exist — install would emit a manual-action hint)');
        } else {
            $contents = (string) file_get_contents($appCss);
            // The same reading the install itself makes, so the dry run cannot promise a line the
            // install would then skip, or the other way round.
            $needsSource = ! AppCss::includesWireKitTemplates($contents);
            if ($needsSource) {
                $this->line('    <fg=cyan>~</> resources/css/app.css (would inject @source directive)');
            }
            foreach (['sans' => 'font', 'serif' => 'font-serif', 'mono' => 'font-mono'] as $cat => $opt) {
                if (! empty($this->option($opt))) {
                    $this->line('    <fg=cyan>~</> resources/css/app.css (would inject --font-wk-'.$cat.' = '.$this->option($opt).' marker block)');
                }
            }
        }

        // Theme block.
        $preset = $this->option('preset');
        if ($preset !== 'default') {
            $this->line('    <fg=cyan>~</> resources/css/app.css (would inject theme preset '.$preset.')');
        }

        // Layout files — Blade directives. Report the files the real install would edit: the
        // shells the layout hands its page to, from the same directiveTargets() the install
        // uses — or, when no layout exists yet, the full candidate list it probes. A dry run
        // that names a different file than the install then touches is worse than none.
        $layout = $this->resolveLayoutFile();
        // A module of the application's own that registers the components stands in for
        // @wirekitScripts, and the install leaves that directive out (KitModuleImport).
        $kitModule = KitModuleImport::inApplication();
        $leftOut = $kitModule === null ? '' : '; '.$kitModule.' registers the components, so no @wirekitScripts';
        // The symbols of the icon sprite come with @wirekitScripts, and without it from their own directive.
        $withModule = KitIcons::sheetNeeded() ? '@wirekitStyles + @wirekitIconSprite' : '@wirekitStyles';

        if ($layout !== null) {
            $targets = $this->directiveTargets($layout, LayoutShells::forApplication());

            foreach (array_values(array_unique([...$targets['head'], ...$targets['body']])) as $file) {
                $this->line('    <fg=cyan>~</> '.$this->projectRelativePath($file).' (would inject '.($kitModule === null ? '@wirekitStyles + @wirekitScripts' : $withModule).' if missing'.$leftOut.')');
            }

            foreach ($targets['unplaced'] as $unplaced) {
                $this->line('    <fg=yellow>!</> '.$this->projectRelativePath($unplaced).' (renders no <head> or </body> the install can find — would ask you to add the directives by hand)');
            }
        } else {
            // Name every candidate the real install probes (never a narrower path
            // than addBladeDirectives() would touch), and describe the new
            // create-when-missing behavior.
            $candidates = implode(', ', array_map(
                fn (string $p): string => str_replace(base_path().DIRECTORY_SEPARATOR, '', $p),
                $this->layoutCandidates()
            ));
            $this->line("    <fg=cyan>~</> layout: none of the probed candidates exist yet ({$candidates}) — would create one via Livewire (livewire:layout) and inject "
                .($kitModule === null ? '@wirekitStyles + @wirekitScripts (before @livewireScripts)' : $withModule.$leftOut));
        }

        // public/vendor/wirekit/ — assets.
        $this->line('    <fg=cyan>~</> public/vendor/wirekit/* (would publish CSS + JS bundles)');

        // .wirekit-schema.json — schema feeder.
        $this->line('    <fg=cyan>~</> .wirekit-schema.json (would generate IDE-extension schema feeder)');

        // .gitignore — vendor/wirekit entry.
        if (! $this->option('no-gitignore')) {
            $this->line('    <fg=cyan>~</> .gitignore (would append /public/vendor/wirekit)');
        }

        $this->line('');
        $this->info('Dry-run complete. No files modified. Re-run without --diff to apply.');
    }

    /**
     * Interactive prompt mode for `wirekit:install`.
     *
     * Fires when:
     *   1. No flags are passed (preset is default, all --font* options empty), and
     *   2. The command is running in an interactive TTY ($this->input->isInteractive()).
     *
     * In CI / --no-interaction / scripted contexts, this method is a no-op and
     * the command runs with its defaults. Beginners running
     * `php artisan wirekit:install` interactively get a guided choose-your-
     * preset / choose-your-fonts flow.
     *
     * Selected values are written back into the option array so the rest of
     * `handle()` picks them up via `$this->option(...)` as if they had been
     * passed as flags.
     */
    private function maybeRunInteractivePrompts(): void
    {
        // Skip when any flag was passed — explicit invocation wins over prompts.
        $hasFlags = $this->option('preset') !== 'default'
            || ! empty($this->option('font'))
            || ! empty($this->option('font-serif'))
            || ! empty($this->option('font-mono'));

        if ($hasFlags) {
            return;
        }

        // The user can force interactive prompts even when Symfony's TTY
        // detection misfires (common in Herd / Docker / WSL setups where the
        // terminal stream goes through a wrapper that fails posix_isatty()).
        // `--interactive` overrides every skip condition below.
        $forceInteractive = (bool) $this->option('interactive');

        // Skip in non-interactive contexts (CI, --no-interaction, piped scripts)
        // unless --interactive is set.
        if (! $forceInteractive && ! $this->input->isInteractive()) {
            // Hint the developer that prompts are available — without this line
            // a user on Herd / Docker / WSL whose TTY detection misfires would
            // see no prompts and assume "interactive mode is broken". The flag
            // is the documented escape hatch for exactly this case. Suppress
            // the hint when --no-interaction was passed explicitly (the user
            // signaled they want a quiet scripted run).
            if (! $this->option('no-interaction')) {
                $this->line('  <fg=blue>i</> Interactive prompts skipped (no TTY detected). Re-run with <fg=cyan>--interactive</> to force the guided setup, or pass flags directly (e.g. <fg=cyan>--preset=cupertino</>).');
            }

            return;
        }

        // Skip in unit tests — Laravel's artisan() test runner considers itself
        // interactive but doesn't forward real stdin. Without this guard, a test
        // that does not mock the prompts would fail.
        // Honored even with --interactive — tests must pass flag values explicitly.
        if (app()->runningUnitTests()) {
            return;
        }

        $this->line('  <fg=blue>i</> Interactive setup — press Enter at any prompt to skip.');
        $this->line('');

        $preset = $this->choice(
            'Theme preset',
            ThemePresetRegistry::keys(),
            'default'
        );
        if ($preset !== 'default') {
            $this->input->setOption('preset', $preset);
        }

        // Sans font — top-5 popular keys + skip
        $sansChoice = $this->choice(
            'Sans-serif font (skip = use bundled defaults)',
            ['skip', 'inter', 'roboto', 'open-sans', 'lato', 'montserrat'],
            'skip'
        );
        if ($sansChoice !== 'skip') {
            $this->input->setOption('font', $sansChoice);
        }

        $serifChoice = $this->choice(
            'Serif font (optional)',
            ['skip', 'lora', 'playfair-display', 'merriweather'],
            'skip'
        );
        if ($serifChoice !== 'skip') {
            $this->input->setOption('font-serif', $serifChoice);
        }

        $monoChoice = $this->choice(
            'Monospace font (optional)',
            ['skip', 'jetbrains-mono', 'fira-code', 'source-code-pro'],
            'skip'
        );
        if ($monoChoice !== 'skip') {
            $this->input->setOption('font-mono', $monoChoice);
        }

        $this->line('');
    }

    /**
     * Record the developer's chosen ApexCharts license tier in the published config.
     *
     * Returns SUCCESS when the flag is absent — the tier is opt-in, and an installer run
     * without it is not a failure. An unknown tier is a failure with the allowed values
     * named, because a typo here would otherwise be written into the config silently.
     *
     * The notice is printed before the config is touched, and that order is the point:
     * the flag records acceptance, it does not gate the notice. A developer who skips the
     * installer still meets it on the chart docs page and from `wirekit:doctor`.
     */
    private function processApexLicenseFlag(): int
    {
        $tier = $this->option('apex-license');
        if ($tier === null || $tier === '') {
            return self::SUCCESS;
        }

        $allowedTiers = ['community', 'commercial', 'oem'];
        if (! in_array($tier, $allowedTiers, true)) {
            $this->error(sprintf(
                'Invalid --apex-license value: "%s". Allowed values: %s.',
                $tier,
                implode(', ', $allowedTiers),
            ));

            return self::FAILURE;
        }

        // Echo the License Notice once before mutating config/wirekit.php so
        // every developer who picks an apexcharts tier sees it AT least once.
        // The notice is also rendered on docs/components/chart.md and emitted
        // by wirekit:doctor, so a developer who skips the installer still meets
        // it — the flag records acceptance, it does not gate the notice.
        $this->line('');
        $this->warn('ApexCharts License Notice');
        $this->line('  ApexCharts is not MIT-licensed.');
        $this->line('  - Community License (free): personal use, non-profits, education,');
        $this->line('    AND organizations under $2 million USD annual revenue.');
        $this->line('  - Commercial License (paid): organizations at or above the threshold.');
        $this->line('  - OEM/Redistribution License (paid, separate): when embedding into a');
        $this->line('    redistributed product. NOT applicable to a normal WireKit developer install.');
        $this->line('');
        $this->line('  WireKit ships only the adapter glue (MIT). The ApexCharts JS library');
        $this->line('  is your responsibility to install + license. See:');
        $this->line('    https://apexcharts.com/license/');
        $this->line('');
        $this->line(sprintf('  You declared tier: %s', $tier));
        $this->line('');

        // Persist into config/wirekit.php — load existing config, merge,
        // write back. The success line is printed only once the file says so,
        // never after a call that wrote nothing.
        if (! $this->writeApexConfig($tier)) {
            return self::FAILURE;
        }

        $this->info(sprintf('Set charts.library => apexcharts and charts.apex_license => %s', $tier));

        return self::SUCCESS;
    }

    /**
     * Persist charts.library => 'apexcharts' and charts.apex_license => <tier>
     * to the developer's config/wirekit.php. Falls back to a console hint when
     * the file is missing, cannot be rewritten or cannot be written (e.g. a
     * read-only deploy), and returns false in each of those cases.
     */
    private function writeApexConfig(string $tier): bool
    {
        $configPath = config_path('wirekit.php');
        if (! file_exists($configPath)) {
            $this->warn(sprintf(
                'config/wirekit.php not found — please add manually: '
                ."'charts' => ['library' => 'apexcharts', 'apex_license' => '%s'],",
                $tier,
            ));

            return false;
        }

        $contents = (string) file_get_contents($configPath);

        // Replace the existing 'library' => '<value>' line within the charts
        // block with apexcharts. Tolerates either single- or double-quoted
        // values; the captured prefix preserves indentation.
        $replaced = preg_replace(
            "/('library'\s*=>\s*)('[^']*'|\"[^\"]*\"|null)/u",
            "$1'apexcharts'",
            $contents,
            1,
        ) ?? $contents;

        // Add or replace 'apex_license' => '<tier>' inside the charts block.
        //
        // `preg_match` answers 1, 0 **or false**, and only the third is an error. Read
        // as a boolean, a failed scan is indistinguishable from "no apex_license line",
        // which sends it down the insert branch — and that branch's own `preg_replace`
        // then fails for the same reason and returns NULL. Compared against 1 explicitly,
        // the error is a third state and gets its own answer below.
        $hasLicense = preg_match("/'apex_license'\s*=>/u", $replaced);

        if ($hasLicense === 1) {
            $replaced = preg_replace(
                "/('apex_license'\s*=>\s*)('[^']*'|\"[^\"]*\"|null)/u",
                sprintf("$1'%s'", $tier),
                $replaced,
                1,
            ) ?? $replaced;
        } elseif ($hasLicense === 0) {
            // Insert apex_license alongside library — match the quote style
            // and indentation of the line we just edited.
            $replaced = preg_replace(
                "/('library'\s*=>\s*'apexcharts',?)/u",
                "$1\n        'apex_license' => '".$tier."',",
                $replaced,
                1,
            ) ?? $replaced;
        }

        /*
         * Nothing is written unless the rewrite produced a file, and the first call
         * above already knew it.
         *
         * `preg_replace` returns NULL on any PCRE failure, and a `/u` pattern over a
         * subject that is not valid UTF-8 is one — `PREG_BAD_UTF8_ERROR`. That is not
         * exotic here: this file is the DEVELOPER's `config/wirekit.php`, and one save
         * from an editor in a single-byte encoding produces exactly it. The first call
         * carried `?? $contents` for that reason; the two below did not, so the null
         * traveled into `file_put_contents()`, which opens the file 'wb' and truncated
         * it to zero bytes. The `@` swallowed the notice, the caller printed
         * "Set charts.library => apexcharts …" and returned SUCCESS, and the developer's
         * configuration was gone with a green run on top of it.
         *
         * An empty `$replaced` covers the second way in as well: an existing file that
         * cannot be read makes `(string) file_get_contents()` above `''`, and writing
         * that back is the same truncation by another route.
         */
        if ($hasLicense === false || $replaced === '') {
            $this->warn(sprintf(
                'Could not rewrite config/wirekit.php (unreadable, or not valid UTF-8) — '
                ."please add manually: 'charts' => ['library' => 'apexcharts', 'apex_license' => '%s'],",
                $tier,
            ));

            return false;
        }

        /*
         * Tracked before the write, so `--rollback` can undo it.
         *
         * This is the mutation most worth undoing: `--apex-license` edits `config/wirekit.php`,
         * a file the developer owns and may have hand-tuned. Like every other config-touching
         * step in this command it records a before-snapshot, so a rollback does not leave the
         * chart adapter switched in a file the command says it has reset.
         *
         * The snapshot is $contents — the copy read at the top of this method, before the
         * `preg_replace` ran. Re-reading the file here would capture whatever else has
         * happened in the meantime and record it as the pre-install state.
         */
        $this->trackInstallAction('apex-license', $configPath, $contents);

        /*
         * Checked, and it was not. `@file_put_contents` discards the warning and the return
         * value, so a read-only `config/wirekit.php` — the ordinary case on a deployed tree,
         * or after a `chmod` somebody forgot — produced "Set charts.library => apexcharts"
         * and exit 0 over a file that never changed. The developer then looks for the reason
         * their charts still use the other adapter, in a config that says what they expect.
         */
        try {
            FileWrite::put($configPath, $replaced);
        } catch (\RuntimeException $e) {
            $this->components->error($e->getMessage());

            return false;
        }

        return true;
    }

    /**
     * Apply font overrides for each --font* flag set. Returns the count
     * of failures encoded as a Symfony exit code: 0 on clean run,
     * self::FAILURE on any per-flag exception. Pre-flight validation
     * catches unknown keys / wrong categories before this method runs,
     * so any exception here represents a runtime-side failure (file-
     * system, CSS-shape mismatch, etc.) rather than a typo.
     */
    private function processFontFlags(): int
    {
        $categories = [
            'sans' => 'font',
            'serif' => 'font-serif',
            'mono' => 'font-mono',
        ];

        $hadFailure = false;
        foreach ($categories as $category => $optionName) {
            $key = $this->option($optionName);
            if ($key === null || $key === '') {
                continue;
            }

            try {
                $this->injectFontOverrides($category, (string) $key);
                // The key the flag carried, not the whole catalog — see publishFontAssets().
                $this->publishFontAssets((string) $key);
            } catch (InvalidArgumentException $e) {
                $this->line('  <fg=red>✗</> '.$e->getMessage());
                $hadFailure = true;
                $this->failedFlagCount++;
            }
        }

        return $hadFailure ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Resolves the font key, validates the category, and idempotently writes
     * a marker-pair-bracketed @theme + :root override block into app.css.
     *
     * Marker shape: `/* wirekit:font-{category}:start *\/` … `:end *\/`
     * Re-running with the same key produces byte-identical output; re-running
     * with a different key swaps the bracketed content.
     *
     * Throws on unknown key or wrong category.
     */
    private function injectFontOverrides(string $category, string $fontKey): void
    {
        $preset = FontRegistry::get($fontKey);

        if ($preset === null) {
            $available = array_keys(FontRegistry::category($category));

            throw new InvalidArgumentException(
                "Unknown font key '{$fontKey}'. Available {$category} fonts: ".implode(', ', $available)
            );
        }

        if ($preset->category !== $category) {
            $available = array_keys(FontRegistry::category($category));

            throw new InvalidArgumentException(
                "Font '{$fontKey}' is category '{$preset->category}', not '{$category}'. Available {$category} fonts: ".implode(', ', $available)
            );
        }

        $shape = $this->detectTailwindConfigShape();

        match ($shape) {
            'css-first', 'both' => $this->injectFontOverridesCssFirst($category, $preset, $shape === 'both'),
            'js-config' => $this->injectFontOverridesJsConfig($category, $preset),
            'none' => $this->line("  <fg=yellow>!</> Neither resources/css/app.css nor tailwind.config.js found — skipping --font-{$category}={$fontKey} injection"),
        };
    }

    /**
     * Detects which Tailwind config shape the developer uses.
     *
     * Priority on tie: CSS-first (Tailwind v4 default) wins over JS-config.
     * Tailwind v4 deprecates the JS config; we lean into the recommended path.
     *
     * @return 'css-first'|'js-config'|'both'|'none'
     */
    private function detectTailwindConfigShape(): string
    {
        $appCss = resource_path('css/app.css');
        $jsConfig = base_path('tailwind.config.js');

        $cssFirst = file_exists($appCss) && str_contains((string) file_get_contents($appCss), '@theme');
        $jsConfigPresent = file_exists($jsConfig);

        return match (true) {
            $cssFirst && $jsConfigPresent => 'both',
            $cssFirst => 'css-first',
            $jsConfigPresent => 'js-config',
            file_exists($appCss) => 'css-first', // app.css exists but no @theme yet — still write CSS-first
            default => 'none',
        };
    }

    /**
     * CSS-first injection — writes @theme + :root override block into app.css.
     *
     * @param  FontPreset  $preset
     */
    private function injectFontOverridesCssFirst(string $category, $preset, bool $isBoth = false): void
    {
        $appCss = resource_path('css/app.css');
        $content = (string) file_get_contents($appCss);
        $block = $this->buildFontOverrideBlock($category, $preset->fontFamily(), $preset->key);

        $startMarker = "/* wirekit:font-{$category}:start */";
        $endMarker = "/* wirekit:font-{$category}:end */";

        $pattern = '/'.preg_quote($startMarker, '/').'.*?'.preg_quote($endMarker, '/').'/su';

        if (preg_match($pattern, $content) === 1) {
            $newContent = preg_replace($pattern, $block, $content, 1);
        } else {
            $newContent = rtrim($content)."\n\n".$block."\n";
        }

        if ($newContent === $content) {
            $this->line("  <fg=yellow>!</> Font {$category}={$preset->key} already injected — no change");

            return;
        }

        $this->trackInstallAction("inject-font-{$category}", $appCss, $content);
        File::put($appCss, $newContent);

        if ($isBoth) {
            $this->line('  <fg=blue>i</> Both app.css @theme and tailwind.config.js detected — writing CSS-first per Tailwind v4 recommendation');
        }

        $this->line("  <fg=green>✓</> Injected --font-{$category} + --font-wk-{$category} = {$preset->family} into app.css");
    }

    /**
     * JS-config injection — writes into tailwind.config.js theme.extend.fontFamily.{cat}.
     *
     * Anchored regex match against the well-defined Tailwind v3 config shape.
     * On shape mismatch (custom config layout, comments interleaved, etc.),
     * logs an actionable skip message rather than risking AST corruption.
     *
     * @param  FontPreset  $preset
     */
    private function injectFontOverridesJsConfig(string $category, $preset): void
    {
        $jsConfig = base_path('tailwind.config.js');
        $content = (string) file_get_contents($jsConfig);
        $family = $preset->fontFamily();
        // Tailwind expects an array literal — split fallbacks into JS array form
        $jsArray = $this->cssFontFamilyToJsArray($family);

        // Match theme.extend.fontFamily.{cat}: [...] inside the config object
        $catKey = preg_quote($category, '/');
        $existingPattern = '/(theme\s*:\s*\{[^}]*extend\s*:\s*\{[^}]*fontFamily\s*:\s*\{[^}]*)'.$catKey.'\s*:\s*\[[^\]]*\]/su';

        if (preg_match($existingPattern, $content) === 1) {
            $newContent = preg_replace(
                $existingPattern,
                '$1'.$category.': '.$jsArray,
                $content,
                1
            );
            $this->trackInstallAction("inject-font-{$category}-js", $jsConfig, $content);
            File::put($jsConfig, $newContent);
            $this->line("  <fg=green>✓</> Updated tailwind.config.js theme.extend.fontFamily.{$category} = {$preset->family}");

            return;
        }

        // Insert into existing fontFamily block (no key for this category yet)
        $extendPattern = '/(fontFamily\s*:\s*\{)([^}]*)(\})/su';
        if (preg_match($extendPattern, $content) === 1) {
            $newContent = preg_replace(
                $extendPattern,
                '$1$2        '.$category.': '.$jsArray.",\n      \$3",
                $content,
                1
            );
            $this->trackInstallAction("inject-font-{$category}-js", $jsConfig, $content);
            File::put($jsConfig, $newContent);
            $this->line("  <fg=green>✓</> Added {$category} to tailwind.config.js theme.extend.fontFamily");

            return;
        }

        $this->line("  <fg=yellow>!</> tailwind.config.js shape mismatch — couldn't locate theme.extend.fontFamily. Add manually: {$category}: {$jsArray}");
    }

    /**
     * Converts a CSS font-family value (`'Inter', ui-sans-serif, system-ui`) to a JS array literal.
     */
    private function cssFontFamilyToJsArray(string $cssFontFamily): string
    {
        $parts = array_map('trim', explode(',', $cssFontFamily));
        $quoted = array_map(fn ($p) => str_starts_with($p, "'") ? '"'.trim($p, "'").'"' : '"'.$p.'"', $parts);

        return '['.implode(', ', $quoted).']';
    }

    /**
     * Builds the marker-bracketed @theme + :root override block.
     *
     * Two CSS variables are written:
     *   --font-{category}     → drives Tailwind utilities (font-sans, etc.)
     *   --font-wk-{category}  → drives WireKit chrome
     *
     * Setting both ensures Tailwind utilities and WireKit components stay
     * visually aligned, preventing the footgun where WireKit chrome renders
     * in a different font than the body copy.
     *
     * The `:root` rule stands outside every cascade layer. `dist/wirekit.css` declares its
     * tokens unlayered, and an unlayered declaration beats a layered one whatever the
     * specificity, so the same rule inside `@layer base` never reached a component: the
     * chrome kept Inter while the body copy took the new font. `wirekit:verify` reports
     * exactly that wrapper (Verify\Checks\TokensInWrappersThatCannotWinCheck).
     *
     * A sans font other than Inter also gets `--font-wk-icon-nudge: 0px`. The stylesheet's
     * nudge lifts an icon beside a label onto the label's letters by the amount measured for
     * Inter, and another font sets its letters at another height, so the icon goes back to
     * the center of the line, as each theme preset with a font of its own does.
     */
    private function buildFontOverrideBlock(string $category, string $fontFamily, string $fontKey): string
    {
        $nudge = $category === 'sans' && $fontKey !== 'inter'
            ? "\n    /* The icon nudge is tuned for Inter, so this font starts without one. */\n    --font-wk-icon-nudge: 0px;"
            : '';

        return <<<CSS
/* wirekit:font-{$category}:start */
@theme {
    --font-{$category}: {$fontFamily};
}

/* Unlayered, so it wins over the value WireKit's stylesheet declares. */
:root {
    --font-wk-{$category}: {$fontFamily};{$nudge}
}
/* wirekit:font-{$category}:end */
CSS;
    }

    /**
     * Publish one font preset's directory — its CSS and that family's woff2 files.
     *
     * One preset, not the whole tree: `--tag=wirekit-fonts` copies every preset directory,
     * several megabytes, while an app that activates two families uses a small part of it,
     * and a whole-tree copy per `--font*` flag would also be recorded in the install log
     * that `--rollback` has to read. The per-preset tags are derived from the same registry
     * the flag's key comes from.
     *
     * Non-overwriting (`--force=false`) — re-running won't clobber developer
     * customizations. Idempotent: silently skips already-published files.
     *
     * @param  string  $presetKey  the resolved preset key, e.g. `inter`
     */
    private function publishFontAssets(string $presetKey): void
    {
        $this->callSilently('vendor:publish', ['--tag' => 'wirekit-font-'.$presetKey]);
    }

    private function publishConfig(): void
    {
        $configPath = config_path('wirekit.php');
        if (file_exists($configPath)) {
            $this->line('  <fg=yellow>!</> config/wirekit.php already exists — skipping');

            return;
        }

        $this->callSilently('vendor:publish', ['--tag' => 'wirekit-config']);
        if (file_exists($configPath)) {
            $this->trackInstallAction('publish-config', $configPath, null);
        }
        $this->line('  <fg=green>✓</> Published config/wirekit.php');
    }

    private function publishAssets(): void
    {
        // An application that serves every file of the kit through the package route has chosen
        // against a published copy, which the web server would answer without asking PHP.
        if (AssetTags::routeOnly()) {
            $this->line('  <fg=green>✓</> Assets come through the package route (wirekit.assets.route_only), nothing published');

            return;
        }

        // Snapshot the published-assets directory before publish so rollback
        // can remove files that didn't exist before and restore files that
        // were overwritten. Re-runs of wirekit:install always force-overwrite,
        // so an upgrade flow needs the before-snapshot too — not just the
        // first-install "delete if absent before" semantic.
        $assetsDir = public_path('vendor/wirekit');
        $assetsBefore = [];
        if (is_dir($assetsDir)) {
            foreach (File::allFiles($assetsDir) as $existing) {
                $assetsBefore[$existing->getPathname()] = (string) file_get_contents($existing->getPathname());
            }
        }

        $this->callSilently('vendor:publish', ['--tag' => 'wirekit-assets', '--force' => true]);

        if (is_dir($assetsDir)) {
            foreach (File::allFiles($assetsDir) as $published) {
                $path = $published->getPathname();
                $before = $assetsBefore[$path] ?? null;
                $this->trackInstallAction('publish-asset', $path, $before);
            }
        }

        $this->line('  <fg=green>✓</> Published assets to public/vendor/wirekit/');
    }

    private function addTailwindSource(): void
    {
        $appCss = resource_path('css/app.css');

        if (! file_exists($appCss)) {
            $this->line('  <fg=yellow>!</> resources/css/app.css not found — add @source manually');

            return;
        }

        $contentBefore = (string) file_get_contents($appCss);

        // A directive that names WireKit's templates, not the two words anywhere in the file: a
        // comment, an exclusion of the package's tests or an `@import` of its stylesheet beside the
        // pagination `@source` carried both, the line was skipped, and `wirekit:verify` then
        // reported it missing in the same run.
        if (AppCss::includesWireKitTemplates($contentBefore)) {
            $this->line('  <fg=yellow>!</> Tailwind @source already configured — skipping');

            return;
        }

        $sourceLine = "@source '../../vendor/pushery/wirekit/resources/views/**/*.blade.php';";

        // Insert after @import 'tailwindcss' if present, otherwise append
        if (str_contains($contentBefore, "@import 'tailwindcss'") || str_contains($contentBefore, '@import "tailwindcss"')) {
            $content = preg_replace(
                '/(@import\s+[\'"]tailwindcss[\'"];?)/u',
                "$1\n{$sourceLine}",
                $contentBefore,
                1
            );
        } else {
            $content = $contentBefore."\n{$sourceLine}\n";
        }

        $this->trackInstallAction('add-tailwind-source', $appCss, $contentBefore);
        File::put($appCss, $content);
        $this->line('  <fg=green>✓</> Added @source for WireKit to app.css');
    }

    /**
     * The layout files the install probes, in priority order. Single source of
     * truth shared by the real install (addBladeDirectives) and the --diff
     * dry-run, so the dry-run can never name a different path than the install
     * actually resolves.
     *
     * @return list<string>
     */
    private function layoutCandidates(): array
    {
        return array_map(
            static fn (string $relative): string => resource_path('views/'.$relative),
            LayoutShells::APP_LAYOUTS,
        );
    }

    /**
     * The first existing layout candidate (the one the install would edit), or
     * null when none exist yet.
     */
    private function resolveLayoutFile(): ?string
    {
        foreach ($this->layoutCandidates() as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function addBladeDirectives(): void
    {
        $layoutFile = $this->resolveLayoutFile();

        // Fresh Laravel + Livewire 4 projects (no starter kit) ship no app layout
        // at any canonical path, so Livewire page components fail at runtime with
        // "Livewire page component layout view not found: [layouts::app]".
        // Livewire owns layout creation via its own `livewire:layout` command (it
        // writes the layout at the config('livewire.component_layout') convention —
        // by default resources/views/layouts/app.blade.php, Livewire 4's 'layouts::app').
        // Delegate to it (fix at the source — don't hand-roll a layout template that
        // could drift from Livewire's own convention), then wire our directives in.
        // Without it the flow would be a chicken-and-egg: the doctor says "add the
        // layout, then re-run install", and install would never create one.
        if (! $layoutFile) {
            $layoutFile = $this->createLayoutViaLivewire();
        }

        if (! $layoutFile) {
            // Livewire's command is unavailable (e.g. a non-Livewire host) — give an
            // actionable instruction instead of the old "add manually" dead-end.
            $this->line('  <fg=yellow>!</> No layout file found, and Livewire\'s <fg=cyan>livewire:layout</> command is unavailable.');
            $this->line('    Create <fg=cyan>resources/views/layouts/app.blade.php</>, add <fg=cyan>@wirekitStyles</> in <head> and <fg=cyan>@wirekitScripts</> just before @livewireScripts, then re-run <fg=cyan>wirekit:install</>.');

            return;
        }

        $shells = LayoutShells::forApplication();
        $targets = $this->directiveTargets($layoutFile, $shells);

        // An application whose own module registers the components from wirekit.esm.js or the
        // per-page modules keeps @wirekitScripts out of its layouts on purpose: the directive would
        // load the full bundle on every page beside that module.
        $kitModule = KitModuleImport::inApplication();

        foreach ($targets['unplaced'] as $layout) {
            // Never "already present" for a file this could not read. That sentence is the one
            // a developer believes, and here it would be false.
            $this->line('  <fg=yellow>!</> '.$this->projectRelativePath($layout).' renders no <head> or </body> this install can find.');
            $this->line($kitModule === null
                ? '    Add <fg=cyan>@wirekitStyles</> inside the <head> your pages render and <fg=cyan>@wirekitScripts</> just before its </body>, then run <fg=cyan>wirekit:doctor</>.'
                : '    Add <fg=cyan>@wirekitStyles</> inside the <head> your pages render'
                    .(KitIcons::sheetNeeded() ? ' and <fg=cyan>@wirekitIconSprite</> just before its </body>' : '')
                    .', then run <fg=cyan>wirekit:doctor</>.');
        }

        foreach (array_values(array_unique([...$targets['head'], ...$targets['body']])) as $file) {
            $this->wireDirectivesInto(
                $file,
                in_array($file, $targets['head'], true),
                in_array($file, $targets['body'], true),
                $shells,
                $kitModule,
            );
        }
    }

    /**
     * Where the two directives go, for the app layout and — when the project has one — the
     * auth layout: the files that close `<head>` and `<body>` for the pages they render, and
     * the alternative shells the Livewire starter kit keeps beside the one in use.
     *
     * One answer for the install and for the `--diff` preview, so the preview can never name a
     * different file than the install then edits.
     *
     * @return array{head: list<string>, body: list<string>, unplaced: list<string>}
     */
    private function directiveTargets(string $appLayout, LayoutShells $shells): array
    {
        $head = [];
        $body = [];
        $unplaced = [];

        foreach (array_values(array_unique(array_filter([$appLayout, $shells->authLayout()]))) as $layout) {
            $found = $shells->shellsOf($layout, alternatives: true);

            if ($found['head'] === [] && $found['body'] === []) {
                $unplaced[] = $layout;

                continue;
            }

            array_push($head, ...$found['head']);
            array_push($body, ...$found['body']);
        }

        return [
            'head' => array_values(array_unique($head)),
            'body' => array_values(array_unique($body)),
            'unplaced' => $unplaced,
        ];
    }

    /**
     * Add whichever directive `$file` is missing: the stylesheet where it closes a `<head>`, the
     * script where it closes a `<body>`. "Missing" counts what the file includes — a stylesheet
     * the starter kit's `partials/head` already carries is in every head. The script stays out
     * where `$kitModule`, a module of the application's own, registers the components.
     */
    private function wireDirectivesInto(string $file, bool $closesHead, bool $closesBody, LayoutShells $shells, ?string $kitModule = null): void
    {
        $contentBefore = (string) file_get_contents($file);
        $content = $contentBefore;
        $added = [];

        if ($closesHead && ! $shells->carries($file, 'wirekitStyles')) {
            // In front of the application's stylesheet, so the package's sheets load first and a
            // utility of the application's own wins a tie with a compact class of the kit's.
            // Where the head takes its `@vite` from a view it includes (the starter kit's
            // `partials/head`), the directive goes into that view, and every shell including it
            // carries the directive from then on.
            $stylesheet = $shells->applicationStylesheet($file);

            if ($stylesheet !== null && $stylesheet['file'] !== $file) {
                $this->wireStylesheetInto($stylesheet['file'], $stylesheet['line']);
            } else {
                $content = $stylesheet !== null
                    ? self::insertDirectiveBeforeLine($content, $stylesheet['line'], '@wirekitStyles')
                    : self::insertDirectiveBefore($content, '</head>', '@wirekitStyles', nested: true);
                $added[] = '@wirekitStyles';
            }
        }

        $leftToTheModule = $closesBody && $kitModule !== null && ! $shells->carries($file, 'wirekitScripts');

        if ($closesBody && $kitModule === null && ! $shells->carries($file, 'wirekitScripts')) {
            // Critical order: @wirekitScripts registers WireKit's Alpine plugins on the
            // alpine:init event, which must run before Livewire boots Alpine. Where the layout
            // emits @livewireScripts, the directive goes immediately before it. Otherwise just
            // before </body> — Livewire injects its own script at the end of the body, after
            // everything the template put there, so the order holds either way.
            $content = str_contains($content, '@livewireScripts')
                ? self::insertDirectiveBefore($content, '@livewireScripts', '@wirekitScripts', nested: false)
                : self::insertDirectiveBefore($content, '</body>', '@wirekitScripts', nested: true);
            $added[] = '@wirekitScripts';
        }

        // The module brings the components and not the symbols of the icon sprite, which the
        // directive would have written: while a sprite is on, they get their own directive.
        if ($leftToTheModule && KitIcons::sheetNeeded() && ! $shells->carries($file, 'wirekitIconSprite')) {
            $content = self::insertDirectiveBefore($content, '</body>', '@wirekitIconSprite', nested: true);
            $added[] = '@wirekitIconSprite';
        }

        if ($leftToTheModule) {
            $this->line('  <fg=green>✓</> '.$kitModule.' registers WireKit\'s components, so '.$this->projectRelativePath($file).' gets no @wirekitScripts');
        }

        if ($added === []) {
            if (! $leftToTheModule) {
                $this->line('  <fg=yellow>!</> Blade directives already present in '.$this->projectRelativePath($file));
            }

            return;
        }

        $this->trackInstallAction('add-blade-directives', $file, $contentBefore);
        File::put($file, $content);
        $this->line('  <fg=green>✓</> Added '.implode(' + ', $added).' to '.$this->projectRelativePath($file));
    }

    /**
     * Put `@wirekitStyles` into the view a page's head includes, in front of its `@vite` line.
     */
    private function wireStylesheetInto(string $file, string $line): void
    {
        $contentBefore = (string) file_get_contents($file);
        $content = self::insertDirectiveBeforeLine($contentBefore, $line, '@wirekitStyles');

        if ($content === $contentBefore) {
            return;
        }

        $this->trackInstallAction('add-blade-directives', $file, $contentBefore);
        File::put($file, $content);
        $this->line('  <fg=green>✓</> Added @wirekitStyles to '.$this->projectRelativePath($file));
    }

    /**
     * Put `$directive` on a line of its own in front of the first line that begins with `$line`,
     * at that line's indentation. Anchored to the start of a line, so a commented-out copy of
     * the same text, which begins with the comment's opening, is never the one matched.
     */
    private static function insertDirectiveBeforeLine(string $content, string $line, string $directive): string
    {
        return preg_replace_callback(
            '/^([ \t]*)'.preg_quote($line, '/').'/m',
            static fn (array $m): string => $m[1].$directive."\n".$m[0],
            $content,
            1,
        ) ?? $content;
    }

    /**
     * Put `$directive` on a line of its own in front of the first `$anchor`, at the anchor's
     * indentation — one level deeper when the anchor is a closing tag the directive sits
     * inside, so a nested template still reads as nested after the edit.
     */
    private static function insertDirectiveBefore(string $content, string $anchor, string $directive, bool $nested): string
    {
        return preg_replace_callback(
            '/([ \t]*)'.preg_quote($anchor, '/').'/',
            static fn (array $m): string => $m[1].($nested ? '    ' : '').$directive."\n".$m[1].$anchor,
            $content,
            1,
        ) ?? $content;
    }

    private function projectRelativePath(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }

    /**
     * Create an app layout when none exists yet, by delegating to Livewire's own
     * `livewire:layout` command — the source-correct creator. It writes the layout
     * at the `config('livewire.component_layout')` convention (default
     * `resources/views/layouts/app.blade.php`, Livewire 4's `layouts::app`), so the
     * file lands at one of the paths {@see resolveLayoutFile()} probes. Returns the resolved layout
     * path, or null when the Livewire command is unavailable (so the caller can fall
     * back to an actionable manual instruction).
     */
    private function createLayoutViaLivewire(): ?string
    {
        $application = $this->getApplication();

        if ($application === null || ! $application->has('livewire:layout')) {
            return null;
        }

        $this->line('  <fg=blue>i</> No app layout found — creating one via Livewire (<fg=cyan>php artisan livewire:layout</>)…');
        $this->call('livewire:layout');

        return $this->resolveLayoutFile();
    }

    private function addGitignoreEntry(): void
    {
        $gitignorePath = base_path('.gitignore');

        if (! file_exists($gitignorePath)) {
            return;
        }

        $contentBefore = (string) file_get_contents($gitignorePath);

        if (str_contains($contentBefore, 'vendor/wirekit')) {
            return;
        }

        $this->trackInstallAction('add-gitignore-entry', $gitignorePath, $contentBefore);
        File::append($gitignorePath, "\n/public/vendor/wirekit\n");
        $this->line('  <fg=green>✓</> Added public/vendor/wirekit to .gitignore');
        $this->line('    <fg=gray>Published assets are auto-rebuilt on deploy via the route fallback —</>');
        $this->line('    <fg=gray>no manual vendor:publish step required in your deploy script.</>');
        $this->line('    <fg=gray>Use --no-gitignore on install if you prefer committing public/vendor/wirekit/.</>');
    }

    /**
     * Writes `.wirekit-schema.json` at the developer project root.
     *
     * The schema is the same JSON manifest emitted by `wirekit:export-json`, built by the same
     * `ComponentManifest` and not by a second loop with the same intent: every component's
     * name, tag and tag alias, category, description, docs URL, full prop records (with default
     * expressions and inline comments), the kind of component it is, its slot names and its
     * sub-component records — under a header carrying the installed and the released version.
     * Drop-in for IDE extensions, AI tooling, and editor autocomplete plugins that want a
     * single zero-configuration entry-point for "what does WireKit offer?".
     *
     * Re-running `wirekit:install` regenerates the file (the manifest
     * changes with every package upgrade). Developers can either commit
     * the file (stable autocomplete across CI / teammates) or gitignore
     * it (re-generated on every install). The default is to not
     * gitignore — most IDE-extension authors expect the file to be
     * checked in.
     *
     * Safe to fail silently: the file is a discoverability enhancement,
     * not a runtime dependency. Install completes successfully even if
     * the schema write fails (e.g. read-only filesystem in some deploy
     * scenarios).
     */
    private function writeWireKitSchemaJson(): void
    {
        $targetPath = base_path('.wirekit-schema.json');

        try {
            /*
             * The same builder as `wirekit:export-json`. Three documented places tell an
             * integrator the two files are the same manifest, and one builder is what makes
             * that true: a second one re-deriving slots and sub-components here would drift
             * from the export entry by entry.
             *
             * Public components only. The file lands in the developer's repository and their
             * assistant reads it, so a component whose page is not published yet stays out of
             * it, the rule `wirekit:export-json --public` applies.
             */
            $document = ComponentManifest::document(true);

            $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_PRETTY_PRINT;
            $json = json_encode($document, $flags);
            if ($json === false) {
                $this->line('  <fg=yellow>!</> Skipped .wirekit-schema.json — JSON encode failed.');

                return;
            }

            $beforeSnapshot = file_exists($targetPath) ? (string) file_get_contents($targetPath) : null;
            $this->trackInstallAction('write-schema-json', $targetPath, $beforeSnapshot);
            File::put($targetPath, $json);
            $this->line('  <fg=green>✓</> Wrote .wirekit-schema.json (IDE-extension / AI-tool feeder)');
        } catch (\Throwable $e) {
            // Non-fatal: schema-write is a DX enhancement, not a
            // runtime dependency. Log the cause and move on.
            $this->line('  <fg=yellow>!</> Skipped .wirekit-schema.json — '.$e->getMessage());
        }
    }
}
