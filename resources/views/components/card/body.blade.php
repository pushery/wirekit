{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // Comfortable padding by default. Set padded=false for edge-to-edge
    // content (a flush hero image, a full-bleed table). When false, the body
    // also tags itself so a raw <table> dropped inside still gets readable
    // cell padding (see the .wk-card-body[data-wk-padded="false"] rule in
    // dist/wirekit.css).
    'padded' => true,
    // Lays the content out as a column over the height the card leaves the body: `start`,
    // `center`, `end`, `between`, `around` or `evenly`, as on `stack`. The card then lays its
    // parts out as a column and the body takes the room its head and foot leave, so with
    // `between` a card with a minimum height, or one its grid row stretches, holds the first
    // part of the body at the top and the last at the bottom. Unset, the body is a block.
    'justify' => null,
    // The element of the body. Unset, it is a span in a card whose element holds phrasing
    // content only, `as="button"` among them, and a div everywhere else.
    'as' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('card.body', $attributes->getAttributes());

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\PhrasingContent;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $padded = BooleanProp::from($padded, true, 'card.body', 'padded');

    // `as` is written into the opening tag, and Blade's escape stops neither a space nor an `=`,
    // so `tagName()` admits a tag name and nothing else. A body in a button holds phrasing content
    // only, so it is a span there unless the call site names another element.
    $tag = filled($as) ? WireKit::tagName('card.body', (string) $as) : PhrasingContent::inCard();

    // An unknown `justify` is reported (Support\StrictnessGate), and the body keeps the column
    // with the value that comes back. A bound `null` or empty string is the block without a word.
    $justify = in_array(\Pushery\WireKit\Support\NumericProp::key($justify), [null, ''], true)
        ? null
        : WireKit::validateProp('card.body', 'justify', \Pushery\WireKit\Support\NumericProp::text($justify), ['start', 'center', 'end', 'between', 'around', 'evenly']);

    // Body section — main content area. `wk-card-body` is the marker the
    // table-aware padding rule keys off; the padding utilities drop out when
    // padded=false. A container pads evenly, so the vertical padding takes the
    // x tier the sides use: a button at the end sits as far from the bottom as
    // from the side.
    $classes = WireKit::resolveClasses('card.body', 'base', implode(' ', array_filter([
        'wk-card-body',
        $padded ? 'px-[var(--padding-wk-x-lg)]' : null,
        $padded ? 'py-[var(--padding-wk-x-lg)]' : null,
        'font-[family-name:var(--font-wk-sans)]',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text)]',
    ])), $scope);

    // The layout sits outside the class block, so a personalization of the body's look keeps the
    // layout the call site asked for. The column grows into the room the card leaves it, which a
    // rule of the shipped stylesheet makes a column as well (`data-wk-card-body-justify`). A span
    // without it is laid out as the block a div is.
    $layoutClasses = match ($justify) {
        null => PhrasingContent::only($tag) ? 'block' : '',
        'start' => 'flex flex-col grow gap-[var(--gap-wk-sm)] justify-start',
        'center' => 'flex flex-col grow gap-[var(--gap-wk-sm)] justify-center',
        'end' => 'flex flex-col grow gap-[var(--gap-wk-sm)] justify-end',
        'between' => 'flex flex-col grow gap-[var(--gap-wk-sm)] justify-between',
        'around' => 'flex flex-col grow gap-[var(--gap-wk-sm)] justify-around',
        'evenly' => 'flex flex-col grow gap-[var(--gap-wk-sm)] justify-evenly',
    };
@endphp

<{{ $tag }} data-wk-prose-skip {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, array_values(array_filter([$classes, $layoutClasses])))) }} data-wk-padded="{{ $padded ? 'true' : 'false' }}"@if($justify !== null) data-wk-card-body-justify="{{ $justify }}"@endif>
    {{ $slot }}
</{{ $tag }}>
