{{-- optimistic-ui: n/a — client-only
     A chat message. The control it renders is the tooltip on its status, whose state is
     visibility, and the actions a developer adds arrive through its slots. --}}
@props([
    'author' => [],
    'timestamp' => null,
    'side' => 'left',
    'intent' => 'neutral',
    'edited' => false,
    // Delivery ladder for an outgoing message: sending | sent | delivered |
    // read | failed. Null (default) renders nothing — most threads only track
    // status on the messages the current user sent.
    'status' => null,
    // When the status was reached (Carbon|string). Given → the status glyph
    // carries a tooltip and its accessible text reads "Read at 9:15 AM" instead
    // of just "Read". Formatted with the same locale-aware short time as the
    // message timestamp (or `timeFormat`).
    'statusTime' => null,
    // How the actions slot is revealed. 'hover' (default) shows it on hover or
    // keyboard focus; 'always' keeps it visible — the accessible path for touch
    // (no hover) and for surfaces where the actions should always be reachable.
    'actionsReveal' => config('wirekit.components.message.actions-reveal', 'hover'),
    // Carbon format string for the timestamp. Null (default) renders the
    // locale-aware short time, the `LT` format with the word the language puts
    // after the hour — "9:15 PM" for en, "21:15 Uhr" for de. Pass an explicit
    // format (e.g. 'H:i') to override.
    'timeFormat' => null,
    // The zone the timestamp and the status time are written in for the reader, a name such as
    // "Europe/Berlin". Null → the zone of the value given.
    'timezone' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\Moment;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('message', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $edited = BooleanProp::from($edited, false, 'message', 'edited');

    // `start` and `end` name the side by the direction of the page. `left` and `right` are the same
    // two sides under their first names: the row is a flexbox, so a message on the left stands at the
    // start of a conversation that reads from the right as well.
    // The subject is validated first, so a refused value renders what the fallback `left` renders.
    $sideValue = match (WireKit::validateProp('message', 'side', $side, ['left', 'right', 'start', 'end'])) {
        'right', 'end' => 'right',
        default => 'left',
    };

    // 'primary' aligns the intent enum with <x-wirekit::button> and the
    // canonical VariantResolver::INTENTS set. Visually equivalent to 'info'
    // on message bubbles (both tint with --color-wk-accent) — pick whichever
    // expresses your intent semantically.
    $intentValue = match ($intent) {
        'neutral', 'primary', 'info', 'success', 'warning', 'danger' => $intent,
        default => WireKit::validateProp('message', 'intent', $intent, ['neutral', 'primary', 'info', 'success', 'warning', 'danger']),
    };

    // Actions reveal. 'hover' reveals on hover, on keyboard focus (focus-within), and on
    // a coarse pointer. A phone has no hover, and `focus-within` needs the user to first
    // tap a control they cannot see, so without the coarse-pointer arm every message's
    // action slot would sit at opacity 0 on a phone with no discoverable way to reveal
    // it. `inline-edit` uses the same media query for the same reason. 'always' still
    // exists for a surface that wants the actions permanently visible on every pointer
    // type.
    $actionsRevealValue = match ($actionsReveal) {
        'hover', 'always' => $actionsReveal,
        default => WireKit::validateProp('message', 'actionsReveal', $actionsReveal, ['hover', 'always']),
    };
    $actionsRevealClasses = $actionsRevealValue === 'always'
        ? ''
        : 'opacity-0 focus-within:opacity-100 group-hover:opacity-100 [@media(pointer:coarse)]:opacity-100 [[data-wk-touch]_&]:opacity-100 transition-opacity duration-[var(--transition-wk-duration)]';

    // Parse author data. A Collection or a model is read as the record it holds: cast to a
    // string it would be its JSON, and every attribute of it would be written into the name.
    $author = \Pushery\WireKit\Support\ListProp::from($author);
    $authorName = is_array($author) ? ($author['name'] ?? '') : \Pushery\WireKit\Support\SlotContent::textOf($author);
    $authorAvatar = is_array($author) ? ($author['avatar'] ?? null) : null;
    // An empty picture address, `false` or one of white space is no picture (Support\UrlProp::source()).
    $authorAvatar = is_string($authorAvatar) || $authorAvatar instanceof \Stringable || is_bool($authorAvatar) ? \Pushery\WireKit\Support\UrlProp::source($authorAvatar) : null;
    $authorRole = is_array($author) ? ($author['role'] ?? null) : null;
    // Without a picture the avatar shows the sender's initials; without those it would fall back
    // to the silhouette, and every sender who has no picture would look the same. `initials` in
    // the record replaces the pair derived from the name, for a name whose first letters are not
    // how its owner is known.
    $authorInitials = (is_array($author) ? ($author['initials'] ?? null) : null)
        ?? \Pushery\WireKit\Support\Initials::from($authorName);

    // Format timestamp
    // A date object of any class is read as the instant it holds (Support\Moment), and written in
    // the reader's zone when `timezone` names one. A string that names no date is reported and
    // shows no time, as a missing one does.
    $carbonTimestamp = Moment::of($timestamp, component: 'message', prop: 'timestamp');
    $formattedTime = '';
    if ($carbonTimestamp !== null) {
        $carbonTimestamp = Moment::in($carbonTimestamp, $timezone, 'message');
        // Locale-aware short time by default (the `LT` format of the Carbon locale, with the
        // word the language puts after the hour): "9:15 PM" for en, "21:15 Uhr" for de. An
        // explicit timeFormat overrides with a raw Carbon format string.
        $formattedTime = $timeFormat !== null
            ? $carbonTimestamp->format($timeFormat)
            : Moment::clock($carbonTimestamp, 'LT');
    }

    // Alignment
    $alignClass = $sideValue === 'right' ? 'flex-row-reverse' : 'flex-row';
    $textAlign = $sideValue === 'right' ? 'items-end' : 'items-start';

    // Bubble background + border based on side and intent.
    // 'primary' tints with --color-wk-accent and 'info' with --color-wk-info-tone, which
    // aliases the accent until an application gives info a hue of its own.
    // Non-neutral intents tint both the background and the border (mirrors the
    // callout palette) so a system message reads as a colored callout rather
    // than a tinted bubble inside a generic gray frame.
    $bubbleClasses = match (true) {
        $intentValue !== 'neutral' => match ($intentValue) {
            'primary' => 'bg-[color-mix(in_srgb,var(--color-wk-accent)_8%,var(--color-wk-bg-elevated))] border-[color-mix(in_srgb,var(--color-wk-accent)_40%,var(--color-wk-border))]',
            'info' => 'bg-[color-mix(in_srgb,var(--color-wk-info-tone)_8%,var(--color-wk-bg-elevated))] border-[color-mix(in_srgb,var(--color-wk-info-tone)_40%,var(--color-wk-border))]',
            'success' => 'bg-[color-mix(in_srgb,var(--color-wk-success)_8%,var(--color-wk-bg-elevated))] border-[color-mix(in_srgb,var(--color-wk-success)_40%,var(--color-wk-border))]',
            'warning' => 'bg-[color-mix(in_srgb,var(--color-wk-warning)_8%,var(--color-wk-bg-elevated))] border-[color-mix(in_srgb,var(--color-wk-warning)_40%,var(--color-wk-border))]',
            'danger' => 'bg-[color-mix(in_srgb,var(--color-wk-danger)_8%,var(--color-wk-bg-elevated))] border-[color-mix(in_srgb,var(--color-wk-danger)_40%,var(--color-wk-border))]',
        },
        $sideValue === 'right' => 'bg-[color-mix(in_srgb,var(--color-wk-accent)_10%,var(--color-wk-bg-elevated))] border-[var(--color-wk-border-subtle)]',
        default => 'bg-[var(--color-wk-bg-elevated)] border-[var(--color-wk-border-subtle)]',
    };

    $baseClasses = WireKit::resolveClasses('message', 'base', implode(' ', [
        // A typed token with no break point, an email address or a URL, breaks rather than running
        // out of the box. Inherited by everything inside; `break-word` leaves every min-content width
        // alone, so a table or a flex row in the content keeps the layout it had.
        '[overflow-wrap:break-word]',
        // `group` enables the actions reveal on hover/focus of the whole message
        // (without it, `group-hover` has no group ancestor and the actions never
        // appear).
        'group',
        'flex gap-[var(--space-wk-sm,0.5rem)]',
        $alignClass,
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    // Delivery status. Each rung carries its own text — the color and glyph are
    // support, never the only signal (WCAG 1.4.1). `failed` shows its text
    // visibly because it needs the user to act; the rest are visually a glyph
    // and announce their wording to assistive technology.
    $statusValue = ($status === null || $status === '')
        ? null
        : (in_array($status, ['sending', 'sent', 'delivered', 'read', 'failed'], true)
            ? $status
            : WireKit::validateProp('message', 'status', $status, ['sending', 'sent', 'delivered', 'read', 'failed']));

    $statusText = match ($statusValue) {
        'sending' => __('wirekit::Sending'),
        'sent' => __('wirekit::Sent'),
        'delivered' => __('wirekit::Delivered'),
        'read' => __('wirekit::Read'),
        'failed' => __('wirekit::Failed to send'),
        default => null,
    };

    $statusIcon = match ($statusValue) {
        'sending' => 'refresh',
        'sent', 'delivered', 'read' => 'check',
        'failed' => 'danger',
        default => null,
    };

    // The delivery convention every messaging client shares: one check = sent to
    // the server, two checks = delivered to the recipient, two accent checks =
    // read. delivered + read render the double-check glyph; the rung color
    // ($statusClass) is what separates read (accent) from delivered (muted).
    // sent keeps the single check.
    $statusDouble = in_array($statusValue, ['delivered', 'read'], true);

    $statusClass = match ($statusValue) {
        'sending', 'sent' => 'text-[color:var(--color-wk-text-subtle)]',
        'delivered' => 'text-[color:var(--color-wk-text-muted)]',
        'read' => 'text-[color:var(--color-wk-accent-text)]',
        'failed' => 'text-[color:var(--color-wk-danger-text)]',
        default => '',
    };

    // Status time. When given, the glyph's accessible text and tooltip read
    // "Read at 9:15 AM" — the when behind the rung. Same locale-aware format as
    // the message timestamp; an explicit timeFormat overrides.
    $statusTimeText = '';
    $statusRead = $statusValue !== null ? Moment::of($statusTime, component: 'message', prop: 'statusTime') : null;
    if ($statusRead !== null) {
        $statusCarbon = Moment::in($statusRead, $timezone, 'message');
        $statusTimeText = $timeFormat !== null
            ? $statusCarbon->format($timeFormat)
            : Moment::clock($statusCarbon, 'LT');
    }
    $statusHasTime = $statusTimeText !== '';
    // "Read at 9:15 AM" when a time is present, else just "Read".
    $statusFullText = $statusHasTime && $statusText !== null
        ? $statusText.' '.__('wirekit::at').' '.$statusTimeText
        : $statusText;

    // Stable across re-renders. With a $timestamp the hash is deterministic; without one a
    // `uniqid()` would make it fresh on every render — and a message list is typically
    // inside a polled thread, so that is the common path rather than the rare one.
    // `aria-labelledby` and the header's id would then name different things every tick,
    // both well-formed, and the article would lose its accessible name. Two messages from
    // the same sender at the same time are told apart by DomId: the first keeps the hash and the
    // second gets `-2`, so each article is named by its own header. A date object is read as
    // `Y-m-d H:i:s`, the text a Carbon date writes of itself: a `DateTime` has no text of its own.
    $messageId = \Pushery\WireKit\Support\DomId::unique(
        $timestamp !== null
            ? 'message-'.md5($authorName.($timestamp instanceof \DateTimeInterface ? $timestamp->format('Y-m-d H:i:s') : $timestamp))
            : null,
        'message-'
    );
@endphp

{{-- The three `data-wk-message-*` markers are how `x-wirekit::message-group` reaches in: a
     run of messages from one sender prints the avatar and the name once, and the stylesheet
     silences the repeats and rounds the stack's inner corners. They are attributes rather
     than classes so a caller's own class list cannot collide with them, and they render
     unconditionally — a marker that appears only inside a group would make the group's
     stylesheet depend on a state the markup does not carry. --}}
<article
    @unless($attributes->has('role')) role="article" @endunless
    data-wk-message
    @unless($attributes->has('aria-label') || $attributes->has('aria-labelledby')) aria-labelledby="{{ $messageId }}-header" @endunless
    data-wk-sr-host {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$baseClasses])) }}
>
    {{-- Avatar --}}
    @if($authorAvatar || $authorName)
        <div data-wk-message-avatar class="shrink-0">
            <x-wirekit::avatar
                :src="$authorAvatar"
                :alt="$authorName"
                :initials="$authorInitials"
                from-initials
                size="sm"
            />
        </div>
    @endif

    {{-- Message content --}}
    {{-- The column is capped at 42 advances of the digit zero of the sans face, the length the
         font stylesheet declares as `--ch-wk-sans`, rather than at `42ch`: Chromium can resolve
         `ch` to 0 for a loaded web face, and the column would then have no width. --}}
    <div class="flex flex-col {{ $textAlign }} gap-[var(--space-wk-xs,0.25rem)] min-w-0 max-w-[calc(42*var(--ch-wk-sans,1ch))]">
        {{-- Header: name + timestamp --}}
        <span id="{{ $messageId }}-header" class="flex items-center gap-[var(--space-wk-sm,0.5rem)] text-[length:var(--text-wk-sm)]">
            {{-- A name too long for the line is cut, and `title` shows it whole, as the head of a
                 message group shows its sender. Not the tooltip of a cut text: in a group this name
                 is visually hidden, and that tooltip would give it a tab stop nobody can see. --}}
            <span data-wk-message-author @if(filled($authorName)) title="{{ $authorName }}" @endif class="font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)] truncate">
                {{ $authorName }}
            </span>
            @if($authorRole)
                <x-wirekit::badge size="sm" intent="neutral">{{ $authorRole }}</x-wirekit::badge>
            @endif
            @if($carbonTimestamp)
                <time
                    datetime="{{ $carbonTimestamp->toIso8601String() }}"
                    class="text-[color:var(--color-wk-text-muted)] whitespace-nowrap"
                >
                    {{ $formattedTime }}
                </time>
            @endif
            @wirekitLast($edited)
                <span class="text-[color:var(--color-wk-text-muted)] italic">{{ __('wirekit::(edited)') }}</span>
            @endwirekitLast
        </span>

        {{-- Body bubble — border color comes from $bubbleClasses (intent-tinted for
             non-neutral, neutral border for plain chat bubbles). `max-w-full`: in a column aligned
             to one side the bubble is as wide as its content, so a URL with no break point would
             widen it past the column; capped, the inherited `break-word` breaks it. --}}
        <div data-wk-message-bubble class="{{ $bubbleClasses }} max-w-full rounded-[var(--radius-wk-lg)] px-[var(--space-wk-md,1rem)] py-[var(--space-wk-sm,0.5rem)] text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text)] border-[length:var(--border-wk-width)]" @if(str_contains($bubbleClasses, 'bg-[color-mix(')) data-wk-tint @endif>
            {{ $slot }}
        </div>

        {{-- Delivery status. Glyph + color are support; the wording is always
             present (visible for `failed`, announced otherwise), so the rung is
             never conveyed by color alone. --}}
        @if($statusValue)
            {{-- The glyph. Double-check ✓✓ (delivered / read) is inline, not via
                 the icon preset: the default heroicons set has no double-check
                 glyph, and the rung must render regardless of which preset the
                 developer installed. Decorative — the wording beside it carries
                 the meaning; currentColor inherits the rung color. --}}
            @php
                $statusGlyph = $statusDouble
                    ? '<svg data-wk-check-double xmlns="http://www.w3.org/2000/svg" viewBox="0 0 18 15" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" class="'.e(\Pushery\WireKit\Support\CompactClasses::map('h-3 w-auto shrink-0')).'" aria-hidden="true"><path d="M1 8.2 4.4 11.6 10.8 4.2" /><path d="M7 8.2 10.4 11.6 16.8 4.2" /></svg>'
                    : null;
            @endphp
            @if($statusHasTime)
                {{-- With a status time, the glyph gets a tooltip ("Read at 9:15
                     AM"). The time is also in the sr-only / visible text, so
                     assistive technology gets it without the (mouse-only) hover —
                     the tooltip is pure visual enhancement, no keyboard trap. --}}
                <x-wirekit::tooltip :text="$statusFullText" :placement="$sideValue === 'right' ? 'left' : 'right'">
                    <span
                        data-wk-message-status
                        data-status="{{ $statusValue }}"
                        class="flex items-center gap-[var(--space-wk-xs,0.25rem)] text-[length:var(--text-wk-xs)] {{ $statusClass }}"
                    >
                        @if($statusGlyph){!! $statusGlyph !!}@else<x-wirekit::icon :name="$statusIcon" size="xs" aria-hidden="true" />@endif
                        @wirekitLast($statusValue === 'failed')
                            <span>{{ $statusFullText }}</span>
                        @else
                            <span class="sr-only">{{ $statusFullText }}</span>
                        @endwirekitLast
                    </span>
                </x-wirekit::tooltip>
            @else
                <span
                    data-wk-message-status
                    data-status="{{ $statusValue }}"
                    class="flex items-center gap-[var(--space-wk-xs,0.25rem)] text-[length:var(--text-wk-xs)] {{ $statusClass }}"
                >
                    @if($statusGlyph){!! $statusGlyph !!}@else<x-wirekit::icon :name="$statusIcon" size="xs" aria-hidden="true" />@endif
                    @wirekitLast($statusValue === 'failed')
                        <span>{{ $statusText }}</span>
                    @else
                        <span class="sr-only">{{ $statusText }}</span>
                    @endwirekitLast
                </span>
            @endif
        @endif

        {{-- Reactions slot --}}
        @if(\Pushery\WireKit\Support\SlotContent::given($reactions ?? null))
            <div class="flex flex-wrap gap-[var(--gap-wk-xs)] mt-[var(--space-wk-xs,0.25rem)]">
                {{ $reactions }}
            </div>
        @endif

        {{-- Attachments slot --}}
        @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($attachments ?? null))
            <div class="flex flex-wrap gap-[var(--space-wk-sm,0.5rem)] mt-[var(--space-wk-xs,0.25rem)]">
                {{ $attachments }}
            </div>
        @endwirekitLast
    </div>

    {{-- Actions slot (dropdown menu). Revealed on hover or keyboard focus by
         default; actions-reveal="always" keeps it visible (touch surfaces). --}}
    @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($actions ?? null))
        <div class="shrink-0 {{ $actionsRevealClasses }}">
            {{ $actions }}
        </div>
    @endwirekitLast
</article>
