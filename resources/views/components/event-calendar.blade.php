{{-- optimistic-ui: n/a — navigation
     This was marked `candidate` on the strength of "moving an event by drag is
     exactly where a round trip is felt" — a sentence about a component that does
     not exist. There is no drag-and-drop here, and no create or edit path: the
     component emits `view-change` (navigation) and `event-click` (selection),
     and nothing else leaves it. Verified by search, not by reading the marker.

     Nothing is mutated, so there is nothing to be optimistic about. An
     optimistic layer would have no value to hold and no failure to arbitrate.

     If editing ever lands here the marker moves back, and the note it had was
     right about the hard part: the rollback is not a single value — a moved
     event returns to its old day and time, and the announcement has to name what
     was undone. Kept here because it is the real design question, and it is
     worth more than re-deriving it later. --}}
@props([
    'events' => [],                 // [{id,title,start,end?,allDay?,intent?}]
    'dayMarkers' => [],             // [{date,label,type?,blocked?}] day-level holiday/working/note markers
    // Day selection, opt-in. `selectableDays` makes each month day number a button that
    // dispatches `wirekit:event-calendar-day-select` with the day (YYYY-MM-DD) and the ids of
    // its events; `dayDetail`
    // adds a built-in list of that day's events under the month grid and implies the first.
    // Both default off: a button in every cell is a tab stop in every cell.
    'selectableDays' => false,
    'dayDetail' => false,
    // One toggle per event `category`, above the views. Events without a category are never
    // filtered. Off by default, and rendered only when the events carry two categories or more:
    // a single chip filters nothing.
    'filterable' => false,
    'view' => config('wirekit.components.event-calendar.view', 'month'), // month | week | agenda
    'date' => null,                 // ISO date the calendar opens on (default today)
    'weekStartsOn' => config('wirekit.components.event-calendar.week-starts-on', 1), // 0 Sun .. 1 Mon
    // BCP-47 locale for every date and time the calendar prints. Null → the
    // application locale, which is what the rest of the component is already
    // written in. Its own prop for the one case the app locale cannot serve: a
    // calendar showing a schedule that belongs to a different region than the
    // page around it.
    'locale' => null,
    'ariaLabel' => __('wirekit::Calendar'),
    // Accessible name for the week time-grid, and the switch that makes it a landmark.
    //
    // Its own prop rather than a reuse of `ariaLabel`: that one names the whole calendar, and a
    // region inheriting the widget's name announces the part as the whole. The grid's name was
    // a hardcoded "Week schedule", so two calendars on a page produced two identical rotor
    // entries (axe: `landmark-unique`). Unnamed, the grid keeps `tabindex="0"` and no role —
    // reachable per WCAG 2.1.1, deliberately not a destination.
    'weekLabel' => null,
    // Heading level for the title (1-6). Defaults to 2 — the calendar's period label — so nothing
    // moves for a caller who never sets it. Set it to match the surrounding document
    // outline: a component cannot know where in the page it sits, and a guessed level
    // is worse than a chosen one. A skipped level is what `heading-order` reports, and
    // that rule lives in axe's best-practice tag rather than the WCAG tags most suites
    // run — so it is invisible to an axe sweep and visible in Lighthouse.
    'level' => 2,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('event-calendar', $attributes->getAttributes());

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['@pointerover', '@pointerout', '@focusin', '@focusout', '@scroll.capture.passive', '@keydown.escape.window.capture']);

    $view = WireKit::validateProp('event-calendar', 'view', $view, ['month', 'week', 'agenda']);

    // The day the calendar opens on, read as the instant it names (Support\Moment) and written as a
    // calendar day. A date object of any class would print as "Y-m-d H:i:s", a form the ECMAScript
    // spec does not promise to parse, and a string that names no date is reported and opens on today.
    $openDay = \Pushery\WireKit\Support\Moment::of($date, component: 'event-calendar', prop: 'date')?->format('Y-m-d');

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `day-detail="false"` would otherwise switch the detail on. Normalized the way every
    // other boolean prop here is.
    $dayDetail = BooleanProp::from($dayDetail, false, 'event-calendar', 'dayDetail');
    $selectableDays = BooleanProp::from($selectableDays, false, 'event-calendar', 'selectableDays') || $dayDetail;
    // One level below the calendar's own title, which is the heading this list sits under.
    $detailLevel = min(6, max(1, \Pushery\WireKit\Support\NumericProp::int($level, 0)) + 1);
    $filterable = BooleanProp::from($filterable, false, 'event-calendar', 'filterable');
    /*
     * `DomId::unique()`, not a fresh random per render, and the helper's own docblock names
     * the reason: only the counted form survives a re-render, which is what a `label[for]` and
     * a Livewire morph both need.
     *
     * With a random id, every Livewire round trip minted a new one. Alpine keys its component
     * state to the element, the morph saw a different id, and the calendar's view state — the
     * month being looked at, the selection — was thrown away by an update that had nothing to
     * do with it. Nothing errors; the calendar simply jumps back.
     */
    $id = $attributes->get('id') ?? \Pushery\WireKit\Support\DomId::unique(null, 'event-calendar-');

    // Plain lists for the payload, whatever the caller passed: an array, a Collection, a lazy
    // one or a paginator. Each event and each marker carries the keys the calendar reads and no
    // other, because both lists are written into the page: an event built from a model would
    // otherwise put each of its attributes there, and its attendees each of theirs.
    $eventsArr = (array) \Pushery\WireKit\Support\ListProp::renumbered(\Pushery\WireKit\Support\ListProp::only(
        $events,
        ['id', 'title', 'start', 'end', 'allDay', 'intent', 'category', 'attendees'],
        'event-calendar', 'events',
    ));

    // An event's id comes back from the script with a click, so one beyond what a script's
    // number holds exactly travels as its digits (Support\ExactIds).
    $eventsArr = \Pushery\WireKit\Support\ExactIds::in($eventsArr, 'id');

    foreach ($eventsArr as $index => $event) {
        if (is_array($event) && array_key_exists('attendees', $event)) {
            $attendees = \Pushery\WireKit\Support\ListProp::renumbered(
                \Pushery\WireKit\Support\ListProp::only($event['attendees'], ['name', 'avatar']),
            );

            // An empty picture address, `false` or one of white space is no picture, so the script
            // draws the attendee's initials rather than an image that cannot load
            // (Support\UrlProp::source()).
            if (is_array($attendees)) {
                foreach ($attendees as $at => $attendee) {
                    if (is_array($attendee) && array_key_exists('avatar', $attendee)) {
                        $picture = $attendee['avatar'];
                        $attendees[$at]['avatar'] = is_string($picture) || $picture instanceof \Stringable || is_bool($picture) ? \Pushery\WireKit\Support\UrlProp::source($picture) : null;
                    }
                }
            }

            $eventsArr[$index]['attendees'] = $attendees;
        }
    }

    $markersArr = (array) \Pushery\WireKit\Support\ListProp::renumbered(\Pushery\WireKit\Support\ListProp::only(
        $dayMarkers,
        ['date', 'label', 'type', 'blocked'],
        'event-calendar', 'dayMarkers',
    ));

    // A day travels as a day and an instant as an instant. A date object would reach the script as
    // `json_encode()` writes it: a Carbon date in UTC, so a day east of UTC became the evening
    // before, and a plain `DateTime` as an object no script reads. A marker's date and the ends of
    // an all-day event are written as their day, the ends of a timed event as ISO 8601, with their
    // offset where they name an instant. A date written another way, `31.12.2026` or a Unix
    // timestamp, is written as the date the server reads in it, since the script reads ISO 8601
    // alone alike in every engine and a number as milliseconds (Support\BrowserDate). `allDay` is
    // read as a switch below, and the script is handed the boolean it names.
    $toDay = static fn ($day) => \Pushery\WireKit\Support\BrowserDate::day($day);
    $toInstant = static fn ($moment) => \Pushery\WireKit\Support\BrowserDate::moment($moment);

    foreach ($eventsArr as $index => $event) {
        if (! is_array($event)) {
            continue;
        }

        // An event lies on the day it starts on. One whose start is no date lies on none, so no
        // view shows it, and it is left out of the list; a start or an end written as text that
        // cannot be read as a date, or as a number that names no second, is reported, as an
        // invalid prop is (Support\Moment::of()). An end that is no date is no end.
        $eventId = $event['id'] ?? null;
        $eventName = is_int($eventId) || (is_string($eventId) && $eventId !== '') ? 'event '.$eventId : 'an event';
        $start = $event['start'] ?? null;
        $finish = $event['end'] ?? null;

        if (($start === null || is_bool($start) || is_string($start) || is_int($start) || is_float($start))
            && \Pushery\WireKit\Support\Moment::of($start, component: 'event-calendar', prop: 'start of '.$eventName) === null) {
            unset($eventsArr[$index]);

            continue;
        }

        if ((is_string($finish) || is_int($finish) || is_float($finish))
            && \Pushery\WireKit\Support\Moment::of($finish, component: 'event-calendar', prop: 'end of '.$eventName) === null) {
            unset($event['end'], $eventsArr[$index]['end']);
        }

        // `allDay` is a switch, read as a switch prop is: the words `0`, `false`, `no` and `off` are
        // off, and any other text is reported and on. The script is handed the boolean, so both
        // sides place the event alike.
        $allDay = \Pushery\WireKit\Support\BooleanProp::from($event['allDay'] ?? null, false, 'event-calendar', 'allDay of '.$eventName);
        $eventsArr[$index]['allDay'] = $allDay;
        $write = $allDay ? $toDay : $toInstant;

        foreach (['start', 'end'] as $end) {
            if (array_key_exists($end, $event)) {
                $eventsArr[$index][$end] = $write($event[$end]);
            }
        }
    }

    // What is left stays a list, which the script reads as one.
    $eventsArr = array_values($eventsArr);

    foreach ($markersArr as $index => $marker) {
        if (is_array($marker) && array_key_exists('date', $marker)) {
            $markersArr[$index]['date'] = $toDay($marker['date']);
        }
    }

    // Event intent → block classes (tinted surface + intent stripe at the start). Defined
    // here (PHP literals) so Tailwind compiles them and the drift inventory traces
    // them; the block binds `:class="eventClasses[ev.intent || 'accent']"`. Info tints with
    // --color-wk-info-tone, which aliases the accent until an application gives info a hue of its own.
    // Stripe color = the status intent's *-text token, not its base color: a
    // base-color stripe sits on a 16% tint of the same hue, so its edge nearly
    // vanishes. The *-text tokens are the AA-on-tint pairings, so the stripe
    // separates on every status intent, in both themes. `accent` takes the accent base itself,
    // whose near-black default already stands off its tint, and `info` its own tone.
    $eventClasses = [
        'accent' => 'bg-[color-mix(in_oklch,var(--color-wk-accent)_16%,var(--color-wk-bg))] text-[color:var(--color-wk-text)] border-s-2 border-[var(--color-wk-accent)]',
        'info' => 'bg-[color-mix(in_oklch,var(--color-wk-info-tone)_16%,var(--color-wk-bg))] text-[color:var(--color-wk-text)] border-s-2 border-[var(--color-wk-info-tone)]',
        'success' => 'bg-[color-mix(in_oklch,var(--color-wk-success)_16%,var(--color-wk-bg))] text-[color:var(--color-wk-success-text)] border-s-2 border-[var(--color-wk-success-text)]',
        'warning' => 'bg-[color-mix(in_oklch,var(--color-wk-warning)_16%,var(--color-wk-bg))] text-[color:var(--color-wk-warning-text)] border-s-2 border-[var(--color-wk-warning-text)]',
        'danger' => 'bg-[color-mix(in_oklch,var(--color-wk-danger)_16%,var(--color-wk-bg))] text-[color:var(--color-wk-danger-text)] border-s-2 border-[var(--color-wk-danger-text)]',
        'neutral' => 'bg-[var(--color-wk-bg-muted)] text-[color:var(--color-wk-text)] border-s-2 border-[var(--color-wk-border)]',
    ];

    // Solid intent fills for the small agenda status-dot. The $eventClasses
    // block style above carries a `border-s-2` stripe at the start — applied to an 8px
    // circle it ate half the dot (it read as "cut off"). The dot needs a plain
    // solid fill instead: the intent's text tone, which a dot as a graphic needs to stand at
    // 3:1 on the page (the fill tone of warning stood at 2.13:1, a neutral border at 1.30:1).
    $eventDot = [
        'accent' => 'bg-[var(--color-wk-accent-text)]',
        'info' => 'bg-[var(--color-wk-info-text)]',
        'success' => 'bg-[var(--color-wk-success-text)]',
        'warning' => 'bg-[var(--color-wk-warning-text)]',
        'danger' => 'bg-[var(--color-wk-danger-text)]',
        'neutral' => 'bg-[var(--color-wk-text-muted)]',
    ];

    // Day-marker band classes by type — a tinted surface distinct from event
    // pills so a holiday/working/note day reads as day-level context, not an
    // event. holiday = danger tint (the established "non-working day" red),
    // working = warning (an exception working day), note = neutral. The JS
    // clamps an unknown type to 'holiday', so the lookup always resolves.
    $markerClasses = [
        'holiday' => 'bg-[color-mix(in_oklch,var(--color-wk-danger)_14%,transparent)] text-[color:var(--color-wk-danger-text)]',
        'working' => 'bg-[color-mix(in_oklch,var(--color-wk-warning)_14%,transparent)] text-[color:var(--color-wk-warning-text)]',
        'note' => 'bg-[var(--color-wk-bg-muted)] text-[color:var(--color-wk-text-muted)]',
    ];
    // A `blocked` (unavailable) day overrides the type tint with a muted surface
    // + the diagonal hatch (.wk-day-blocked in dist/wirekit.css). The unavailable
    // state is also surfaced in the accessible name (sr-only) — never hatch-only.
    $markerBlocked = 'wk-day-blocked bg-[var(--color-wk-bg-muted)] text-[color:var(--color-wk-text-muted)]';
    // Blocked markers paint the diagonal hatch across the band — readable stripes,
    // unreadable text on top of them (the label is hard to read over the hatch). The
    // label (and the agenda type-suffix) therefore sits on a small solid chip that
    // hugs the text, so the hatch stays visible around it as the affordance.
    $markerChip = 'rounded-[var(--radius-wk-sm)] bg-[var(--color-wk-bg-elevated)] px-[var(--padding-wk-x-xs)]';

    $base = WireKit::resolveClasses('event-calendar', 'base', 'w-full font-[family-name:var(--font-wk-sans)] text-[color:var(--color-wk-text)] space-y-[var(--space-wk-sm)]', $scope);

    // State styling, resolved here and interpolated into the `:class` ternaries below rather than
    // written into them. A literal inside `:class` is decided in the browser at runtime, where
    // WireKit::scope() cannot reach it, so a theme could restyle neither "today" nor a hidden
    // category. Resolving each branch at render time keeps the runtime behavior identical and makes
    // every state personalizable, the shape segmented-control uses. The day number has one set of
    // keys for both of its forms, the selectable button and the plain number, so a theme restyles
    // "today" once.
    $dayNumberToday = WireKit::resolveClasses('event-calendar', 'day-number-today', 'bg-[var(--color-wk-accent)] text-[color:var(--color-wk-text-inverse)] font-[number:var(--font-wk-heading-weight)]', $scope);
    $dayNumberSelected = WireKit::resolveClasses('event-calendar', 'day-number-selected', 'bg-[var(--color-wk-bg-active)] text-[color:var(--color-wk-text)] font-[number:var(--font-wk-heading-weight)]', $scope);
    $dayNumberInMonth = WireKit::resolveClasses('event-calendar', 'day-number', 'text-[color:var(--color-wk-text)]', $scope);
    $dayNumberOutside = WireKit::resolveClasses('event-calendar', 'day-number-outside', 'text-[color:var(--color-wk-text-subtle)]', $scope);
    $categoryShown = WireKit::resolveClasses('event-calendar', 'category-shown', 'bg-[var(--color-wk-bg-active)] text-[color:var(--color-wk-text)]', $scope);
    $categoryHidden = WireKit::resolveClasses('event-calendar', 'category-hidden', 'text-[color:var(--color-wk-text-muted)] line-through', $scope);

    // The disc of an attendee and of the count after them: its token, or two lines of its text where
    // that is larger, the line set to the font size, as an avatar is. At the default type two lines
    // stay below the token, and with a larger type, from the font scale or a browser's text zoom, the
    // disc grows with its initials instead of cutting them. `lh` rather than `em`: a text zoom grows
    // the font a box draws and leaves `em` as the page asks for it.
    $attendeeDiscSize = 'w-[max(var(--size-wk-xs),2lh)] h-[max(var(--size-wk-xs),2lh)] leading-none';

    // The padding and the type of an hour label in the week view. The unseen copies of the labels
    // in the day-name header and the all-day band take both from here, so they are exactly as wide
    // as the labels they stand for, and the first column of the three grids is one width.
    $hourLabelBox = 'pe-1 text-[length:var(--text-wk-xs)]';

    $navBtn = 'inline-flex items-center justify-center h-[var(--size-wk-sm)] w-[var(--size-wk-sm)] rounded-[var(--radius-wk-md)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] hover:bg-[var(--color-wk-bg-active)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer transition-colors';
    $viewTab = 'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-sm)] cursor-pointer focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] focus-visible:ring-inset transition-colors';

    // Heading level (1-6). An invalid value is reported through the strictness gate, with a
    // did-you-mean, and where the gate does not throw it renders the default level — never
    // h1, which is what validateProp's own first-allowed fallback would produce and which
    // would break the outline worse than the default does.
    $levelValue = in_array(\Pushery\WireKit\Support\NumericProp::int($level, 0), [1, 2, 3, 4, 5, 6], true) ? \Pushery\WireKit\Support\NumericProp::int($level, 0) : 2;
    if ($levelValue !== \Pushery\WireKit\Support\NumericProp::int($level, 0)) {
        WireKit::validateProp('event-calendar', 'level', \Pushery\WireKit\Support\NumericProp::text($level), ['1', '2', '3', '4', '5', '6']);
    }

    // The APPLICATION's locale reaches the factory, not the browser's. Every
    // word of chrome on this calendar comes out of the translation catalog, and
    // the month heading, the weekday columns, the hour gutter, the agenda day
    // labels and every event's accessible name are built in JavaScript — left to
    // `Intl`'s own default they came out in whatever language the reader's
    // browser was set to, so one page was German chrome over English dates.
    // Underscores to hyphens because Laravel spells a regional locale `pt_BR`
    // while Intl reads BCP-47. Same shape as <x-wirekit::calendar>.
    $eventDateLocale = \Pushery\WireKit\Support\IcuLocale::tag($locale);
    $eventCalendarLocale = \Pushery\WireKit\Support\AlpinePayload::from($eventDateLocale);
    // A `locale` in another language than the page's: what the calendar shows in it carries
    // `lang` (WCAG 3.1.2), and the names a screen reader hears, with the plural rule of the
    // application's sentences, take the page's language, since a name carries one language and
    // the words in it are the page's. Two spellings of one language (`en`, `en-GB`) are one.
    $pageLocale = \Pushery\WireKit\Support\IcuLocale::tag();
    $languageOf = static fn (string $tag): string => strtolower(explode('-', $tag, 2)[0]);
    $datesLang = $languageOf($eventDateLocale) !== $languageOf($pageLocale) ? $eventDateLocale : null;
    $eventLabelLocale = \Pushery\WireKit\Support\AlpinePayload::from($datesLang !== null ? $pageLocale : $eventDateLocale);
    // A time that may be "All day" instead takes `lang` only while it is a time.
    $timeLangBinding = $datesLang !== null ? 'ev.allDay ? null : '.\Pushery\WireKit\Support\AlpinePayload::from($datesLang) : null;
    // The sentences whose number lives in the browser travel as their forms, one per sample
    // count, and the factory chooses with the locale's plural rule: "+1 more" names "1 more
    // event", and a filter over one event says "Showing 1 of 1 event". One literal key per
    // call, so the catalog's drift guard sees both names of the "+N more" button.
    $eventCalendarMoreWords = \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\PluralPhrases::from('wirekit::more'));
    $eventCalendarMoreNames = \Pushery\WireKit\Support\AlpinePayload::from($dayDetail
        ? \Pushery\WireKit\Support\PluralPhrases::from('wirekit:::count more events on :date')
        : \Pushery\WireKit\Support\PluralPhrases::from('wirekit:::count more events on :date, open week view'));
    $eventCalendarFilterStatus = \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\PluralPhrases::from('wirekit::Showing :count of :total events'));
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);
@endphp

