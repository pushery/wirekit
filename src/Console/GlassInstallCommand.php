<?php

declare(strict_types=1);

namespace Pushery\WireKit\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Installs the WireKit Liquid Glass extension.
 *
 * Publishes CSS/JS assets and registers the glass Blade component.
 * After installation, add <x-wirekit::glass /> at the start of the layout body.
 *
 * Placement is not cosmetic. The component emits an <svg> holding the refraction filter,
 * and the HTML parser has no "in head" insertion mode for SVG: it terminates that section
 * and switches to the body. Every metadata tag after it — a canonical link, the Open Graph
 * block, a layout's @stack('meta') — is reparented into <body>, where a crawler does not
 * look. The page still renders, so nothing on it would say so.
 */
#[AsCommand(name: 'wirekit:glass')]
class GlassInstallCommand extends Command
{
    protected $signature = 'wirekit:glass
        {action=install : The action to perform (install)}
        {--force : Overwrite a published file that has been edited since it was published}
        {--strict : Treat a refusal as a failure (exit 1). Off by default, because a refusal is a deliberate no-op and this command runs in composer post-install-cmd, where a non-zero exit aborts the whole install.}';

    protected $description = 'Install the WireKit Liquid Glass extension';

    public function handle(): int
    {
        $action = $this->argument('action');

        if ($action !== 'install') {
            $this->error("Unknown action: {$action}. Use 'install'.");

            return self::FAILURE;
        }

        $this->info('Installing WireKit Liquid Glass extension...');

        $sourcePath = __DIR__.'/../../resources/glass';
        $targetPath = public_path('vendor/wirekit/glass');

        if (! File::isDirectory($sourcePath)) {
            $this->error('Glass source files not found. Package may be corrupted.');

            return self::FAILURE;
        }

        File::ensureDirectoryExists($targetPath);

        /*
         * An edited published file is not overwritten without `--force`.
         *
         * A developer may have edited the published CSS to adjust the look, rather than
         * set the `--glass-wk-*` tokens in their own stylesheet. This command is
         * plausibly re-run after upgrading the package, and a silent copy would take the
         * customization with no output difference from a first install.
         *
         * "Edited" is decided by content, not by mtime: a `vendor:publish`, a deploy step or
         * a checkout all rewrite the timestamp of a file nobody touched, and a warning that
         * fires on those is one a reader learns to pass with `--force` every time.
         */
        $modified = [];

        foreach ((array) File::files($sourcePath) as $sourceFile) {
            $published = $targetPath.'/'.$sourceFile->getFilename();

            if (! File::exists($published)) {
                continue;
            }

            if (File::get($published) !== File::get($sourceFile->getPathname())) {
                $modified[] = $sourceFile->getFilename();
            }
        }

        if ($modified !== [] && ! $this->option('force')) {
            $this->warn('Skipped published glass file(s) that differ from the package copy:');

            foreach ($modified as $filename) {
                $this->line('  '.$filename);
            }

            $this->newLine();
            $this->line('These may carry your own adjustments. The --glass-wk-* tokens hold those in your own stylesheet instead.');
            $this->line('Re-run with --force to replace them, or move your changes into your own stylesheet first.');

            /*
             * Success, not failure: skipping these files is a deliberate no-op.
             *
             * The refusal itself is right: these files may carry the developer's own edits,
             * and the docs invite exactly that. The documented home for this command is
             * composer's `post-install-cmd`, and composer aborts the entire `composer install`
             * on any non-zero exit from a script there, so a failure exit would turn a warning
             * about two files into a failed deploy.
             *
             * The trigger is usually the ordinary case, not the one the refusal is for. A
             * developer checks the published files in so a fresh clone renders; the next
             * release that changes glass makes the checked-in copy simply the older published
             * version, with nothing edited.
             *
             * `--strict` exits with a failure for anyone who wants CI to notice.
             */
            return $this->option('strict') ? self::FAILURE : self::SUCCESS;
        }

        File::copyDirectory($sourcePath, $targetPath);

        $this->info('  Published: public/vendor/wirekit/glass/wirekit-glass.css');
        $this->info('  Published: public/vendor/wirekit/glass/wirekit-glass.js');
        $this->newLine();
        // The body, and as its first element — never the head. This component emits an
        // <svg>, and an SVG in the head ends head parsing: every metadata tag after it is
        // reparented into the body, where a crawler does not look. This message is what a
        // developer reads while doing the install rather than afterwards.
        $this->info('Add as the FIRST element of your layout\'s <body> — not the <head>:');
        $this->line('  <body>');
        $this->line('      <x-wirekit::glass />');
        $this->line('      …');
        $this->line('  </body>');
        $this->newLine();
        $this->line('  It emits an <svg>. An SVG in the <head> ends head parsing, so every');
        $this->line('  metadata tag after it lands in the body where a crawler will not read it.');
        $this->newLine();
        $this->info('Usage in templates:');
        $this->line('  <div class="wk-glass">Liquid glass (all browsers)</div>');
        $this->line('  <div class="wk-glass wk-glass-frosted">A milkier level for text (also wk-glass-clear, wk-glass-opaque)</div>');
        $this->line('  <div class="wk-glass-refract">Refraction glass (bends in Chromium, lightly frosted in Safari)</div>');

        return self::SUCCESS;
    }
}
