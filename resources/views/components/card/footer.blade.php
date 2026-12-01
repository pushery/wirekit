{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // The element of the footer. Unset, it is a span in a card whose element holds phrasing
    // content only, `as="button"` among them, and a div everywhere else.
    'as' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('card.footer', $attributes->getAttributes());

    use Pushery\WireKit\Support\PhrasingContent;
    use Pushery\WireKit\WireKit;

    // `as` is written into the opening tag, and Blade's escape stops neither a space nor an `=`,
    // so `tagName()` admits a tag name and nothing else. A footer in a button holds phrasing
    // content only, so it is a span there, laid out as the block a div is.
    $tag = filled($as) ? WireKit::tagName('card.footer', (string) $as) : PhrasingContent::inCard();
    $blockClass = PhrasingContent::only($tag) ? 'block' : '';

    // Footer section — action area with top border and muted background
    $classes = WireKit::resolveClasses('card.footer', 'base', implode(' ', [
        'px-[var(--padding-wk-x-lg)]',
        'py-[var(--padding-wk-x-lg)]',
        'border-t-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border-subtle)]',
        'bg-[var(--color-wk-bg-subtle)]',
        'font-[family-name:var(--font-wk-sans)]',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);
@endphp

{{-- `data-wk-card-footer` lets a folding card drop this line when the footer opens its content,
     whose own line already stands there. --}}
<{{ $tag }} data-wk-prose-skip data-wk-card-footer {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, array_values(array_filter([$classes, $blockClass])))) }}>
    {{ $slot }}
</{{ $tag }}>