<div
    {{ $attributes->except(['id', 'class']) }}
    id="{{ $id }}"
    {{-- `allDayLabel` is the factory's only user-facing word, and it has to arrive from
         here: the week view's axis label below reads the same catalog key through
         `__()`, while the agenda row and every event's accessible name are built in
         JavaScript, which cannot reach the catalog at all. Left to the factory's own
         fallback the two halves disagree in every language but English — one band
         reading "Ganztägig" over a list announced as "All day". --}}
    {{-- The events, the day markers, the view and the date travel on attributes of their own,
         so `x-data` renders the same on every update: a morph that changed it would have Alpine
         reset the component to the new expression and initialize it again, sending a reader on
         another week back to the one it opened on. The factory reads them once and follows
         Livewire's later renders of them. --}}
    data-wk-events="{{ \Pushery\WireKit\Support\AlpinePayload::json($eventsArr) }}"
    data-wk-day-markers="{{ \Pushery\WireKit\Support\AlpinePayload::json($markersArr) }}"
    data-wk-view="{{ $view }}"
    @if($openDay !== null) data-wk-date="{{ $openDay }}" @endif
    {{-- Any whole number is a day of the week, brought into 0..6 here: PHP's `%` and the
         script's keep the sign, and a value outside that range shifted the grid. --}}
    x-data="wirekitEventCalendar({ weekStartsOn: {{ (int) (((\Pushery\WireKit\Support\NumericProp::int($weekStartsOn, 0, 'event-calendar', 'weekStartsOn') % 7) + 7) % 7) }}, selectableDays: {{ $selectableDays ? 'true' : 'false' }}, dayDetail: {{ $dayDetail ? 'true' : 'false' }}, filterable: {{ $filterable ? 'true' : 'false' }}, filterStatusTexts: {{ $eventCalendarFilterStatus }}, moreNames: {{ $eventCalendarMoreNames }}, moreWords: {{ $eventCalendarMoreWords }}, withNamesText: {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::with :names')) }}, locale: {{ $eventCalendarLocale }}, labelLocale: {{ $eventLabelLocale }}, allDayLabel: {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::All day')) }}, tipDelayHide: {{ (int) config('wirekit.components.tooltip.delay-hide', 100) }} })"
    @unless($attributes->has('role')) role="group" @endunless
    aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($ariaLabel) }}"
    {{-- Delegated truncated-title tooltip: every [data-wk-tip] pill/chip/row shares
         one bubble (x-ref="tip" below). Root-level delegation = zero per-item
         listeners; scroll.capture hides it the moment the week grid scrolls (the
         fixed-position bubble would otherwise drift off its anchor). --}}
    @pointerover="tipShow($event)"
    @pointerout="tipHide($event)"
    @focusin="tipShow($event)"
    @focusout="tipHide($event)"
    @scroll.capture.passive="tipHide()"
    @keydown.escape.window.capture="tipEscape($event)"
    data-wk-sr-host {{ $attributes->only('class')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$base])) }}
