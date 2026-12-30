<?php

declare(strict_types=1);

namespace Pushery\WireKit\Console\Verify\Checks;

use Pushery\WireKit\Console\Verify\VerifyCheck;
use Pushery\WireKit\Support\AssetTags;
use Pushery\WireKit\WireKit;

/**
 * One check `wirekit:verify` runs, in its package tier. The command decides the order and
 * prints the totals; this class decides what it reports.
 *
 * @internal
 */
final class PublishedAssetsCheck extends VerifyCheck
{
    public function run(): void
    {
        $this->checkPublishedAssets();
    }

    /**
     * Check that wirekit.min.css and wirekit.js are published to public/vendor/wirekit/.
     *
     * The CSS checked here is the minified twin, because that is the file `@wirekitStyles`
     * links. The readable `wirekit.css` is published too — it is the source of truth and
     * what a developer reads — but its presence says nothing about whether the page will
     * be styled. Checking the readable one and reporting PASS while the linked one was
     * absent is precisely the shape of green this command exists to prevent.
     *
     * With `wirekit.scripts.bundle` set to `auto` the page loads the per-page bundle from
     * public/vendor/wirekit/auto/, so its manifest is checked as well. Without it the page still
     * works, since every module then comes through WireKit's package route, which is why its
     * absence is a warning: the cost is the delivery, not the page.
     */
    private function checkPublishedAssets(): void
    {
        // An application that serves every file through the package route needs no copy, and
        // publishing one is what it chose against: --fix must not write it back.
        if (AssetTags::routeOnly()) {
            $this->reportRouteOnly();

            return;
        }

        $vendorDir = public_path('vendor/wirekit');
        // The vendor directory exists but the JS/CSS files don't — strong signal
        // that the developer ran `wirekit:install` once (which created the dir
        // and added it to .gitignore), then deployed without `vendor:publish
        // --force` in the post-deploy hook (or pulled with the dir gitignored
        // and the deploy stripped the contents). Different from the
        // never-installed case: the first-time-install fix is a single
        // `vendor:publish`; the missed-deploy-hook fix is wiring the publish
        // into every future deploy.
        $vendorDirExists = is_dir($vendorDir);

        $cssMissing = ! file_exists(public_path('vendor/wirekit/wirekit.min.css'));
        $jsMissing = ! file_exists(public_path('vendor/wirekit/wirekit.js'));
        $autoBundle = config('wirekit.scripts.bundle', 'full') === 'auto';
        $manifestMissing = $autoBundle && ! file_exists(public_path('vendor/wirekit/auto/manifest.json'));

        // --fix self-heal. When the
        // developer runs `wirekit:verify --fix` right after a fresh
        // clone (the common case where `public/vendor/wirekit/` is
        // gitignored), proactively trigger the publish so the doctor
        // can re-verify instead of just printing the publish command.
        if (($cssMissing || $jsMissing || $manifestMissing) && $this->option('fix')) {
            $this->line('  <fg=yellow>--fix:</> Publishing wirekit-assets...');
            $this->call('vendor:publish', [
                '--tag' => 'wirekit-assets',
                '--force' => true,
            ]);
            // Re-test the asset paths after the publish — if they're
            // now present, treat the check as a pass.
            $cssMissing = ! file_exists(public_path('vendor/wirekit/wirekit.min.css'));
            $jsMissing = ! file_exists(public_path('vendor/wirekit/wirekit.js'));
            $manifestMissing = $autoBundle && ! file_exists(public_path('vendor/wirekit/auto/manifest.json'));
        }

        if ($cssMissing) {
            $this->reportFail('wirekit.min.css not found in public/vendor/wirekit/');
        } else {
            $this->reportPass('wirekit.min.css published');
        }

        if ($jsMissing) {
            $this->reportFail('wirekit.js not found in public/vendor/wirekit/');
        } else {
            $this->reportPass('wirekit.js published');
        }

        if ($manifestMissing) {
            $this->reportWarn('auto/manifest.json not found in public/vendor/wirekit/ (wirekit.scripts.bundle is auto)');
            $this->line('  Until then every module of the per-page bundle comes through WireKit\'s package route.');
        } elseif ($autoBundle) {
            $this->reportPass('auto/manifest.json published');
        }

        // Only emit the consolidated fix hint once (not twice for css+js).
        if ($cssMissing || $jsMissing || $manifestMissing) {
            $this->line('  Fix: php artisan vendor:publish --tag=wirekit-assets --force');
            $this->line('  Or:  php artisan wirekit:verify --fix   (self-heal)');
            if ($vendorDirExists && ($cssMissing || $jsMissing)) {
                // Empty-but-existing directory — point at the deploy-hook scenario.
                $this->line('  Hint: public/vendor/wirekit/ exists but is empty.');
                $this->line('        Wire `vendor:publish --tag=wirekit-assets --force` into your post-deploy hook.');
                $this->line('        Default `wirekit:install` adds the dir to .gitignore, so deploys strip it.');
                $this->line('        See '.WireKit::DOCS_URL.'/getting-started/integration "Deploy Checklist" for Forge / Envoyer / GitHub Actions snippets.');
            }
        }
    }

    /**
     * With `wirekit.assets.route_only` on, every tag of the kit names the package route, so no
     * published copy is read and its absence is the setup. A copy that is there anyway is said
     * as information: no tag names it, and the web server still answers its own address from it.
     */
    private function reportRouteOnly(): void
    {
        $this->reportPass('WireKit serves its files through the package route (wirekit.assets.route_only), so public/vendor/wirekit/ needs no copy');

        $left = array_values(array_filter(
            ['wirekit.min.css', 'wirekit.js', 'auto/manifest.json'],
            static fn (string $file): bool => file_exists(public_path('vendor/wirekit/'.$file)),
        ));

        if ($left !== []) {
            $this->reportInfo('A published copy is still in public/vendor/wirekit/ ('.implode(', ', $left).'), and no tag of the kit names it while route_only is on');
            $this->line('  The web server still answers /vendor/wirekit/ from it. Removing the directory and the publish step of the deploy leaves the route as the one way in.');
        }
    }
}
