{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // Who is typing — used for the announcement ("Ada is typing…"). Null keeps
    // it generic.
    'author' => null,
    // Side the bubble sits on, mirroring the message component's `side` prop.
    'side' => 'left',
    // Announce the typing state to assistive technology. Off by default: a
    // transcript that announces every keystroke-driven typing flicker is
    // unusable with a screen reader. Turn it on for a one-off "assistant is
    // working" row.
    'announce' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('message-typing', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $announce = BooleanProp::from($announce, false, 'message-typing', 'announce');

    // `start` and `end` name the side by the direction of the page. `left` and `right` are the same
    // two sides under their first names: the row is a flexbox, so a message on the left stands at the
    // start of a conversation that reads from the right as well.
    // The subject is validated first, so a refused value renders what the fallback `left` renders.
    $sideValue = match (WireKit::validateProp('message-typing', 'side', $side, ['left', 'right', 'start', 'end'])) {
        'right', 'end' => 'right',
        default => 'left',
    };

    $alignClass = $sideValue === 'right' ? 'flex-row-reverse' : 'flex-row';
    // Column alignment mirrors <x-wirekit::message>: the name + bubble hug the
    // same edge the typist's messages do, so the indicator reads as their next
    // message about to land.
    $columnAlign = $sideValue === 'right' ? 'items-end' : 'items-start';

    $hasAuthor = $author !== null && $author !== '';
    // The row knows only the name, so it draws what `message` draws for a sender without a
    // picture: the initials, in the color that name gets everywhere.
    $authorInitials = $hasAuthor ? \Pushery\WireKit\Support\Initials::from(\Pushery\WireKit\Support\SlotContent::textOf($author)) : null;

    $classes = WireKit::resolveClasses('message-typing', 'base', implode(' ', [
        'flex gap-[var(--space-wk-sm,0.5rem)]',
        $alignClass,
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    $announcement = $hasAuthor
        ? __('wirekit:::author is typing…', ['author' => \Pushery\WireKit\Support\SlotContent::textOf($author)])
        : __('wirekit::Typing…');
@endphp

<div
    data-wk-message-typing
    data-side="{{ $sideValue }}"
    @if($announce) role="status" aria-live="polite" @endif
    data-wk-sr-host {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    {{-- Avatar — only when we know who is typing. It keeps the indicator in the
         avatar column of the typist's own messages above it. --}}
    @if($hasAuthor)
        <div class="shrink-0">
            <x-wirekit::avatar :alt="$author" :initials="$authorInitials" from-initials size="sm" />
        </div>
    @endif

    {{-- Content column mirrors the message layout: the name sits above the bubble,
         and the bubble is indented under it — so the reader sees who is typing,
         not an anonymous set of dots floating at the thread edge. --}}
    {{-- The column is capped at 42 advances of the digit zero of the sans face, the length the
         font stylesheet declares as `--ch-wk-sans`, rather than at `42ch`: Chromium can resolve
         `ch` to 0 for a loaded web face, and the column would then have no width. --}}
    <div class="flex flex-col {{ $columnAlign }} gap-[var(--space-wk-xs,0.25rem)] min-w-0 max-w-[calc(42*var(--ch-wk-sans,1ch))]">
        @if($hasAuthor)
            <span title="{{ \Pushery\WireKit\Support\SlotContent::textOf($author) }}" class="text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)] truncate">
                {{ $author }}
            </span>
        @endif

        {{-- The bubble mirrors the message component's neutral surface so a typing
             indicator sits in a thread as if it were the next message. --}}
        <div class="flex items-center gap-[var(--space-wk-xs,0.25rem)] rounded-[var(--radius-wk-lg)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border-subtle)] bg-[var(--color-wk-bg-elevated)] text-[color:var(--color-wk-text)] px-[var(--space-wk-md,1rem)] py-[var(--space-wk-sm,0.5rem)]">
            {{-- Three dots, staggered. Decorative: the meaning is carried by the
                 visually-hidden text below, so a reduced-motion user (dots frozen)
                 loses nothing. --}}
            <span class="wk-typing-dots" aria-hidden="true">
                <span class="wk-typing-dot"></span>
                <span class="wk-typing-dot"></span>
                <span class="wk-typing-dot"></span>
            </span>
            <span class="sr-only">{{ $announcement }}</span>
        </div>
    </div>
</div>
