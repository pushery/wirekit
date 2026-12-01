{{-- optimistic-ui: n/a — client-only
     A timer. --}}
@props([
    // The absolute target instant — a date object of any class, an ISO-8601 string, or a unix
    // timestamp. Absolute, never a duration: a duration drifts the moment the
    // tab sleeps or the page is cached; an absolute instant is recomputed from
    // the real clock on every tick.
    'until' => null,
    // Text shown once the deadline has passed. Null → a translatable default.
    'expiredText' => null,
    // Seconds-remaining threshold below which the countdown enters its "urgent"
    // (warning-tinted) state. Null → no urgent state.
    'warnThreshold' => null,
    // Which units to show. 'auto' (default): the largest meaningful unit down to
    // the smallest, dropping leading zero-units — years appear only once the
    // remaining time actually reaches a year (no more "26831d"). Or an explicit
    // ordered subset, e.g. "days hours minutes" or "years days": the largest
    // listed unit carries all the overflow above it, the smallest truncates.
    'units' => 'auto',
    // Include seconds in 'auto' mode (ignored when `units` is an explicit list).
    'showSeconds' => true,
    // 'inline' (default): "73y 190d 12h 15m 09s". 'segments': each unit in its
    // own boxed block with a label — the classic dashboard countdown look.
    'variant' => 'inline',
    // Locale-aware thousands separators on large unit values (like price). Turn
    // off with :separators="false".
    'separators' => true,
    // BCP-47 locale for the separators. Null → the app locale.
    'locale' => null,
    // The zone the deadline is written in for the reader, a name such as "Europe/Berlin": the
    // deadline in the accessible name and the `datetime` of the time element. Null → the zone of
    // the value given. The countdown itself counts to the same instant either way.
    'timezone' => null,
    // Change animation. For the segments variant, choose the style:
    //   true / "box"  → the whole box pulses (border + accent flash + scale pop)
    //   "text"        → only the changing number briefly flashes the accent color
    //   false / "none" → no motion
    // The inline variant changes its value without motion.
    'animate' => true,
    // A way to stop the clock, for a countdown that stands beside other content and whose ticking
    // the reader's task does not need, the end of a sale under a price (WCAG 2.2.2). `pausable`
    // puts a button after the time that stops it and starts it again. `static` works the time out
    // once, on the reader's clock as the page loads, and leaves it standing, for a page served from
    // a cache that cannot work it out on the server. At the deadline either turns to its expired
    // text, once, and fires its event.
    'pausable' => false,
    'static' => false,
    // The element the countdown roots in. A `span` by default, because everything it renders inside
    // is text-level, so a countdown can stand in a sentence: a `div` there would end the paragraph
    // around it. `div` for a headless slot that holds block content.
    'as' => 'span',
    'scope' => null,
])

