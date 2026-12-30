/**
 * A calendar day read as a calendar day.
 *
 * `new Date('2026-06-01')` is midnight UTC, which is the evening before anywhere west of it: a
 * calendar opening on that date would show May in New York and the week before in the week
 * view. A `YYYY-MM-DD` string becomes local midnight, as the day markers read theirs; a value
 * with a time, a Date or a timestamp is read as `new Date()` reads it.
 *
 * @param {string|number|Date} value
 * @returns {Date}
 */
function parseDay(value) {
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value.trim())) {
        return new Date(value.trim() + 'T00:00:00');
    }

    return new Date(value);
}

/**
 * `value` as a calendar day, or `fallback` where it names none. An Invalid Date would throw in
 * every key of the grid (`toISOString()`) and in the month's name (`Intl.DateTimeFormat`).
 *
 * @param {string|number|Date} value
 * @param {Date} fallback
 * @returns {Date}
 */
function dayOr(value, fallback) {
    const day = parseDay(value);

    return Number.isNaN(day.getTime()) ? fallback : day;
}

/**
 * WireKit Event Calendar Alpine component.
 *
 * A read-focused scheduling calendar with three views — month (a 7xN day grid
 * with event pills + "+N more" overflow), week (an hour-row time grid with
 * absolutely-positioned, overlap-split event blocks + a current-time line), and
 * agenda (a chronological list grouped by day). Navigation (prev / next / today)
 * and view switching recompute the visible window. Clicking an event emits an
 * `event-click` event; the component never mutates events itself.
 *
 * All date math uses the native Date API — no external dependency. Recurrence
 * (rrule), drag-editing, the resource view, timezone/DST handling, and ICS
 * export are intentionally out of scope for this build.
 *
 * Lifecycle resources held on `this`:
 *   - _clock (setInterval) — refreshes the current-time line each minute in
 *     week view; cleared in destroy(). The callback null-guards `_clock`.
 *   - _visibility — the page-visibility subscription that pauses that clock;
 *     stopped in destroy().
 *   - _stopTipRepair (MutationObserver) — puts the truncation bubble's placement
 *     back when a framework update erases it; released on every re-place, in
 *     tipHide() and in destroy().
 *
 * @param {Object} config
 * @param {Array}  config.events - [{id,title,start,end,allDay?,intent?}]
 * @param {Array}  config.dayMarkers - [{date,label,type?,blocked?}] day-level markers
 * @param {boolean} [config.selectableDays] - month day numbers become buttons that emit `wirekit:event-calendar-day-select`
 * @param {boolean} [config.dayDetail] - a built-in list of the pressed day's events under the
 *   month grid; implies `selectableDays`, because the list needs a day to show
 * @param {boolean} [config.filterable] - one toggle per event `category`, above the views
 * @param {Object} [config.filterStatusTexts] - the announced count after a toggle, translated:
 *   sample count -> sentence (`PluralPhrases`). The total chooses the form, since the noun
 *   follows it; `:count` and `:total` are replaced
 * @param {string} [config.filterStatusText] - the same sentence in one form, for a factory
 *   mounted by hand
 * @param {Object} [config.moreNames] - the name of a day's "+N more" button, translated: sample
 *   count -> sentence with `:count` and `:date`
 * @param {Object} [config.moreWords] - the word after its number, translated: sample count -> word
 * @param {string} [config.withNamesText] - what joins an event's attendees onto its accessible
 *   name, translated; `:names` is replaced by the list, joined in the calendar's locale
 * @param {string} config.view   - 'month' | 'week' | 'agenda'
 * @param {string} config.date   - ISO date the calendar opens on
 * @param {number} config.weekStartsOn - 0 (Sun) .. 1 (Mon, default)
 * @param {string} [config.allDayLabel] - what an all-day event is called, translated.
 *   The English fallback is for a developer who mounts the factory by hand; the
 *   component passes the catalog string.
 * @param {string} [config.locale] - BCP-47 tag for every date and time this
 *   component prints. Supplied by the component from the application locale.
 */
import { position } from '../utils/floating.js';
import { pluralize, pluralTemplate } from '../utils/plural.js';
import { isComposing } from '../utils/ime.js';
import { initialsOf } from '../utils/initials.js';
import { pauseWhileHidden } from '../utils/page-visibility.js';
import { jsonValue, observeServerValue } from '../utils/server-value.js';
import { timerDelay } from '../utils/timer-delay.js';
import { measureOnceTheFontsAreIn } from '../utils/measure-once-started.js';
import { safeObserver } from '../utils/safe-observer.js';

/** The attributes that carry what the server decides; see init(). */
const EVENTS_ATTRIBUTE = 'data-wk-events';
const MARKERS_ATTRIBUTE = 'data-wk-day-markers';
const VIEW_ATTRIBUTE = 'data-wk-view';
const DATE_ATTRIBUTE = 'data-wk-date';

/** The events as the component keeps them: copies, so the list it was handed is never changed. */
function intakeEvents(list) {
    return list.map((e) => ({ ...e }));
}

/**
 * Day-level markers (holidays / working days / notes), a separate dimension from timed events.
 * `date` is parsed date-only at local midnight (slice to 10 chars + 'T00:00:00') so a
 * YYYY-MM-DD string never drifts a day across a timezone boundary. `type` is clamped to the
 * three known kinds; `blocked` is a hard boolean. WireKit owns the visual/semantic state only:
 * the host enforces any booking logic behind a `blocked` day.
 */
function intakeMarkers(list) {
    return list.map((m) => ({
        label: m.label || '',
        type: ['holiday', 'working', 'note'].includes(m.type) ? m.type : 'holiday',
        blocked: !!m.blocked,
        _date: new Date(String(m.date).slice(0, 10) + 'T00:00:00'),
    }));
}

