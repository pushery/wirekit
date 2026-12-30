<?php

declare(strict_types=1);

namespace Pushery\WireKit\Charts;

use Pushery\WireKit\Contracts\ChartAdapter;

/**
 * ApexCharts adapter — normalizes WireKit data into the ApexCharts options shape.
 *
 * License notice — ApexCharts is not MIT-licensed. The free Community License
 * covers personal use, non-profits, education, and organizations under
 * $2M USD annual revenue. Above that threshold a Commercial License must be
 * purchased directly from ApexCharts. WireKit ships only this adapter glue
 * (MIT); the JS library is the developer's responsibility to install + license.
 * See https://apexcharts.com/license/ for the current terms.
 *
 * The developer installs `apexcharts` via npm; WireKit does not bundle it.
 */
final class ApexChartsAdapter implements ChartAdapter
{
    public function name(): string
    {
        return 'apexcharts';
    }

    /**
     * ApexCharts is installed and imported by the user via npm.
     * WireKit does not deliver the JS library.
     */
    public function scripts(): array
    {
        return [];
    }

    /**
     * WireKit's simplified format → ApexCharts options object.
     *
     * Key shape difference vs. Chart.js:
     *   ApexCharts: { series: [{ name, data }], chart: { type }, xaxis: { categories } }
     *   Chart.js:   { type, data: { labels, datasets } }
     *
     * Pie/donut variants use a top-level `labels` array (per slice) plus a
     * single-array `series` of numeric values (no per-slice name field) —
     * we emit both shapes so the JS factory can pick whichever the chart
     * type expects.
     */
    public function normalizeData(string $type, array $labels, array $datasets): array
    {
        $apexType = $this->mapType($type);

        // Pie/donut/radial variants flatten datasets[0].data into a top-level
        // `series` array (numeric) plus top-level `labels` (per slice).
        if (in_array($apexType, ['pie', 'donut', 'radialBar', 'polarArea'], true)) {
            $first = $datasets[0]['data'] ?? [];

            return [
                'series' => is_array($first) ? array_values($first) : [],
                'labels' => $labels,
                'chart' => ['type' => $apexType],
            ];
        }

        // Standard cartesian / radar / scatter / bubble shape:
        // series = [{ name, data }, ...]
        //
        // A series without a label is named in the application's language, counted from 1. Left
        // unnamed, ApexCharts would write its own English "series-1" into the legend.
        $series = [];
        $position = 0;
        foreach ($datasets as $dataset) {
            $position++;
            // Pass through extra keys (color, type per-series for mixed, etc.)
            $extra = array_diff_key($dataset, array_flip(['label', 'data']));

            // The decimals a series names for its own values reach the renderer as a whole number
            // in the 0–100 that toFixed() takes, or not at all, so the chart's `valueDecimals`
            // applies.
            if (array_key_exists('decimals', $extra)) {
                $places = is_numeric($extra['decimals']) ? min(100, max(0, (int) $extra['decimals'])) : null;
                unset($extra['decimals']);

                if ($places !== null) {
                    $extra['decimals'] = $places;
                }
            }

            $series[] = array_merge(
                [
                    'name' => $dataset['label'] ?? __('wirekit::Series :number', ['number' => $position]),
                    'data' => $dataset['data'] ?? [],
                ],
                $extra,
            );
        }

        return [
            'series' => $series,
            'chart' => ['type' => $apexType],
            'xaxis' => ['categories' => $labels],
        ];
    }

