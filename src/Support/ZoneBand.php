<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use DOMDocument;
use DOMElement;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * What a shell bar standing directly in a zone of a navigation column says about itself.
 *
 * A sidebar's head and foot and a rail's brand zone pad what they hold, and a bar that bleeds to
 * the column's edges asks its zone to stand aside: no padding of its own, and the column's padding
 * pulled back at the edge the bar sits at. The zone renders the caller's slot, so it reads the
 * markers of a bar among the slot's top-level elements as it renders and writes them onto itself,
 * `data-wk-zone-shell-bar`, `data-wk-zone-bleed` and `data-wk-zone-rule-top`, which the stylesheet
 * reads. A bar nested deeper is not the zone's band and leaves the zone as it is.
 *
 * @internal
 */
final class ZoneBand
{
    /**
     * The zone's attributes for its slot, separated by spaces; empty without a bar among the
     * slot's top-level elements.
     */
    public static function attributes(Htmlable|string|null $slot): HtmlString
    {
        $html = $slot instanceof Htmlable ? $slot->toHtml() : (string) $slot;

        // Most zones hold no bar at all, and those are answered without reading the markup.
        if (! str_contains($html, 'data-wk-shell-bar')) {
            return new HtmlString('');
        }

        $bar = self::barAmongTopLevelElements($html);

        if ($bar === null) {
            return new HtmlString('');
        }

        return new HtmlString(implode(' ', array_keys(array_filter([
            'data-wk-zone-shell-bar' => true,
            'data-wk-zone-bleed' => $bar->hasAttribute('data-wk-bleed'),
            'data-wk-zone-rule-top' => $bar->hasAttribute('data-wk-rule-top'),
        ]))));
    }

    /**
     * The first element among the top-level elements of the markup that carries the bar's marker.
     */
    private static function barAmongTopLevelElements(string $html): ?DOMElement
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // Markup of the caller's: an Alpine attribute such as `@click` is no name libxml accepts,
        // and it reports it while it builds the elements all the same.
        $document->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $wrapper = $document->documentElement;

        if (! $wrapper instanceof DOMElement) {
            return null;
        }

        foreach ($wrapper->childNodes as $node) {
            if ($node instanceof DOMElement && $node->hasAttribute('data-wk-shell-bar')) {
                return $node;
            }
        }

        return null;
    }
}