@php
    use Carbon\CarbonImmutable;
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\Moment;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('countdown', $attributes->getAttributes());

    // A switch, or `box`, `text` or `none`. Another word is reported (Support\StrictnessGate) and
    // animates as `box` does.
    if (is_string($animate) && trim($animate) !== '' && \Pushery\WireKit\Support\BooleanProp::orNull($animate) === null) {
        $animate = \Pushery\WireKit\WireKit::validateProp('countdown', 'animate', $animate, ['box', 'text', 'none']);
    }

    // A switch written as text is the switch it names, in every spelling BooleanProp reads: the
    // resolution of the style knows `false`, `none` and `0`, and `off` would animate.
    $animateSwitch = is_string($animate) ? \Pushery\WireKit\Support\BooleanProp::orNull($animate) : null;

    if ($animateSwitch !== null) {
        $animate = $animateSwitch;
    }

    // Interpolated into the opening and the closing tag, where Blade's escaping lets a space or an
    // `=` through: the shape is checked, as for `tooltip` and `card`.
    $as = \Pushery\WireKit\WireKit::tagName('countdown', (string) $as);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $showSeconds = BooleanProp::from($showSeconds, true, 'countdown', 'showSeconds');
    $separators = BooleanProp::from($separators, true, 'countdown', 'separators');
    $static = BooleanProp::from($static, false, 'countdown', 'static');
    // A clock that stands has nothing to stop.
    $pausable = BooleanProp::from($pausable, false, 'countdown', 'pausable') && ! $static;

    $variantValue = match ($variant) {
        'inline', 'segments' => $variant,
        default => WireKit::validateProp('countdown', 'variant', $variant, ['inline', 'segments']),
    };

    // Resolve the target to the instant it names; a date object of any class keeps its zone
    // (Support\Moment). A null `until` degrades to "now" so a missing deadline reads as
    // immediately overdue rather than throwing, and so does a string that names no date, once it
    // is reported.
    $target = Moment::of($until, component: 'countdown', prop: 'until') ?? CarbonImmutable::now();
    $shownTarget = Moment::in($target, $timezone, 'countdown');
    $targetMs = $target->getTimestampMs();
    $targetIso = $shownTarget->toIso8601String();
    // The deadline as the label says it, with the word the language puts after the hour.
    $humanDeadline = Moment::clock($shownTarget, 'LLL');

    // The script writes it with `x-text`, so markup is read as its text.
    $expiredLabel = \Pushery\WireKit\Support\SlotContent::textOf($expiredText ?? __('wirekit::Overdue'));
    $warnSeconds = \Pushery\WireKit\Support\NumericProp::intOrNull($warnThreshold, 'countdown', 'warnThreshold');

    // Resolve the active units, in largest-to-smallest order. 'auto' shows the
    // full ladder (seconds optional) and drops leading zero-units client-side;
    // an explicit list is honored verbatim in canonical order.
    $unitOrder = ['years', 'days', 'hours', 'minutes', 'seconds'];
    if ($units === 'auto') {
        $activeUnits = ['years', 'days', 'hours', 'minutes'];
        if ($showSeconds) {
            $activeUnits[] = 'seconds';
        }
        $autoMode = true;
    } else {
        $requested = preg_split('/[\s,]+/', trim((string) $units)) ?: [];
        $activeUnits = array_values(array_filter($unitOrder, fn ($u) => in_array($u, $requested, true)));
        if ($activeUnits === []) {
            $activeUnits = ['days', 'hours', 'minutes', 'seconds'];
        }
        $autoMode = false;
    }

    // Localized unit labels for the segments variant — a standalone caption under
    // a big number, where the plural noun is the convention regardless of value.
    $unitLabels = [
        'years' => __('wirekit::Years'), 'days' => __('wirekit::Days'), 'hours' => __('wirekit::Hours'),
        'minutes' => __('wirekit::Minutes'), 'seconds' => __('wirekit::Seconds'),
    ];

    // Number-agreeing phrases for the SCREEN-READER text, which reads as a
    // sentence and must agree ("1 second", not "1 seconds").
    //
    // Both forms travel to the client because the count is only known there —
    // the clock ticks in Alpine. The phrase carries :count rather than being
    // concatenated, so a language that puts the number elsewhere (or attaches a
    // suffix to it) can say so in its own catalog. Lowercasing the label would be
    // wrong for German and any language capitalizing nouns; casing belongs to the
    // translation, never to a transformation.
    // Passing :count back as the replacement keeps the placeholder literal so the
    // client can substitute the live value into whichever form it picked.
    //
    // The keys are written out literally rather than looped over a variable, and
    // that is deliberate: a key reachable only through a variable is invisible to
    // `lang:extract` and to the drift guard that keeps lang/en.json honest. Six
    // lines of repetition buy a key that every tool can see.
    // Every form the locale distinguishes, not just two.
    //
    // Two entries per unit, singular and plural, picked with `value === 1 ? 0 : 1`,
    // would be right for English and German and silently wrong for Polish,
    // Russian and Arabic, which have three to six categories.
    //
    // PluralPhrases renders the key at every count the supported locales
    // distinguish and the browser chooses with Intl.PluralRules. The keys stay
    // written out literally: one reachable only through a variable is invisible
    // to `lang:extract` and to the drift guard that keeps lang/en.json honest.
    $unitPhrases = [
        'years' => \Pushery\WireKit\Support\PluralPhrases::from('wirekit::{1} :count year|[2,*] :count years'),
        'days' => \Pushery\WireKit\Support\PluralPhrases::from('wirekit::{1} :count day|[2,*] :count days'),
        'hours' => \Pushery\WireKit\Support\PluralPhrases::from('wirekit::{1} :count hour|[2,*] :count hours'),
        'minutes' => \Pushery\WireKit\Support\PluralPhrases::from('wirekit::{1} :count minute|[2,*] :count minutes'),
        'seconds' => \Pushery\WireKit\Support\PluralPhrases::from('wirekit::{1} :count second|[2,*] :count seconds'),
    ];
    // One key, carrying both intentions: the prop is honored, and whatever it
    // resolves to is normalized to a language tag.
    //
    // These were two assignments feeding two `locale:` entries in the same x-data
    // object. A JavaScript object literal keeps the last of a duplicated key, so the
    // one that read the prop was dead — `locale="fr-FR"` on a German page counted in
    // German, with no error anywhere, and right by coincidence wherever the prop and
    // the app locale agreed.
    //
    // The normalization is not cosmetic and belonged to the surviving line only:
    // Laravel spells it `de_DE`, and an underscore is not a BCP-47 separator, so
    // `Intl.NumberFormat` and `Intl.PluralRules` do not read it as German-Germany.
    // Keeping the prop-reading line as-is would have fixed the visible half and
    // introduced the other.
    $countdownLocale = \Pushery\WireKit\Support\IcuLocale::tag($locale);

    // What the clock shows as the page loads, worked out as the script works it out when it starts:
    // the units, the sentence a screen reader reads, and whether the deadline has passed or is near.
    // The page shows the time left before the script runs and on a page that runs none; the script
    // writes over all of it when it starts, on the reader's clock.
    $start = \Pushery\WireKit\Support\CountdownStart::at(
        targetMs: $targetMs,
        units: $activeUnits,
        auto: $autoMode,
        warnSeconds: $warnSeconds,
        phrases: $unitPhrases,
        locale: $countdownLocale,
        separators: $separators,
        expiredText: $expiredLabel,
    );

    // Resolve the change-animation style. `animate` accepts a bool or one of the
    // strings 'box' / 'text' / 'none'. 'box' (the default when true) pulses the
    // whole box; 'text' flashes only the changing number; anything falsey is off.
    // Not a boolean prop despite its `true` default: it is tri-state — true,
    // off (false / 'none' / '0' / 0), or the string 'text'. It must not go
    // through BooleanProp::from(), which would collapse 'text' to true and
    // silently drop the text-only mode. The match below already handles the
    // unbound-attribute case ('false' as a string), so the Blade stringly-false
    // trap is covered here without a cast.
    $animateStyle = match (true) {
        $animate === false, $animate === 'false', $animate === 'none', $animate === '0', $animate === 0 => 'none',
        $animate === 'text' => 'text',
        default => 'box',
    };
    $animateOn = $animateStyle !== 'none';

    $baseClasses = WireKit::resolveClasses('countdown', 'base', implode(' ', [
        $variantValue === 'segments'
            // flex-wrap, because a segment carries a hard minimum width
            // (min-w-[3.5rem] per box), and a row of five units is wider than
            // a phone. Wrapping is the only adjustment that keeps the box size;
            // shrinking would make the digits unreadable.
            // The horizontal padding holds room for the component's own
            // animation: the box pulse runs through transform: scale(1.08), so
            // a 90px box grows by a little over 7px, about 3.6px per side, past
            // the row at the outermost box. Making the pulse smaller would be a
            // design change; reserving the room is not.
            ? 'inline-flex flex-wrap items-stretch justify-center gap-[var(--space-wk-sm)] px-[var(--space-wk-xs)]'
            : 'inline-flex items-baseline gap-[var(--space-wk-xs)]',
        'font-[family-name:var(--font-wk-sans)]',
        'text-[length:var(--text-wk-md)]',
        'tabular-nums',
    ]), $scope);

    // The ticking units and the copy the server writes as the page loads are drawn alike, so the
    // classes are written once for both.
    $unitsClasses = $variantValue === 'segments'
        ? 'inline-flex flex-wrap items-stretch justify-center gap-[var(--space-wk-sm)] px-[var(--space-wk-xs)]'
        : 'inline-flex items-baseline gap-[var(--space-wk-xs)]';
    $segmentBoxClasses = 'flex min-w-[3.5rem] flex-col items-center rounded-[var(--radius-wk-md)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] bg-[var(--color-wk-bg-elevated)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)]';
    $segmentValueClasses = 'text-[length:var(--text-wk-2xl)] font-[number:var(--font-wk-heading-weight)] leading-none tabular-nums';
    $segmentLabelClasses = 'mt-[var(--space-wk-xs)] text-[length:var(--text-wk-xs)] uppercase tracking-wider text-[color:var(--color-wk-text-muted)]';

    // The color of the state the page loads in, which the binding on the root takes over.
    $stateColor = match (true) {
        $start['expired'] => 'text-[color:var(--color-wk-danger-text)]',
        $start['urgent'] => 'text-[color:var(--color-wk-warning-text)]',
        default => 'text-[color:var(--color-wk-text)]',
    };
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);
    // A caller's `x-model` on this root is read in the scope around it, where the caller's names
    // are: on the root it would find this component's own names first (CallerModel).
    $attributes = \Pushery\WireKit\Support\CallerModel::aroundRoot($attributes);
