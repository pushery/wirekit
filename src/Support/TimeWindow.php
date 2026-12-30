<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\HtmlString;
use Pushery\WireKit\WireKit;

/**
 * A window of time written for the eye: "from: …" on one line and "until: …" on the next, or the
 * one side alone, each moment a `<time>` element that carries its instant in `datetime`, with
 * its offset.
 *
 * Whether a moment has passed is not written here. The page reckons it against the reader's
 * clock when the moment is pointed at, and puts it in the element's title
 * (resources/js/utils/time-window-hints.js): one listener for the page, so the hint asks the
 * server nothing and stays right however long the page is open. The window carries the two
 * words the hint takes, in the page's language.
 *
 * The `time-window` component draws a window in a view. A list that writes its rows from parts
 * calls html() instead, which writes the same markup without setting up a component for every
 * row. The component's view writes the classes below as well, since Tailwind reads them there.
 */
final class TimeWindow
{
    /** The classes of the window, as the component's view writes them. */
    public const BASE_CLASSES = 'block';

    /** The classes of each moment, as the component's view writes them. */
    public const MOMENT_CLASSES = 'block whitespace-nowrap';

    /** CLDR skeleton of a moment: the day with its year, and the time of day. */
    private const SKELETON = 'yMMMdjmm';

    /** The arrangement of a moment without `ext-intl`, as LocalizedDate::bySkeleton() takes it. */
    private const FALLBACK_FORMAT = 'M j, Y, g:i A';

    /**
     * The window as markup, for a row written from parts: what the component writes when it is
     * handed no attributes of its own.
     */
    public static function html(
        DateTimeInterface|string|int|float|null $from,
        DateTimeInterface|string|int|float|null $until,
        ?string $format = null,
        DateTimeZone|string|null $timezone = null,
        ?string $scope = null,
    ): HtmlString {
        return new HtmlString(sprintf(
            '<span data-wk-time-window data-wk-past="%s" data-wk-future="%s" class="%s">%s</span>',
            e(__('wirekit::In the past')),
            e(__('wirekit::In the future')),
            e(CompactClasses::map(WireKit::resolveClasses('time-window', 'base', self::BASE_CLASSES, $scope))),
            self::lines($from, $until, $format, $timezone, WireKit::resolveClasses('time-window', 'moment', self::MOMENT_CLASSES, $scope)),
        ));
    }

    /**
     * The moments of a window, each a `<time>` with the classes given: the beginning and the end
     * where both are set, the one side where only one is, and nothing for neither.
     *
     * A moment is read as Support\Moment reads a date, in `$timezone` when a string names no zone
     * of its own, and is written in that zone. A value that names no date is reported as an
     * invalid `from` or `until` of the component and leaves its side out, as a missing one does.
     *
     * The window around them is written by html() and by the component's view. The view writes no
     * loop of its own: Livewire marks every loop of a view in its output, and the two would then
     * differ. The classes go through CompactClasses::map(), as a class attribute of a view does, so
     * with compact classes on both write them under their short names.
     *
     * @internal Called from html() and the component's view; not a developer-facing API.
     */
    public static function lines(
        DateTimeInterface|string|int|float|null $from,
        DateTimeInterface|string|int|float|null $until,
        ?string $format,
        DateTimeZone|string|null $timezone,
        string $classes,
    ): HtmlString {
        $zone = Moment::zoneOr($timezone, (string) (config('app.timezone') ?: 'UTC'), 'time-window');
        $start = Moment::of($from, $zone, 'time-window', 'from');
        $end = Moment::of($until, $zone, 'time-window', 'until');

        $both = $start !== null && $end !== null;
        $lines = '';

        foreach (['from' => $start, 'until' => $end] as $side => $at) {
            if ($at === null) {
                continue;
            }

            $at = Moment::in($at, $zone, 'time-window');
            $moment = self::shown($at, $format);

            // The two sides of a range read as labels, "from: …" over "until: …"; a side alone
            // reads as the phrase it is, "from …" or "until …", which some languages write with
            // another word. Each key is written out where it is translated, so a tool that lists
            // the keys of a package finds all four.
            $lines .= sprintf(
                '<time datetime="%s" class="%s">%s</time>',
                e($at->toIso8601String()),
                e(CompactClasses::map($classes)),
                e(match (true) {
                    $side === 'from' && $both => __('wirekit::from: :moment', ['moment' => $moment]),
                    $side === 'from' => __('wirekit::from :moment', ['moment' => $moment]),
                    $both => __('wirekit::until: :moment', ['moment' => $moment]),
                    default => __('wirekit::until :moment', ['moment' => $moment]),
                }),
            );
        }

        return new HtmlString($lines);
    }

    /**
     * A moment as the page's language writes a day with its time, or in the developer's PHP date
     * format, with the names of months and days in that language. The copy carries the page's
     * language, so the names follow the page and never Carbon's own setting.
     */
    private static function shown(CarbonImmutable $at, ?string $format): string
    {
        if ($format !== null && $format !== '') {
            return $at->locale(str_replace('-', '_', IcuLocale::usable()))->translatedFormat($format);
        }

        return LocalizedDate::bySkeleton($at, self::SKELETON, self::FALLBACK_FORMAT);
    }
}
