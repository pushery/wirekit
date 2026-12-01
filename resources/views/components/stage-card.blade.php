{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // Visible stage title (e.g. "In progress", "Q3 2026", "Backlog").
    'label' => null,
    // Semantic color for the intent-tinted border + body.
    // primary | success | warning | danger | info | neutral.
    'intent' => 'neutral',
    // Optional item count rendered as a pill in the header.
    'count' => null,
    // Optional 0..100 completion percentage rendered as a thin progress bar.
    'progress' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('stage-card', $attributes->getAttributes());

    // A count that is a float with no number, NAN or INF, is no count, and drawn it read as NAN or INF.
    $count = is_float($count) && ! is_finite($count) ? null : $count;

    // Validate the intent first (reported through the strictness gate, which falls back to
    // 'primary' where it does not throw), then
    // map to its color token. Mirrors stat / badge: info+primary share
    // accent, neutral uses the muted text token.
    $validIntent = match ($intent) {
        'primary', 'accent', 'success', 'warning', 'danger', 'info', 'neutral' => $intent,
        default => WireKit::validateProp('stage-card', 'intent', $intent, ['primary', 'accent', 'success', 'warning', 'danger', 'info', 'neutral']),
    };
    $intentToken = match ($validIntent) {
        'success' => 'var(--color-wk-success)',
        'warning' => 'var(--color-wk-warning)',
        'danger' => 'var(--color-wk-danger)',
        'neutral' => 'var(--color-wk-text-muted)',
        'info' => 'var(--color-wk-info-tone)',
        default => 'var(--color-wk-accent)', // primary + accent
    };

    $classes = WireKit::resolveClasses('stage-card', 'base', implode(' ', [
        'flex flex-col gap-[var(--gap-wk-md)]',
        'rounded-[var(--radius-wk-lg)]',
        'border-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border)]',
        'px-[var(--padding-wk-x-md)] py-[var(--padding-wk-x-md)]',
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    // 4-sided intent-tinted border + 6%-tinted body via inline style (overrides
    // the base neutral border + bg without a per-intent class explosion). A
    // one-sided accent stripe reads as generic dashboard chrome, so the stage cue
    // uses the balanced 4-sided tinted border. color-mix + the color tokens are
    // in the Tailwind baseline.
    $intentBorderStyle = "border-color: color-mix(in srgb, {$intentToken} 40%, var(--color-wk-border)); background-color: color-mix(in srgb, {$intentToken} 6%, var(--color-wk-bg-elevated));";

    // Clamp the optional progress to [0, 100]. A prop that holds no number shows no progress.
    $progressNumber = \Pushery\WireKit\Support\NumericProp::intOrNull($progress, 'stage-card', 'progress');
    $progressValue = $progressNumber === null ? null : max(0, min(100, $progressNumber));
@endphp

{{-- role="group" + aria-label makes a screen reader announce the stage's
     title as the purpose of the grouped items (kanban column / pipeline
     stage / roadmap quarter). --}}
<div
    {{ $attributes->merge(['style' => $intentBorderStyle])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }} data-wk-sr-host
    @if($label) @unless($attributes->has('role')) role="group" @endunless @unless($attributes->has('aria-label') || $attributes->has('aria-labelledby')) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endunless @endif
>
    @if($label || $count !== null)
        <div class="flex items-center justify-between gap-[var(--gap-wk-sm)]">
            @if($label)
                <span class="text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]">
                    {{ $label }}
                </span>
            @endif
            @wirekitLast($count !== null)
                {{-- The count is shown as a number and read with its unit, in the form its
                     number takes: "1 item", "3 items". The unit travels as hidden text beside
                     the number, because ARIA gives an element without a role no name, and a
                     screen reader reads such a span's content rather than an aria-label on it. --}}
                <span class="inline-flex items-center justify-center rounded-[var(--radius-wk-full)] bg-[var(--color-wk-bg-muted)] px-[var(--padding-wk-x-sm)] text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text-muted)] tabular-nums">
                    <span aria-hidden="true">{{ \Pushery\WireKit\Support\LocalizedNumber::count($count) }}</span>
                    <span class="sr-only">{{ \Pushery\WireKit\Support\Plural::choice('wirekit:::count items', \Pushery\WireKit\Support\NumericProp::int($count, 0, 'stage-card', 'count'), ['count' => $count]) }}</span>
                </span>
            @endwirekitLast
        </div>
    @endif

    @if($progressValue !== null)
        <x-wirekit::progress :value="$progressValue" :intent="$validIntent" size="sm" aria-label="{{ $label ? __('wirekit:::label progress', ['label' => \Pushery\WireKit\Support\SlotContent::textOf($label)]) : __('wirekit::Stage progress') }}" />
    @endif

    @wirekitLast($slot->hasActualContent())
        <div class="flex flex-col gap-[var(--gap-wk-sm)]">
            {{ $slot }}
        </div>
    @endwirekitLast
</div>
