{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    'variant' => config('wirekit.components.callout.variant', 'info'), // back-compat alias of `intent`
    'intent' => null,            // canonical color axis: primary | neutral | info | success | warning | danger. null → falls back to `variant`
    'icon' => true,
    'bordered' => true,
    // Opt-in one-sided accent stripe (default off). The plain callout is the
    // alert-style 4-sided tinted border; a one-sided colored stripe reads as
    // generic dashboard chrome, so it is not the default. Pass `stripe` to
    // add the accent bar deliberately.
    'stripe' => false,
    // Optional reveal animation. Null = no animation (default).
    'animateIn' => null,
    // The heading, as a prop or as the `title` slot (the slot wins when both are given).
    // It was a slot only, and `title="…"` on the tag then landed on the wrapper as an HTML
    // attribute: a tooltip, with no heading drawn. `alert` takes it both ways, and so does this.
    'title' => null,
    // The title as a heading of this level, 1 to 6: a reader moving from heading to heading finds
    // it, and the headings in the text count from it. It keeps the callout's own size and line
    // height. Null keeps the title a `div`, out of the page's outline; an unknown level is reported
    // and keeps the `div` too, rather than placing the title at a level nobody chose.
    'level' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $icon = BooleanProp::from($icon, true, 'callout', 'icon');
    $bordered = BooleanProp::from($bordered, true, 'callout', 'bordered');
    $stripe = BooleanProp::from($stripe, false, 'callout', 'stripe');

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('callout', $attributes->getAttributes());

    $animateAttr = WireKit::resolveAnimateIn($animateIn, 'callout');

    // The title's element: a heading of the level given, else the `div` it was (see `level`).
    $titleLevel = filled($level) && in_array(\Pushery\WireKit\Support\NumericProp::int($level, 0), [1, 2, 3, 4, 5, 6], true) ? \Pushery\WireKit\Support\NumericProp::int($level, 0) : null;
    if (filled($level) && $titleLevel === null) {
        WireKit::validateProp('callout', 'level', \Pushery\WireKit\Support\NumericProp::text($level), ['1', '2', '3', '4', '5', '6']);
    }
    $titleTag = $titleLevel !== null ? 'h'.$titleLevel : 'div';

    // `intent` is the canonical name for this axis; `variant` is the
    // back-compat alias. When both are given the canonical one decides.
    $effectiveIntent = $intent ?? $variant;
    // The error names the prop the caller wrote, not the canonical one.
    $intentPropName = $intent !== null ? 'intent' : 'variant';

    // Validate against the canonical intent set. 'primary' uses the accent and 'info'
    // --color-wk-info-tone, which aliases the accent until an application gives info a hue of
    // its own.
    $variantValue = match ($effectiveIntent) {
        'primary', 'neutral', 'info', 'success', 'warning', 'danger' => $effectiveIntent,
        default => WireKit::validateProp('callout', $intentPropName, $effectiveIntent, ['primary', 'neutral', 'info', 'success', 'warning', 'danger']),
    };

    // Callout draws the same box as Alert: the same padding, radius and tints, so a page that shows
    // both shows one kind of notice. The two differ in what they say to a screen reader: a callout
    // stands with the page and is never announced. It is persistent (no dismiss), supports
    // title+body+action slots. With bordered=false the tinted background carries the
    // surface; pass `stripe` to add an opt-in one-sided accent bar.
    $baseClasses = WireKit::resolveClasses('callout', 'base', implode(' ', [
        // A typed token with no break point, an email address or a URL, breaks rather than running
        // out of the box. Inherited by everything inside; `break-word` leaves every min-content width
        // alone, so a table or a flex row in the content keeps the layout it had.
        '[overflow-wrap:break-word]',
        // The row wraps: where the message's longest word does not fit beside the icon, as when the
        // type grows and the callout's width does not, the message takes a line of its own under
        // the icon rather than breaking the word.
        'relative flex flex-wrap items-start gap-[var(--gap-wk-md)]',
        'px-[var(--padding-wk-x-md)]',
        'py-[var(--padding-wk-x-md)]',
        'rounded-[var(--radius-wk-md)]',
        $bordered ? 'border-[length:var(--border-wk-width)]' : 'border-0',
        'font-[family-name:var(--font-wk-sans)]',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);

    // The tints of Alert, intent by intent: the fill mixes 10% of the intent into the elevated
    // surface, the border 35% into the border color.
    $variantColors = match ($variantValue) {
        'success' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-success)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-success)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-success-text)]',
            'stripe' => 'bg-[var(--color-wk-success)]',
        ],
        'warning' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-warning)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-warning)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-warning-text)]',
            'stripe' => 'bg-[var(--color-wk-warning)]',
        ],
        'danger' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-danger)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-danger)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-danger-text)]',
            'stripe' => 'bg-[var(--color-wk-danger)]',
        ],
        'neutral' => [
            'border' => 'border-[var(--color-wk-border)]',
            'bg' => 'bg-[var(--color-wk-bg-muted)]',
            'icon' => 'text-[color:var(--color-wk-text-muted)]',
            'stripe' => 'bg-[var(--color-wk-text-muted)]',
        ],
        'info' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-info-tone)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-info-tone)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-info-text)]',
            'stripe' => 'bg-[var(--color-wk-info-tone)]',
        ],
        default => [ // primary
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-accent)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-accent)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-accent-text)]',
            'stripe' => 'bg-[var(--color-wk-accent)]',
        ],
    };

    // Default inline SVG icons per variant (reused from Alert)
    $defaultIcon = match ($variantValue) {
        'success' => '<path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />',
        'warning' => '<path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />',
        'danger' => '<path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />',
        'neutral' => '<path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd" />',
        default => '<path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd" />',
    };