@endphp

<{{ $as }} data-wk-prose-skip
    {{-- The deadline travels here rather than in `x-data`, so a render that moves it keeps the
         expression the same and sets the clock without starting the component again; the factory
         follows this attribute. --}}
    data-wk-target="{{ $targetMs }}"
    x-modelable="done"
    {{-- The clock, the unit ladder, the expiry event and the screen-reader text
         live in the factory (resources/js/components/countdown.js). Getters and
         method shorthand do not parse under Alpine's CSP build, so the object
         failed to build and the timer rendered once and then stood still. --}}
    x-data="wirekitCountdown({
        warnSeconds: {{ \Pushery\WireKit\Support\AlpinePayload::from($warnSeconds) }},
        activeUnits: {{ \Pushery\WireKit\Support\AlpinePayload::from($activeUnits) }},
        autoMode: {{ \Pushery\WireKit\Support\AlpinePayload::from($autoMode) }},
        separators: {{ \Pushery\WireKit\Support\AlpinePayload::from((bool) $separators) }},
        {{-- The application's own grouping mark for that grouping, where it gives WireKit a
             number format of its own (WireKit::formatNumbersUsing()); null leaves the locale's. --}}
        numberMarks: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\LocalizedNumber::separators()) }},
        {{-- Only the segments variant has a change animation. The inline one keeps a stable key,
             so its value updates in place instead of re-mounting on every tick. --}}
        animate: {{ \Pushery\WireKit\Support\AlpinePayload::from($animateOn && $variantValue === 'segments') }},
        animateStyle: {{ \Pushery\WireKit\Support\AlpinePayload::from($variantValue === 'segments' ? $animateStyle : 'none') }},
        expiredText: {{ \Pushery\WireKit\Support\AlpinePayload::from($expiredLabel) }},
        unitPhrases: {{ \Pushery\WireKit\Support\AlpinePayload::from((object) $unitPhrases) }},
        {{-- The APPLICATION's locale, not the browser's. A German page read on an
             English-configured machine must still pluralize German. --}}
        locale: {{ \Pushery\WireKit\Support\AlpinePayload::from($countdownLocale) }},
        static: {{ \Pushery\WireKit\Support\AlpinePayload::from($static) }},
    })"
    @unless($attributes->has('role')) role="timer" @endunless
    {{-- Only when the caller did not name it. HTML keeps the first of two identical
         attributes, and the bag renders after this line — so a caller's `aria-label` was
         parsed and then discarded, silently. Same shape, same fix, as navbar. --}}
    @unless($attributes->has('aria-label') || $attributes->has('aria-labelledby'))
    aria-label="{{ __('wirekit::Deadline') }}: {{ $humanDeadline }}"
    @endunless
    {{-- An object, so the color the server wrote for the state the page loaded in goes once the
         state changes: the string form takes off only the classes it put on itself. --}}
    :class="{ 'text-[color:var(--color-wk-danger-text)]': expired, 'text-[color:var(--color-wk-warning-text)]': urgent, 'text-[color:var(--color-wk-text)]': ! expired && ! urgent }"
    data-wk-sr-host {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$baseClasses, $stateColor])) }}