export default function wirekitEventCalendar(config = {}) {
    // The APPLICATION's locale, not the browser's — the component receives it
    // from Blade, the way calendar and countdown do. `undefined` is the
    // deliberate fallback and not a placeholder: it is what `Intl` reads as
    // "use the browser's own preference", so a calendar mounted by hand
    // without the config still names its months in a language the reader
    // chose rather than in the one this file happens to be written in.
    //
    // Every other word on this calendar comes out of the translation catalog,
    // so leaving these to the browser made one page two languages: German
    // chrome — "Heute", "Kalenderansicht" — over an English month heading and
    // English weekday columns, for a reader whose laptop happens to be set to
    // English. Nothing was wrong with the page; it was the same page in two
    // languages at once, and no prop could correct it.
    const locale = config.locale || undefined;

    // The names a screen reader hears, and the plural rule of the application's sentences, in the
    // page's language. A name carries one language, and the words in it ("All day", "with :names",
    // "more") are the application's, so a calendar shown in another language than the page names
    // its days and its events in the page's; what it shows in its own says so with `lang`, which
    // the view sets.
    const labelLocale = config.labelLocale || locale;

    // Built once per instance rather than per read. Every format below depends
    // only on the locale, which does not change for the life of the component —
    // while `weekdayLabels`, `weekDays` and `monthWeeks` are re-read on every
    // keystroke that moves focus, so a formatter constructed inside one of them
    // is constructed again on each of those keystrokes.
    const monthYearFormat = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' });
    const rangeStartFormat = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric' });
    const rangeEndFormat = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric', year: 'numeric' });
    const weekdayShortFormat = new Intl.DateTimeFormat(locale, { weekday: 'short' });
    const hourFormat = new Intl.DateTimeFormat(locale, { hour: 'numeric' });
    const timeFormat = new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit' });
    const agendaDayFormat = new Intl.DateTimeFormat(locale, { weekday: 'long', month: 'short', day: 'numeric' });
    const fullDateFormat = new Intl.DateTimeFormat(locale, { weekday: 'long', month: 'long', day: 'numeric' });
    // The day and the time inside a name, in the page's language (`labelLocale` above).
    const nameDateFormat = new Intl.DateTimeFormat(labelLocale, { weekday: 'long', month: 'long', day: 'numeric' });
    const nameTimeFormat = new Intl.DateTimeFormat(labelLocale, { hour: 'numeric', minute: '2-digit' });
    // A timed event that runs into a later day is named by its whole span, both ends with day and
    // time, through `formatRange()` so the locale writes the dash or the words between them.
    const spanFormat = new Intl.DateTimeFormat(labelLocale, { weekday: 'long', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' });
    // Joins attendee names the way the locale joins a list — "A, B, and C", "A, B und C" — so
    // the one word the catalog has to supply is the "with" in front of it.
    const listFormat = new Intl.ListFormat(labelLocale, { style: 'long', type: 'conjunction' });
    // The views that have been on screen, for `hasShown()`. A plain set rather than a property of
    // the component: it only grows, and every template that reads it reads `view` as well, so it
    // is asked again whenever the view changes.
    const shownViews = new Set();

    return {
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        _visibility: null,

        events: Array.isArray(config.events) ? intakeEvents(config.events) : [],
        // Day-level markers; see intakeMarkers().
        dayMarkers: Array.isArray(config.dayMarkers) ? intakeMarkers(config.dayMarkers) : [],
        // The observers that follow the server's events, markers, view and date; see init().
        // Disconnected in destroy().
        _stopServerSync: null,
        view: config.view || 'month',
        weekStartsOn: Number.isInteger(config.weekStartsOn) ? config.weekStartsOn : 1,
        focusedDate: config.date ? dayOr(config.date, new Date()) : new Date(),
        now: new Date(),
        _clock: null,

        // The agenda's time column measured again once it can be: when the root gets a box after
        // a measure that found none, and once the page's fonts are in. Released in destroy().
        _agendaReveal: null,
        _agendaUnmeasured: false,
        _stopAgendaFontsMeasure: null,

        // What an all-day event is called. The agenda row prints it and `eventLabel`
        // puts it in every event's accessible name, so a literal here is a word the
        // catalog cannot reach: the week view's own axis label goes through `__()` two
        // files over, and a German app would read "Ganztägig" above a list of events
        // announced as "All day". A blank catalog entry — which happens while a
        // language is being translated — falls back to the English rather than to an
        // empty string, because a time slot with no word at all reads as a missing value.
        _allDayLabel: config.allDayLabel || 'All day',

        // Day selection, opt-in. `selectableDays` turns each month day number into a button
        // that tells the host which day was pressed (`wirekit:event-calendar-day-select`); `dayDetail` adds a built-in
        // list of that day's events under the grid and implies the first. Off by default: a
        // button in every cell is 35 to 42 extra tab stops, which a calendar that never asked
        // for them should not pay.
        selectableDays: !!config.selectableDays || !!config.dayDetail,
        dayDetail: !!config.dayDetail,
        // The day the built-in detail shows, at local midnight; null while none is open.
        selectedDate: null,

        // Category filter, opt-in. What is stored is the hidden set rather than the shown one,
        // so every category starts visible, including one that only arrives with later data.
        filterable: !!config.filterable,
        hiddenCategories: [],
        // Empty until the first toggle: a status that spoke on load would announce a count
        // nobody asked for.
        filterStatus: '',
        _filterStatusTexts: config.filterStatusTexts || { 2: config.filterStatusText || 'Showing :count of :total events' },
        _moreNames: config.moreNames || { 2: ':count more events on :date' },
        _moreWords: config.moreWords || { 2: 'more' },
        _withNamesText: config.withNamesText || 'with :names',

        init() {
            // The events, the day markers, the view and the date reach this component on
            // attributes of the root rather than in `x-data`, so that attribute renders the same
            // on every update. A morph that changed it would have Alpine reset the component to
            // the new expression and initialize it again: a reader on another week was sent back
            // to the one the calendar opened on whenever the server changed an event. Read here,
            // followed below; values passed in `config`, as by a factory built outside Blade,
            // come first. `$root` is checked rather than assumed: a test builds this factory with
            // a stub that has no `getAttribute`.
            const root = this.$root;
            const attribute = (name) => (typeof root?.getAttribute === 'function' ? root.getAttribute(name) : null);

            if (config.events === undefined) {
                const events = jsonValue(attribute(EVENTS_ATTRIBUTE));

                if (Array.isArray(events)) {
                    this.events = intakeEvents(events);
                }
            }

            if (config.dayMarkers === undefined) {
                const markers = jsonValue(attribute(MARKERS_ATTRIBUTE));

                if (Array.isArray(markers)) {
                    this.dayMarkers = intakeMarkers(markers);
                }
            }

            if (config.view === undefined && attribute(VIEW_ATTRIBUTE)) {
                this.view = attribute(VIEW_ATTRIBUTE);
            }

            if (config.date === undefined && attribute(DATE_ATTRIBUTE)) {
                this.focusedDate = dayOr(attribute(DATE_ATTRIBUTE), this.focusedDate);
            }

            // What the server changes reaches the calendar, and what the reader did meanwhile
            // stays: the week they moved to, the day they opened, the categories they hid. A view
            // equal to the one on screen, such as the reader's own switch coming back from the
            // server, needs nothing done.
            this._stopServerSync = [
                observeServerValue(root, (raw) => {
                    const events = jsonValue(raw);

                    if (Array.isArray(events)) {
                        this.events = intakeEvents(events);
                    }
                }, EVENTS_ATTRIBUTE),
                observeServerValue(root, (raw) => {
                    const markers = jsonValue(raw);

                    if (Array.isArray(markers)) {
                        this.dayMarkers = intakeMarkers(markers);
                    }
                }, MARKERS_ATTRIBUTE),
                observeServerValue(root, (view) => {
                    if (view && view !== this.view) {
                        this.view = view;
                    }
                }, VIEW_ATTRIBUTE),
                observeServerValue(root, (date) => {
                    if (date) {
                        this.focusedDate = dayOr(date, this.focusedDate);
                    }
                }, DATE_ATTRIBUTE),
            ];

            this._startClock();

            /*
             * The current-time line is only worth keeping fresh while somebody can see
             * it. A backgrounded tab throttles this timer but does not stop it, so the
             * page went on waking once a minute to move a line nobody was looking at.
             *
             * Safe to pause because the tick reads the clock rather than counting its
             * own ticks — `_startClock` sets `now` immediately, so returning to the tab
             * shows the correct time at once instead of a minute-old one.
             */
            this._visibility = pauseWhileHidden({
                onHide: () => this._stopClock(),
                onShow: () => this._startClock(),
            });

            /*
             * The agenda's time column takes the width of its widest label, and a label measures
             * only while the agenda shows. A calendar that starts inside a tab not yet chosen, a
             * closed dialog or a closed disclosure measures nothing and falls back to the
             * stylesheet's width, which a long all-day label runs past; neither the view nor the
             * days change when it is revealed. So the root's size is watched, and the column is
             * measured again once the root has a box after a measure that found none. An ordinary
             * resize measures nothing: the labels do not wrap, so their width does not follow the
             * root's. A web font that arrives after the measure changes the labels' width, so the
             * column is measured again once the fonts are in, with the other components that wait
             * for them.
             */
            if (typeof ResizeObserver === 'function' && typeof root?.getBoundingClientRect === 'function') {
                this._agendaReveal = safeObserver(ResizeObserver, (entries) => {
                    const box = entries[0]?.contentRect;

                    if (this._agendaUnmeasured && box && box.width > 0) {
                        this._measureAgendaTime();
                    }
                });
                this._agendaReveal.observe(root);
            }

            this._stopAgendaFontsMeasure = measureOnceTheFontsAreIn(() => this._measureAgendaTime());
        },

        _startClock() {
            this._stopClock();
            this.now = new Date();

            // The current-time line only matters in week view; refresh each minute.
            this._clock = setInterval(() => {
                if (!this._clock) return; // post-destroy guard
                this.now = new Date();
            }, 60000);
        },

        _stopClock() {
            if (this._clock) {
                clearInterval(this._clock);
                this._clock = null;
            }
        },
        destroy() {
            this._stopServerSync?.forEach((stop) => stop());
            this._stopServerSync = null;

            this._visibility?.stop();
            this._visibility = null;

            this._stopTipRepair?.();
            this._stopTipRepair = null;
            clearTimeout(this._tipHideTimer);

            this._agendaReveal?.stop();
            this._agendaReveal = null;
            this._stopAgendaFontsMeasure?.();
            this._stopAgendaFontsMeasure = null;

            if (this._clock) {
                clearInterval(this._clock);
                this._clock = null;
            }
        },

        // ── Date helpers ─────────────────────────────────────────────────
        _startOfDay(d) {
            const x = new Date(d);
            x.setHours(0, 0, 0, 0);
            return x;
        },
        _sameDay(a, b) {
            return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
        },
        _addDays(d, n) {
            const x = new Date(d);
            x.setDate(x.getDate() + n);
            return x;
        },
        _startOfWeek(d) {
            const x = this._startOfDay(d);
            const diff = (x.getDay() - this.weekStartsOn + 7) % 7;
            return this._addDays(x, -diff);
        },
        _eventStart(e) {
            return parseDay(e.start);
        },
        _eventEnd(e) {
            return e.end ? parseDay(e.end) : new Date(parseDay(e.start).getTime() + 3600000);
        },
        /**
         * The stretch of time an event covers, as a start and an end that is not part of it.
         *
         * A timed event runs from its start to its end, which may fall on a later day. An all-day
         * event covers whole days: its start day through its `end` day, both included, or its
         * start day alone without one. An end at or before the start keeps the event to the day
         * it starts on.
         *
         * @returns {{start: Date, end: Date}}
         */
        _eventSpan(e) {
            const start = this._eventStart(e);

            if (e.allDay) {
                const first = this._startOfDay(start);
                const last = e.end ? this._startOfDay(parseDay(e.end)) : first;

                return { start: first, end: this._addDays(last > first ? last : first, 1) };
            }

            const end = this._eventEnd(e);

            return { start, end: end > start ? end : start };
        },
        // Whether an event covers any part of a day. An event with no length belongs to the day
        // it starts on.
        _coversDay(e, day) {
            const from = this._startOfDay(day);
            const to = this._addDays(from, 1);
            const { start, end } = this._eventSpan(e);

            return end.getTime() === start.getTime()
                ? start >= from && start < to
                : start < to && end > from;
        },
        // Whether the event began on a day before this one. Its start time is then no time of
        // this day, so no view prints it here.
        _startsBefore(e, day) {
            return this._eventSpan(e).start < this._startOfDay(day);
        },
        // The events every view reads. An event without a `category` is never filtered: it
        // belongs to no chip, so no toggle could bring it back.
        get visibleEvents() {
            if (!this.filterable || this.hiddenCategories.length === 0) {
                return this.events;
            }

            return this.events.filter((e) => !e.category || !this.hiddenCategories.includes(e.category));
        },
        // Every category the events carry, in first-appearance order: the order a reader met
        // them in, rather than an alphabet that moves a chip when a new category arrives.
        get categories() {
            const seen = [];
            this.events.forEach((e) => {
                if (e.category && !seen.includes(e.category)) {
                    seen.push(e.category);
                }
            });

            return seen;
        },
        isCategoryShown(category) {
            return !this.hiddenCategories.includes(category);
        },
        // Hide or show one category, and announce what is left. Every getter above reads
        // `visibleEvents`, so the month overflow, the week columns and the agenda follow
        // without a recompute of their own.
        toggleCategory(category) {
            this.hiddenCategories = this.isCategoryShown(category)
                ? [...this.hiddenCategories, category]
                : this.hiddenCategories.filter((c) => c !== category);
            // The total chooses the form: "Showing 1 of 1 event". The count shown is a second number.
            const total = this.events.length;
            this.filterStatus = pluralTemplate(this._filterStatusTexts, total, locale)
                .replace(':count', String(this.visibleEvents.length))
                .replace(':total', String(total));
        },
        // Every event a day shows: each one that covers any part of it, so an event that crosses
        // midnight or spans days is on each of its days. An event that began earlier sorts first.
        _eventsOnDay(day) {
            return this.visibleEvents
                .filter((e) => this._coversDay(e, day))
                .sort((a, b) => this._eventStart(a) - this._eventStart(b));
        },

        // ── Title + navigation ───────────────────────────────────────────
        get title() {
            // Week + agenda show the visible range (not just the month) so the
            // header never lies about which days are on screen. Month shows the
            // month + year. The end side always formats month+day+year: a
            // day+year-only option set is an invalid ICU combination that real
            // browsers render as fallback garbage ("2026 (day: 14)") even though
            // Node's ICU happens to produce something sane. Only a real browser
            // shows it, which is why the header formatting is asserted there.
            if (this.view === 'month') {
                return monthYearFormat.format(this.focusedDate);
            }
            const start = this.view === 'week' ? this._startOfWeek(this.focusedDate) : this._startOfDay(this.focusedDate);
            const span = this.view === 'week' ? 6 : 13; // week = 7 days, agenda = 14
            const end = this._addDays(start, span);
            const startStr = rangeStartFormat.format(start);
            const endStr = rangeEndFormat.format(end);
            return `${startStr} – ${endStr}`;
        },
        setView(v) {
            this.view = v;
            this.$dispatch('view-change', { view: v });
        },
        /**
         * Whether the content of a view stands in the page: from the first time the view shows on,
         * also while another view shows.
         *
         * Each view draws its content from templates that build when this answers true. A view the
         * calendar never shows builds nothing, and has nothing to keep current while the reader
         * steps through the dates: a week calendar holds no month grid and no agenda. A view that
         * showed once stays built, so going back to it builds nothing again. Reading `view` here
         * makes a template ask again whenever the view changes, whether the switcher, the server
         * or a script changed it.
         */
        hasShown(name) {
            if (this.view === name) {
                shownViews.add(name);
            }

            return shownViews.has(name);
        },
        // Radio-group keyboard model for the view switcher: arrows move and
        // select (selection follows focus, per the ARIA radio pattern),
        // wrapping at the ends. Focus lands on the newly active radio.
        viewMove(dir) {
            const order = ['month', 'week', 'agenda'];
            const i = Math.max(0, order.indexOf(this.view));
            const next = order[(i + dir + order.length) % order.length];
            this.setView(next);
            this.$nextTick(() => {
                const radio = this.$root && this.$root.querySelector(`[data-view="${next}"]`);
                if (radio) radio.focus();
            });
        },
        // Agenda time-column auto-width: measure the widest rendered time label
        // and expose it as --wk-agenda-time on the root. A fixed 5rem column left
        // a large gap before short locale times ("9:00") and would clip long ones
        // ("12:30 PM"); the timeline spine and every row consume the same var, so
        // the vertical line stays straight and hugs the actual content width
        // Only measures while the agenda view is visible — hidden
        // elements measure 0 and would collapse the column.
        /**
         * Re-measure the agenda's time column when the view or its days change.
         *
         * Bound to `x-effect`, as a method because the template form of it —
         * `view; agendaDays; $nextTick(() => …)` — is three statements and an
         * arrow function, none of which the CSP build parses. The reads have to
         * stay, and stay first: an effect tracks
         * only what it touches, and the deferral means the measurement itself
         * runs after the DOM has caught up rather than against the old one. The
         * days are read only while the agenda shows: a hidden agenda has no
         * labels to measure, and reading them would work out its fourteen days
         * for a view that is not on screen.
         */
        measureAgendaOnChange() {
            const tracked = [this.view, this.view === 'agenda' ? this.agendaDays : null];

            this.$nextTick(() => this._measureAgendaTime());

            return tracked.length;
        },

        _measureAgendaTime(attempt = 0) {
            if (this.view !== 'agenda' || !this.$root || typeof this.$root.querySelectorAll !== 'function') {
                return;
            }
            const labels = Array.from(this.$root.querySelectorAll('[data-agenda-time]'));
            const max = labels.reduce((m, el) => Math.max(m, el.getBoundingClientRect().width), 0);
            if (max > 0) {
                this._agendaUnmeasured = false;
                this.$root.style.setProperty('--wk-agenda-time', `${Math.ceil(max)}px`);
            } else if (labels.length > 0 && attempt < 10 && typeof requestAnimationFrame === 'function') {
                // Labels that exist but measure nothing are not an empty agenda: the panel has
                // not been laid out yet, which in WebKit can still be the case in the tick this
                // runs in. Measure again on the next frame rather than falling back to the fixed
                // width.
                requestAnimationFrame(() => this._measureAgendaTime(attempt + 1));
            } else {
                // No event rows (marker-only / empty agenda) — fall back to the
                // stylesheet default rather than pinning a stale or zero width.
                // Rows that still measure nothing stand in a hidden ancestor: the
                // root's size watcher in init() measures them once it has a box.
                this._agendaUnmeasured = labels.length > 0;
                this.$root.style.removeProperty('--wk-agenda-time');
            }
        },
        today() {
            this.selectedDate = null;
            this.focusedDate = new Date();
        },
        prev() {
            this.selectedDate = null;
            this.focusedDate = this.view === 'week'
                ? this._addDays(this.focusedDate, -7)
                : this.view === 'agenda'
                    ? this._addDays(this.focusedDate, -14)
                    : new Date(this.focusedDate.getFullYear(), this.focusedDate.getMonth() - 1, 1);
        },
        next() {
            this.selectedDate = null;
            this.focusedDate = this.view === 'week'
                ? this._addDays(this.focusedDate, 7)
                : this.view === 'agenda'
                    ? this._addDays(this.focusedDate, 14)
                    : new Date(this.focusedDate.getFullYear(), this.focusedDate.getMonth() + 1, 1);
        },

        // ── Month grid ───────────────────────────────────────────────────
        get monthWeeks() {
            const first = new Date(this.focusedDate.getFullYear(), this.focusedDate.getMonth(), 1);
            const gridStart = this._startOfWeek(first);
            const weeks = [];
            let cursor = gridStart;
            for (let w = 0; w < 6; w += 1) {
                const days = [];
                for (let d = 0; d < 7; d += 1) {
                    const dayEvents = this._eventsOnDay(cursor);
                    days.push({
                        date: cursor,
                        label: cursor.getDate(),
                        inMonth: cursor.getMonth() === this.focusedDate.getMonth(),
                        isToday: this._sameDay(cursor, this.now),
                        events: dayEvents,
                        visibleEvents: dayEvents.slice(0, 3),
                        overflow: Math.max(0, dayEvents.length - 3),
                        markers: this._markersFor(cursor),
                    });
                    cursor = this._addDays(cursor, 1);
                }
                weeks.push(days);
                // Stop after the week that completes the month (5 or 6 rows).
                if (cursor.getMonth() !== this.focusedDate.getMonth() && w >= 3) break;
            }
            return weeks;
        },
        get weekdayLabels() {
            const base = this._startOfWeek(new Date());
            return Array.from({ length: 7 }, (_, i) => weekdayShortFormat.format(this._addDays(base, i)));
        },

        // ── Week time grid ───────────────────────────────────────────────
        get weekDays() {
            const start = this._startOfWeek(this.focusedDate);
            return Array.from({ length: 7 }, (_, i) => {
                const date = this._addDays(start, i);
                return {
                    date,
                    weekday: weekdayShortFormat.format(date),
                    label: date.getDate(),
                    isToday: this._sameDay(date, this.now),
                    blocks: this._layoutDay(date),
                    allDay: this._allDayFor(date),
                    markers: this._markersFor(date),
                };
            });
        },
        // Day markers (holiday / working / note) falling on a given day.
        _markersFor(day) {
            return this.dayMarkers.filter((m) => this._sameDay(m._date, day));
        },
        // True when any day in the focused week carries a marker — markers share the
        // all-day band, so the band must also open for a marker-only week.
        get weekHasMarkers() {
            const start = this._startOfWeek(this.focusedDate);
            for (let i = 0; i < 7; i += 1) {
                if (this._markersFor(this._addDays(start, i)).length > 0) return true;
            }
            return false;
        },
        // All-day events for a day, sorted by start. Kept separate from the timed
        // _layoutDay (which filters !allDay): all-day events have no hour position,
        // so they render in the dedicated all-day band, not the hour grid. Before
        // this band existed they were silently dropped from week view entirely.
        _allDayFor(day) {
            return this.visibleEvents
                .filter((e) => e.allDay && this._coversDay(e, day))
                .sort((a, b) => this._eventStart(a) - this._eventStart(b));
        },
        // True when any day in the focused week carries an all-day event — gates the
        // band so a week with none doesn't render an empty row. Computed directly
        // (not via weekDays) to avoid re-running the per-day overlap layout.
        get weekHasAllDay() {
            const start = this._startOfWeek(this.focusedDate);
            for (let i = 0; i < 7; i += 1) {
                if (this._allDayFor(this._addDays(start, i)).length > 0) return true;
            }
            return false;
        },
        hours: Array.from({ length: 24 }, (_, h) => h),
        hourLabel(h) {
            const d = new Date();
            d.setHours(h, 0, 0, 0);
            return hourFormat.format(d);
        },
        // Every hour's label, one to a line. The day-name header and the all-day band hold it
        // unseen in their first column, so each of the three grids of the week view sizes that
        // column to the widest label, as the hour grid does with the labels it shows, and the
        // day columns of all three start at the same place in any language and at any text size.
        get hourLabelsText() {
            return this.hours.map((h) => this.hourLabel(h)).join('\n');
        },
        // Overlap-split layout: greedily assign each day's timed events to the
        // first free column, then size every block to 1/columns width.
        //
        // Collision uses an effective end — max(actual end, start + MIN_BLOCK_MIN) —
        // not the raw end. Reason: the blade floors every block to min-h-[2.5rem]
        // (= MIN_BLOCK_MIN of grid height) so a sub-hour event is still tall enough
        // for its title+time. Without the effective-end floor, a 15-min event and
        // the event immediately after it land in the same column (their real times
        // don't overlap), but the floored 15-min block renders ~1h tall and visually
        // collides with the next block's text. Treating each block as occupying its
        // rendered footprint pushes such pairs into side-by-side columns instead.
        //
        // Each block is the part of its event that falls on this day: an event that began on an
        // earlier day starts at the top of the column, one that ends on a later day runs to its
        // foot, and collisions are read from those clipped times. A block that continues an
        // event carries no start time, which belongs to another day.
        _layoutDay(day) {
            const MIN_BLOCK_MIN = 60; // matches min-h-[2.5rem] (60rem grid / 24h = 2.5rem/h)
            const from = this._startOfDay(day);
            const to = this._addDays(from, 1);
            const timed = this._eventsOnDay(day).filter((e) => !e.allDay);
            const cols = []; // each entry = the effective end occupying that column
            const placed = timed.map((e) => {
                const span = this._eventSpan(e);
                const s = span.start < from ? from : span.start;
                const en = span.end > to ? to : span.end;
                const effEnd = new Date(Math.max(en.getTime(), s.getTime() + MIN_BLOCK_MIN * 60000));
                let col = cols.findIndex((endTime) => endTime <= s);
                if (col === -1) {
                    col = cols.length;
                    cols.push(effEnd);
                } else {
                    cols[col] = effEnd;
                }
                return { event: e, start: s, end: en, col, continues: span.start < from };
            });
            const colCount = Math.max(1, cols.length);
            return placed.map((p) => {
                const topMin = p.start.getHours() * 60 + p.start.getMinutes();
                // The end of the day is minute 1440; read off the clock it would be the 0 of the next.
                const endMin = p.end.getTime() === to.getTime() ? 1440 : p.end.getHours() * 60 + p.end.getMinutes();
                const durMin = Math.max(30, endMin - topMin);
                return {
                    event: p.event,
                    top: (topMin / 1440) * 100,
                    height: (durMin / 1440) * 100,
                    left: (p.col / colCount) * 100,
                    width: (1 / colCount) * 100,
                    timeLabel: p.continues ? '' : timeFormat.format(p.start),
                };
            });
        },
        get nowLineTop() {
            return ((this.now.getHours() * 60 + this.now.getMinutes()) / 1440) * 100;
        },

        /*
         * The current-time line and the events of a day, placed as objects. Alpine sets an object
         * property by property, so the `display` that `x-show` writes on the line stays when the
         * clock moves it; a string it writes with `setAttribute()`, which replaces the whole
         * attribute and which a `style-src` without `'unsafe-inline'` refuses.
         */
        nowLineStyle() {
            return { top: `${this.nowLineTop}%` };
        },

        blockStyle(b) {
            // The column offset is a side of the line, so events that share a time stand in
            // reading order on a page that reads from the right as well.
            return {
                top: `calc(${b.top}% + 2px)`,
                height: `calc(${b.height}% - 5px)`,
                insetInlineStart: `calc(${b.left}% + 2px)`,
                width: `calc(${b.width}% - 4px)`,
            };
        },
        nowInWeek() {
            return this.weekDays.some((d) => d.isToday);
        },

        // ── Agenda ───────────────────────────────────────────────────────
        get agendaDays() {
            const start = this._startOfDay(this.focusedDate);
            const end = this._addDays(start, 14);
            const byDay = new Map();
            const bucket = (date) => {
                const key = this._startOfDay(date).toISOString();
                if (!byDay.has(key)) byDay.set(key, { events: [], markers: [] });
                return byDay.get(key);
            };
            // Each day of the range lists every event that covers it, so an event that began
            // before the range or spans days is under each of its days in it.
            for (let day = start; day < end; day = this._addDays(day, 1)) {
                const events = this._eventsOnDay(day);

                if (events.length > 0) {
                    bucket(day).events.push(...events);
                }
            }
            // Markers in range surface as their own agenda line — including on a day
            // with no events at all (a marker-only day still appears in the list).
            this.dayMarkers
                .filter((m) => m._date >= start && m._date < end)
                .forEach((m) => bucket(m._date).markers.push(m));
            return [...byDay.entries()]
                // Buckets are inserted events-first then markers, so re-sort by date.
                .sort((a, b) => new Date(a[0]) - new Date(b[0]))
                .map(([key, { events, markers }]) => {
                    const date = new Date(key);
                    return {
                        date,
                        label: agendaDayFormat.format(date),
                        isToday: this._sameDay(date, this.now),
                        markers,
                        events: events.map((e) => ({
                            ...e,
                            timeLabel: this._dayTimeLabel(e, date),
                        })),
                    };
                });
        },
        get agendaEmpty() {
            return this.agendaDays.length === 0;
        },

        // ── Event interaction ────────────────────────────────────────────
        // An event within one day is named by its date and its start time. One that runs into a
        // later day is named by its whole span, which a pill or a block on a single day cannot
        // show: the same name is read on every day the event is on.
        eventLabel(e) {
            const s = this._eventStart(e);
            const span = this._eventSpan(e);

            if (e.allDay) {
                const last = this._addDays(span.end, -1);
                const days = this._sameDay(span.start, last) ? nameDateFormat.format(s) : nameDateFormat.formatRange(span.start, last);

                return `${e.title}, ${days}, ${this._allDayLabel}`;
            }

            if (span.end > this._addDays(this._startOfDay(s), 1)) {
                return `${e.title}, ${spanFormat.formatRange(span.start, span.end)}`;
            }

            return `${e.title}, ${nameDateFormat.format(s)}, ${nameTimeFormat.format(s)}`;
        },
        // An event's attendees, normalized: a name alone or `{ name, avatar }`, blank names
        // dropped, and for the disc that has no picture the initials every component of the kit
        // gives the same name (utils/initials.js).
        _attendeesOf(e) {
            return (Array.isArray(e.attendees) ? e.attendees : [])
                .map((a) => (typeof a === 'string' ? { name: a } : (a || {})))
                .map((a) => ({ name: String(a.name || '').trim(), avatar: a.avatar || null }))
                .filter((a) => a.name !== '')
                .map((a) => ({ ...a, initials: initialsOf(a.name) }));
        },
        // At most three faces beside a row: past that, a stack stops saying who and only
        // says "many", which the count beside it says better.
        attendeeStack(e) {
            return this._attendeesOf(e).slice(0, 3);
        },
        attendeeOverflow(e) {
            return Math.max(0, this._attendeesOf(e).length - 3);
        },
        // The accessible name of an agenda or day-detail row: the event's own label, then every
        // attendee. The stack beside the title is decoration for sighted readers; a screen
        // reader hears the names here, all of them, rather than three faces and a number.
        rowLabel(e) {
            const names = this._attendeesOf(e).map((a) => a.name);

            return names.length === 0
                ? this.eventLabel(e)
                // A function, so a `$&` or `$$` in a name stays text.
                : `${this.eventLabel(e)}, ${this._withNamesText.replace(':names', () => listFormat.format(names))}`;
        },
        // The spoken form of one day, for the month view's "+N more" control.
        //
        // A method rather than an inline `toLocaleDateString` in the template: the
        // template has no way to reach the instance's formatters, so the one date
        // that was formatted there was the one date still spoken in the browser's
        // language after everything else had moved to the application's.
        longDate(date) {
            return nameDateFormat.format(date);
        },
        // The name of a day's "+N more" button and the word after its number, each in the form
        // the number takes: "1 more event on …", and in Italian "1 altro" beside "3 altri".
        moreName(day) {
            return pluralize(this._moreNames, day.overflow, labelLocale).replace(':date', this.longDate(day.date));
        },
        moreWord(day) {
            return pluralize(this._moreWords, day.overflow, labelLocale);
        },
        // The start time a month pill shows to the right of its title.
        //
        // Empty for an all-day event, and that is the whole decision here rather than an
        // omission: a day cell already is the date, so an "All day" chip would spend the
        // pill's scarcest resource — its width — restating what the reader can see. The
        // agenda view says "All day" because a flat list has no cell to say it for it.
        //
        // Same format as `eventLabel` and the agenda, so a reader comparing the two views
        // sees one clock rather than two. The pill truncates its title to make room; the
        // time is the part that must stay whole, because a clipped time is unreadable
        // while a clipped title is still recognizable.
        //
        // Empty as well on a day after the one the event began on: its start time is no time of
        // that day.
        pillTime(e, day) {
            return e.allDay || (day && this._startsBefore(e, day)) ? '' : timeFormat.format(this._eventStart(e));
        },
        // The time a list row prints for an event on one day: "All day", its start time, or
        // nothing on a day after the one it began on.
        _dayTimeLabel(e, day) {
            if (e.allDay) {
                return this._allDayLabel;
            }

            return this._startsBefore(e, day) ? '' : timeFormat.format(this._eventStart(e));
        },
        selectEvent(e) {
            this.$dispatch('event-click', { id: e.id });
        },
        // Month "+N more" → jump to the week view focused on that day so the
        // hidden events become visible. A read-focused calendar needs no popover
        // infra for this; switching to the hour grid reveals every event.
        //
        // With the day detail built in, the hidden events have a place in the month view
        // itself, so "+N more" opens that day there instead of leaving the view. It opens
        // rather than toggles: the control promises more events, and a second press that hid
        // them again would contradict its own name.
        showMore(date) {
            if (this.dayDetail) {
                if (!this.isSelectedDay(date)) {
                    this.selectDay(date);
                }

                return;
            }
            // The "+N more" button belongs to the month grid, which the switch hides, and it held
            // the focus: the browser would drop it to the page. Whether the focus was inside is
            // read now; the week view, which now shows that day, takes it once it is visible.
            const handOver = typeof document !== 'undefined'
                && this.$root
                && typeof this.$root.contains === 'function'
                && this.$root.contains(document.activeElement);

            this.focusedDate = parseDay(date);
            this.setView('week');

            if (handOver && typeof this.$nextTick === 'function') {
                this.$nextTick(() => {
                    const week = this.$root.querySelector('[data-wk-week-view]');

                    if (week && typeof week.focus === 'function') {
                        week.focus();
                    }
                });
            }
        },

        // ── Day selection (opt-in) ───────────────────────────────────────
        // A day as the host would write it: YYYY-MM-DD from the local date parts.
        // `toISOString()` is UTC, and names the previous day for any reader east of UTC
        // at local midnight — the drift `dayMarkers` already parses around.
        _isoDay(date) {
            const d = this._startOfDay(date);
            const month = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');

            return `${d.getFullYear()}-${month}-${day}`;
        },
        // Tell the host which day was pressed, and open it in the built-in detail when there
        // is one. A second press on the open day closes it without a second event: closing is
        // not a selection, and a host listening for `wirekit:event-calendar-day-select` should not have to tell the
        // two apart.
        selectDay(date) {
            const day = this._startOfDay(parseDay(date));

            if (this.dayDetail && this.isSelectedDay(day)) {
                this.selectedDate = null;

                return;
            }
            this.selectedDate = this.dayDetail ? day : null;
            this.$dispatch('wirekit:event-calendar-day-select', {
                date: this._isoDay(day),
                eventIds: this._eventsOnDay(day).map((e) => e.id),
            });
        },
        isSelectedDay(date) {
            return this.selectedDate !== null && this._sameDay(this.selectedDate, date);
        },
        // The open day, shaped for the built-in detail, or null. Month view only: the week
        // and agenda views already show every event of a day, so a detail there would
        // repeat them.
        get selectedDay() {
            if (!this.dayDetail || this.selectedDate === null || this.view !== 'month') {
                return null;
            }

            return {
                date: this.selectedDate,
                label: fullDateFormat.format(this.selectedDate),
                events: this._eventsOnDay(this.selectedDate).map((e) => ({
                    ...e,
                    timeLabel: this._dayTimeLabel(e, this.selectedDate),
                })),
            };
        },
        // What the template reads. Getters that are an empty list and an empty string when
        // nothing is open, rather than `selectedDay ? selectedDay.events : []` in the
        // template: the binding stays one member access, well inside the grammar Alpine's
        // CSP build evaluates.
        get selectedDayEvents() {
            return this.selectedDay ? this.selectedDay.events : [];
        },
        get selectedDayLabel() {
            return this.selectedDay ? this.selectedDay.label : '';
        },
        // The open day's name for the group around it, in the page's language like every name.
        get selectedDayName() {
            return this.selectedDay ? nameDateFormat.format(this.selectedDay.date) : '';
        },

        // ── Truncated-title tooltip (one shared bubble) ──────────────────
        // Event pills / chips / agenda rows are client-side x-for nodes, so the
        // Blade <x-wirekit::tooltip> cannot wrap them. One shared bubble (x-ref
        // "tip", styled identically to the tooltip component's panel) serves
        // every [data-wk-tip] target: shown on hover/focus only when the text is
        // actually truncated, anchored by the shared floating util. The bubble
        // is aria-hidden — every target's aria-label already carries the full
        // text, so a described-by bubble would double-announce. Listeners are
        // Alpine bindings on the component root (delegation; auto-cleaned).
        tipOpen: false,
        tipText: '',
        _tipTarget: null,
        // The pointer may move from a target onto the bubble without losing it (WCAG 1.4.13), the
        // way it may onto the tooltip component's panel: leaving arms a hide after the tooltip's own
        // delay, which bridges the gap between the two, and entering the bubble or a target clears it.
        _tipDelayHide: Number.isFinite(Number(config.tipDelayHide)) ? Number(config.tipDelayHide) : 100,
        _tipHideTimer: null,
        // Disconnects the observer that puts the bubble's placement back after a framework
        // update erases it. See the note beside `repairErasure` in tipShow().
        _stopTipRepair: null,

        _isTruncated(target) {
            // A hook rather than the `truncate` utility, which compact classes rename.
            const els = (typeof target.matches === 'function' && target.matches('[data-wk-truncates]'))
                ? [target]
                : Array.from(target.querySelectorAll('[data-wk-truncates]'));
            // +1 tolerates sub-pixel rounding so an exactly-fitting line never tips.
            if (els.some((el) => el.scrollWidth > el.clientWidth + 1)) {
                return true;
            }

            // A time-grid block takes its height from the event's length, not from its text. Once a
            // reader enlarges line height or letter spacing (WCAG 1.4.12), its last line, the time,
            // runs past the bottom edge, and a time with a descender ("p.m.", "μ.μ.") loses it.
            return this._clipsItsLastLine(target);
        },

        _clipsItsLastLine(target) {
            const last = target.lastElementChild;

            if (!last || typeof target.getBoundingClientRect !== 'function') {
                return false;
            }

            // The clip edge is the bottom of the padding box. `scrollHeight` would report an
            // overflow at the default spacing too, since it counts the bottom padding, above
            // which the last line ends with room to spare.
            const clipEdge = target.getBoundingClientRect().top + target.clientTop + target.clientHeight;

            if (!(last.getBoundingClientRect().bottom > clipEdge + 1)) {
                return false;
            }

            // A line that runs past a box that does not clip it is still on screen.
            const overflowY = typeof getComputedStyle === 'function' ? getComputedStyle(target).overflowY : 'hidden';

            return overflowY === 'hidden' || overflowY === 'clip';
        },

        // What a time-grid block shows, as one line for the shared tip: the title, then the time
        // under it, joined the way eventLabel() joins them.
        blockTip(b) {
            return `${b.event.title}, ${b.timeLabel}`;
        },
        async tipShow(e) {
            // The pointer on the bubble itself keeps it.
            if (e && e.target && this.$refs?.tip?.contains(e.target)) {
                clearTimeout(this._tipHideTimer);
                return;
            }
            const target = e.target && typeof e.target.closest === 'function'
                ? e.target.closest('[data-wk-tip]')
                : null;
            if (!target) return;
            clearTimeout(this._tipHideTimer);
            if (target === this._tipTarget) return; // already showing for this node
            if (!this._isTruncated(target)) {
                this.tipHide();
                return;
            }
            this._tipTarget = target;
            this.tipText = target.getAttribute('data-wk-tip') || '';
            this.tipOpen = true;
            await this.$nextTick();
            if (this.$refs.tip) {
                // One bubble is shared by every target, so moving between chips re-places the
                // same element — drop the previous placement's observer before making another.
                this._stopTipRepair?.();
                this._stopTipRepair = null;

                const placement = await position(target, this.$refs.tip, {
                    placement: 'top',
                    offset: 6,
                    crossAxisShift: true,

                    // Everything this call writes is inline style, and a framework update patches
                    // the bubble against its own template, whose `style` attribute carries none
                    // of it: after a refresh the bubble is still shown, with no `top` and the
                    // same box.
                    //
                    // This bubble is not teleported, and it makes no difference. It is
                    // `position: fixed`, so with no `top` it falls back to its static position —
                    // which for a div declared at the end of the calendar root is wherever that
                    // div happens to sit, far from the chip it belongs to.
                    //
                    // The unchanged box is why this is `repairErasure` and not
                    // `autoReposition`: no resize means `autoUpdate` sees nothing, since it
                    // observes boxes rather than the style attribute.
                    repairErasure: true,
                });

                if (placement && typeof placement.stop === 'function') {
                    // Compared against the target rather than merely checking `tipOpen`: the
                    // pointer may already have moved to another chip while this placement was in
                    // flight, and that showing owns the bubble now.
                    if (this.tipOpen && this._tipTarget === target) {
                        this._stopTipRepair = placement.stop;
                    } else {
                        placement.stop();
                    }
                }
            }
        },
        tipHide(e) {
            // pointerout fires when moving into a child of the same target — ignore.
            if (e && this._tipTarget && e.relatedTarget && this._tipTarget.contains
                && this._tipTarget.contains(e.relatedTarget)) {
                return;
            }
            // Nor when the pointer moves from the target onto the bubble.
            if (e && e.relatedTarget && this.$refs?.tip?.contains(e.relatedTarget)) {
                return;
            }
            // A pointer that leaves gets the tooltip's delay to cross the gap to the bubble; a focus
            // that leaves and a scroll close it at once.
            if (e && e.type === 'pointerout') {
                clearTimeout(this._tipHideTimer);
                this._tipHideTimer = setTimeout(() => this._tipClose(), timerDelay(this._tipDelayHide));
                return;
            }
            this._tipClose();
        },

        _tipClose() {
            clearTimeout(this._tipHideTimer);
            this._tipHideTimer = null;
            this.tipOpen = false;
            this._tipTarget = null;
            this._stopTipRepair?.();
            this._stopTipRepair = null;
        },

        /**
         * Escape anywhere while the bubble is on screen, heard on the window before anything
         * else.
         *
         * WCAG 1.4.13 asks for content shown on hover or focus to be dismissible without moving
         * the pointer or the focus, and Escape is the mechanism it names, so the key is heard
         * wherever the focus is. The bubble only ever shows for what the reader points at or
         * stands on, so nothing on screen sits above it, and the press that hides it is marked
         * as handled: a modal or a drawer around the calendar reads Escape later, on the document
         * and on the window, and leaves a marked press alone.
         *
         * @param {KeyboardEvent} event
         */
        tipEscape(event) {
            // An Escape that abandons an input method's conversion belongs to the input method.
            if (isComposing(event)) return;

            if (! this.tipOpen) return;

            event?.preventDefault();
            this.tipHide();
        },
    };
}
