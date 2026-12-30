<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use Pushery\WireKit\WireKit;

/**
 * The CSP hash sources (`sha256-…`) of the inline scripts WireKit writes into a page.
 *
 * A policy that admits inline scripts by hash, without a nonce, has to list each script's hash in
 * `script-src`, or the browser refuses it without a word. Five bodies qualify: the first-paint
 * seed after a remembered sidebar column, the seed of a width the reader dragged a sidebar to, the
 * seed after a remembered folding section or card, the seed inside a banner that remembers its
 * dismissal, and the `@wirekitThemeScript` code while `wirekit.theme.script` writes it into the
 * page. Every value the seeds need arrives as a data attribute, so each body is a constant and its
 * hash holds for every page. A JSON block, as `structured-data` and the rows of a chart write one,
 * is data that `script-src` does not govern, so it has no entry.
 *
 * The bodies are read from what the views render rather than from the package's files, so a
 * published override of a seed view is hashed as it stands. They are read once per process.
 */
final class InlineScriptHashes
{
    /** @var list<string>|null */
    private static ?array $hashes = null;

    /** @return list<string> */
    public static function all(): array
    {
        return self::$hashes ??= array_values(array_unique(array_map(
            static fn (string $body): string => 'sha256-'.base64_encode(hash('sha256', $body, true)),
            self::bodies(),
        )));
    }

    /**
     * The text of each inline script, exactly as it stands between its tags.
     *
     * @return list<string>
     */
    public static function bodies(): array
    {
        /** @var view-string $navSeed */
        $navSeed = 'wirekit::components.partials.nav-persist-seed';
        /** @var view-string $widthSeed */
        $widthSeed = 'wirekit::components.partials.sidebar-width-seed';
        /** @var view-string $disclosureSeed */
        $disclosureSeed = 'wirekit::components.partials.disclosure-persist-seed';
        /** @var view-string $bannerSeed */
        $bannerSeed = 'wirekit::components.partials.banner-dismissal-seed';

        $bodies = [
            self::body(view($navSeed, [
                'seedKey' => 'wk',
                'seedOn' => false,
                'seedClassOn' => '',
                'seedClassOff' => '',
                'seedMinWidth' => null,
            ])->render()),
            self::body(view($widthSeed, [
                'persist' => 'wk',
                'minWidth' => '',
                'maxWidth' => '',
            ])->render()),
            self::body(view($disclosureSeed, [
                'seedKey' => 'wk',
                'seedOn' => false,
            ])->render()),
            self::body(view($bannerSeed, [
                'seedKey' => 'wk',
            ])->render()),
            // Empty while the theme script loads as a file, which a `'self'` source already admits.
            self::body(AssetTags::themeScriptTag()),
        ];

        return array_values(array_filter($bodies, static fn (string $body): bool => $body !== ''));
    }

    /** Forget the bodies read so far; called by {@see WireKit::flush()}. */
    public static function reset(): void
    {
        self::$hashes = null;
    }

    private static function body(string $html): string
    {
        return preg_match('/<script\b[^>]*>(.*?)<\/script>/s', $html, $match) === 1 ? $match[1] : '';
    }
}
