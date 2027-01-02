import { timeText } from './time-slots.js';
import { segmentRange, segmentsOf, segmentText, timeOfSegments, writtenShape } from './time-segments.js';

/**
 * The segments of a moment typed in place, the day, the month, the year, the hour, the minute and
 * the period of the day, as pure functions: their order and the text between them in a locale,
 * the range of each, the moment they make together, and what a pasted text names, for a field of a
 * moment and for a field of a time.
 *
 * Order and separators come from the locale through `Intl.DateTimeFormat#formatToParts`, so a
 * German form asks `27.10.2026, 14:00`, an American one `10/27/2026, 2:00 PM` and a Japanese one
 * `2026/10/27 14:00`, whatever order the browser gives a native field. A segment holds a number,
 * or null while it is empty. The time segments are those of utils/time-segments.js.
 */

const SEGMENTS = new Set(['day', 'month', 'year', 'hour', 'minute', 'dayPeriod']);

const DATE_SEGMENTS = ['day', 'month', 'year'];

const isDateSegment = (type) => DATE_SEGMENTS.includes(type);

const pad = (number, length = 2) => String(number).padStart(length, '0');

/** The days of a month: 31 while its month is not known, and 29 in February while its year is not. */
function daysIn(month, year) {
    if (month === null || month === undefined || month < 1 || month > 12) {
        return 31;
    }

    // 2000 was a leap year.
    return new Date(year ?? 2000, month, 0).getDate();
}

/**
 * The shape of a moment in a locale: its clock, its segments in order with the text between them,
 * the names of the two periods of the day, and the ten digits it writes. That of a time is one
 * without a date (utils/time-segments.js, segmentShape).
 *
 * @param {?string} locale  BCP 47
 * @param {?string} timeFormat  `auto`, `12-hour` or `24-hour`
 * @param {{ am?: string, pm?: string }} [options]  the names of the two periods where the locale's
 *   format gives none, in the application's language
 * @returns {ReturnType<typeof writtenShape>}
 */
export function momentShape(locale, timeFormat, options = {}) {
    return writtenShape(locale, timeFormat, options, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }, SEGMENTS);
}

/**
 * The values a segment takes. A day runs to the end of its month once the month is known, and a
 * year from 1 to 9999.
 *
 * @param {string} type
 * @param {{ month?: ?number, year?: ?number }} values  the segments as they stand
 * @param {string} clock
 * @returns {{ min: number, max: number }}
 */
export function momentRange(type, values, clock) {
    if (type === 'year') {
        return { min: 1, max: 9999 };
    }

    if (type === 'month') {
        return { min: 1, max: 12 };
    }

    if (type === 'day') {
        return { min: 1, max: daysIn(values?.month ?? null, values?.year ?? null) };
    }

    return segmentRange(type, clock);
}

/**
 * A digit typed into the year, after the digits typed into it since it took the focus. A year is
 * four digits: it is done, and the focus moves on, at the fourth, and a fifth starts it again.
 *
 * @param {string} typed
 * @param {number} digit
 * @returns {{ typed: string, value: ?number, done: boolean }}
 */
export function typeYearDigit(typed, digit) {
    let text = String(typed ?? '') + String(digit);

    if (text.length > 4) {
        text = String(digit);
    }

    return {
        typed: text,
        value: text.length === 4 && Number(text) >= 1 ? Number(text) : null,
        done: text.length === 4,
    };
}

/** Every segment empty. */
export function emptyMoment() {
    return { day: null, month: null, year: null, hour: null, minute: null, dayPeriod: null };
}

/**
 * A moment, `YYYY-MM-DDTHH:MM`, as the segments of a clock show it, or every segment empty.
 *
 * @param {?string} value
 * @param {string} clock
 * @returns {{ day: ?number, month: ?number, year: ?number, hour: ?number, minute: ?number, dayPeriod: ?number }}
 */
export function segmentsOfMoment(value, clock) {
    const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2})$/.exec(String(value ?? '').trim());

    if (! match) {
        return emptyMoment();
    }

    return { day: Number(match[3]), month: Number(match[2]), year: Number(match[1]), ...segmentsOf(match[4], clock) };
}

/**
 * The moment the segments make, and what stands in its way: `invalid` for a day its month does not
 * have, or a day, a month or a year outside its range, as soon as the day, the month and the year
 * are set, `incomplete` while a segment the moment needs is empty, else `complete` with the moment,
 * its day and its time. Typing keeps each segment in its range; a pasted text fills them as its
 * numbers stand, so a month of 13 from a date written in another order is held here.
 *
 * @param {{ day: ?number, month: ?number, year: ?number, hour: ?number, minute: ?number, dayPeriod: ?number }} values
 * @param {string} clock
 * @returns {{ state: string, moment: ?string, day: ?string, time: ?string }}
 */
