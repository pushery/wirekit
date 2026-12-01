{{-- optimistic-ui: n/a — presentational
     Renders no control of its own; it only gives the rows of its items their list semantics and
     their surface. --}}
@props([
    // The list's accessible name. A settings screen holds a group per section, and a `<ul>` with
    // no name is announced as "list, 3 items" beside every other one; the name is what tells
    // them apart. `aria-label` or `aria-labelledby` on the tag take its place.
    'label' => null,
    // `outline` draws one frame with rounded corners on the elevated background around all of
    // the rows, `ghost` draws only the rules between them, for a group inside a card body whose
    // frame would otherwise be drawn twice.
    'surface' => config('wirekit.components.item.surface', 'outline'),
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list auto-derived from
    // this component's @props. Fully qualified: this view's imports may live in a later @php
    // block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('item.group', $attributes->getAttributes());

    use Pushery\WireKit\Support\SlotContent;
    use Pushery\WireKit\Support\UtilityClasses;
    use Pushery\WireKit\WireKit;

    $surface = WireKit::validateProp('item.group', 'surface', (string) $surface, ['outline', 'ghost']);

    $classes = WireKit::resolveClasses('item-group', 'base', implode(' ', array_filter([
        // A semantic list for assistive technology, not a bulleted one.
        'list-none',
        'flex flex-col',
        // The rule between rows belongs to the list rather than to a row: Tailwind's divider on
        // the block axis is a border on every child but the last, and a row cannot know whether
        // it is the last one. So an item in a group draws no border of its own.
        'divide-y-[length:var(--border-wk-width)] divide-[color:var(--color-wk-border)]',
        $surface === 'outline' ? implode(' ', [
            // The group writes in the text color of the surface it paints, so a part of the page
            // that sets its own colors gets both from its own tokens.
            'bg-[var(--color-wk-bg-elevated)]',
            'text-[color:var(--color-wk-text)]',
            'border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
            'rounded-[var(--radius-wk-lg)]',
        ]) : '',
    ])), $scope);

    $name = filled($label) ? SlotContent::textOf($label) : '';
    $named = $attributes->has('aria-label') || $attributes->has('aria-labelledby');
@endphp

{{-- role="list" is not redundant beside the <ul>. WebKit drops the semantics of a list whose
marker is removed, so a group drawn with `list-none` would be read as a run of text in Safari
and on every iPhone. The explicit role puts the semantics back.

The inline list-style is a second belt: `list-none` exists only where a Tailwind build scanned
this view, and the inline rule keeps the group unmarked in a page whose stylesheet did not. --}}
<ul data-wk-prose-skip
    data-wk-item-group
    @unless($attributes->has('role')) role="list" @endunless
    @unless($named || $name === '') aria-label="{{ $name }}" @endunless
    {{ $attributes->merge(['style' => 'list-style: none; margin: 0; padding: 0;'])->class(UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    {{ $slot }}
</ul>