@endphp

{{-- Callout: persistent inline notice for documentation-style content.
     The same box as Alert; opt-in one-sided accent stripe via `stripe`.

     A plain <div>, and the two roles it deliberately does not take:

     Not an <aside>: an <aside> is a landmark — role="complementary" — and a page already has
     one, the shell's own sidebar. A callout as an aside would put two same-role landmarks on
     the page with no distinguishing name, which axe fails, and the violation it reports points
     at the sidebar, so the first place anyone looks is the wrong one. `complementary` is reserved
     for a self-contained section significant to the page; a note in the flow of the text is
     neither.

     It is also not role="status" or role="alert". Both are live regions. This component is persistent content that is already present when the
     page loads, so a live region announces nothing at load — and then announces the entire
     callout every time Livewire re-renders the element, though nothing about it changed.
     That trades a landmark warning for spurious speech, which is the worse defect.
     Something that genuinely arrives and demands attention is what <x-wirekit::alert> is.

     So: no landmark, no live region. The heading and the text are read in document order,
     the icon is aria-hidden, and the intent is carried by the words rather than by a role
     a screen reader would have to interrupt for. --}}
<div {{ $attributes->merge(['data-intent' => $variantValue])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$baseClasses, $variantColors['border'], $variantColors['bg'], 'overflow-hidden'])) }} @if($animateAttr) {!! $animateAttr !!} @endif @if(str_contains($variantColors['bg'], 'bg-[color-mix(')) data-wk-tint @endif>
    @if($stripe)
        {{-- Opt-in accent stripe: a one-sided colored bar, off by default. The
             plain callout is the alert-style 4-sided tinted border; the bar is
             added only when `stripe` is set deliberately. --}}
        <div class="absolute start-0 top-0 bottom-0 w-1 rounded-s-[var(--radius-wk-md)] {{ $variantColors['stripe'] }}" aria-hidden="true"></div>
    @endif

    {{-- Variant icon —: iconSlot named slot wins over the
         variant-derived auto icon. The bool $icon prop continues to toggle
         the auto-icon path off when explicitly set false. --}}
    @php $hasIconSlot = \Pushery\WireKit\Support\SlotContent::given($iconSlot ?? null); @endphp
    @if($hasIconSlot)
        <div class="shrink-0 mt-0.5">{{ $iconSlot }}</div>
    @elseif($icon !== false)
        <div @class(['shrink-0 mt-0.5', $variantColors['icon']]) aria-hidden="true">
            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">{!! $defaultIcon !!}</svg>
        </div>
    @endif

    {{-- Body: title (named slot) + message (default slot) + actions (named slot). `max-w-full` keeps
         the column's automatic minimum width, which is its longest word, and caps it at the row: a
         word that does not fit beside the icon takes the column under it, and a token wider than the
         whole callout still breaks inside the column rather than pushing it past the callout. --}}
    <div class="flex-1 max-w-full">
        {{-- A slot is asked for its actual content, because the markers Livewire writes
             around an `@if` inside it are not a heading; a prop is a string. --}}
        @if($title instanceof \Illuminate\View\ComponentSlot ? $title->hasActualContent() : filled($title))
            {{-- The marker stands first whatever the tag renders: prose styles a heading, and on a div it costs nothing. --}}
            <{{ $titleTag }} data-wk-prose-skip class="font-[number:var(--font-wk-heading-weight)] mb-[var(--space-wk-xs)] text-[color:var(--color-wk-text)]">{{ $title }}</{{ $titleTag }}>
        @endif
        <div class="text-[color:var(--color-wk-text-muted)]">{{ $slot }}</div>
        @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($actions ?? null))
            {{-- flex-wrap so a callout with two buttons (or a long single
                 button label) wraps to a second row on a phone instead of
                 overflowing the callout body. --}}
            <div class="mt-3 flex flex-wrap items-center gap-[var(--gap-wk-sm)]">{{ $actions }}</div>
        @endwirekitLast
    </div>
</div>