export function momentOfSegments(values, clock) {
    const { day, month, year } = values;
    const dated = day !== null && month !== null && year !== null;

    if (dated && (month < 1 || month > 12 || year < 1 || year > 9999 || day < 1 || day > daysIn(month, year))) {
        return { state: 'invalid', moment: null, day: null, time: null };
    }

    const time = timeOfSegments({ hour: values.hour, minute: values.minute, dayPeriod: values.dayPeriod }, clock);

    if (! dated || time === null) {
        return { state: 'incomplete', moment: null, day: null, time: null };
    }

    const text = pad(year, 4) + '-' + pad(month) + '-' + pad(day);

    return { state: 'complete', moment: text + 'T' + time, day: text, time };
}

/**
 * What a segment shows: a year in four digits of the locale's own, any other number in two, or
 * the name of a period.
 *
 * @param {string} type
 * @param {?number} value
 * @param {{ periods: string[], digits: string[] }} shape
 * @returns {string}
 */
export function momentSegmentText(type, value, shape) {
    if (type === 'year' && value !== null && value !== undefined) {
        return pad(value, 4).split('').map((digit) => shape.digits[Number(digit)] ?? digit).join('');
    }

    return segmentText(type, value, shape);
}

// The grammar a pasted text is read by. A text counts only where it is, from its first character
// to its last, a time, a day, or a day and a time, with what the locale writes in them. A time
// stamp, such as `2026-10-27T14:45`, counts its hours to 24, so it brings its half of the day with
// it. Where a locale writes a time with dots, the seconds take one too, as in `14.45.30`, and three
// numbers with dots are a day only with a year of four digits.

/** A text as a pattern that finds it, with or without the spaces it has. */
const verbatim = (text) => text.replace(/[$()*+.?[\\\]^{|}]/g, '\\$&').replace(/\s+/g, String.raw`\s*`);

/** A text with full width written plain, and without the marks that only set its direction. */
const unmarked = (text) => String(text ?? '').normalize('NFKC').replace(/\p{Cf}/gu, '');

/** A text as it is read: trimmed, with one space for each run of them, and the locale's digits as digits. */
const readable = (text, digits) => Array.from(unmarked(text), (character) => {
    const digit = digits.indexOf(character);

    return digit === -1 ? character : String(digit);
})
    .join('')
    .replace(/\s+/g, ' ')
    .trim();

// A day is written as a pattern with a group for each of its three numbers, in the order of `order`.
const DAY_NUMBERS = {
    day: String.raw`(\d{1,2})`,
    month: String.raw`(\d{1,2})`,
    year: String.raw`(\d{4}|\d{2})`,
};

/** A day as a machine writes it. */
const MACHINE_DAY = { order: ['year', 'month', 'day'], pattern: String.raw`(\d{4})-(\d{2})-(\d{2})` };

/**
 * The seconds behind a minute with their fraction, which are dropped. They stand behind a colon,
 * and with `dots` also behind a dot where a dot parts the minute from its hour. U+066B is the
 * decimal mark of Arabic.
 */
const secondsBehind = (dots) => {
    const mark = dots ? String.raw`(?::|(?<=\.\s*\d{2})\.)` : ':';

    return String.raw`(?:${mark}\d{2}(?:[.,\u066b]\d+)?)?`;
};

/** A moment as a machine writes it, with the zone it can have. */
const TIME_STAMP = String.raw`${MACHINE_DAY.pattern}[T ](?<hours>\d{2}):(?<minutes>\d{2})${secondsBehind(false)}`
    + String.raw`(?:Z|[+-](?:0\d|1[0-4])(?::?[0-5]\d)?)?`;