    public function defaultOptions(string $type): array
    {
        /*
         * The funnel shape, since `mapType()` turns this type into a plain `bar`. Set here
         * rather than in the mapping because a developer's own `options` are merged over these
         * with `array_replace_recursive` — so `isFunnel` is a default they can still turn off,
         * and the bar radius and orientation stay theirs to change.
         */
        $funnelDefaults = $type === 'funnel'
            ? ['plotOptions' => ['bar' => ['horizontal' => true, 'borderRadius' => 0, 'isFunnel' => true]]]
            : [];

        // Static defaults — the dynamic CSS-var-driven theming happens
        // client-side in the wirekitApexChart Alpine factory.
        //
        // chart.width/height = 100% — without these defaults ApexCharts uses
        // its own auto-sizing which can land at < 50% of the available width
        // (a tiny chart in a wide preview frame). Setting both to 100% makes the
        // chart fill its wrapper, which is height-pinned by the chart Blade
        // component's inline style.
        $base = [
            'chart' => [
                'width' => '100%',
                'height' => '100%',
                'toolbar' => ['show' => false],
                'zoom' => ['enabled' => false],
                'animations' => [
                    'enabled' => true,
                    'speed' => 400,
                    // No `dynamicAnimation` override here: ApexCharts' own
                    // default (350 ms, enabled) animates `chart.updateSeries()`,
                    // the streaming path's FIFO slide-left included. ApexCharts
                    // also runs a dynamic-animation cycle on every hover of a
                    // heatmap cell or a pie slice to place its tooltip, and an
                    // override would queue a re-interpolation on each hover,
                    // so the tooltip would trail the cursor.
                ],
                'background' => 'transparent',
            ],
            // A value at every point crowds a line or a bar chart, so labels stay off. A treemap
            // is the exception: its cells carry no axis and no legend entry, and the label is the
            // only place that says which category a cell stands for. ApexCharts writes each
            // cell's name (`x`) there and leaves out a cell too small for it. A developer's own
            // `'dataLabels' => ['enabled' => false]` still turns them off.
            'dataLabels' => ['enabled' => $type === 'treemap'],
            'legend' => [
                'show' => true,
                'position' => 'top',
            ],
            // Tooltip — uniform styling on every type, and hover behavior per type family (see
            // defaultTooltip()). Per-element types (scatter, bubble, pie, radar, heatmap,
            // treemap and the rest of that list) get `shared: false` + `intersect: true`, so
            // one tooltip belongs to the element under the pointer; `mixed` and `annotated`
            // track the cursor across all series; the line, area and bar family keeps
            // ApexCharts' own per-type defaults, which follow the cursor along the x axis.
            //
            // `fillSeriesColor: false` + `marker.show: true` standardize
            // the color-swatch as an unfilled circle. `style.fontSize:
            // '12px'` pins the tooltip typography so the panel reads
            // identically regardless of chart type.
            'tooltip' => $this->defaultTooltip($type) + ['custom' => 'WIREKIT_DEFAULT_TOOLTIP'],
        ];

        // Stroke is only emitted when the chart type genuinely wants one
        // (line / area). For everything else — bar / column / pie / radar /
        // scatter / etc. — `defaultStroke()` returns `[]`. Before the
        // chart-apex.js options-flatten landed, that empty array was
        // silently dropped along with every other user `:options` value.
        // After the flatten, `stroke: []` reached ApexCharts at top-level
        // and broke bar / column / pie rendering (ApexCharts expects
        // `stroke` to be a plain object; an array short-circuits the
        // stroke-config reader so the renderer can't compute fill paths).
        // Conditional inclusion keeps line/area working. A bar-family
        // chart reaches the browser without a stroke, and the themer in
        // `chart-apex.js` gives it one two pixels wide, which ApexCharts
        // draws in the series' own color: a bar is outlined in its color
        // at full strength while its fill is drawn at 85%, so the outline
        // is what holds 3:1 against the page.
        $stroke = $this->defaultStroke($type);
        if (! empty($stroke)) {
            $base['stroke'] = $stroke;
        }

        // Merged last, and recursively, so it composes with anything the base already put
        // under `plotOptions` rather than replacing that key wholesale.
        return array_replace_recursive($base, $funnelDefaults);
    }

    public function alpineComponent(): string
    {
        return 'wirekitApexChart';
    }

    public function rendersTo(): string
    {
        return 'div';
    }

    public function supportedTypes(): array
    {
        return [
            // Direct mappings — types where ApexCharts and Chart.js use the same vocabulary.
            'bar', 'line', 'area', 'pie', 'doughnut', 'radar', 'polarArea', 'scatter', 'bubble',
            // ApexCharts-only types.
            'candlestick', 'boxplot', 'range-bar', 'range-area', 'heatmap', 'treemap',
            'funnel', 'radial-bar', 'sparkline',
            // ApexCharts has no native 'column' type — vertical bars are `bar` with
            // plotOptions.bar.horizontal: false (the default). Accept `column` on
            // input as a synonym for vertical bars and rely on mapType() to translate.
            'column',
            // Composite types with no ApexCharts base type of their own — both
            // map to `line` and are distinguished by their series / annotation
            // configuration rather than by the chart type ApexCharts is given.
            'mixed',
            'annotated',
        ];
    }