>
    {{-- Header: navigation + title + view switcher --}}
    <div class="flex flex-wrap items-center justify-between gap-[var(--space-wk-sm)]">
        <div class="flex items-center gap-[var(--space-wk-sm)]">
            <div class="inline-flex items-center gap-[var(--gap-wk-xs)]">
                <button type="button" @click="prev()" aria-label="{{ __('wirekit::Previous') }}" class="wk-touch-row {{ $navBtn }}"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 12L6 8l4-4"/></svg></button>
                {{-- The one labeled action between the two arrows: a button of the kit, filled, its
                     rank in `intent`. The arrows show only their icon and stay as they are. --}}
                <x-wirekit::button intent="neutral" size="sm" x-on:click="today()">{{ __('wirekit::Today') }}</x-wirekit::button>
                <button type="button" @click="next()" aria-label="{{ __('wirekit::Next') }}" class="wk-touch-row {{ $navBtn }}"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 4l4 4-4 4"/></svg></button>
            </div>
            <h{{ $levelValue }} data-wk-prose-skip class="text-[length:var(--text-wk-md)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]" aria-live="polite" x-text="title"@if($datesLang) lang="{{ $datesLang }}"@endif></h{{ $levelValue }}>
        </div>
        {{-- View switcher — a single-select radiogroup (not tabs: the buttons own
             no tabpanels; the views swap in place). aria-checked + roving tabindex
             + arrows move-and-select via viewMove(), wrapping at the ends. Where a larger
             type makes the three names wider than the calendar, the group takes a second
             line, so no name is cut. --}}
        <div class="inline-flex flex-wrap rounded-[var(--radius-wk-md)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] overflow-hidden" role="radiogroup" aria-label="{{ __('wirekit::Calendar view') }}"
            @keydown.arrow-right.prevent="viewMove($wkInlineStep($event))"
            @keydown.arrow-down.prevent="viewMove(1)"
            @keydown.arrow-left.prevent="viewMove($wkInlineStep($event))"
            @keydown.arrow-up.prevent="viewMove(-1)">
            {{-- The checked view is tinted in the active color and shows a check before its name.
                 The check, in the view's text color, holds 3:1 against every fill the tint takes,
                 where the tint alone did not. Only the checked view makes room for the check. The
                 tint and the check both follow `aria-checked`, which the server writes, so both
                 are right before the script starts, as is the group's one tab stop on the checked
                 view. One view is always checked, so the group keeps its width when
                 the choice changes. Forced colors paints no tint, so `wk-state-button` is the marker
                 the stylesheet frames it by in that mode. --}}
            <button type="button" role="radio" data-view="month" @click="setView('month')" aria-checked="{{ $view === 'month' ? 'true' : 'false' }}" tabindex="{{ $view === 'month' ? '0' : '-1' }}" :aria-checked="view === 'month'" :tabindex="view === 'month' ? 0 : -1" class="wk-state-button group/wk-choice wk-touch-row inline-flex items-center gap-[var(--gap-wk-xs)] {{ $viewTab }} text-[color:var(--color-wk-text-muted)] aria-checked:bg-[var(--color-wk-bg-active)] aria-checked:text-[color:var(--color-wk-text)]"><span data-wk-chosen-check class="hidden group-aria-checked/wk-choice:inline-flex shrink-0">{{ \Pushery\WireKit\Support\KitIcons::svg('check', 'h-4 w-4') }}</span>{{ __('wirekit::Month') }}</button>
            <button type="button" role="radio" data-view="week" @click="setView('week')" aria-checked="{{ $view === 'week' ? 'true' : 'false' }}" tabindex="{{ $view === 'week' ? '0' : '-1' }}" :aria-checked="view === 'week'" :tabindex="view === 'week' ? 0 : -1" class="wk-state-button group/wk-choice wk-touch-row inline-flex items-center gap-[var(--gap-wk-xs)] {{ $viewTab }} text-[color:var(--color-wk-text-muted)] aria-checked:bg-[var(--color-wk-bg-active)] aria-checked:text-[color:var(--color-wk-text)]"><span data-wk-chosen-check class="hidden group-aria-checked/wk-choice:inline-flex shrink-0">{{ \Pushery\WireKit\Support\KitIcons::svg('check', 'h-4 w-4') }}</span>{{ __('wirekit::Week') }}</button>
            <button type="button" role="radio" data-view="agenda" @click="setView('agenda')" aria-checked="{{ $view === 'agenda' ? 'true' : 'false' }}" tabindex="{{ $view === 'agenda' ? '0' : '-1' }}" :aria-checked="view === 'agenda'" :tabindex="view === 'agenda' ? 0 : -1" class="wk-state-button group/wk-choice wk-touch-row inline-flex items-center gap-[var(--gap-wk-xs)] {{ $viewTab }} text-[color:var(--color-wk-text-muted)] aria-checked:bg-[var(--color-wk-bg-active)] aria-checked:text-[color:var(--color-wk-text)]"><span data-wk-chosen-check class="hidden group-aria-checked/wk-choice:inline-flex shrink-0">{{ \Pushery\WireKit\Support\KitIcons::svg('check', 'h-4 w-4') }}</span>{{ __('wirekit::Agenda') }}</button>
        </div>
    </div>

    @if($filterable)
        {{-- Category filter (opt-in): one pressed toggle per category the events carry, in the
             order a reader met them. Pressed means shown, so the resting state is all pressed and
             a toggle reads as "hide". Hidden while there is only one category, because one chip
             filters nothing. --}}
        <div x-show="categories.length > 1" x-cloak role="group" aria-label="{{ __('wirekit::Filter by category') }}" class="flex flex-wrap items-center gap-[var(--gap-wk-xs)]">
            {{-- A shown category is a tint and a hidden one is struck through; the chosen day
                 below is a tint in the weight today also has. `wk-state-button` frames both
                 under forced colors, where the tints are not painted. --}}
            <template x-for="c in categories" :key="'cat-' + c">
                <button type="button" @click="toggleCategory(c)" :aria-pressed="isCategoryShown(c) ? 'true' : 'false'" class="wk-state-button wk-touch-row inline-flex items-center min-h-[var(--size-wk-target-min)] px-[var(--padding-wk-x-sm)] rounded-[var(--radius-wk-full)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] text-[length:var(--text-wk-xs)] cursor-pointer focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]" :class="isCategoryShown(c) ? {{ \Pushery\WireKit\Support\AlpinePayload::string($categoryShown) }} : {{ \Pushery\WireKit\Support\AlpinePayload::string($categoryHidden) }}" x-text="c"></button>
            </template>
        </div>
        {{-- Outside the group on purpose: the count must still be announced when the group
             itself is hidden by the one-category rule above. --}}
        <p data-wk-prose-skip class="sr-only" role="status" aria-live="polite" x-text="filterStatus"></p>
    @endif

    {{-- ── Month view ──────────────────────────────────────────────── --}}
    {{-- Each of the three views carries its start from the server, hidden unless it is the view
         the calendar opens in, so the frame of that view, and only that one, stands on the page
         before the script runs and on a page that runs none. `x-show` takes over as it starts.
         What a view holds stands in templates that build the first time the view shows and stay
         built after it (`hasShown()`), so a view the calendar never shows builds none of its days
         and keeps none of them current. --}}
    <div x-show="view === 'month'" @unless($view === 'month') style="display: none" @endunless class="border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] rounded-[var(--radius-wk-lg)] overflow-hidden">
        <template x-if="hasShown('month')">
            <div>
                <div class="grid grid-cols-7 bg-[var(--color-wk-bg-elevated)] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
                    <template x-for="wd in weekdayLabels" :key="wd">
                        <div class="px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text-muted)] text-center" x-text="wd"@if($datesLang) lang="{{ $datesLang }}"@endif></div>
                    </template>
                </div>
                {{-- A week is a flex row of seven equal cells rather than a grid. A cell grows with its
                     markers, which wrap in a narrow column, and WebKit kept a grid row at the height it
                     had before its window narrowed, so the month view cut the markers of its last week. --}}
                <template x-for="(week, wi) in monthWeeks" :key="wi">
                    <div class="flex">
                        <template x-for="day in week" :key="day.date.toISOString()">
                            <div class="flex-1 basis-0 min-w-0 min-h-[5.5rem] p-[var(--space-wk-xs)] border-b-[length:var(--border-wk-width)] border-e-[length:var(--border-wk-width)] border-[var(--color-wk-border)]" :class="day.inMonth ? 'bg-[var(--color-wk-bg)]' : 'bg-[var(--color-wk-bg-subtle)]'">
                                <div class="flex justify-end">
                                    @if($selectableDays)
                                        {{-- The day number is the button, not the cell: the cell also holds the event pills,
                                             which are buttons of their own, and a button inside a button is neither valid
                                             markup nor operable. Named with the full date, because "8" alone does not say
                                             which month it belongs to. 24px rather than the plain number's 20px: it is a
                                             target now, and the first pill sits too close for the spacing exception. --}}
                                        <button type="button" @click="selectDay(day.date)" :aria-label="longDate(day.date)" @if($dayDetail) :aria-pressed="isSelectedDay(day.date) ? 'true' : 'false'" @endif :aria-current="day.isToday ? 'date' : false" class="wk-state-button inline-flex items-center justify-center h-[var(--size-wk-target-min)] min-w-[var(--size-wk-target-min)] px-1 text-[length:var(--text-wk-xs)] rounded-[var(--radius-wk-full)] cursor-pointer hover:bg-[var(--color-wk-bg-active)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]" :class="day.isToday ? {{ \Pushery\WireKit\Support\AlpinePayload::string($dayNumberToday) }} : (isSelectedDay(day.date) ? {{ \Pushery\WireKit\Support\AlpinePayload::string($dayNumberSelected) }} : (day.inMonth ? {{ \Pushery\WireKit\Support\AlpinePayload::string($dayNumberInMonth) }} : {{ \Pushery\WireKit\Support\AlpinePayload::string($dayNumberOutside) }}))" x-text="day.label"></button>
                                    @else
                                        <span class="inline-flex items-center justify-center h-5 min-w-5 px-1 text-[length:var(--text-wk-xs)] rounded-[var(--radius-wk-full)]" :aria-current="day.isToday ? 'date' : false" :class="day.isToday ? {{ \Pushery\WireKit\Support\AlpinePayload::string($dayNumberToday) }} : (day.inMonth ? {{ \Pushery\WireKit\Support\AlpinePayload::string($dayNumberInMonth) }} : {{ \Pushery\WireKit\Support\AlpinePayload::string($dayNumberOutside) }})" x-text="day.label"></span>
                                    @endif
                                </div>
                                {{-- Day-marker band: full-width label at the top of the cell, above
                                     the event pills. blocked → muted + hatch + sr-only "unavailable".
                                     The label wraps rather than being cut, here, in the week's all-day
                                     band and in the agenda: it is no control, so a tip on a cut label
                                     reached a pointer only, and a cell has a minimum height, not a fixed
                                     one, so a second line costs height and loses nothing. --}}
                                <template x-for="(m, mi) in day.markers" :key="day.date.toISOString()+'-m'+mi">
                                    <div :class="m.blocked ? {{ \Pushery\WireKit\Support\AlpinePayload::from($markerBlocked) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from($markerClasses) }}[m.type]" class="mt-0.5 block w-full [overflow-wrap:anywhere] rounded-[var(--radius-wk-sm)] px-[var(--padding-wk-x-xs)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-xs)]"><span :class="m.blocked ? {{ \Pushery\WireKit\Support\AlpinePayload::from($markerChip) }} : ''" x-text="m.label"></span><span x-show="m.blocked" class="sr-only"> ({{ __('wirekit::unavailable') }})</span></div>
                                </template>
                                <div class="mt-0.5 space-y-0.5">
                                    <template x-for="ev in day.visibleEvents" :key="ev.id">
                                        {{-- At least the minimum target tall (WCAG 2.5.8). The padding and one line
                                             of small text make 26px at a line height of 1.5, but the line height is
                                             the page's: under a tighter one the pill would fall below 24px, and the
                                             pills stand 2px apart, too close for the spacing exception. --}}
                                        <button type="button" @click="selectEvent(ev)" :aria-label="eventLabel(ev)" :data-wk-tip="ev.title" :class="{{ \Pushery\WireKit\Support\AlpinePayload::from($eventClasses) }}[ev.intent || 'accent']" class="flex w-full min-h-[var(--size-wk-target-min)] items-baseline gap-[var(--gap-wk-xs)] max-sm:flex-col max-sm:items-start max-sm:gap-0 text-start px-[var(--padding-wk-x-xs)] py-[var(--padding-wk-y-xs)] rounded-[var(--radius-wk-sm)] text-[length:var(--text-wk-xs)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer">
                                            {{-- The title is what truncates; `min-w-0` is what lets it,
                                                 because a flex child will not shrink below its content
                                                 without it and the pill would overflow instead. --}}
                                            <span data-wk-truncates class="min-w-0 max-sm:w-full truncate" x-text="ev.title"></span>
                                            {{-- Smaller rather than recolored. The pill's background comes
                                                 from the event's intent, so a muted foreground here would
                                                 be a new contrast pair per intent; the week view's
                                                 secondary time line solves it the same way — inherit the
                                                 color, drop a size.

                                                 Below `sm` the time stands under the title: this is the one
                                                 child that cannot shrink, and a month cell on a phone is
                                                 about as wide as the time alone, so beside it the title would
                                                 collapse to nothing. On its own line each keeps the cell's
                                                 width, and the time a sighted reader looks for stays on the
                                                 pill. The button's aria-label, `eventLabel(ev)`, spells out
                                                 title, full date and time either way. --}}
                                            <span x-show="pillTime(ev, day.date)" x-cloak class="shrink-0 tabular-nums text-[length:var(--text-wk-2xs)]" x-text="pillTime(ev, day.date)"@if($datesLang) lang="{{ $datesLang }}"@endif></span>
                                        </button>
                                    </template>
                                    {{-- "+N more" is actionable: it jumps to the week view focused on
                                         that day so the hidden events become visible (showMore). A plain
                                         span gave no affordance — the overflow count read as dead text.
                                         It is the minimum target tall (WCAG 2.5.8): one line of small
                                         text is 18px, and 2px under an event pill that is too small and
                                         too close for the spacing exception. --}}
                                    <button type="button" x-show="day.overflow > 0" x-cloak @click="showMore(day.date)" data-wk-show-more :aria-label="moreName(day)" class="flex w-full items-center min-h-[var(--size-wk-target-min)] text-start px-1 text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] rounded-[var(--radius-wk-sm)] cursor-pointer"><span x-text="day.overflow"></span> <span x-text="moreWord(day)"></span></button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </template>
    </div>

    @if($dayDetail)
        {{-- The built-in day detail (opt-in): the pressed day's events, under the grid. The rows
             are the agenda's rows — same button, same accessible name, same `event-click` — so a
             day read here and the same day read in the agenda are one thing, not two. A labeled
             group rather than a live region: the day button already says "pressed", and
             announcing the whole list on top of that would read it twice. --}}
        <div x-show="selectedDay" x-cloak role="group" :aria-label="selectedDayName" class="mt-[var(--space-wk-sm)] px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] rounded-[var(--radius-wk-lg)]">
            <h{{ $detailLevel }} data-wk-prose-skip class="mb-[var(--space-wk-xs)] text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]" x-text="selectedDayLabel"@if($datesLang) lang="{{ $datesLang }}"@endif></h{{ $detailLevel }}>
            <div class="flex flex-col gap-[var(--gap-wk-xs)]">
                <template x-for="ev in selectedDayEvents" :key="'dd-' + ev.id">
                    <button type="button" @click="selectEvent(ev)" :aria-label="rowLabel(ev)" :data-wk-tip="ev.title" class="wk-touch-row w-full flex flex-wrap items-center gap-[var(--gap-wk-sm)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] rounded-[var(--radius-wk-md)] text-start hover:bg-[var(--color-wk-bg-active)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer">
                        <span class="shrink-0 w-2 h-2 rounded-full" :class="{{ \Pushery\WireKit\Support\AlpinePayload::from($eventDot) }}[ev.intent || 'accent']"></span>
                        <span class="shrink-0 text-end text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)] tabular-nums" style="width: var(--wk-agenda-time, 5rem);" x-text="ev.timeLabel"@if($timeLangBinding !== null) x-bind:lang="{{ $timeLangBinding }}"@endif></span>
                        <span data-wk-truncates class="min-w-[max(calc(6*var(--ch-wk-sans,1ch)),6ch)] flex-1 truncate text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]" x-text="ev.title"></span>
                        {{-- Attendees: at most three faces and a count. aria-hidden, because the row's own
                             name (`rowLabel`) already carries every name — the stack is the sighted half of
                             that, not a second announcement. `.wk-avatar-group` is the same overlap and ring
                             the avatar group component uses. --}}
                        <span x-show="attendeeStack(ev).length > 0" aria-hidden="true" data-size="xs" class="wk-avatar-group shrink-0 ms-auto">
                            <template x-for="(a, ai) in attendeeStack(ev)" :key="'at-' + ev.id + '-' + ai">
                                <span class="inline-flex items-center justify-center shrink-0 {{ $attendeeDiscSize }} overflow-hidden rounded-full bg-[var(--color-wk-bg-muted)] text-[length:var(--text-wk-2xs)] text-[color:var(--color-wk-text)]">
                                    <template x-if="a.avatar"><img data-wk-prose-skip :src="a.avatar" alt="" loading="lazy" class="w-full h-full object-cover"></template>
                                    <span x-show="!a.avatar" x-text="a.initials"></span>
                                </span>
                            </template>
                            <template x-if="attendeeOverflow(ev) > 0"><span class="inline-flex items-center justify-center shrink-0 {{ $attendeeDiscSize }} rounded-full bg-[var(--color-wk-bg-muted)] text-[length:var(--text-wk-2xs)] text-[color:var(--color-wk-text-muted)]" x-text="'+' + attendeeOverflow(ev)"></span></template>
                        </span>
                    </button>
                </template>
            </div>
            <p data-wk-prose-skip x-show="selectedDayEvents.length === 0" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ __('wirekit::No events on this day') }}</p>
        </div>
    @endif

    {{-- ── Week view (time grid) ───────────────────────────────────── --}}
    {{-- Paper does not scroll: on paper the week prints every hour of the day. --}}
    {{-- Each day keeps 5.5rem: seven columns split narrower on a phone, and an event beside two
         others stood as a sliver no title fits. Where seven do not fit, the region scrolls across
         as well as down; at 768px and wider they fit. --}}
    <div data-wk-week-view data-wk-print-expand x-show="view === 'week'" @unless($view === 'week') style="display: none" @endunless @if(filled($weekLabel)) role="region" aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($weekLabel) }}" @endif tabindex="0" class="relative max-h-[30rem] overflow-y-auto wk-scrollbar border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] rounded-[var(--radius-wk-lg)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]">
        {{-- Sticky top region: day-name headers + the all-day band. Both pin to
             the top of the scroll region so they stay visible while the hour grid
             scrolls underneath, and the region tells the scroller how much of its top
             it covers, so an event that takes the focus on the way up rests below it
             (WCAG 2.4.11). --}}
        <template x-if="hasShown('week')">
            <div data-wk-scroll-inset="top" class="sticky top-0 z-[var(--z-wk-sticky)] bg-[var(--color-wk-bg-elevated)] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
                {{-- Day-name headers. The first column of the three grids of this view is as wide
                     as the widest hour label and 3rem at least. The hour grid's labels size it
                     there; here an unseen copy of them in the labels' type does, so the day columns
                     of all three line up in any language and at any text size. --}}
                <div class="grid grid-cols-[max-content_repeat(7,minmax(5.5rem,1fr))]">
                    <div aria-hidden="true" class="min-w-[3rem] h-0 overflow-hidden invisible whitespace-pre {{ $hourLabelBox }}" x-text="hourLabelsText"@if($datesLang) lang="{{ $datesLang }}"@endif></div>
                    <template x-for="day in weekDays" :key="day.date.toISOString()">
                        <div class="px-[var(--padding-wk-x-xs)] py-[var(--padding-wk-y-xs)] text-center border-s-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
                            <div class="text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]" x-text="day.weekday"@if($datesLang) lang="{{ $datesLang }}"@endif></div>
                            <div class="text-[length:var(--text-wk-sm)]" :aria-current="day.isToday ? 'date' : false" :class="day.isToday ? 'text-[color:var(--color-wk-accent-text)] font-[number:var(--font-wk-heading-weight)]' : 'text-[color:var(--color-wk-text)]'" x-text="day.label"></div>
                        </div>
                    </template>
                </div>
                {{-- All-day band: the _layoutDay overlap engine filters out events flagged
                     allDay:true, which have no hour position, so they render here as
                     full-width chips per day. The band is hidden when the focused week has neither
                     all-day events nor day-markers. --}}
                <div x-show="weekHasAllDay || weekHasMarkers" x-cloak class="grid grid-cols-[max-content_repeat(7,minmax(5.5rem,1fr))] border-t-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
                    {{-- The band shows for all-day events or day-markers. The "All day"
                         axis label only applies to the former — when the band is present
                         purely for markers, the label would mislabel the row, so it blanks.
                         The axis column takes its width from the unseen hour labels, as the
                         header's does, and the label adds nothing to it (`contain-inline-size`).
                         A translation can be one word wider than the column ("Ganztägig"): the
                         label breaks at a syllable where the document's `lang` says how, and
                         anywhere in a word the browser cannot hyphenate, so it stays in its
                         column instead of running into the first day's. --}}
                    <div class="min-w-[3rem]">
                        <div aria-hidden="true" class="h-0 overflow-hidden invisible whitespace-pre {{ $hourLabelBox }}" x-text="hourLabelsText"@if($datesLang) lang="{{ $datesLang }}"@endif></div>
                        <div class="contain-inline-size px-1 py-[var(--padding-wk-y-xs)] text-end text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-subtle)] hyphens-auto [overflow-wrap:anywhere]" x-text="weekHasAllDay ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::All day')) }} : ''"></div>
                    </div>
                    <template x-for="day in weekDays" :key="'ad-'+day.date.toISOString()">
                        <div class="min-h-[1.75rem] p-0.5 space-y-0.5 border-s-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
                            {{-- Day markers first (day-level context), then all-day events. --}}
                            <template x-for="(m, mi) in day.markers" :key="'m-'+day.date.toISOString()+mi">
                                <div :class="m.blocked ? {{ \Pushery\WireKit\Support\AlpinePayload::from($markerBlocked) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from($markerClasses) }}[m.type]" class="block w-full [overflow-wrap:anywhere] rounded-[var(--radius-wk-sm)] px-[var(--padding-wk-x-xs)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-xs)]"><span :class="m.blocked ? {{ \Pushery\WireKit\Support\AlpinePayload::from($markerChip) }} : ''" x-text="m.label"></span><span x-show="m.blocked" class="sr-only"> ({{ __('wirekit::unavailable') }})</span></div>
                            </template>
                            <template x-for="ev in day.allDay" :key="ev.id">
                                {{-- The minimum target tall, as a pill of the month grid is: these stand
                                     2px apart as well. --}}
                                <button type="button" @click="selectEvent(ev)" :aria-label="eventLabel(ev)" :data-wk-tip="ev.title" :class="{{ \Pushery\WireKit\Support\AlpinePayload::from($eventClasses) }}[ev.intent || 'accent']" data-wk-truncates class="block w-full min-h-[var(--size-wk-target-min)] truncate text-start px-[var(--padding-wk-x-xs)] py-[var(--padding-wk-y-xs)] rounded-[var(--radius-wk-sm)] text-[length:var(--text-wk-xs)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer" x-text="ev.title"></button>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
        </template>
        {{-- Time grid: an hour axis as wide as its widest label and 3rem at least, + 7 day
             columns; each hour row 2.5rem (60rem total). A label stands on one line, so at any
             text size it keeps to its own hour instead of breaking into a second line that
             reaches the labels above and below.
             The first grid row is an 8px breathing strip: the hour labels are centered
             on their gridlines, which lifts the first ("12 AM") label half a row up,
             and without this room it would hide behind the sticky day header. As a
             grid row rather than container padding the strip is tinted muted and
             carries the per-column border-l, so the vertical column lines run without
             a break from the sticky header into the hour grid; padding has no
             children to carry them. Its border-b draws the 00:00 gridline the
             "12 AM" label sits on, matching every other hour label. --}}
        <template x-if="hasShown('week')">
            <div class="grid grid-cols-[max-content_repeat(7,minmax(5.5rem,1fr))]">
                <div class="h-2 bg-[var(--color-wk-bg-muted)]" aria-hidden="true"></div>
                @for ($i = 0; $i < 7; $i++)
                    <div class="h-2 bg-[var(--color-wk-bg-muted)] border-s-[length:var(--border-wk-width)] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]" aria-hidden="true"></div>
                @endfor
                {{-- Hour axis --}}
                <div class="min-w-[3rem]">
                    <template x-for="h in hours" :key="h">
                        {{-- flex items-center centers the label in its 2.5rem row, and
                             -translate-y-1/2 lifts it by exactly half a row so its
                             vertical center lands on the hour gridline (robust to the
                             text's line-height, unlike a fixed -translate-y-2). The
                             breathing-strip row above keeps the first ("12 AM") label
                             fully visible below the sticky day-header. --}}
                        <div class="h-[2.5rem] flex items-center justify-end whitespace-nowrap {{ $hourLabelBox }} text-[color:var(--color-wk-text-subtle)] -translate-y-1/2" x-text="hourLabel(h)"@if($datesLang) lang="{{ $datesLang }}"@endif></div>
                    </template>
                </div>
                {{-- Day columns --}}
                <template x-for="day in weekDays" :key="'col-'+day.date.toISOString()">
                    <div class="relative border-s-[length:var(--border-wk-width)] border-[var(--color-wk-border)] h-[60rem]">
                        <template x-for="h in hours" :key="'g-'+h">
                            <div class="h-[2.5rem] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]"></div>
                        </template>
                        {{-- Current-time line --}}
                        <div x-show="day.isToday" x-cloak aria-hidden="true" class="absolute start-0 end-0 h-px bg-[var(--color-wk-danger-text)] z-10" :style="nowLineStyle()"></div>
                        {{-- Event blocks --}}
                        <template x-for="b in day.blocks" :key="b.event.id">
                            {{-- The min-h floor keeps a block tall enough for title+time even
                                 for sub-30-minute events, which would otherwise clip under
                                 overflow-hidden. The vertical gutter is 5px on height with the
                                 floor at 2.1875rem (35px): the `% height` calc rounds up about 1px
                                 at this scale, and this pair lands a 1-hour block with a bottom
                                 inset that matches the +2px top, while back-to-back events keep a
                                 gap instead of merging edge to edge. The horizontal gutter is
                                 2px/-4px (left/right fit). The clipped line is the time, which at
                                 the default spacing ends above the bottom edge, so overflow-hidden
                                 costs nothing visible there. When a reader enlarges line height or letter
                                 spacing (WCAG 1.4.12) the time runs past the bottom edge: a time
                                 with a descender ("p.m.", "μ.μ.") loses it. The shared tip then
                                 opens for the block and carries the time with the title
                                 (blockTip()). The event
                                 background ($eventClasses) is an opaque color-mix over
                                 var(--color-wk-bg), so the hour gridlines do not show through
                                 the block. --}}
                            <button type="button" @click="selectEvent(b.event)" :aria-label="eventLabel(b.event)" :data-wk-tip="blockTip(b)" :class="{{ \Pushery\WireKit\Support\AlpinePayload::from($eventClasses) }}[b.event.intent || 'accent']" :style="blockStyle(b)" class="absolute overflow-hidden min-h-[2.1875rem] rounded-[var(--radius-wk-sm)] px-[var(--padding-wk-x-xs)] py-[var(--padding-wk-y-xs)] text-start text-[length:var(--text-wk-xs)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer">
                                <span data-wk-truncates class="block font-[number:var(--font-wk-heading-weight)] leading-[var(--leading-wk-tight)] truncate" x-text="b.event.title"></span>
                                {{-- Secondary line: a smaller (2xs) tight time so the title
                                     leads and the two lines sit close in the compact block. --}}
                                <span data-wk-truncates class="block text-[length:var(--text-wk-2xs)] leading-[var(--leading-wk-tight)] truncate" x-text="b.timeLabel"@if($datesLang) lang="{{ $datesLang }}"@endif></span>
                            </button>
                        </template>
                    </div>
                </template>
            </div>
        </template>
    </div>

    {{-- ── Agenda view ─────────────────────────────────────────────── --}}
    {{-- role="group" carries the name, and without it the name is not carried at all: a
         <div> with no role maps to `generic`, and `generic` prohibits aria-label — a
         conforming screen reader drops it rather than reading it, so the agenda list had
         no boundary anybody could identify. `group` rather than `region` for the same
         reason the week grid stays a non-landmark unless the developer names it: two
         calendars on a page would otherwise put two identically-named entries in the
         landmark rotor. It matches the root, which is `role="group"` as well. --}}
    <div x-show="view === 'agenda'" @unless($view === 'agenda') style="display: none" @endunless role="group" aria-label="{{ __('wirekit::Agenda') }}" x-effect="measureAgendaOnChange()" class="relative overflow-hidden border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] rounded-[var(--radius-wk-lg)]">
        {{-- No vertical spine: each day's events stack cleanly under their day
             heading, so a continuous rule between the time column and the titles
             read as visual noise. The time column's width still comes from its labels
             (_measureAgendaTime → --wk-agenda-time, via the x-effect above) so every
             row's time shares one width and the titles line up. --}}
        {{-- The rules between the days come from the box the days stand in: a divider utility
             draws between the children of the element that carries it, and the days are the
             children of this box, the empty state last among them. --}}
        <template x-if="hasShown('agenda')">
            <div class="divide-y-[length:var(--border-wk-width)] divide-[var(--color-wk-border)]">
                <template x-for="day in agendaDays" :key="day.date.toISOString()">
                    <div class="px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)]">
                        <p data-wk-prose-skip class="mb-[var(--space-wk-xs)] text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-heading-weight)]" :aria-current="day.isToday ? 'date' : false" :class="day.isToday ? 'text-[color:var(--color-wk-accent-text)]' : 'text-[color:var(--color-wk-text)]'" x-text="day.label"@if($datesLang) lang="{{ $datesLang }}"@endif></p>
                        {{-- Day markers as their own labeled line, shaped like the holiday
                             marker: the label leads and the type follows in parentheses.
                             The type is shown as text; blocked adds an sr-only "unavailable". --}}
                        <template x-for="(m, mi) in day.markers" :key="'am-'+day.date.toISOString()+mi">
                            <div :class="m.blocked ? {{ \Pushery\WireKit\Support\AlpinePayload::from($markerBlocked) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from($markerClasses) }}[m.type]" class="mb-[var(--space-wk-xs)] flex items-center gap-[var(--space-wk-sm)] rounded-[var(--radius-wk-md)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-sm)]">
                                <span class="min-w-0 flex-1 [overflow-wrap:anywhere]"><span :class="m.blocked ? {{ \Pushery\WireKit\Support\AlpinePayload::from($markerChip) }} : ''" x-text="m.label"></span></span>
                                <span class="shrink-0 text-[length:var(--text-wk-xs)]" :class="m.blocked ? {{ \Pushery\WireKit\Support\AlpinePayload::from($markerChip) }} : ''" x-text="'(' + m.type + ')'"></span>
                                <span x-show="m.blocked" class="sr-only">{{ __('wirekit::unavailable') }}</span>
                            </div>
                        </template>
                        <div class="space-y-[var(--space-wk-xs)]">
                            <template x-for="ev in day.events" :key="ev.id">
                                <button type="button" @click="selectEvent(ev)" :aria-label="rowLabel(ev)" :data-wk-tip="ev.title" class="wk-touch-row w-full flex flex-wrap items-center gap-[var(--space-wk-sm)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] rounded-[var(--radius-wk-md)] text-start hover:bg-[var(--color-wk-bg-active)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer">
                                    <span class="shrink-0 w-2 h-2 rounded-full" :class="{{ \Pushery\WireKit\Support\AlpinePayload::from($eventDot) }}[ev.intent || 'accent']"></span>
                                    {{-- Time column: aligned to the end + tabular-nums so the colon and
                                         the AM/PM stack into vertical columns. Width is shared and
                                         dynamic — _measureAgendaTime() measures the inner
                                         data-agenda-time span (natural inline width) of every row
                                         and sets --wk-agenda-time to the widest, so every row's
                                         time shares one width and the titles align (5rem =
                                         first-paint fallback). --}}
                                    <span class="shrink-0 text-end text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)] tabular-nums" style="width: var(--wk-agenda-time, 5rem);"><span data-agenda-time class="whitespace-nowrap" x-text="ev.timeLabel"@if($timeLangBinding !== null) x-bind:lang="{{ $timeLangBinding }}"@endif></span></span>
                                    {{-- The start padding gives the title a small, even gap from the time
                                         column. The title keeps six characters at least: where a larger
                                         type or a narrow calendar leaves it less beside the time and the
                                         attendees, they take a line of their own at the end of the row. --}}
                                    <span data-wk-truncates class="min-w-[max(calc(6*var(--ch-wk-sans,1ch)),6ch)] flex-1 ps-[var(--space-wk-sm)] truncate text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]" x-text="ev.title"></span>
                                    {{-- Attendees: at most three faces and a count. aria-hidden, because the row's own
                                         name (`rowLabel`) already carries every name — the stack is the sighted half of
                                         that, not a second announcement. `.wk-avatar-group` is the same overlap and ring
                                         the avatar group component uses. --}}
                                    <span x-show="attendeeStack(ev).length > 0" aria-hidden="true" data-size="xs" class="wk-avatar-group shrink-0 ms-auto">
                                        <template x-for="(a, ai) in attendeeStack(ev)" :key="'at-' + ev.id + '-' + ai">
                                            <span class="inline-flex items-center justify-center shrink-0 {{ $attendeeDiscSize }} overflow-hidden rounded-full bg-[var(--color-wk-bg-muted)] text-[length:var(--text-wk-2xs)] text-[color:var(--color-wk-text)]">
                                                <template x-if="a.avatar"><img data-wk-prose-skip :src="a.avatar" alt="" loading="lazy" class="w-full h-full object-cover"></template>
                                                <span x-show="!a.avatar" x-text="a.initials"></span>
                                            </span>
                                        </template>
                                        <template x-if="attendeeOverflow(ev) > 0"><span class="inline-flex items-center justify-center shrink-0 {{ $attendeeDiscSize }} rounded-full bg-[var(--color-wk-bg-muted)] text-[length:var(--text-wk-2xs)] text-[color:var(--color-wk-text-muted)]" x-text="'+' + attendeeOverflow(ev)"></span></template>
                                    </span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
                <div x-show="agendaEmpty" x-cloak class="px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-xl)] text-center text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ __('wirekit::No events in this range') }}</div>
            </div>
        </template>
    </div>

    {{-- Stepping to the next fortnight changes what is on screen without focus moving,
         which is a status message in the WCAG 4.1.3 sense — and until this existed a
         reader could page into an empty range and hear nothing at all.

         It sits outside the agenda block and carries its own text rather than the
         `role="status"` going on the empty div itself. A live region announces a content
         change; moving an element between `display: none` and visible is not a content
         change every screen reader reports, and the sentence in there never changes
         anyway. The text swap here is what makes the announcement happen. --}}
    <p data-wk-prose-skip class="sr-only" role="status" aria-live="polite" x-text="view === 'agenda' && agendaEmpty ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::No events in this range')) }} : ''"></p>

    {{-- Shared truncated-title tooltip — one bubble for every [data-wk-tip] pill /
         chip / row / marker, shown on hover/focus only when the text is actually
         truncated (tipShow checks scrollWidth). The class set follows
         <x-wirekit::tooltip>'s panel so it is the house tooltip visually, plus
         `pointer-events-none`, which the tooltip panel does not carry;
         the Blade component itself can't wrap client-side x-for nodes. aria-hidden:
         every target's aria-label already carries the full text, so a described-by
         bubble would double-announce. --}}
    <div x-ref="tip" x-show="tipOpen" x-cloak aria-hidden="true" x-text="tipText" class="wk-tooltip-panel fixed w-max z-[var(--z-wk-tooltip)] max-w-[var(--size-wk-tooltip-max)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] bg-[var(--color-wk-tooltip-bg)] text-[color:var(--color-wk-tooltip-text)] text-[length:var(--text-wk-sm)] font-[family-name:var(--font-wk-sans)] rounded-[var(--radius-wk-sm)] shadow-[var(--shadow-wk-md)]"></div>
</div>