/** What a locale writes with a day and a time, as `Intl` says it. */
function writtenBy(locale) {
    const write = (asked) => new Intl.DateTimeFormat(locale, { ...asked, calendar: 'gregory', timeZone: 'UTC' })
        .formatToParts(Date.UTC(2026, 9, 27, 14, 47))
        .map(({ type, value }) => ({ type, value: unmarked(value) }));
    // The text right behind a part, such as the `Uhr` behind a German hour.
    const behind = (written, type) => {
        const next = written[written.findIndex((part) => part.type === type) + 1];

        return next?.type === 'literal' ? next.value.trim() : '';
    };
    const field = { year: 'numeric', month: '2-digit', day: '2-digit' };
    const formats = [
        [field, { hour: 'numeric', minute: '2-digit' }],
        ...['short', 'medium', 'long'].map((dateStyle) => [{ dateStyle }, { timeStyle: 'short' }]),
    ];
    const exact = [];
    const joiners = [];
    const words = ['h23', 'h12'].map((hourCycle) => behind(write({ hour: 'numeric', hourCycle }), 'hour'));

    for (const [date, time] of formats) {
        const day = write(date);

        // A month written as a name has no digit, and no text is read by such a way.
        if (day.every(({ type, value }) => ! isDateSegment(type) || /\p{Nd}/u.test(value))) {
            exact.push({
                order: day.filter(({ type }) => isDateSegment(type)).map(({ type }) => type),
                pattern: day
                    .map(({ type, value }) => (isDateSegment(type) ? verbatim(value).replace(/\p{Nd}+/u, DAY_NUMBERS[type]) : verbatim(value)))
                    .join(''),
            });
        }

        const moment = write({ ...date, ...time, hourCycle: 'h23' });
        const hour = moment.findIndex(({ type }) => type === 'hour');
        const between = moment[hour - 1];

        // Only where the day stands first, as in the texts read here: Vietnamese writes the time before it.
        if (between?.type === 'literal' && isDateSegment(moment[hour - 2]?.type)) {
            const end = day.at(-1);

            // Without what the day itself ends with, such as the `日` of `27日`.
            joiners.push(between.value.replace(end?.type === 'literal' ? end.value : '', '').trim());
            words.push(behind(moment, 'minute'));
        }
    }

    // Three numbers in the order of the locale, twice with the same mark.
    const order = write(field).filter(({ type }) => isDateSegment(type)).map(({ type }) => type);
    const numbers = order.map((type) => DAY_NUMBERS[type]);
    const marked = [String.raw`\.`, '/', '-'].map((mark) => ({ order, pattern: numbers.join(String.raw`${mark}\s*`) }));

    return {
        // The exact ways come first, since a few locales write their styles in different orders.
        days: [MACHINE_DAY, ...exact, ...marked],
        joiners: joiners.filter(Boolean),
        words: words.filter((word) => /\p{L}/u.test(word)),
    };
}

/** The names of the halves of the day in the locale, as a text is read, each with its half. */
const halfNames = ({ halves, moreHalves, digits }) => [...halves.map((name, half) => [name, half]), ...moreHalves]
    .map(([name, half]) => [readable(name, digits), half])
    .filter(([name]) => name !== '');

/** The half of the day a name, `am` or `pm` says, 0 or 1, or null where a text says none. */
const halfOf = (said, names) => {
    if (said === undefined) {
        return null;
    }

    const named = names.find(([name]) => new RegExp(`^${verbatim(name)}$`, 'iu').test(said));

    return named?.[1] ?? Number(/^p/i.test(said));
};

/** What the locale writes between the hour and the minute, without the spaces around it. */
function markOf({ parts }) {
    const next = parts[parts.findIndex((part) => part.type === 'hour') + 1];

    return next?.type === 'literal' ? unmarked(next.text).trim() : '';
}

/**
 * What parts the hour from the minute, as a pattern: a colon, a dot, and an `h` or the mark of the
 * locale, these two also with spaces beside them. Without `dot` a dot parts them only where it is
 * that mark.
 */
function separators(mark, dot) {
    const spaced = (mark === '' ? ['h'] : ['h', mark]).map(verbatim).join('|');

    return String.raw`\s*(?:${spaced})\s*|:` + (dot ? String.raw`|\.` : '');
}

/**
 * The segments of a time of day a text names, or null for one that is none, such as an hour 25.
 * With the period it counts, on any clock, and every hour from 0 to 12 with it: an hour 0 is 12
 * with the morning, `0:30 PM` is 12:30, and `午前0:30` is 00:30. Without the period an hour from 13
 * on, or 0, says its half of the day itself, and on a clock of twelve hours one from 1 to 12 names
 * no half, so that segment is left as it is.
 */
function timeNamed(hours, minutes, period, clock) {
    if (hours > 23 || minutes > 59) {
        return null;
    }

    if (hours >= 1 && hours <= 12 && period === null && (clock === 'h11' || clock === 'h12')) {
        return { hour: clock === 'h11' ? hours % 12 : hours, minute: minutes };
    }

    const counted = period !== null && hours <= 12 ? (hours % 12) + period * 12 : hours;

    return segmentsOf(timeText(counted * 60 + minutes), clock);
}

