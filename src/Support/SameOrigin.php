<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

/**
 * Whether an address lies on the site that renders the page: a path, a query or a fragment, which
 * the browser resolves against this site, or a full address with the scheme, host and port of the
 * request.
 *
 * Read where the kit hands an address to the browser for something only the page's own origin may
 * do: Livewire's navigation to a chart point's link, and the entries a sidebar section fetches. An
 * address that does not parse, one with a scheme other than http and https, and a full address
 * rendered outside a request answer false.
 *
 * The address is read as the browser's URL parser reads it, as SafeUrl reads a scheme: control
 * characters and spaces at either end drop away, tabs and newlines go wherever they stand, and a
 * backslash is a slash, as it is in an http or https address. `/\elsewhere.example` and
 * ` //elsewhere.example` therefore name the site they lead to, where parse_url() alone reads a path.
 *
 * @internal Not a developer-facing API.
 */
final class SameOrigin
{
    public static function holds(string $url): bool
    {
        $parts = parse_url(str_replace(['\\', "\t", "\n", "\r"], ['/', '', '', ''], trim($url, "\x00..\x20")));

        if ($parts === false) {
            return false;
        }

        if (! isset($parts['scheme']) && ! isset($parts['host'])) {
            return true;
        }

        if (! app()->bound('request')) {
            return false;
        }

        $request = request();
        $scheme = strtolower($parts['scheme'] ?? $request->getScheme());
        $origin = $scheme.'://'.strtolower($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');

        return in_array($scheme, ['http', 'https'], true) && $origin === strtolower($request->getSchemeAndHttpHost());
    }
}
