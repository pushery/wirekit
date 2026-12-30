{{-- optimistic-ui: n/a — passthrough
     Dismissal is local; if an application persists it, that action is the developer's and the optimism belongs with it. --}}
@props([
    'variant' => config('wirekit.components.alert.variant', 'info'), // back-compat alias of `intent`
    'intent' => null,            // canonical color axis: primary | neutral | info | success | warning | danger. null → falls back to `variant`
    'title' => null,
    // The title as a heading of this level, 1 to 6: a reader moving from heading to heading finds
    // it, and the headings in the text count from it. It keeps the alert's own size and line
    // height. Null keeps the title a `div`, out of the page's outline; an unknown level is reported
    // and keeps the `div` too, rather than placing the title at a level nobody chose.
    'level' => null,
    'dismissible' => false,
    'icon' => true,
    // Optional reveal animation. Null = no animation (default).
    'animateIn' => null,
    // Shows the title and the message as a toast as well when a Livewire render adds the alert
    // where the reader does not see it, above or below the window; the alert stays where it
    // stands, and a screen reader hears it once. Needs a toast region on the page.
    'toastWhenHidden' => config('wirekit.components.alert.toast-when-hidden', false),
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $dismissible = BooleanProp::from($dismissible, false, 'alert', 'dismissible');
    $icon = BooleanProp::from($icon, true, 'alert', 'icon');
    $toastWhenHidden = BooleanProp::from($toastWhenHidden, false, 'alert', 'toastWhenHidden');

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('alert', $attributes->getAttributes());

    $animateAttr = WireKit::resolveAnimateIn($animateIn, 'alert');

    // The title's element: a heading of the level given, else the `div` it was (see `level`).
    $titleLevel = filled($level) && in_array(\Pushery\WireKit\Support\NumericProp::int($level, 0), [1, 2, 3, 4, 5, 6], true) ? \Pushery\WireKit\Support\NumericProp::int($level, 0) : null;
    if (filled($level) && $titleLevel === null) {
        WireKit::validateProp('alert', 'level', \Pushery\WireKit\Support\NumericProp::text($level), ['1', '2', '3', '4', '5', '6']);
    }
    $titleTag = $titleLevel !== null ? 'h'.$titleLevel : 'div';

    // `intent` is the canonical name for this axis — it is what button and
    // badge call the same thing, so it is what a developer moving between
    // components reaches for. Left out of the props it would land in the
    // attribute bag, ship as a stray HTML attribute and change nothing: a danger
    // alert would render as a calm info one, with no error and nothing in the
    // page to notice.
    // `variant` stays as the back-compat alias; when both are given the
    // canonical name decides, matching progress.
    $effectiveIntent = $intent ?? $variant;
    // An error has to name the prop the caller wrote. Always saying `intent`
    // would send someone who typed `variant="rainbow"` looking for a prop they
    // never used — the same wrong-signpost problem this whole fix is about,
    // pointing the other way.
    $intentPropName = $intent !== null ? 'intent' : 'variant';

    // Validate against the canonical intent set. 'primary' tints with the accent and 'info' with
    // --color-wk-info-tone, which aliases the accent until an application gives info a hue of
    // its own; 'neutral' is a quiet gray treatment for non-severity-bearing notices.
    $variantValue = match ($effectiveIntent) {
        'primary', 'neutral', 'info', 'success', 'warning', 'danger' => $effectiveIntent,
        default => WireKit::validateProp('alert', $intentPropName, $effectiveIntent, ['primary', 'neutral', 'info', 'success', 'warning', 'danger']),
    };

    // Base classes: flex layout with icon + content columns, tinted background via color-mix
    $baseClasses = WireKit::resolveClasses('alert', 'base', implode(' ', [
        // A typed token with no break point, an email address or a URL, breaks rather than running
        // out of the box. Inherited by everything inside; `break-word` leaves every min-content width
        // alone, so a table or a flex row in the content keeps the layout it had.
        '[overflow-wrap:break-word]',
        // The row wraps: where the message's longest word does not fit beside the icon, as when the
        // type grows and the alert's width does not, the message takes a line of its own under the
        // icon rather than breaking the word.
        'relative flex flex-wrap items-start gap-[var(--gap-wk-md)]',
        'px-[var(--padding-wk-x-md)]',
        'py-[var(--padding-wk-x-md)]',
        'rounded-[var(--radius-wk-md)]',
        'border-[length:var(--border-wk-width)]',
        'font-[family-name:var(--font-wk-sans)]',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);

    // Variant color tokens — controls icon color, border, and background tint
    // color-mix() produces a subtle tinted background matching the semantic color
    $variantColors = match ($variantValue) {
        'success' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-success)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-success)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-success-text)]',
        ],
        'warning' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-warning)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-warning)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-warning-text)]',
        ],
        'danger' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-danger)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-danger)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-danger-text)]',
        ],
        'primary' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-accent)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-accent)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-accent-text)]',
        ],
        'info' => [
            'border' => 'border-[color-mix(in_srgb,var(--color-wk-info-tone)_35%,var(--color-wk-border))]',
            'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-info-tone)_10%,var(--color-wk-bg-elevated))]',
            'icon' => 'text-[color:var(--color-wk-info-text)]',
        ],
        'neutral' => [
            'border' => 'border-[var(--color-wk-border)]',
            'bg' => 'bg-[var(--color-wk-bg-muted)]',
            'icon' => 'text-[color:var(--color-wk-text-muted)]',
        ],
        default => [
            'border' => 'border-[var(--color-wk-border)]',
            'bg' => 'bg-[var(--color-wk-bg-elevated)]',
            'icon' => 'text-[color:var(--color-wk-text-muted)]',
        ],
    };

    // ARIA role — "alert" for danger (assertive announcement), "status" otherwise (polite)
    $role = $variantValue === 'danger' ? 'alert' : 'status';

    // Accessible variant label for screen readers (prefix the alert content)
    $variantLabel = match ($variantValue) {
        'success' => __('wirekit::Success'),
        'warning' => __('wirekit::Warning'),
        'danger' => __('wirekit::Error'),
        'primary', 'info' => __('wirekit::Information'),
        'neutral' => __('wirekit::Notice'),
        default => __('wirekit::Notice'),
    };

    // Default inline SVG icons per variant (avoids blade-icons dependency)
    // Simple heroicons-style solid paths (`fill="currentColor"`), 20x20 viewBox
    $defaultIcon = match ($variantValue) {
        'success' => '<path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />',
        'warning' => '<path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />',
        'danger' => '<path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />',
        default => '<path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd" />', // primary, info, neutral
    };
