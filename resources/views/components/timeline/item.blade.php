{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
{{-- Why `datetime` is a separate prop, and why the element changes without it.

     HTML is explicit about this: a `<time>` without a `datetime` attribute must have text
     content that is itself a valid datetime string. Every call site in this repository passes
     a human phrase — "2 hours ago", "Just now", "10 min ago" — so the element was invalid in
     every single usage, and an invalid `<time>` conveys nothing to anything reading the page.

     The sibling components that emit `<time>` derive the attribute from the instant they are
     handed (`countdown`, `message`, `review`, `date-separator`). This one mostly cannot: its
     `time` is display copy, and a phrase like "Just now" has no machine value to derive. A date
     object handed as `time` is the exception, and it supplies both.

     So the attribute arrives on its own, and the element follows it. With a machine-readable
     value the item renders `<time datetime="…">` like its siblings; without one it renders a
     `<span>`, which is what the phrase actually is. No stylesheet in this package targets the
     element, so the two render identically. --}}
@props([
    'time' => null,
    'datetime' => null,
    'icon' => null,
    'variant' => 'default', // back-compat alias of `intent`
    'intent' => null,       // canonical color axis: default | success | warning | danger. null → falls back to `variant`
    // The event's headline, as a prop or as the `title` slot; the slot wins when both are given.
    'title' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('timeline.item', $attributes->getAttributes());

    use Pushery\WireKit\WireKit;

    // Each timeline item: vertical connector line + dot/icon + content area.
    // The connector line is its own `<div>` below the dot.
    $classes = WireKit::resolveClasses('timeline.item', 'base', implode(' ', [
        'relative',
        'flex',
        'gap-[var(--padding-wk-x-md)]',
    ]), $scope);

    // `intent` is the canonical name for this axis; `variant` is the
    // back-compat alias. When both are given the canonical one decides.
    $effectiveIntent = $intent ?? $variant;

    // An empty value is `default` without a word. Any other value outside the four is reported
    // under the name the caller wrote and renders `default`, an entry with no outcome.
    $intentPropName = $intent !== null ? 'intent' : 'variant';
    $effectiveIntent = $effectiveIntent === null || $effectiveIntent === ''
        ? 'default'
        : WireKit::validateProp('timeline.item', $intentPropName, \Pushery\WireKit\Support\NumericProp::text($effectiveIntent), ['default', 'success', 'warning', 'danger']);

    // Dot color per intent — matches component color tokens
    $dotColor = match ($effectiveIntent) {
        'success' => 'var(--color-wk-success-text)',
        'warning' => 'var(--color-wk-warning-text)',
        'danger' => 'var(--color-wk-danger-text)',
        default => 'var(--color-wk-accent-text)',
    };

    // The spoken outcome, for every intent that has one.
    //
    // The dot is the only thing that changes between a deployment that succeeded
    // and a pipeline that failed, and the dot is `aria-hidden` — so without this
    // the difference would not reach a screen reader at all. A sighted reader who
    // cannot separate the red from the green reads it in the title, which the
    // documentation asks to read correctly with the color removed (WCAG 1.4.1).
    //
    // Same wording as alert's variant label, deliberately: an item whose outcome
    // is a failure should be announced with the word a developer already read on
    // the alert that reported it.
    //
    // `default` yields null and emits nothing. A plain entry signals no outcome,
    // and announcing one on every row of a long log is the noise that teaches a
    // reader to skip past the row that matters.
    $intentLabel = match ($effectiveIntent) {
        'success' => __('wirekit::Success'),
        'warning' => __('wirekit::Warning'),
        'danger' => __('wirekit::Error'),
        default => null,
    };

    // A date object as the row's time is written as the page's language writes a day with a time
    // of day, and it is the row's machine-readable value too when `datetime` names none. Echoed as
    // it is, a Carbon reads `2026-10-25 12:00:00` in no language, and PHP's own `DateTime` has no
    // string form at all.
    if ($time instanceof \DateTimeInterface) {
        if (blank($datetime)) {
            $datetime = $time;
        }

        $time = \Pushery\WireKit\Support\LocalizedDate::bySkeleton(\Carbon\CarbonImmutable::instance($time), 'yMMMdjmm', 'M j, Y, g:i A');
    }

    // The value of `datetime`, as HTML reads the attribute (Support\MachineTime): a date object or
    // a timestamp with its offset, a string of the attribute's grammar as it stands, and nothing
    // for a text that names no time, which is reported.
    $machineTime = \Pushery\WireKit\Support\MachineTime::attribute($datetime, 'timeline.item');
@endphp

<li data-wk-prose-skip {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}>
    {{-- Vertical connector line + dot indicator.
         Uses inline styles for flex layout to ensure reliable rendering. --}}
    <div style="position: relative; display: flex; flex-direction: column; align-items: center;">
        {{-- Dot or icon indicator --}}
        <div
            style="z-index: 10; display: flex; height: var(--size-wk-xs, 1.5rem); width: var(--size-wk-xs, 1.5rem); flex-shrink: 0; align-items: center; justify-content: center; border-radius: 9999px; background: {{ $dotColor }};"
            aria-hidden="true"
        >
            @wirekitLast($icon)
                <x-wirekit::icon :name="$icon" size="xs" class="text-[color:var(--color-wk-bg)]" />
            @else
                {{-- Default inner dot --}}
                <div style="height: 0.5rem; width: 0.5rem; border-radius: 9999px; background: var(--color-wk-bg);"></div>
            @endwirekitLast
        </div>

        {{-- Vertical connector line — solid line between items.
             Hidden on the last item so the timeline ends cleanly. --}}
        <div
            style="flex-grow: 1; width: 1px; background: var(--color-wk-border);"
            class="[li:last-child_&]:hidden"
            aria-hidden="true"
        ></div>
    </div>

    {{-- Content area: title slot, time, and body text.
         Bottom padding creates visual spacing between items while
         keeping the connector line continuous (no margin gaps).
         Padding is applied via dist/wirekit.css using the
         `data-wk-timeline-item-content` selector rather than an inline
         style, which would beat any class removing the padding from the
         last item. The CSS rule uses `:has()` to match both the normal
         last item and the one `after="true"` moves to
         `:nth-last-child(2)`. --}}
    <div data-wk-timeline-item-content>
        {{-- Ahead of the title, so the outcome is heard as a prefix to the event
             rather than trailing after the body text. --}}
        @if($intentLabel !== null)
            <span class="sr-only">{{ __('wirekit::Status: :status', ['status' => $intentLabel]) }}</span>
        @endif

        @if($title instanceof \Illuminate\View\ComponentSlot ? $title->hasActualContent() : filled($title))
            <div class="text-[length:var(--text-wk-md)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]">
                {{ $title }}
            </div>
        @endif

        @if($time)
            @php
                // One class list, two elements — so the branch below cannot drift into two
                // different sizes for the same row.
                $timeClasses = 'text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]';
            @endphp

            @if($machineTime !== null)
                <time datetime="{{ $machineTime }}" class="{{ $timeClasses }}">{{ $time }}</time>
            @else
                <span class="{{ $timeClasses }}">{{ $time }}</span>
            @endif
        @endif

        @wirekitLast($slot->hasActualContent())
            <div style="margin-top: 0.25rem;" class="text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text)]">
                {{ $slot }}
            </div>
        @endwirekitLast
    </div>
</li>