>
    @if($slot->hasActualContent())
    {{-- Headless mode: the developer's markup renders its own copy around the
         live number and owns the a11y text, while WireKit keeps the clock tick,
         resync, expiry event, and `done` state. Their Alpine directives resolve
         against this scope, so `remaining` (full breakdown + totalSeconds),
         `expired`, `urgent`, `done`, `srText`, and `expiredText` are all
         available — e.g. Resend in <span x-text="remaining.totalSeconds"></span>s.

         The example binds a property, not a template literal: Alpine's CSP build has no
         template literals, its parser answers `Unexpected token: OPERATOR`, and the binding
         is never evaluated, with nothing thrown or logged. An example in a docblock is the
         version people paste, so it is API surface: the surrounding text carries the words
         and the binding names a property. Where an interpolation is genuinely needed,
         compute it as a property on the scope and bind that.
         The default sr <time>/units are intentionally not rendered here so the
         developer's own copy is the single source of truth. --}}
    {{ $slot }}
    @else
    {{-- Machine-readable target instant + coarse remaining time for assistive
         tech and crawlers. The text is the server's until the script starts. --}}
    <time datetime="{{ $targetIso }}" class="sr-only" x-text="srText">{{ $start['spoken'] }}</time>

    {{-- Overdue state: a single label, no ticking units. Hidden from the start while the deadline
         is ahead, so a page without the script does not say it has passed. --}}
    <span aria-hidden="true" x-show="expired" x-text="expiredText" @unless($start['expired']) style="display: none" @endunless>{{ $expiredLabel }}</span>

    {{-- Live units. Decorative (aria-hidden) — the value lives in the sr <time>.
         Each unit is its own node keyed by value, so a changed value re-mounts
         and its enter transition plays (the change animation). --}}
    <template x-if="! expired">
        <span aria-hidden="true" class="{{ $unitsClasses }}">
            <template x-for="(seg, index) in computed" :key="segKey(seg)">
                @if($variantValue === 'segments')
                    {{-- The box re-mounts on each value change (segKey includes the
                         value while the change animation plays), replaying it.
                         Style 'box' → wk-countdown-pulse on the box (border +
                         accent-tint flash + scale pop). Style 'text' → the box
                         stays still and wk-countdown-text-flash flashes only the
                         number's color. Both classes are bound, not written, so they
                         leave once the factory turns calm a few seconds after the
                         countdown appears. Both are gated for prefers-reduced-motion
                         in dist/wirekit.css. --}}
                    <span class="{{ $segmentBoxClasses }}" x-bind:class="boxChangeClass">
                        <span class="{{ $segmentValueClasses }}" x-bind:class="textChangeClass" x-text="segValue(seg, index)"></span>
                        <span class="{{ $segmentLabelClasses }}" x-text="{{ \Pushery\WireKit\Support\AlpinePayload::from($unitLabels) }}[seg.unit]"></span>
                    </span>
                @else
                    <span class="tabular-nums"><span x-text="segValue(seg, index)"></span><span x-text="unitSuffix[seg.unit]"></span></span>
                @endif
            </template>
        </span>
    </template>

    {{-- The units as the page loads, for a page without the script and for the moment before it
         starts. The script hides them as it starts and draws the ticking units above in their
         place. `x-show` keeps them hidden through a Livewire render as well: the render starts the
         incoming copy with the component's state before it compares the two, so both stand hidden.
         Not drawn past the deadline, where the label above stands instead. --}}
    @unless($start['expired'])
    <span aria-hidden="true" data-wk-countdown-start x-show="false" class="{{ $unitsClasses }}">
        @foreach($start['segments'] as $segment)
            @if($variantValue === 'segments')
                <span class="{{ $segmentBoxClasses }}">
                    <span class="{{ $segmentValueClasses }}">{{ $segment['text'] }}</span>
                    <span class="{{ $segmentLabelClasses }}">{{ $unitLabels[$segment['unit']] }}</span>
                </span>
            @else
                <span class="tabular-nums"><span>{{ $segment['text'] }}</span><span>{{ \Pushery\WireKit\Support\CountdownStart::SUFFIXES[$segment['unit']] }}</span></span>
            @endif
        @endforeach
    </span>
    @endunless
    @endif

    @wirekitLast($pausable)
    {{-- The way to stop the clock (WCAG 2.2.2), drawn as the carousel draws the one that stops
         its slides: a round button whose name says what a press does, "Pause countdown" or
         "Resume countdown", rather than a pressed state, which would say the same thing twice.
         Static as well as bound, so the button has a name before Alpine runs. Its own colors,
         so the urgent and expired tints of the time leave it alone. A headless countdown that
         draws its own control reads `paused` and calls `togglePause()` instead. It goes with
         the clock at the deadline: past it there is nothing left to stop, and a button named
         for stopping the clock would offer an action that does nothing. A page made past the
         deadline draws it hidden from the start. --}}
    <button
        type="button"
        data-wk-countdown-pause
        x-on:click="togglePause()"
        aria-label="{{ __('wirekit::Pause countdown') }}"
        x-bind:aria-label="paused ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Resume countdown')) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Pause countdown')) }}"
        x-show="! expired"
        @if($start['expired']) style="display: none" @endif
        class="wk-touch-target inline-flex h-[var(--size-wk-target-min)] w-[var(--size-wk-target-min)] shrink-0 cursor-pointer items-center justify-center self-center rounded-full border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] bg-[var(--color-wk-bg-elevated)] text-[color:var(--color-wk-text)] hover:bg-[var(--color-wk-bg-hover)] focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
    >
        <svg x-show="! paused" class="h-3 w-3" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M6 5h4v14H6zM14 5h4v14h-4z" />
        </svg>
        <svg x-show="paused" x-cloak class="h-3 w-3" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M8 5v14l11-7z" />
        </svg>
    </button>
    @endwirekitLast
</{{ $as }}>