    /**
     * WireKit canonical type → ApexCharts chart.type vocabulary.
     * Handles the spelling differences (doughnut → donut, radial-bar → radialBar)
     * so the public API stays consistent across adapters.
     */
    private function mapType(string $type): string
    {
        return match ($type) {
            'doughnut' => 'donut',
            'radial-bar' => 'radialBar',
            'range-bar' => 'rangeBar',
            'range-area' => 'rangeArea',
            'boxplot' => 'boxPlot',
            'sparkline' => 'line',
            'mixed' => 'line',
            'annotated' => 'line',
            // Vertical-bar chart — ApexCharts has no native `column` type. Maps
            // to `bar` and the developer sets plotOptions.bar.horizontal: false
            // (the default, so most demos require no extra options).
            'column' => 'bar',
            /*
             * A funnel is a horizontal bar with `plotOptions.bar.isFunnel`. ApexCharts releases
             * before 5.12 know no `funnel` chart type; later ones take it as a bar-family alias.
             * Emitted as `bar` with `isFunnel` set, it draws on both.
             *
             * The plotOptions half is supplied by `defaultOptions()`, which is where every
             * other type-specific default lives and where a developer override still wins.
             */
            'funnel' => 'bar',
            default => $type,
        };
    }

    /**
     * Type-aware tooltip defaults. Uniform styling (marker shape, font, etc.)
     * across every chart type — `shared` / `intersect` behavior is per-type.
     *
     * Cursor-following behavior (`shared: true, intersect: false` — tooltip
     * tracks the cursor's x-position, shows the closest data point's value)
     * is the right UX for charts with a continuous x-axis: line / area /
     * bar / column / candlestick / boxplot / mixed / annotated. Users
     * sweep the cursor across the chart and expect the tooltip to update.
     *
     * Per-element anchoring (`shared: false, intersect: true` — tooltip
     * fires only when the cursor is on a discrete element, anchored at
     * that element) is the right UX for charts where each data unit is a
     * spatially distinct shape: scatter / bubble / radar / polarArea /
     * pie / doughnut / heatmap / treemap / funnel / radialBar / range-bar
     * / range-area. Users hover a specific cell / slice / point.
     *
     * The earlier global `shared: false, intersect: true` override broke
     * line/area hover (tooltip stuck on first point, didn't follow cursor).
     * The earlier no-override path left radar / treemap / heatmap with
     * cursor-following defaults that produced visible tooltip jitter.
     * Branch by canonical ApexCharts type so each chart family gets the
     * shape its users expect.
     *
     * @return array<string, mixed>
     */
    private function defaultTooltip(string $type): array
    {
        $base = [
            'enabled' => true,
            'fillSeriesColor' => false,
            'marker' => ['show' => true],
            'style' => [
                'fontSize' => '12px',
            ],
        ];

        $perElementTypes = [
            'scatter', 'bubble', 'radar', 'polarArea', 'pie', 'doughnut',
            'funnel', 'radial-bar', 'range-bar', 'range-area',
            'heatmap', 'treemap',
        ];

        // Radar specifically also needs `followCursor: false` — even with
        // `intersect: true` ApexCharts radar internally cursor-tracks
        // until the data-vertex is hit, producing a "tooltip not pinned"
        // symptom. Explicit follow-cursor opt-out fixes it.
        if ($type === 'radar') {
            $base['followCursor'] = false;
        }

        // Mixed-mode charts (line + bar combinations) need explicit
        // `shared: true, intersect: false` because ApexCharts' native
        // mixed-renderer defers to per-series intersect logic — the bar
        // series catches all hover events while the line series sits
        // unhoverable. Forcing shared cursor-x tracking makes hovering
        // anywhere on the chart show all series' values at that x,
        // matching the developer expectation for combined-series charts.
        $sharedCursorTypes = ['mixed', 'annotated'];

        if (in_array($type, $perElementTypes, true)) {
            $base['shared'] = false;
            $base['intersect'] = true;
        } elseif (in_array($type, $sharedCursorTypes, true)) {
            $base['shared'] = true;
            $base['intersect'] = false;
        }

        // Heatmap and treemap take the per-element options but keep ApexCharts' own
        // `followCursor`. A heatmap tooltip is anchored above the hovered cell either way; a
        // treemap tooltip stays at the pointer inside the cell only with the type default, and
        // forced to `false` it is placed away from the cell (ApexCharts 7.6, Blink and WebKit).

        return $base;
    }

    /**
     * Type-specific stroke defaults. Lines/areas get a smooth curve; every
     * other type gets none from here, and the browser themer outlines a bar
     * in its own color. Developer overrides win via array_replace_recursive
     * in the Chart component.
     *
     * @return array<string, mixed>
     */
    private function defaultStroke(string $type): array
    {
        return match ($this->mapType($type)) {
            'line', 'area' => ['curve' => 'smooth', 'width' => 2],
            default => [],
        };
    }
}