@endphp

{{-- `data-wk-alert` and the parts marked `data-wk-alert-text` are what utils/alert-arrival.js reads
     when a Livewire render adds this alert: a polite region of the page says those words, since an
     inserted `role="status"` is not announced on its own. With `data-wk-alert-toast` it also takes
     the parts marked as title and message into a toast that says nothing, when the alert lands out
     of view. --}}
<div data-wk-alert
    @if($toastWhenHidden) data-wk-alert-toast @endif
    @if($dismissible)
        {{-- No x-cloak: starts visible (shown: true), only hides on user dismiss.
             animateIn is silently skipped on dismissible alerts to avoid
             double-x-data conflicts; wrap in <x-wirekit::reveal> instead.
             data-replayable opts the dismissed-then-empty preview into the docs
             site's replay affordance so a reader can restore the alert without a
             full page reload (inert in a developer app — no replay-button there). --}}
        x-data="wirekitDismissible()"
        x-show="shown"
        x-transition.opacity
        data-replayable="true"
    @elseif($animateAttr)
        {!! $animateAttr !!}
    @endif
    {{-- role goes through merge(), not ahead of the bag: HTML keeps the first
         occurrence of an attribute, so emitting it before the bag silently beat
         a caller-supplied role while leaving both in the markup. `data-intent`
         names the intent for a rule of the application's own. --}}
    {{-- `data-wk-tint`: a tinted alert is a surface of its own, so on a filled surface it gives
         the page's focus ring and word colors back to what it holds. A neutral or default alert
         paints a gray surface, which the stylesheet follows by its class. --}}
    @if(str_contains($variantColors['bg'], 'bg-[color-mix(')) data-wk-tint @endif
    {{ $attributes->merge(['role' => $role, 'data-intent' => $variantValue])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$baseClasses, $variantColors['border'], $variantColors['bg']])) }}
>
    {{-- Visually hidden variant prefix for screen readers ("Warning: ...") --}}
    <span class="sr-only" data-wk-alert-text>{{ $variantLabel }}:</span>

    {{-- — iconSlot named slot wins over variant-derived auto
         icon. The bool $icon prop continues to toggle the auto path off. --}}
    @php $hasIconSlot = \Pushery\WireKit\Support\SlotContent::given($iconSlot ?? null); @endphp
    @if($hasIconSlot)
        <div class="shrink-0 mt-0.5">{{ $iconSlot }}</div>
    @elseif($icon !== false)
        <div @class(['shrink-0 mt-0.5', $variantColors['icon']]) aria-hidden="true">
            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">{!! $defaultIcon !!}</svg>
        </div>
    @endif

    {{-- Body: title (optional) + message + actions (optional). `max-w-full` keeps the column's
         automatic minimum width, which is its longest word, and caps it at the row: a word that does
         not fit beside the icon takes the column under it, and a token wider than the whole alert
         still breaks inside the column rather than pushing it past the alert. --}}
    <div class="flex-1 max-w-full">
        @if($title)
            {{-- The marker stands first whatever the tag renders: prose styles a heading, and on a div it costs nothing. --}}
            <{{ $titleTag }} data-wk-prose-skip data-wk-alert-text data-wk-alert-title class="font-[number:var(--font-wk-heading-weight)] mb-0.5">{{ $title }}</{{ $titleTag }}>
        @endif
        <div class="text-[color:var(--color-wk-text-muted)]" data-wk-alert-text data-wk-alert-message>{{ $slot }}</div>
        @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($actions ?? null))
            <div class="mt-[var(--space-wk-sm)] flex flex-wrap items-center gap-[var(--gap-wk-sm)]">{{ $actions }}</div>
        @endwirekitLast
    </div>

    {{-- Dismiss button (only when dismissible) — Alpine toggles shown state --}}
    @wirekitLast($dismissible)
        <button
            type="button"
            @click="dismiss()"
            aria-label="{{ __('wirekit::Dismiss') }}"
            class="wk-touch-target shrink-0 p-[var(--space-wk-xs)] -m-1 cursor-pointer rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
        >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    @endwirekitLast
</div>