/** A year as a date writes it: with two digits it is one from 1950 to 2049. */
const yearOf = (digits) => {
    const year = Number(digits);

    if (digits.length !== 2) {
        return year;
    }

    return year < 50 ? 2000 + year : 1900 + year;
};

/**
 * The segments of the day and the time a text is from its first character to its last, or null.
 * Without `dot` a dot parts a time that stands alone only where the locale writes a time so.
 */
function readWhole(text, shape, dot) {
    const written = readable(text, shape.digits);
    const { days, joiners, words } = writtenBy(shape.locale);
    const names = halfNames(shape);
    const named = names.map(([name]) => verbatim(name)).join('|');
    const mark = markOf(shape);
    const dots = mark === '.';
    // Where a time is written with dots, `09.05.26` is five past nine and no day.
    const shortDotted = dots && /^\d{1,2}\.\s*\d{1,2}\.\s*\d{2}(?!\d)/.test(written);
    // A time with the word behind its hour and its half of the day, before it where the locale writes it there.
    const time = (dotted) => (shape.halvesFirst ? String.raw`(?:(?<ahead>${named})\s*)?` : '')
        + String.raw`(?<hours>\d{1,2})(?:${separators(mark, dotted)})(?<minutes>\d{2})${secondsBehind(dots)}`
        + String.raw`(?:\s*(?:${words.map(verbatim).join('|')}))?(?:\s*(?<behind>${named}|[ap]\.?\s?m\.?))?`;
    // Between a day and its time: space, a comma, or what the locale writes there.
    const gap = [
        String.raw`\s+`,
        String.raw`\s*[,،、]\s*`,
        ...joiners.map((joiner) => String.raw`\s*${verbatim(joiner)}\s*`),
    ].join('|');
    const forms = [
        { order: MACHINE_DAY.order, pattern: TIME_STAMP, to24: true },
        ...(shortDotted ? [] : days).map(({ order, pattern }) => ({
            order,
            pattern: `${pattern}(?:(?:${gap})${time(true)})?`,
            to24: false,
        })),
        { order: [], pattern: time(dot), to24: false },
    ];

    for (const { order, pattern, to24 } of forms) {
        const match = new RegExp(`^${pattern}$`, 'iu').exec(written);

        if (match === null) {
            continue;
        }

        const date = {};

        order.forEach((type, index) => {
            const number = match[index + 1];

            date[type] = type === 'year' ? yearOf(number) : Number(number);
        });

        const { ahead, behind, hours, minutes } = match.groups ?? {};

        if (hours === undefined) {
            return { ...emptyMoment(), ...date };
        }

        // A half of the day on both sides says neither.
        if (ahead !== undefined && behind !== undefined) {
            return null;
        }

        const half = to24 ? Number(Number(hours) >= 12) : halfOf(ahead ?? behind, names);
        const segments = timeNamed(Number(hours), Number(minutes), half, shape.clock);

        return segments === null ? null : { ...emptyMoment(), ...date, ...segments };
    }

    return null;
}

/**
 * The time a pasted text names for a field of a time, or null unless the text is, from its first
 * character to its last, a time, or a day and a time, whose time it takes; a time stamp brings its
 * half of the day with it.
 *
 * @param {string} text
 * @param {ReturnType<typeof writtenShape>} shape
 * @returns {?{ day: null, month: null, year: null, hour: ?number, minute: ?number, dayPeriod: ?number }}
 */
export function readTime(text, shape) {
    const read = readWhole(text, shape, true);

    return read === null || read.hour === null ? null : { ...read, day: null, month: null, year: null };
}

/**
 * The segments a pasted text fills in a field of a moment, or null unless the text is, from its
 * first character to its last, a day, a time, or both: a moment as a machine writes it
 * (`2026-10-27T10:30`, with seconds and an offset, which a field of wall-clock time drops), or as
 * a locale writes it, its numbers in the order of the field (`27.10.2026 10:30`,
 * `10/27/2026, 2:30 PM`). A time alone takes a dot only where the locale writes a time so. A
 * segment the text does not name is null.
 *
 * @param {string} text
 * @param {ReturnType<typeof writtenShape>} shape
 * @returns {?{ day: ?number, month: ?number, year: ?number, hour: ?number, minute: ?number, dayPeriod: ?number }}
 */
export function readPasted(text, shape) {
    return readWhole(text, shape, false);
}
