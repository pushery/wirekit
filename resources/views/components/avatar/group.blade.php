{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // Optional overflow counter. When set, a trailing "+N" chip is rendered
    // after the avatars (e.g. show 3 avatars + `:remaining="7"` → "+7"). The
    // developer controls how many avatars they place in the slot.
    'remaining' => null,
    // Sizes the overflow chip to match the avatars in the slot — set it to the
    // same size you pass to those avatars.
    'size' => config('wirekit.components.avatar.size', 'md'),
    // Accessible name for the group as a whole (e.g. "5 collaborators"). The
    // individual avatars keep their own alt text.
    'label' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('avatar.group', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('avatar.group', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'xs', 'sm', 'lg', 'xl']);

    use Pushery\WireKit\WireKit;

    // Overlap + ring live in the .wk-avatar-group CSS class (dist/wirekit.css):
    // logical negative margin (RTL-safe) + a surface-color ring around each disc.
    // `data-size` lets the class overlap the smallest discs less.
    $groupClasses = WireKit::resolveClasses('avatar.group', 'base', 'wk-avatar-group', $scope);

    // Counter chip mirrors the avatar size dims + circle shape so it sits flush
    // in the stack, and grows with its count as an avatar grows with its initials
    // (avatar.blade.php). Literal class strings per size for the Tailwind scanner.
    $chipSize = match ($size) {
        'xs' => 'w-[max(var(--size-wk-xs),2lh)] h-[max(var(--size-wk-xs),2lh)] text-[length:var(--text-wk-2xs)] leading-none',
        'sm' => 'w-[max(var(--size-wk-sm),2lh)] h-[max(var(--size-wk-sm),2lh)] text-[length:var(--text-wk-sm)] leading-none',
        'lg' => 'w-[max(var(--size-wk-lg),2lh)] h-[max(var(--size-wk-lg),2lh)] text-[length:var(--text-wk-lg)] leading-none',
        'xl' => 'w-[max(--spacing(16),2lh)] h-[max(--spacing(16),2lh)] text-[length:var(--text-wk-lg)] leading-none',
        default => 'w-[max(var(--size-wk-md),2lh)] h-[max(var(--size-wk-md),2lh)] text-[length:var(--text-wk-md)] leading-none',
    };

    $chipClasses = implode(' ', [
        'inline-flex items-center justify-center shrink-0',
        'rounded-full',
        'bg-[var(--color-wk-bg-muted)]',
        'text-[color:var(--color-wk-text-muted)]',
        'font-[number:var(--font-wk-heading-weight)]',
        $chipSize,
    ]);
@endphp

<div @unless(\Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'role')) role="group" @endunless @if($label && ! \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-label') && ! \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-labelledby')) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endif {{ $attributes->merge(['data-size' => $size])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$groupClasses])) }}>
    {{ $slot }}
    @wirekitLast(\Pushery\WireKit\Support\NumericProp::int($remaining, 0, 'avatar.group', 'remaining') > 0)
        {{-- Hidden from assistive technology only when something else says the total.
             The reasoning was right and its premise was not: `aria-label` is optional here,
             so an unlabeled group hid the chip and had no name — the "+3" existed for
             sighted readers alone, and nothing conveyed how many people were not shown.
             With a label the chip is genuinely redundant and stays hidden. --}}
        <span class="{{ $chipClasses }}" @if(filled($label)) aria-hidden="true" @endif>+{{ \Pushery\WireKit\Support\NumericProp::int($remaining, 0, 'avatar.group', 'remaining') }}</span>
    @endwirekitLast
</div>
